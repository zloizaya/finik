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
 * Строка оборота товара на складе за период.
 */
final readonly class StockTurnoverItem
{
    public function __construct(
        public Product $product,
        public Warehouse $warehouse,
        public int $openingQuantity,
        public int $incomingQuantity,
        public int $outgoingQuantity,
        public int $closingQuantity,
    ) {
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
            'openingQuantity' => $this->openingQuantity,
            'incomingQuantity' => $this->incomingQuantity,
            'outgoingQuantity' => $this->outgoingQuantity,
            'closingQuantity' => $this->closingQuantity,
            'turnoverQuantity' => $this->incomingQuantity + $this->outgoingQuantity,
            'opening' => $this->openingQuantity,
            'incoming' => $this->incomingQuantity,
            'outgoing' => $this->outgoingQuantity,
            'closing' => $this->closingQuantity,
        ];
    }
}
