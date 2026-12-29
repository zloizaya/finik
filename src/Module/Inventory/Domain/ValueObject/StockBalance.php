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

use App\Module\Inventory\Domain\Entity\Product;
use App\Module\Inventory\Domain\Entity\Warehouse;

/**
 * Остаток товара на складе — результат суммирования движений.
 *
 * Не хранится в БД отдельной таблицей: остаток считается из `stock_movements`
 * (как баланс кошелька считается из операций), поэтому всегда согласован
 * с движениями и не расходится при их изменении.
 */
final readonly class StockBalance
{
    public function __construct(
        public Product $product,
        public Warehouse $warehouse,
        public int $quantity,
        public int $reserve = 0,
        public ?int $minStock = null,
        public int $costPrice = 0,
        public bool $costPriceSet = false,
        public int $averageUnitCost = 0,
        public int $totalValue = 0,
        public bool $valuationAvailable = false,
        public string $valuationMethod = 'moving_average',
    ) {
    }

    public function getAvailable(): int
    {
        return $this->quantity - $this->reserve;
    }

    /** Средняя себестоимость единицы в копейках (0, если остаток <= 0). */
    public function averageCost(int $averageUnitCost): int
    {
        return $this->quantity > 0 ? $averageUnitCost : 0;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'productId' => $this->product->getId(),
            'productSku' => $this->product->getSku(),
            'productName' => $this->product->getName(),
            'unit' => $this->product->getUnit(),
            'warehouseId' => $this->warehouse->getId(),
            'warehouseName' => $this->warehouse->getName(),
            'quantity' => $this->quantity,
            'reserve' => $this->reserve,
            'available' => $this->getAvailable(),
            'minStock' => $this->minStock ?? $this->product->getMinStock(),
            'costPrice' => $this->costPrice,
            'costPriceSet' => $this->costPriceSet,
            'averageUnitCost' => $this->averageUnitCost,
            'totalValue' => $this->totalValue,
            'valuationAvailable' => $this->valuationAvailable,
            'valuationMethod' => $this->valuationMethod,
        ];
    }
}
