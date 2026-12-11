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

namespace App\Module\Crm\Application\Service;

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Crm\Domain\Entity\CrmEvent;
use App\Module\Crm\Domain\Enum\CrmEventStatus;
use App\Module\Crm\Domain\Enum\CrmEventType;
use App\Module\Crm\Domain\Repository\CrmEventRepositoryInterface;
use App\Module\Crm\Domain\Service\CrmEventProcessorInterface;
use App\Module\Crm\Domain\Service\CrmSettingsServiceInterface;
use App\Module\Crm\Domain\ValueObject\CrmProcessResult;
use App\Module\Crm\Domain\ValueObject\CrmWebhookEvent;
use App\Module\PaymentSchedule\Domain\Service\ScheduledPaymentServiceInterface;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

use function json_encode;
use function is_string;

/**
 * Обработка нормализованного CRM-события в сущности Finik.
 *
 * `deal_won` → плановый платёж (создаётся один раз, guard по scheduledPaymentId);
 * `deal_lost` → отмена связанного планового платежа, если он ещё «planned»;
 * `deal_stage_changed` → обновление плана, только если включено отслеживание стадий.
 *
 * Событие считается обработанным (processed/skipped); непредвиденная ошибка
 * переводит его в `failed` и не бросается наружу — webhook всё равно отвечает 202.
 */
final readonly class CrmEventProcessor implements CrmEventProcessorInterface
{
    private const PAYMENT_STATUS_PLANNED = 'planned';

    public function __construct(
        private CrmEventRepositoryInterface $events,
        private CrmSettingsServiceInterface $settings,
        private CounterpartyRepositoryInterface $counterparties,
        private ScheduledPaymentServiceInterface $scheduledPayments,
    ) {
    }

    public function process(CrmWebhookEvent $event, ?CrmEvent $existing = null): CrmProcessResult
    {
        if ($existing === null) {
            $record = $this->buildRecord($event);

            if (!$this->events->claim($record)) {
                return $this->duplicateResult($event);
            }
        } else {
            if ($existing->isProcessed() || $existing->isSkipped()) {
                return CrmProcessResult::duplicate(
                    $existing->getId(),
                    $existing->getStatus(),
                    $existing->getScheduledPaymentId(),
                    $existing->getCounterpartyId(),
                    'Событие уже обработано.',
                );
            }

            $record = $existing;
        }

        try {
            $result = match ($event->getType()) {
                CrmEventType::DEAL_WON => $this->handleDealWon($event, $record),
                CrmEventType::DEAL_LOST => $this->handleDealLost($event, $record),
                CrmEventType::DEAL_STAGE_CHANGED => $this->handleStageChanged($event, $record),
            };
        } catch (Throwable $e) {
            $record->markFailed($e->getMessage());
            $this->events->save($record);

            return new CrmProcessResult(
                accepted: false,
                duplicate: false,
                eventId: $record->getId(),
                status: CrmEventStatus::FAILED->value,
                message: $e->getMessage(),
            );
        }

        $this->events->save($record);

        return $result;
    }

    private function handleDealWon(CrmWebhookEvent $event, CrmEvent $record): CrmProcessResult
    {
        $amount = $event->getAmount();
        if ($amount === null || $amount <= 0) {
            $record->markSkipped('Не указана сумма сделки.');

            return CrmProcessResult::skipped($record->getId(), 'Не указана сумма сделки.');
        }

        $counterpartyId = $this->resolveCounterparty($event);

        $existingPaymentId = $record->getScheduledPaymentId();
        if ($existingPaymentId !== null) {
            $record->markProcessed($counterpartyId, $existingPaymentId, 'Платёж уже создан.');

            return CrmProcessResult::processed(
                $record->getId(),
                $existingPaymentId,
                $counterpartyId,
                'Платёж уже создан.',
            );
        }

        $payment = $this->scheduledPayments->create(
            dueDate: $event->getClosesAt() ?? $this->defaultDueDate(),
            amount: $amount,
            direction: 'in',
            currency: $event->getCurrency(),
            counterpartyId: $counterpartyId,
            walletId: $this->settings->getDefaultWalletId(),
            description: $event->getDealName() ?? 'Сделка CRM',
        );

        $record->markProcessed($counterpartyId, $payment->getId());

        return CrmProcessResult::processed($record->getId(), $payment->getId(), $counterpartyId);
    }

    private function handleDealLost(CrmWebhookEvent $event, CrmEvent $record): CrmProcessResult
    {
        $paymentId = $this->linkedPaymentId($event, $record);
        if ($paymentId === null) {
            $record->markSkipped('Связанный выигранный платёж не найден.');

            return CrmProcessResult::skipped($record->getId(), 'Связанный выигранный платёж не найден.');
        }

        $payment = $this->scheduledPayments->findById($paymentId);
        if ($payment === null) {
            $record->markSkipped('Плановый платёж не найден.');

            return CrmProcessResult::skipped($record->getId(), 'Плановый платёж не найден.', $paymentId);
        }

        if ($payment->getStatus() !== self::PAYMENT_STATUS_PLANNED) {
            $record->markSkipped('Платёж уже не в статусе «запланирован».');

            return CrmProcessResult::skipped(
                $record->getId(),
                'Платёж уже не в статусе «запланирован».',
                $paymentId,
            );
        }

        $this->scheduledPayments->update($paymentId, ['cancel' => true]);
        $record->markProcessed(null, $paymentId, 'Платёж отменён.');

        return CrmProcessResult::processed($record->getId(), $paymentId, null, 'Платёж отменён.');
    }

    private function handleStageChanged(CrmWebhookEvent $event, CrmEvent $record): CrmProcessResult
    {
        if (!$this->settings->isStageChangeTrackingEnabled()) {
            $record->markSkipped('Отслеживание смены стадии выключено.');

            return CrmProcessResult::skipped($record->getId(), 'Отслеживание смены стадии выключено.');
        }

        $amount = $event->getAmount();
        if ($amount === null || $amount <= 0) {
            $record->markSkipped('Не указана сумма сделки.');

            return CrmProcessResult::skipped($record->getId(), 'Не указана сумма сделки.');
        }

        $counterpartyId = $this->resolveCounterparty($event);
        $dueDate = $event->getClosesAt() ?? $this->defaultDueDate();

        $paymentId = $this->linkedPaymentId($event, $record);
        if ($paymentId !== null) {
            $payment = $this->scheduledPayments->findById($paymentId);
            if ($payment !== null && $payment->getStatus() === self::PAYMENT_STATUS_PLANNED) {
                $this->scheduledPayments->update($paymentId, [
                    'amount' => $amount,
                    'dueDate' => $dueDate->format('Y-m-d'),
                    'counterpartyId' => $counterpartyId,
                ]);
                $record->markProcessed($counterpartyId, $paymentId, 'План обновлён по стадии сделки.');

                return CrmProcessResult::processed(
                    $record->getId(),
                    $paymentId,
                    $counterpartyId,
                    'План обновлён по стадии сделки.',
                );
            }
        }

        $payment = $this->scheduledPayments->create(
            dueDate: $dueDate,
            amount: $amount,
            direction: 'in',
            currency: $event->getCurrency(),
            counterpartyId: $counterpartyId,
            walletId: $this->settings->getDefaultWalletId(),
            description: $event->getDealName() ?? 'Сделка CRM',
        );

        $record->markProcessed($counterpartyId, $payment->getId());

        return CrmProcessResult::processed($record->getId(), $payment->getId(), $counterpartyId);
    }

    private function linkedPaymentId(CrmWebhookEvent $event, CrmEvent $record): ?int
    {
        if ($record->getScheduledPaymentId() !== null) {
            return $record->getScheduledPaymentId();
        }

        $wonEvent = $this->events->findByKey(
            $event->getProvider(),
            $event->getExternalId(),
            CrmEventType::DEAL_WON,
        );

        return $wonEvent?->getScheduledPaymentId();
    }

    private function resolveCounterparty(CrmWebhookEvent $event): ?int
    {
        $inn = $event->getCounterpartyInn();
        $email = $event->getCounterpartyEmail();
        $name = $event->getCounterpartyName();

        if ($inn === null && $email === null && $name === null) {
            return null;
        }

        $existing = $this->counterparties->resolveForOperation($inn, $name, $email);
        if ($existing !== null) {
            return $existing->getId();
        }

        $counterparty = new Counterparty(
            name: $name,
            inn: $inn,
            email: $email,
            isCustomer: true,
            phone: $event->getCounterpartyPhone(),
        );
        $this->counterparties->save($counterparty);

        return $counterparty->getId();
    }

    private function defaultDueDate(): DateTimeImmutable
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $dueDays = $this->settings->getDefaultDueDays();

        return $dueDays > 0 ? $today->modify('+' . $dueDays . ' days') : $today;
    }

    private function buildRecord(CrmWebhookEvent $event): CrmEvent
    {
        return new CrmEvent(
            provider: $event->getProvider()->value,
            externalId: $event->getExternalId(),
            eventType: $event->getType()->value,
            amount: $event->getAmount(),
            currency: $event->getCurrency(),
            counterpartyName: $event->getCounterpartyName(),
            counterpartyEmail: $event->getCounterpartyEmail(),
            counterpartyPhone: $event->getCounterpartyPhone(),
            counterpartyInn: $event->getCounterpartyInn(),
            dealName: $event->getDealName(),
            closesAt: $event->getClosesAt(),
            rawPayload: $this->encodePayload($event->getRawPayload()),
        );
    }

    private function duplicateResult(CrmWebhookEvent $event): CrmProcessResult
    {
        $duplicate = $this->events->findByKey($event->getProvider(), $event->getExternalId(), $event->getType());

        return CrmProcessResult::duplicate(
            $duplicate?->getId(),
            $duplicate?->getStatus() ?? CrmEventStatus::PROCESSED->value,
            $duplicate?->getScheduledPaymentId(),
            $duplicate?->getCounterpartyId(),
            'Событие уже обработано (повтор webhook).',
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function encodePayload(array $payload): ?string
    {
        if ($payload === []) {
            return null;
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return is_string($json) ? $json : null;
    }
}
