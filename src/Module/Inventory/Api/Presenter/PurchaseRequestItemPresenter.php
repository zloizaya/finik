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
use App\Module\Inventory\Domain\Entity\PurchaseRequestItem;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;

/**
 * @implements PresenterInterface<PurchaseRequestItem>
 */
final readonly class PurchaseRequestItemPresenter implements PresenterInterface
{
    public function __construct(
        private ProductRepositoryInterface $products,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof PurchaseRequestItem) {
            return [];
        }

        $productId = $value->getProductId();
        $product = $productId === null ? null : $this->products->findById($productId);

        return [
            'id' => $value->getId(),
            'purchaseRequestId' => $value->getPurchaseRequestId(),
            'productId' => $productId,
            'productSku' => $product?->getSku(),
            'productName' => $product?->getName(),
            'quantity' => $value->getQuantity(),
            'unit' => $value->getUnit(),
            'estimatedUnitPrice' => $value->getEstimatedUnitPrice(),
            'vatRate' => $value->getVatRate(),
            'totalAmount' => $value->getTotalAmount(),
            'note' => $value->getNote(),
            'procuredQuantity' => $value->getProcuredQuantity(),
            'remainingQuantity' => $value->getRemainingQuantity(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
