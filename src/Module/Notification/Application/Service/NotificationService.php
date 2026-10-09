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

use App\Module\Notification\Domain\Entity\Notification;
use App\Module\Notification\Domain\Entity\NotificationRule;
use App\Module\Notification\Domain\Enum\NotificationChannel;
use App\Module\Notification\Domain\Enum\NotificationEvent;
use App\Module\Notification\Domain\Exception\NotificationForbiddenException;
use App\Module\Notification\Domain\Exception\NotificationInvalidRetryException;
use App\Module\Notification\Domain\Exception\NotificationNotFoundException;
use App\Module\Notification\Domain\Repository\NotificationReadRepositoryInterface;
use App\Module\Notification\Domain\Repository\NotificationRepositoryInterface;
use App\Module\Notification\Domain\Repository\NotificationRuleRepositoryInterface;
use App\Module\Notification\Domain\Service\NotificationServiceInterface;
use App\Module\Notification\Domain\ValueObject\DispatchResult;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Event\BusinessEvent;
use DateTimeImmutable;

use function ctype_digit;
use function in_array;
use function is_bool;
use function is_numeric;

/**
 * Создание уведомлений и работа с in-app inbox.
 *
 * Правила применяются в {@see self::dispatchEvent()}: для события берутся
 * активные правила, проверяются `conditions`, затем для каждого получателя
 * создаётся уведомление. Повторные срабатывания подавляются ключом `dedupe`
 * в пределах окна троттлинга (`throttleHours`, по умолчанию сутки) — иначе,
 * например, `budget.threshold` из read-path `GET /budgets/{id}/usage` создавал бы
 * уведомление на каждый просмотр.
 *
 * Формат `conditions` (все значения — скаляры, JSON-объект):
 *  - обычные ключи — точное совпадение со значением контекста события
 *    (строковое сравнение, чтобы `1` и `"1"` не различались);
 *  - `throttleHours` — окно подавления дублей в часах (0 — выключить);
 *  - `percentAtLeast` — порог в процентах (`budget.threshold`);
 *  - `balanceBelow` — порог остатка в копейках (`balance.low`);
 *  - `daysLeftBelow` — порог дней до окончания (`contract.expiring`).
 *
 * Служебные ключи не участвуют в точном сравнении, иначе правило с
 * `throttleHours`/`balanceBelow` никогда не сработало бы: таких полей в
 * контексте события нет.
 */
final class NotificationService implements NotificationServiceInterface
{
    /** Окно подавления дублей по умолчанию, если в правиле не задано `throttleHours`. */
    private const DEFAULT_THROTTLE_HOURS = 24;

    /** Ключи условий, которые настраивают правило, а не фильтруют событие. */
    private const RESERVED_CONDITIONS = [
        'throttleHours',
        'percentAtLeast',
        'balanceBelow',
        'daysLeftBelow',
    ];

    public function __construct(
        private readonly NotificationRepositoryInterface $notifications,
        private readonly NotificationRuleRepositoryInterface $rules,
        private readonly NotificationMessageFactory $messages,
        private readonly NotificationReadRepositoryInterface $reads,
    ) {
    }

    public function create(
        string $subject,
        string $body,
        ?int $userId = null,
        ?string $channel = null,
        ?string $event = null,
        ?string $recipient = null,
        ?string $dedupeKey = null,
        ?array $payload = null,
    ): Notification {
        $notification = new Notification(
            $subject,
            $body,
            $userId,
            NotificationChannel::from($channel ?? NotificationChannel::IN_APP->value),
            $event,
            $recipient,
            $dedupeKey,
            $payload,
        );

        // in_app доставляется сразу (запись уже в БД), остальные — через очередь.
        if ($notification->getChannel() === NotificationChannel::IN_APP) {
            $notification->markSent();
        }

        $this->notifications->save($notification);

        return $notification;
    }

    public function dispatchEvent(BusinessEvent $event): DispatchResult
    {
        $notificationEvent = NotificationEvent::tryFrom($event->getName());

        if ($notificationEvent === null) {
            return new DispatchResult();
        }

        $rules = $this->rules->findActiveByEvent($notificationEvent);
        $context = $event->getContext();
        $matched = 0;
        $created = 0;
        $throttled = 0;

        foreach ($rules as $rule) {
            if (!$this->matches($rule, $context)) {
                continue;
            }

            $matched++;
            $throttleHours = $this->throttleHours($rule);
            $dedupeKey = $this->dedupeKey($event, $rule);
            // Условия правила добавляем в контекст подстановки: пороги
            // (`balanceBelow`, `percentAtLeast`) нужны в тексте уведомления,
            // но событие их не порождает.
            $messageContext = $this->scalarContext($context, $rule->getConditions());
            $messageEvent = new BusinessEvent(
                $event->getName(),
                $messageContext,
                $event->getDedupeSuffix(),
            );
            $message = $this->messages->build($messageEvent, $rule->getSubjectTemplate());

            foreach ($this->recipientsFor($rule) as [$userId, $recipient]) {
                $notificationKey = $this->notificationDedupeKey($dedupeKey, $userId, $recipient);

                if ($this->isThrottled($notificationKey, $throttleHours)) {
                    $throttled++;
                    continue;
                }

                $this->create(
                    $message['subject'],
                    $message['body'],
                    $userId,
                    $rule->getChannel()->value,
                    $event->getName(),
                    $recipient,
                    $notificationKey,
                    $context,
                );
                $created++;
            }
        }

        return new DispatchResult($matched, $created, $throttled);
    }

    public function listForUser(
        int $userId,
        array $statuses = [],
        array $channels = [],
        ?bool $unreadOnly = null,
        ?string $event = null,
        PaginationParams $params = new PaginationParams(1, PaginationParams::DEFAULT_PER_PAGE),
    ): PaginatedResult {
        return $this->notifications->findForUser(
            $userId,
            $statuses,
            $channels,
            $unreadOnly,
            $event,
            $params,
        );
    }

    public function view(int $id, int $userId): Notification
    {
        return $this->assertAccessible($id, $userId);
    }

    public function markRead(int $id, int $userId): Notification
    {
        $notification = $this->assertAccessible($id, $userId);
        $notificationId = (int) $notification->getId();
        // Per-user отметка хранится в отдельной таблице: повторный вызов
        // ничего не перезаписывает (markRead в репозитории идемпотентен).
        $this->reads->markRead($notificationId, $userId);

        return $notification;
    }

    public function markAllRead(int $userId): int
    {
        $items = $this->notifications->findInboxUnreadForUser($userId);
        $count = 0;

        foreach ($items as $item) {
            $id = $item->getId();

            if ($id === null) {
                continue;
            }

            $this->reads->markRead($id, $userId);
            $count++;
        }

        return $count;
    }

    /**
     * Карта notificationId => readAt (`Y-m-d H:i:s`) для presenter:
     * per-user состояние прочтения на уровне текущего пользователя.
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    public function readAtMapForUser(int $userId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $map = [];

        foreach ($this->reads->findMapByUser($userId, $ids) as $notificationId => $read) {
            $map[$notificationId] = $read->getReadAt()->format('Y-m-d H:i:s');
        }

        return $map;
    }

    public function unreadCount(int $userId): int
    {
        return $this->notifications->countUnread($userId);
    }

    public function retry(int $id, int $userId): Notification
    {
        $notification = $this->assertAccessible($id, $userId);

        if ($notification->getStatus()->value !== 'failed') {
            throw NotificationInvalidRetryException::forStatus($notification->getStatus()->value);
        }

        $notification->markPending();
        $this->notifications->save($notification);

        return $notification;
    }

    public function delete(int $id, int $userId): Notification
    {
        $notification = $this->assertAccessible($id, $userId);
        $this->notifications->delete($notification);

        return $notification;
    }

    /**
     * Проверка условий правила: все пары `ключ => значение` должны совпадать
     * со значениями контекста события (строковое сравнение, чтобы `1` и `"1"`
     * из query-параметров не различались).
     *
     * @param array<string, mixed> $context
     */
    private function matches(NotificationRule $rule, array $context): bool
    {
        foreach ($rule->getConditions() as $key => $expected) {
            if (in_array($key, self::RESERVED_CONDITIONS, true)) {
                continue;
            }

            if (!array_key_exists($key, $context)) {
                return false;
            }

            $actual = $context[$key];
            if ($expected === null) {
                if ($actual !== null) {
                    return false;
                }
                continue;
            }

            if (is_bool($expected)) {
                if ($actual !== $expected) {
                    return false;
                }
                continue;
            }

            if ((string) $actual !== (string) $expected) {
                return false;
            }
        }

        return $this->thresholdsPass($rule->getConditions(), $context);
    }

    /**
     * Дополняет контекст события скалярными значениями условий правила.
     * Условия приходят из JSON (`array<array-key, mixed>`), в подстановку
     * попадают только строковые ключи со скалярами.
     *
     * @param array<string, null|scalar> $context
     * @param array<array-key, mixed> $extra
     *
     * @return array<string, null|scalar>
     */
    private function scalarContext(array $context, array $extra): array
    {
        $result = $context;

        foreach ($extra as $key => $value) {
            if (is_string($key) && ($value === null || is_scalar($value))) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * Числовые пороги правила: `percentAtLeast`, `balanceBelow`, `daysLeftBelow`.
     * Отсутствие порога (или нечисловое значение) — условие не проверяется.
     *
     * @param array<array-key, mixed> $conditions значения-скаляры ensured при create/update правила
     * @param array<string, mixed> $context
     */
    private function thresholdsPass(array $conditions, array $context): bool
    {
        // ключ условия => [ключ контекста, 'lt'|'gte']
        $checks = [
            'percentAtLeast' => ['percent', 'gte'],
            'balanceBelow' => ['balance', 'lt'],
            'daysLeftBelow' => ['daysLeft', 'lt'],
        ];

        foreach ($checks as $condition => [$contextKey, $operator]) {
            $threshold = $conditions[$condition] ?? null;
            if ($threshold === null || !is_numeric($threshold)) {
                continue;
            }

            $actual = $context[$contextKey] ?? null;
            if (!is_numeric($actual)) {
                return false;
            }

            // Пороги — целые домены (проценты, копейки, дни): сравниваем
            // целочисленно, float-сравнение для денег недопустимо.
            $actualInt = (int) $actual;
            $thresholdInt = (int) $threshold;

            $passes = $operator === 'lt'
                ? $actualInt < $thresholdInt
                : $actualInt >= $thresholdInt;

            if (!$passes) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<array{0: int|null, 1: string|null}> [userId, recipient]
     */
    private function recipientsFor(NotificationRule $rule): array
    {
        $recipients = $rule->getRecipients();
        $isInApp = $rule->getChannel() === NotificationChannel::IN_APP;

        if ($recipients === []) {
            // in_app без получателей = broadcast (запись в inbox у всех),
            // внешние каналы без получателей работать не могут.
            return $isInApp ? [[null, null]] : [];
        }

        $result = [];
        foreach ($recipients as $recipient) {
            // Числовой получатель трактуем как userId (in_app), иначе — адрес
            // доставки канала (email/chat_id/url).
            $userId = $isInApp && $recipient !== '' && ctype_digit($recipient) ? (int) $recipient : null;
            $result[] = [$userId, $isInApp ? null : $recipient];
        }

        return $result;
    }

    private function throttleHours(NotificationRule $rule): int
    {
        $conditions = $rule->getConditions();
        $value = $conditions['throttleHours'] ?? self::DEFAULT_THROTTLE_HOURS;

        return is_numeric($value) ? max(0, (int) $value) : self::DEFAULT_THROTTLE_HOURS;
    }

    private function dedupeKey(BusinessEvent $event, NotificationRule $rule): string
    {
        $ruleId = $rule->getId() ?? 0;

        return $event->getName() . '|' . $event->getDedupeSuffix() . '|r' . $ruleId;
    }

    /**
     * Ключ подавления дублей конкретного уведомления: у in_app-правила он разный
     * для каждого userId, у внешнего канала — для каждого адреса доставки
     * (иначе второй получатель письма подавлялся бы первым).
     */
    private function notificationDedupeKey(string $dedupeKey, ?int $userId, ?string $recipient): string
    {
        if ($userId !== null) {
            return $dedupeKey . '|u' . $userId;
        }

        return $recipient === null ? $dedupeKey : $dedupeKey . '|d' . $recipient;
    }

    private function isThrottled(string $notificationKey, int $throttleHours): bool
    {
        if ($throttleHours <= 0) {
            return false;
        }

        $since = new DateTimeImmutable('-' . $throttleHours . ' hours');

        return $this->notifications->findByDedupeKeySince($notificationKey, $since) !== null;
    }

    /**
     * Broadcast-записи (user_id = null) видны всем; собственные — только владельцу.
     */
    private function assertAccessible(int $id, int $userId): Notification
    {
        $notification = $this->notifications->findById($id);

        if ($notification === null) {
            throw NotificationNotFoundException::forId($id);
        }

        $ownerId = $notification->getUserId();
        if ($ownerId !== null && $ownerId !== $userId) {
            throw NotificationForbiddenException::forId($id);
        }

        return $notification;
    }
}
