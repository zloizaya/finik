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
 * Отчёт детектора аномалий расходов: объяснимая статистика за окно
 * (суммы и частоты) поверх окна baseline.
 */
final readonly class AnomalyReport
{
    /**
     * @param list<AnomalyItem>      $items             Аномальные суммы
     * @param list<FrequencyAnomaly> $frequency         Всплески частоты
     * @param int                    $checkedTransactions Расходов проверено в окне
     */
    public function __construct(
        public string $from,
        public string $to,
        public int $k,
        public string $baselineFrom,
        public string $baselineTo,
        public array $items,
        public array $frequency,
        public int $checkedTransactions,
    ) {
    }

    /**
     * @return array{
     *     from: string,
     *     to: string,
     *     k: int,
     *     baseline: array{from: string, to: string},
     *     items: list<array<string, mixed>>,
     *     frequency: list<array<string, mixed>>,
     *     summary: array{checkedTransactions: int, anomalies: int, frequencyAnomalies: int}
     * }
     */
    public function toArray(): array
    {
        return [
            'from' => $this->from,
            'to' => $this->to,
            'k' => $this->k,
            'baseline' => [
                'from' => $this->baselineFrom,
                'to' => $this->baselineTo,
            ],
            'items' => array_map(
                static fn (AnomalyItem $item): array => $item->toArray(),
                $this->items,
            ),
            'frequency' => array_map(
                static fn (FrequencyAnomaly $item): array => $item->toArray(),
                $this->frequency,
            ),
            'summary' => [
                'checkedTransactions' => $this->checkedTransactions,
                'anomalies' => count($this->items),
                'frequencyAnomalies' => count($this->frequency),
            ],
        ];
    }
}
