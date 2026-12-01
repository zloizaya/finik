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

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Inventory\Domain\Entity\PurchaseBatch;
use App\Module\Inventory\Domain\Entity\PurchaseBatchItem;
use App\Module\Inventory\Domain\Entity\PurchaseBatchRequest;
use App\Module\Inventory\Domain\Repository\PurchaseRequestRepositoryInterface;
use App\Module\Inventory\Domain\Repository\WarehouseRepositoryInterface;

/**
 * @implements PresenterInterface<PurchaseBatch>
 */
final readonly class PurchaseBatchPresenter implements PresenterInterface
{
    public function __construct(
        private UserRepositoryInterface $users,
        private WarehouseRepositoryInterface $warehouses,
        private CounterpartyRepositoryInterface $counterparties,
        private PurchaseRequestRepositoryInterface $requests,
        private PurchaseBatchItemPresenter $items,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof PurchaseBatch) {
            return [];
        }

        $warehouseId = $value->getWarehouseId();
        $supplierId = $value->getSupplierId();
        $buyerId = $value->getBuyerId();
        $supplier = $supplierId === null ? null : $this->counterparties->findById($supplierId);

        return [
            'id' => $value->getId(),
            'number' => $value->getNumber(),
            'kind' => $value->getKind()->value,
            'kindLabel' => $value->getKind()->label(),
            'status' => $value->getStatus()->value,
            'statusLabel' => $value->getStatus()->label(),
            'warehouseId' => $warehouseId,
            'warehouseName' => $warehouseId === null
                ? null
                : $this->warehouses->findById($warehouseId)?->getName(),
            'desiredDate' => $value->getDesiredDate()?->format('Y-m-d'),
            'supplierId' => $supplierId,
            'supplierName' => $supplier?->getName(),
            'supplierEmail' => $supplier?->getEmail(),
            'buyerId' => $buyerId,
            'buyerName' => $this->userName($buyerId),
            'totalAmount' => $value->getTotalAmount(),
            'currency' => $value->getCurrency(),
            'notes' => $value->getNotes(),
            'pdfGeneratedAt' => $value->getPdfGeneratedAt()?->format(DATE_ATOM),
            'sentAt' => $value->getSentAt()?->format(DATE_ATOM),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    /**
     * @param list<PurchaseBatchItem> $items
     * @param list<PurchaseBatchRequest> $links
     * @return array<string, mixed>
     */
    public function presentDetail(PurchaseBatch $batch, array $items, array $links): array
    {
        $requests = [];
        foreach ($links as $link) {
            $request = $this->requests->findById($link->getPurchaseRequestId());

            $requests[] = [
                'id' => $link->getId(),
                'purchaseRequestId' => $link->getPurchaseRequestId(),
                'purchaseRequestNumber' => $request?->getNumber(),
                'includedAt' => $link->getIncludedAt()->format(DATE_ATOM),
            ];
        }

        /** @var array<string, mixed> $result */
        $result = $this->present($batch);
        $result['items'] = (new CollectionPresenter($this->items))->present($items);
        $result['requests'] = $requests;

        return $result;
    }

    private function userName(?int $userId): ?string
    {
        if ($userId === null) {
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
