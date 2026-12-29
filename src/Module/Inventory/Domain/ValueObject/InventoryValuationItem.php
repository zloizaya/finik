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
 * Строка оценки запасов: остаток × средняя себестоимость (скользящее среднее).
 */
final readonly class InventoryValuationItem
{
    public function __construct(
        public Product $product,
        public ?Warehouse $warehouse,
        public int $quantity,
        public int $averageUnitCost,
        public int $totalValue,
        public int $movementCount,
        public bool $costPriceSet = true,
        public bool $valuationAvailable = true,
        public string $valuationMethod = 'moving_average',
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'productId' => $this->product->getId(),
            'sku' => $this->product->getSku(),
            'name' => $this->product->getName(),
            'unit' => $this->product->getUnit(),
            'warehouseId' => $this->warehouse?->getId(),
            'warehouseName' => $this->warehouse?->getName(),
            'quantity' => $this->quantity,
            'averageUnitCost' => $this->averageUnitCost,
            'totalValue' => $this->totalValue,
            'movements' => $this->movementCount,
            'costPrice' => $this->product->getCostPrice(),
            'costPriceSet' => $this->costPriceSet,
            'valuationAvailable' => $this->valuationAvailable,
            'valuationMethod' => $this->valuationMethod,
            'salePrice' => $this->product->getSalePrice(),
            'vatRate' => $this->product->getVatRate(),
        ];
    }
}
