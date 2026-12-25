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


namespace App\Module\Payroll\Domain\ValueObject;

/**
 * Агрегат начислений сотрудника за период в одной валюте.
 */
final readonly class PayrollPeriodAggregate
{
    public function __construct(
        public int $employeeId,
        public string $employeeName,
        public string $position,
        public string $currency,
        /** Y-m-d */
        public string $periodEnd,
        public int $count,
        public int $paidCount,
        public int $calculatedCount,
        public int $gross,
        public int $ndfl,
        public int $contributions,
        public int $net,
        public int $deduction,
        public int $payable,
    ) {
    }
}
