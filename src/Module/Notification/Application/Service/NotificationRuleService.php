<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Notification\Application\Service;

use App\Module\Notification\Domain\Entity\NotificationRule;
use App\Module\Notification\Domain\Enum\NotificationChannel;
use App\Module\Notification\Domain\Enum\NotificationEvent;
use App\Module\Notification\Domain\Exception\NotificationInvalidConditionsException;
use App\Module\Notification\Domain\Exception\NotificationInvalidRecipientException;
use App\Module\Notification\Domain\Exception\NotificationRuleNotFoundException;
use App\Module\Notification\Domain\Exception\NotificationUnknownChannelException;
use App\Module\Notification\Domain\Exception\NotificationUnknownEventException;
use App\Module\Notification\Domain\Repository\NotificationRuleRepositoryInterface;
use App\Module\Notification\Domain\Service\NotificationRuleServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Domain\Network\UrlGuard;
use InvalidArgumentException;

use function is_scalar;
use function trim;

/**
 * CRUD правил уведомлений.
 *
 * Валидация: событие и канал должны быть известны (`NotificationEvent` /
 * `NotificationChannel`), внешние каналы (email/telegram/webhook) требуют
 * хотя бы одного получателя, `conditions` — плоский объект со скалярными
 * значениями (они же фильтр события и параметр `throttleHours`).
 */
final class NotificationRuleService implements NotificationRuleServiceInterface
{
    public function __construct(
        private readonly NotificationRuleRepositoryInterface $rules,
    ) {
    }

    /**
     * @param list<string> $events пустой список — без фильтра
     * @param list<string> $channels пустой список — без фильтра
     * @return PaginatedResult<NotificationRule>
     */
    public function list(
        array $events = [],
        array $channels = [],
        ?bool $isActive = null,
        PaginationParams $params = new PaginationParams(1, PaginationParams::DEFAULT_PER_PAGE),
    ): PaginatedResult {
        return $this->rules->findAll($events, $channels, $isActive, $params);
    }

    public function get(int $id): NotificationRule
    {
        $rule = $this->rules->findById($id);

        if ($rule === null) {
            throw NotificationRuleNotFoundException::forId($id);
        }

        return $rule;
    }

    public function create(
        string $name,
        string $event,
        string $channel,
        array $conditions = [],
        array $recipients = [],
        ?string $subject = null,
        bool $isActive = true,
    ): NotificationRule {
        $rule = new NotificationRule(
            $name,
            $this->assertEvent($event),
            $this->assertChannel($channel),
            $this->assertConditions($conditions),
            $this->assertRecipients(NotificationChannel::from($channel), $recipients),
            $subject,
            $isActive,
        );

        $this->rules->save($rule);

        return $rule;
    }

    public function update(
        int $id,
        ?string $name = null,
        ?string $event = null,
        ?string $channel = null,
        ?array $conditions = null,
        ?array $recipients = null,
        ?string $subject = null,
        bool $replaceSubject = false,
        ?bool $isActive = null,
    ): NotificationRule {
        $rule = $this->get($id);

        $notificationEvent = $event === null ? $rule->getEvent() : $this->assertEvent($event);
        $notificationChannel = $channel === null ? $rule->getChannel() : $this->assertChannel($channel);
        $newConditions = $conditions === null ? $rule->getConditions() : $this->assertConditions($conditions);
        // null = не менять, [] = очистить; проверяем итоговый набор, чтобы
        // внешний канал не остался без получателей.
        $newRecipients = $this->assertRecipients(
            $notificationChannel,
            $recipients ?? $rule->getRecipients(),
        );

        if ($name !== null) {
            $rule->rename($name);
        }

        $rule->change(
            $notificationEvent,
            $notificationChannel,
            $newConditions,
            $newRecipients,
            $replaceSubject ? $subject : ($subject ?? $rule->getSubjectTemplate()),
            $isActive ?? $rule->isActive(),
        );

        if ($isActive === true) {
            $rule->activate();
        } elseif ($isActive === false) {
            $rule->deactivate();
        }

        $this->rules->save($rule);

        return $rule;
    }

    public function delete(int $id): void
    {
        $this->rules->delete($this->get($id));
    }

    private function assertEvent(string $event): NotificationEvent
    {
        $notificationEvent = NotificationEvent::tryFrom($event);

        if ($notificationEvent === null) {
            throw NotificationUnknownEventException::forValue($event);
        }

        return $notificationEvent;
    }

    private function assertChannel(string $channel): NotificationChannel
    {
        $notificationChannel = NotificationChannel::tryFrom($channel);

        if ($notificationChannel === null) {
            throw NotificationUnknownChannelException::forValue($channel);
        }

        return $notificationChannel;
    }

    /**
     * @param array<array-key, mixed> $conditions
     * @return array<array-key, scalar|null>
     */
    private function assertConditions(array $conditions): array
    {
        /** @var array<array-key, scalar|null> $result */
        $result = [];
        foreach ($conditions as $key => $value) {
            if (!is_scalar($value) && $value !== null) {
                throw NotificationInvalidConditionsException::forKey((string) $key);
            }
            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * @param list<string> $recipients
     * @return list<string>
     * @throws NotificationInvalidRecipientException если получатель пуст или
     *         webhook-адрес указывает на приватную сеть (SSRF, UrlGuard)
     */
    private function assertRecipients(NotificationChannel $channel, array $recipients): array
    {
        $clean = [];
        foreach ($recipients as $recipient) {
            $recipient = trim($recipient);
            if ($recipient !== '') {
                if ($channel === NotificationChannel::WEBHOOK) {
                    try {
                        UrlGuard::assertSafeExternalUrl($recipient);
                    } catch (InvalidArgumentException $e) {
                        throw NotificationInvalidRecipientException::forUnsafeUrl($recipient, $e->getMessage());
                    }
                }
                $clean[] = $recipient;
            }
        }

        if ($channel->requiresExternalDelivery() && $clean === []) {
            throw NotificationInvalidRecipientException::forChannel($channel->value);
        }

        return $clean;
    }
}
