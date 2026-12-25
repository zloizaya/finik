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

namespace App\Module\Notification\Domain\Enum;

/**
 * Бизнес-события, на которые можно подписаться правилом уведомления.
 */
enum NotificationEvent: string
{
    /** Превышен порог расхода бюджета (BudgetService::usage). */
    case BUDGET_THRESHOLD = 'budget.threshold';
    /** Счёт просрочен (InvoiceService::overdueDetection). */
    case INVOICE_OVERDUE = 'invoice.overdue';
    /** Остаток кошелька ниже порога (сканируется командой notification:scan). */
    case BALANCE_LOW = 'balance.low';
    /** Наступил срок планового платежа (ScheduledPaymentService::overdueDetection). */
    case SCHEDULED_DUE = 'scheduled.due';
    /** Договор скоро истекает (сканируется командой notification:scan). */
    case CONTRACT_EXPIRING = 'contract.expiring';
    /** Заявка на оплату отправлена на согласование (одноразовая ссылка-токен). */
    case PAYMENT_REQUEST_PENDING = 'payment_request.pending';
    /** Прогноз показал кассовый разрыв в ближайшие дни (скан командой forecast:scan). */
    case BALANCE_FORECAST_RISK = 'balance.forecast_risk';
    /**
     * Детектор аномалий нашёл выдающуюся операцию/всплеск (скан командой
     * `anomaly:scan`). `reason` в контексте: `amount_deviation` | `frequency_burst`.
     */
    case ANOMALY_DETECTED = 'anomaly.detected';
    /** Срок налогового обязательства прошёл (tax:scan). */
    case TAX_OBLIGATION_OVERDUE = 'tax.obligation_overdue';
    case TASK_OVERDUE = 'task.overdue';
    case TASK_DUE_SOON = 'task.due_soon';
    /** Истекает срок документа сотрудника (employee:scan). */
    case EMPLOYEE_DOCUMENT_EXPIRING = 'employee.document_expiring';
    /** Истекает срок трудового договора сотрудника (employee:scan). */
    case EMPLOYEE_CONTRACT_EXPIRING = 'employee.contract_expiring';
    /** Завершается испытательный срок сотрудника (employee:scan). */
    case EMPLOYEE_PROBATION_ENDING = 'employee.probation_ending';
    /** День рождения сотрудника (employee:scan). */
    case EMPLOYEE_BIRTHDAY = 'employee.birthday';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }

    /**
     * События, требующие периодического сканирования (не возникают сами
     * при изменении данных — проверяются командами `notification:scan`
     * и `forecast:scan`).
     */
    public function requiresScan(): bool
    {
        return $this === self::BALANCE_LOW
            || $this === self::CONTRACT_EXPIRING
            || $this === self::BALANCE_FORECAST_RISK
            || $this === self::ANOMALY_DETECTED
            || $this === self::TAX_OBLIGATION_OVERDUE
            || $this === self::TASK_OVERDUE
            || $this === self::TASK_DUE_SOON
            || $this === self::EMPLOYEE_DOCUMENT_EXPIRING
            || $this === self::EMPLOYEE_CONTRACT_EXPIRING
            || $this === self::EMPLOYEE_PROBATION_ENDING
            || $this === self::EMPLOYEE_BIRTHDAY;
    }
}
