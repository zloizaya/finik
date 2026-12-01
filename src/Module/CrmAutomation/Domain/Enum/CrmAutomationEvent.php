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

namespace App\Module\CrmAutomation\Domain\Enum;

/**
 * События, на которые может подписаться правило автоматизации.
 *
 * Обычные события привязаны к одной сущности. Периодические `schedule.*`
 * не имеют собственной сущности: правило само задаёт `entity`, по которой
 * планировщик будет искать объекты для проверки условий.
 */
enum CrmAutomationEvent: string
{
    case DealCreated = 'deal.created';
    case DealStageChanged = 'deal.stage_changed';
    case DealAmountChanged = 'deal.amount_changed';
    case DealClosedWon = 'deal.closed_won';
    case DealClosedLost = 'deal.closed_lost';
    case DealFieldChanged = 'deal.field_changed';
    case DealResponsibleChanged = 'deal.responsible_changed';

    case InvoiceCreated = 'invoice.created';
    case InvoiceSent = 'invoice.sent';
    case InvoicePaid = 'invoice.paid';
    case InvoiceOverdue = 'invoice.overdue';
    case InvoiceCancelled = 'invoice.cancelled';

    case ContractCreated = 'contract.created';
    case ContractActivated = 'contract.activated';
    case ContractTerminated = 'contract.terminated';
    case ContractExpiring = 'contract.expiring';

    case CounterpartyCreated = 'counterparty.created';
    case CounterpartyUpdated = 'counterparty.updated';

    case ScheduledPaymentCreated = 'scheduled_payment.created';
    case ScheduledPaymentPaid = 'scheduled_payment.paid';
    case ScheduledPaymentOverdue = 'scheduled_payment.overdue';

    case ScheduleDaily = 'schedule.daily';
    case ScheduleWeekly = 'schedule.weekly';
    case ScheduleMonthly = 'schedule.monthly';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn(self $event): string => $event->value, self::cases());
    }

    /**
     * Сущность-источник события; null для периодических триггеров.
     */
    public function entity(): ?CrmAutomationEntity
    {
        return match ($this) {
            self::DealCreated,
            self::DealStageChanged,
            self::DealAmountChanged,
            self::DealClosedWon,
            self::DealClosedLost,
            self::DealFieldChanged,
            self::DealResponsibleChanged => CrmAutomationEntity::Deal,

            self::InvoiceCreated,
            self::InvoiceSent,
            self::InvoicePaid,
            self::InvoiceOverdue,
            self::InvoiceCancelled => CrmAutomationEntity::Invoice,

            self::ContractCreated,
            self::ContractActivated,
            self::ContractTerminated,
            self::ContractExpiring => CrmAutomationEntity::Contract,

            self::CounterpartyCreated,
            self::CounterpartyUpdated => CrmAutomationEntity::Counterparty,

            self::ScheduledPaymentCreated,
            self::ScheduledPaymentPaid,
            self::ScheduledPaymentOverdue => CrmAutomationEntity::ScheduledPayment,

            self::ScheduleDaily,
            self::ScheduleWeekly,
            self::ScheduleMonthly => null,
        };
    }

    public function isSchedule(): bool
    {
        return $this->entity() === null;
    }

    /**
     * @return list<self>
     */
    public static function forEntity(CrmAutomationEntity $entity): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn(self $event): bool => $event->entity() === $entity,
        ));
    }

    public function label(): string
    {
        return match ($this) {
            self::DealCreated => 'Сделка создана',
            self::DealStageChanged => 'Смена этапа сделки',
            self::DealAmountChanged => 'Изменение суммы сделки',
            self::DealClosedWon => 'Сделка успешно закрыта',
            self::DealClosedLost => 'Сделка проиграна',
            self::DealFieldChanged => 'Изменение поля сделки',
            self::DealResponsibleChanged => 'Смена ответственного сделки',
            self::InvoiceCreated => 'Счёт создан',
            self::InvoiceSent => 'Счёт отправлен',
            self::InvoicePaid => 'Счёт оплачен',
            self::InvoiceOverdue => 'Счёт просрочен',
            self::InvoiceCancelled => 'Счёт отменён',
            self::ContractCreated => 'Договор создан',
            self::ContractActivated => 'Договор активирован',
            self::ContractTerminated => 'Договор расторгнут',
            self::ContractExpiring => 'Договор истекает',
            self::CounterpartyCreated => 'Контрагент создан',
            self::CounterpartyUpdated => 'Контрагент обновлён',
            self::ScheduledPaymentCreated => 'Плановый платёж создан',
            self::ScheduledPaymentPaid => 'Плановый платёж оплачен',
            self::ScheduledPaymentOverdue => 'Плановый платёж просрочен',
            self::ScheduleDaily => 'Ежедневно по расписанию',
            self::ScheduleWeekly => 'Еженедельно по расписанию',
            self::ScheduleMonthly => 'Ежемесячно по расписанию',
        };
    }
}
