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

namespace App\Module\Salebot\Application\Listener;

use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Salebot\Domain\Entity\SalebotClient;
use App\Module\Salebot\Domain\Entity\SalebotMessage;
use App\Module\Salebot\Domain\Enum\SalebotMessageDirection;
use App\Module\Salebot\Domain\Repository\SalebotClientRepositoryInterface;
use App\Module\Salebot\Domain\Repository\SalebotMessageRepositoryInterface;
use App\Module\Salebot\Domain\Service\SalebotClientInterface;
use App\Module\Salebot\Domain\Service\SalebotSettingsServiceInterface;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Shared\Domain\Money\MoneyFormatter;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\DealEvent;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

use function in_array;
use function is_numeric;
use function str_replace;

/**
 * Исходящие уведомления Finik → Salebot.
 *
 * Слушатель подписан на все BusinessEvent, но реагирует только на
 * deal.created / deal.stage_changed / task.created. Ошибки Salebot не
 * пробрасываются: основная операция Finik уже сохранена.
 */
final readonly class SalebotOutgoingListener
{
    public function __construct(
        private SalebotSettingsServiceInterface $settings,
        private SalebotClientInterface $api,
        private SalebotClientRepositoryInterface $clients,
        private SalebotMessageRepositoryInterface $messages,
        private DealRepositoryInterface $deals,
        private DealStageRepositoryInterface $stages,
        private TaskRepositoryInterface $tasks,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(BusinessEvent $event): void
    {
        $name = $event->getName();
        if (!in_array($name, [DealEvent::CREATED, DealEvent::STAGE_CHANGED, 'task.created'], true)) {
            return;
        }

        if (!$this->settings->isEnabled() || !$this->settings->hasApiKey()) {
            return;
        }

        try {
            if ($name === DealEvent::CREATED) {
                $this->onDealCreated($event);
            } elseif ($name === DealEvent::STAGE_CHANGED) {
                $this->onDealStageChanged($event);
            } else {
                $this->onTaskCreated($event);
            }
        } catch (Throwable $exception) {
            $this->logger->warning('Salebot outgoing notification failed.', [
                'event' => $name,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function onDealCreated(BusinessEvent $event): void
    {
        if (!$this->settings->isDealCreatedNotificationEnabled()) {
            return;
        }

        $deal = $this->deal($event);
        if ($deal === null) {
            return;
        }

        $this->notify(
            $deal,
            $this->settings->getDealCreatedTemplate(),
            'deal:' . (string) $deal->getId() . ':created',
        );
    }

    private function onDealStageChanged(BusinessEvent $event): void
    {
        if (!$this->settings->isDealStageNotificationEnabled()) {
            return;
        }
        if ($event->getString('reason') === 'salebot') {
            return;
        }

        $deal = $this->deal($event);
        if ($deal === null) {
            return;
        }

        $stage = $this->stages->findById($deal->getStageId());
        $this->notify(
            $deal,
            $this->settings->getDealStageTemplate(),
            'deal:' . (string) $deal->getId() . ':stage:' . (string) $deal->getStageId(),
            $stage?->getName() ?? ('#' . $deal->getStageId()),
        );
    }

    private function onTaskCreated(BusinessEvent $event): void
    {
        if (!$this->settings->isTaskCreatedNotificationEnabled()) {
            return;
        }

        $taskId = $event->getInt('taskId');
        if ($taskId === null) {
            return;
        }

        $task = $this->tasks->findById($taskId);
        if ($task === null) {
            return;
        }

        $counterpartyId = $task->getCounterpartyId();
        $contactId = null;
        $entityId = $task->getEntityId();
        if ($task->getEntityType() === 'deal' && $entityId !== null) {
            $deal = $this->deals->findById($entityId);
            if ($deal !== null) {
                $counterpartyId = $counterpartyId ?? $deal->getCounterpartyId();
                $contactId = $deal->getContactId();
            }
        }
        if ($counterpartyId === null) {
            return;
        }

        $client = $this->clients->findFirstByCounterpartyOrContact($counterpartyId, $contactId);
        if ($client === null) {
            return;
        }

        $text = str_replace(
            ['{title}', '{dueDate}'],
            [$task->getTitle(), $task->getDueDate()?->format('d.m.Y') ?? '—'],
            $this->settings->getTaskCreatedTemplate(),
        );
        $this->send($client, $text, 'task:' . $taskId . ':created');
    }

    private function notify(Deal $deal, string $template, string $dedupeKey, ?string $stage = null): void
    {
        $counterpartyId = $deal->getCounterpartyId();
        if ($counterpartyId === null) {
            return;
        }

        $client = $this->clients->findFirstByCounterpartyOrContact($counterpartyId, $deal->getContactId());
        if ($client === null) {
            return;
        }

        $text = str_replace(
            ['{title}', '{amount}', '{currency}', '{stage}'],
            [
                $deal->getTitle(),
                MoneyFormatter::format($deal->getAmount(), $deal->getCurrency(), false),
                $deal->getCurrency(),
                $stage ?? ('#' . $deal->getStageId()),
            ],
            $template,
        );

        $this->send($client, $text, $dedupeKey);
    }

    private function send(SalebotClient $client, string $text, string $dedupeKey): void
    {
        if ($this->messages->existsByDedupeKey($dedupeKey)) {
            return;
        }

        $clientId = $client->getId();
        if ($clientId === null) {
            return;
        }

        $sentAt = new DateTimeImmutable();
        $response = $this->api->sendMessage($client->getExternalClientId(), $text);
        $externalId = $response['id'] ?? null;

        $message = new SalebotMessage(
            clientId: $clientId,
            direction: SalebotMessageDirection::OUTBOUND,
            text: $text,
            sentAt: $sentAt,
            externalMessageId: is_numeric($externalId) ? (string) $externalId : null,
            delivered: true,
            dedupeKey: $dedupeKey,
            rawPayload: $response,
        );
        $this->messages->save($message);

        $client->markMessageAt($sentAt);
        $this->clients->save($client);
    }

    private function deal(BusinessEvent $event): ?Deal
    {
        $dealId = $event->getInt('dealId');

        return $dealId === null ? null : $this->deals->findById($dealId);
    }
}
