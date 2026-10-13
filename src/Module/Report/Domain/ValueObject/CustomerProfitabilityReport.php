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
 * Отчёт «Рентабельность клиентов» за период: итоги + строки по контрагентам.
 *
 * `byCounterparty` содержит ВСЕ строки (постраничный срез делает контроллер),
 * порядок — из калькулятора (сортировка запрошенного вида).
 */
final readonly class CustomerProfitabilityReport
{
    /**
     * @param list<CustomerProfitability> $byCounterparty
     * @param list<array<string, mixed>>  $warnings
     */
    public function __construct(
        public string $from,
        public string $to,
        public string $baseCurrency,
        public string $methodology,
        public int $income,
        public int $expense,
        public int $margin,
        public ?int $marginPercent,
        public int $customers,
        public array $byCounterparty,
        public array $warnings,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'from' => $this->from,
            'to' => $this->to,
            'baseCurrency' => $this->baseCurrency,
            'methodology' => $this->methodology,
            'totals' => [
                'income' => $this->income,
                'expense' => $this->expense,
                'margin' => $this->margin,
                'marginPercent' => $this->marginPercent,
                'customers' => $this->customers,
            ],
            'byCounterparty' => array_map(
                static fn (CustomerProfitability $row): array => $row->toArray(),
                $this->byCounterparty,
            ),
            'warnings' => $this->warnings,
        ];
    }
}
