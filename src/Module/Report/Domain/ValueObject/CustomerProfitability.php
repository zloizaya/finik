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

namespace App\Module\Report\Domain\ValueObject;

/**
 * Строка отчёта рентабельности клиентов (на одного контрагента).
 *
 * Все денежные поля — копейки в базовой валюте отчёта; суммы доходов и
 * прямых расходов по операциям контрагента за период (переводы исключены,
 * косвенные расходы не распределяются). Проценты — целые (half-up).
 */
final readonly class CustomerProfitability
{
    public function __construct(
        public int $counterpartyId,
        public string $counterpartyName,
        public int $income,
        public int $directExpense,
        public int $margin,
        /** null, когда доход за период равен нулю. */
        public ?int $marginPercent,
        /** Число income-операций («счетов» в терминах ТЗ — по поступлениям). */
        public int $invoiceCount,
        public int $avgInvoiceAmount,
        /** Y-m-d первой income-операции за период (null, если их не было). */
        public ?string $firstIncomeAt,
        public ?string $lastIncomeAt,
        /** Дней между первой и последней оплатой включительно (null без оплат). */
        public ?int $lifetimeDays,
        public string $currency,
        /** Причина неполной конвертации суммы (нет курса), иначе null. */
        public ?string $warning = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'counterpartyId' => $this->counterpartyId,
            'counterpartyName' => $this->counterpartyName,
            'income' => $this->income,
            'directExpense' => $this->directExpense,
            'margin' => $this->margin,
            'marginPercent' => $this->marginPercent,
            'invoiceCount' => $this->invoiceCount,
            'avgInvoiceAmount' => $this->avgInvoiceAmount,
            'firstIncomeAt' => $this->firstIncomeAt,
            'lastIncomeAt' => $this->lastIncomeAt,
            'lifetimeDays' => $this->lifetimeDays,
            'currency' => $this->currency,
            'warning' => $this->warning,
        ];
    }
}
