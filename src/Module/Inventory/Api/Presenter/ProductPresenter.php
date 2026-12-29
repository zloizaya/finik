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

namespace App\Module\Inventory\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Inventory\Domain\Entity\Product;
use App\Module\Inventory\Domain\Service\ProductServiceInterface;

/**
 * @implements PresenterInterface<Product>
 */
final readonly class ProductPresenter implements PresenterInterface
{
    /**
     * @param array<int, array{quantity: int, reserve: int, available: int}> $stockByProduct
     */
    public function __construct(
        private array $stockByProduct = [],
        private ?ProductServiceInterface $productService = null,
    )
    {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Product) {
            return [];
        }

        $productId = $value->getId() ?? 0;
        $stock = $this->stockByProduct[$productId] ?? ['quantity' => 0, 'reserve' => 0, 'available' => 0];

        return [
            'id' => $value->getId(),
            'sku' => $value->getSku(),
            'name' => $value->getName(),
            'unit' => $value->getUnit(),
            'costPrice' => $value->getCostPrice(),
            'costPriceSet' => $value->hasCostPrice(),
            'hasMovements' => $productId > 0 && $this->productService !== null && $this->productService->hasMovements($productId),
            'salePrice' => $value->getSalePrice(),
            'vatRate' => $value->getVatRate(),
            'isActive' => $value->isActive(),
            'article' => $value->getArticle(),
            'code' => $value->getCode(),
            'barcodes' => $value->getBarcodes(),
            'isWeighted' => $value->isWeighted(),
            'isSerialTrackable' => $value->isSerialTrackable(),
            'trackingType' => $value->getTrackingType(),
            'vatEnabled' => $value->isVatEnabled(),
            'folderId' => $value->getFolderId(),
            'salePrices' => $value->getSalePrices(),
            'description' => $value->getDescription(),
            'minStock' => $value->getMinStock(),
            'quantity' => $stock['quantity'],
            'reserveQuantity' => $stock['reserve'],
            'availableQuantity' => $stock['available'],
            'writeOffStock' => $value->isWriteOffStock(),
            'uom' => $value->getUom(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
