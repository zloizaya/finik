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
 * Ячейка когортной матрицы: одна строка на пару «когорта × месяц окна».
 *
 * Когорта — контрагенты, впервые оплатившие в `cohortMonth`; `month` — месяц
 * наблюдения (не раньше месяца когорты). УКБ/Retention/LTV считаются по когорте
 * целиком (у всех ячеек когорты одинаковые), income/margin — за конкретный
 * месяц (копейки в базовой валюте).
 */
final readonly class CustomerCohort
{
    public function __construct(
        /** Месяц первой оплаты, Y-m-01. */
        public string $cohortMonth,
        /** Месяц наблюдения, Y-m-01 (>= cohortMonth). */
        public string $month,
        public int $newCustomers,
        /** Клиенты когорты с любыми операциями (доход/расход) в месяце. */
        public int $activeCustomers,
        /** Клиенты когорты с поступлениями в месяце. */
        public int $retainedCustomers,
        /** retained/new, проценты (целые, half-up). */
        public int $retentionPercent,
        public int $income,
        public int $margin,
        /** LTV когорты: суммарная маржа за окно / число клиентов когорты. */
        public int $ltv,
    ) {
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return [
            'cohortMonth' => $this->cohortMonth,
            'month' => $this->month,
            'newCustomers' => $this->newCustomers,
            'activeCustomers' => $this->activeCustomers,
            'retainedCustomers' => $this->retainedCustomers,
            'retentionPercent' => $this->retentionPercent,
            'income' => $this->income,
            'margin' => $this->margin,
            'ltv' => $this->ltv,
        ];
    }
}
