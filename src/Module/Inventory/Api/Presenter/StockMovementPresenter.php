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
use App\Module\Inventory\Domain\Entity\StockMovement;

/**
 * @implements PresenterInterface<StockMovement>
 */
final readonly class StockMovementPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof StockMovement) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'productId' => $value->getProduct()->getId(),
            'productSku' => $value->getProduct()->getSku(),
            'productName' => $value->getProduct()->getName(),
            'unit' => $value->getProduct()->getUnit(),
            'warehouseId' => $value->getWarehouse()->getId(),
            'warehouseName' => $value->getWarehouse()->getName(),
            'type' => $value->getType(),
            'quantity' => $value->getQuantity(),
            'signedQuantity' => $value->getSignedQuantity(),
            'unitCost' => $value->getUnitCost(),
            'totalCost' => $value->getTotalCost(),
            'date' => $value->getDate()->format('Y-m-d'),
            'transactionId' => $value->getTransactionId(),
            'toWarehouseId' => $value->getToWarehouseId(),
            'documentId' => $value->getDocumentId(),
            'documentNumber' => $value->getDocumentNumber(),
            'stockReceiptId' => $value->getStockReceiptId(),
            'comment' => $value->getComment(),
            'dealId' => $value->getDealId(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
        ];
    }
}
