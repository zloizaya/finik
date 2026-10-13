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
 * Отчёт «Когорты клиентов» (Retention/LTV) за окно из N месяцев
 * до текущего включительно.
 */
final readonly class CustomerCohortReport
{
    /**
     * @param list<string>          $months  Месяцы окна по возрастанию (Y-m-01)
     * @param list<CustomerCohort>  $cohorts Ячейки матрицы (когорта, затем месяц)
     * @param list<array<string, mixed>> $warnings
     */
    public function __construct(
        public string $monthsFrom,
        public string $monthsTo,
        public string $baseCurrency,
        public array $months,
        public array $cohorts,
        public array $warnings,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'from' => $this->monthsFrom,
            'to' => $this->monthsTo,
            'baseCurrency' => $this->baseCurrency,
            'months' => $this->months,
            'cohorts' => array_map(
                static fn (CustomerCohort $cell): array => $cell->toArray(),
                $this->cohorts,
            ),
            'warnings' => $this->warnings,
        ];
    }
}
