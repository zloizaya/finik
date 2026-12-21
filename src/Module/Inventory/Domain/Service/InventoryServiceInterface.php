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

namespace App\Module\Inventory\Domain\Service;

use App\Module\Inventory\Domain\Entity\StockMovement;
use App\Module\Inventory\Domain\Enum\StockMovementType;
use App\Module\Inventory\Domain\Exception\InsufficientStockException;
use App\Module\Inventory\Domain\Exception\ProductNotFoundException;
use App\Module\Inventory\Domain\Exception\StockMovementNotFoundException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Module\Inventory\Domain\ValueObject\StockBalance;
use App\Module\Inventory\Domain\ValueObject\StockTurnoverItem;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface InventoryServiceInterface
{
    /**
     * @throws ProductNotFoundException
     * @throws WarehouseNotFoundException
     */
    public function getStock(int $productId, int $warehouseId): StockBalance;

    /**
     * @return list<StockBalance>
     */
    public function listStock(?int $warehouseId = null, ?int $productId = null): array;

    /**
     * @throws ProductNotFoundException
     * @throws WarehouseNotFoundException
     * @throws InsufficientStockException недостаточно свободного остатка
     */
    public function reserve(int $productId, int $warehouseId, int $quantity): StockBalance;

    /**
     * @throws ProductNotFoundException
     * @throws WarehouseNotFoundException
     * @throws \InvalidArgumentException
     */
    public function unreserve(int $productId, int $warehouseId, int $quantity): StockBalance;

    /**
     * @throws ProductNotFoundException
     * @throws WarehouseNotFoundException
     */
    public function createMovement(
        int $productId,
        int $warehouseId,
        StockMovementType $type,
        int $quantity,
        ?int $unitCost,
        DateTimeImmutable $date,
        ?int $transactionId = null,
        ?int $toWarehouseId = null,
        ?int $documentId = null,
        ?string $documentNumber = null,
        ?string $comment = null,
    ): StockMovement;

    /**
     * @return PaginatedResult<StockMovement>
     */
    public function findMovements(
        PaginationParams $params,
        ?int $productId = null,
        ?int $warehouseId = null,
        ?string $type = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult;

    /**
     * @throws StockMovementNotFoundException
     */
    public function getMovement(int $id): StockMovement;

    /**
     * @return list<StockTurnoverItem>
     */
    public function getTurnover(
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?int $warehouseId = null,
        ?int $productId = null,
    ): array;

    /**
     * Полный пересчёт persistent-остатков из движений.
     */
    public function recalculateStock(): int;
}
