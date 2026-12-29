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
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Inventory\Domain\Entity\StockReceipt;
use App\Module\Inventory\Domain\Entity\StockReceiptItem;
use App\Module\Inventory\Domain\Repository\StockReceiptItemRepositoryInterface;
use App\Module\Inventory\Domain\Repository\WarehouseRepositoryInterface;

use function trim;

/**
 * @implements PresenterInterface<StockReceipt>
 */
final readonly class StockReceiptPresenter implements PresenterInterface
{
    public function __construct(
        private ?StockReceiptItemRepositoryInterface $items = null,
        private ?WarehouseRepositoryInterface $warehouses = null,
        private ?CounterpartyRepositoryInterface $counterparties = null,
        private ?UserRepositoryInterface $users = null,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof StockReceipt) {
            return [];
        }

        $warehouseId = $value->getWarehouseId();
        $counterpartyId = $value->getCounterpartyId();
        $createdById = $value->getCreatedById();
        $postedById = $value->getPostedById();

        $items = [];
        $receiptId = $value->getId();
        if ($this->items !== null && $receiptId !== null) {
            foreach ($this->items->findByReceipt($receiptId) as $item) {
                $items[] = $this->presentItem($item);
            }
        }

        return [
            'id' => $receiptId,
            'number' => $value->getNumber(),
            'date' => $value->getDate()->format('Y-m-d'),
            'warehouseId' => $warehouseId,
            'warehouseName' => $this->warehouses?->findById($warehouseId)?->getName(),
            'counterpartyId' => $counterpartyId,
            'counterpartyName' => $counterpartyId === null
                ? null
                : $this->counterparties?->findById($counterpartyId)?->getName(),
            'comment' => $value->getComment(),
            'status' => $value->getStatus()->value,
            'statusLabel' => $value->getStatus()->label(),
            'totalQuantity' => $value->getTotalQuantity(),
            'totalAmount' => $value->getTotalAmount(),
            'totalVat' => $value->getTotalVat(),
            'items' => $items,
            'createdById' => $createdById,
            'createdByName' => $this->userName($createdById),
            'createdBy' => $createdById,
            'postedById' => $postedById,
            'postedByName' => $this->userName($postedById),
            'postedBy' => $postedById,
            'postedAt' => $value->getPostedAt()?->format(DATE_ATOM),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()->format(DATE_ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentItem(StockReceiptItem $item): array
    {
        return [
            'id' => $item->getId(),
            'productId' => $item->getProductId(),
            'sku' => $item->getSku(),
            'name' => $item->getName(),
            'unit' => $item->getUnit(),
            'quantity' => $item->getQuantity(),
            'unitCost' => $item->getUnitCost(),
            'vatRate' => $item->getVatRate(),
            'amount' => $item->getAmount(),
            'vatAmount' => $item->getVatAmount(),
            'series' => $item->getSeries(),
            'expiresAt' => $item->getExpiresAt()?->format('Y-m-d'),
            'position' => $item->getPosition(),
        ];
    }

    private function userName(?int $userId): ?string
    {
        if ($userId === null || $this->users === null) {
            return null;
        }
        $user = $this->users->findById($userId);
        if (!$user instanceof User) {
            return null;
        }
        $name = trim(($user->getLastName() ?? '') . ' ' . ($user->getFirstName() ?? ''));

        return $name !== '' ? $name : $user->getEmail();
    }
}
