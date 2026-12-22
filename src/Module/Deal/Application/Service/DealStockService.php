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

namespace App\Module\Deal\Application\Service;

use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealItem;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Module\Deal\Domain\Repository\DealItemRepositoryInterface;
use App\Module\Deal\Domain\Service\DealStockServiceInterface;
use App\Module\Inventory\Domain\Enum\StockMovementType;
use App\Module\Inventory\Domain\Exception\InsufficientStockException;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockMovementRepositoryInterface;
use App\Module\Inventory\Domain\Repository\WarehouseRepositoryInterface;
use App\Module\Inventory\Domain\Service\StockServiceInterface;
use App\Shared\Domain\Quantity\Quantity;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

use function intdiv;

final readonly class DealStockService implements DealStockServiceInterface
{
    public function __construct(
        private DealItemRepositoryInterface $items,
        private StockServiceInterface $stockService,
        private WarehouseRepositoryInterface $warehouses,
        private ProductRepositoryInterface $products,
        private StockMovementRepositoryInterface $movements,
    ) {
    }

    public function assertWarehouseExists(?int $warehouseId): void
    {
        if ($warehouseId === null) {
            return;
        }
        if ($warehouseId < 1 || $this->warehouses->findById($warehouseId) === null) {
            throw DealValidationException::invalid("Warehouse {$warehouseId} not found.");
        }
    }

    public function writeOff(Deal $deal): void
    {
        if ($deal->getStockWrittenOffAt() !== null) {
            return;
        }
        $items = $this->stockItems($deal);
        if ($items !== []) {
            $warehouseId = $this->requireWarehouse($deal);
            $dealId = $deal->getId() ?? 0;
            foreach ($items as $item) {
                $quantity = $this->itemQuantity($item);
                $this->createMovement($item, $warehouseId, $quantity, $dealId, false);
            }
        }
        $deal->markStockWrittenOff();
    }

    public function returnStock(Deal $deal): void
    {
        if ($deal->getStockWrittenOffAt() === null) {
            return;
        }
        $dealId = $deal->getId() ?? 0;
        /** @var array<string, array{productId: int, warehouseId: int, quantity: int, name: string}> $net */
        $net = [];
        foreach ($this->movements->findByDeal($dealId) as $movement) {
            $type = $movement->getTypeEnum();
            if ($type !== StockMovementType::DEMAND && $type !== StockMovementType::SALES_RETURN) {
                continue;
            }
            $productId = $movement->getProduct()->getId();
            $warehouseId = $movement->getWarehouse()->getId();
            if ($productId === null || $warehouseId === null) {
                continue;
            }
            $key = $productId . ':' . $warehouseId;
            if (!isset($net[$key])) {
                $net[$key] = [
                    'productId' => $productId,
                    'warehouseId' => $warehouseId,
                    'quantity' => 0,
                    'name' => $movement->getProduct()->getName(),
                ];
            }
            if ($type === StockMovementType::DEMAND) {
                $net[$key]['quantity'] += $movement->getQuantity();
            } else {
                $net[$key]['quantity'] -= $movement->getQuantity();
            }
        }
        foreach ($net as $row) {
            if ($row['quantity'] <= 0) {
                continue;
            }
            try {
                $this->stockService->create(
                    $row['productId'],
                    $row['warehouseId'],
                    StockMovementType::SALES_RETURN,
                    $row['quantity'],
                    null,
                    new DateTimeImmutable('today', new DateTimeZone('UTC')),
                    null,
                    null,
                    null,
                    'DEAL-' . $dealId,
                    'Возврат по сделке #' . $dealId . ': ' . $row['name'],
                    $dealId,
                );
            } catch (InsufficientStockException|InvalidArgumentException $e) {
                throw DealValidationException::invalid($e->getMessage());
            }
        }
        $deal->clearStockWrittenOff();
    }

    /**
     * @return list<DealItem>
     */
    private function stockItems(Deal $deal): array
    {
        $dealId = $deal->getId();
        if ($dealId === null) {
            return [];
        }

        $result = [];
        foreach ($this->items->findByDeal($dealId) as $item) {
            $productId = $item->getProductId();
            if ($productId === null) {
                continue;
            }
            $product = $this->products->findById($productId);
            if ($product === null || !$product->isWriteOffStock()) {
                continue;
            }
            $result[] = $item;
        }

        return $result;
    }

    private function requireWarehouse(Deal $deal): int
    {
        $warehouseId = $deal->getWarehouseId();
        if ($warehouseId === null) {
            throw DealValidationException::invalid('Deal warehouse is required to write off stock.');
        }
        $this->assertWarehouseExists($warehouseId);

        return $warehouseId;
    }

    private function itemQuantity(DealItem $item): int
    {
        try {
            $parsed = Quantity::fromString($item->getQuantity());
        } catch (InvalidArgumentException $e) {
            throw DealValidationException::invalid($e->getMessage());
        }
        $scaled = $parsed->toScaled();
        if ($scaled % 10000 !== 0) {
            throw DealValidationException::invalid(
                'Stock-tracked product quantity must be a positive integer.',
            );
        }
        $quantity = intdiv($scaled, 10000);
        if ($quantity <= 0) {
            throw DealValidationException::invalid(
                'Stock-tracked product quantity must be a positive integer.',
            );
        }

        return $quantity;
    }

    private function createMovement(
        DealItem $item,
        int $warehouseId,
        int $quantity,
        int $dealId,
        bool $isReturn,
    ): void {
        $productId = $item->getProductId();
        if ($productId === null) {
            return;
        }
        $type = $isReturn ? StockMovementType::SALES_RETURN : StockMovementType::DEMAND;
        $comment = ($isReturn ? 'Возврат по сделке #' : 'Списание по сделке #')
            . $dealId . ': ' . $item->getName();
        try {
            $this->stockService->create(
                $productId,
                $warehouseId,
                $type,
                $quantity,
                null,
                new DateTimeImmutable('today', new DateTimeZone('UTC')),
                null,
                null,
                null,
                'DEAL-' . $dealId,
                $comment,
                $dealId,
            );
        } catch (InsufficientStockException|InvalidArgumentException $e) {
            throw DealValidationException::invalid($e->getMessage());
        }
    }
}
