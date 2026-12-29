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

namespace App\Module\Inventory\Domain\ValueObject;

/**
 * Результат оценки запасов на дату.
 */
final readonly class InventoryValuation
{
    /**
     * @param list<InventoryValuationItem> $items
     */
    public function __construct(
        public string $asOf,
        public int $totalValue,
        public int $totalQuantity,
        public int $productCount,
        public array $items,
        public int $missingCostCount = 0,
    ) {
    }

    /**
     * Количество позиций с ненулевым остатком (в $items попадают и нулевые — их видно).
     *
     * @return list<InventoryValuationItem>
     */
    public function nonEmpty(): array
    {
        return array_values(
            array_filter(
                $this->items,
                static fn (InventoryValuationItem $item): bool => $item->quantity > 0,
            ),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'asOf' => $this->asOf,
            'method' => 'moving_average',
            'totalValue' => $this->totalValue,
            'totalQuantity' => $this->totalQuantity,
            'productCount' => $this->productCount,
            'missingCostCount' => $this->missingCostCount,
            'items' => array_map(
                static fn (InventoryValuationItem $item): array => $item->toArray(),
                $this->items,
            ),
        ];
    }
}
