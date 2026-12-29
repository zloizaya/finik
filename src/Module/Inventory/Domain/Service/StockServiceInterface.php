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
use App\Module\Inventory\Domain\Exception\StockMovementNotEditableException;
use App\Module\Inventory\Domain\Exception\StockMovementNotFoundException;
use App\Module\Inventory\Domain\Exception\StockMovementOutOfStockOnDateException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Module\Inventory\Domain\ValueObject\InventoryValuation;
use App\Module\Inventory\Domain\ValueObject\StockBalance;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface StockServiceInterface
{
    /**
     * @return PaginatedResult<StockMovement>
     */
    public function findPage(
        PaginationParams $params,
        ?int $productId = null,
        ?int $warehouseId = null,
        ?string $type = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult;

    public function findMovementById(int $id): ?StockMovement;

    /**
     * @throws StockMovementNotFoundException движение не найдено (404)
     */
    public function findOrFail(int $id): StockMovement;

    /**
     * Приход товара на склад.
     *
     * @throws ProductNotFoundException товар не найден (404)
     * @throws WarehouseNotFoundException склад не найден (404)
     * @throws \App\Module\Transaction\Domain\Exception\TransactionNotFoundException операция не найдена (404)
     */
    public function receive(
        int $productId,
        int $warehouseId,
        int $quantity,
        ?int $unitCost,
        DateTimeImmutable $date,
        ?int $transactionId = null,
    ): StockMovement;

    /**
     * Расход товара со склада (списание).
     *
     * @throws ProductNotFoundException товар не найден (404)
     * @throws WarehouseNotFoundException склад не найден (404)
     * @throws InsufficientStockException нехватка остатка (409)
     * @throws \App\Module\Transaction\Domain\Exception\TransactionNotFoundException операция не найдена (404)
     */
    public function issue(
        int $productId,
        int $warehouseId,
        int $quantity,
        ?int $unitCost,
        DateTimeImmutable $date,
        ?int $transactionId = null,
    ): StockMovement;

    /**
     * Инвентаризация: остаток приводится к фактическому количеству.
     *
     * @throws ProductNotFoundException товар не найден (404)
     * @throws WarehouseNotFoundException склад не найден (404)
     */
    public function adjust(
        int $productId,
        int $warehouseId,
        int $actualQuantity,
        DateTimeImmutable $date,
    ): StockMovement;

    /**
     * Создание движения произвольного типа (в т.ч. adjustment с готовой разницей).
     *
     * @throws ProductNotFoundException товар не найден (404)
     * @throws WarehouseNotFoundException склад не найден (404)
     * @throws InsufficientStockException нехватка остатка на дату движения (409)
     * @throws \App\Module\Transaction\Domain\Exception\TransactionNotFoundException операция не найдена (404)
     * @throws \InvalidArgumentException некорректная себестоимость (422)
     */
    public function create(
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
        ?int $dealId = null,
        ?int $stockReceiptId = null,
    ): StockMovement;

    /**
     * @param array<string, mixed> $fields
     * @throws StockMovementNotFoundException движение не найдено (404)
     * @throws ProductNotFoundException товар не найден (404)
     * @throws WarehouseNotFoundException склад не найден (404)
     * @throws StockMovementNotEditableException движение инвентаризации не меняется (409)
     * @throws InsufficientStockException нехватка остатка (409)
     * @throws StockMovementOutOfStockOnDateException отрицательный остаток на дату (409)
     * @throws \InvalidArgumentException некорректная себестоимость (422)
     */
    public function update(int $id, array $fields): StockMovement;

    /**
     * @throws StockMovementNotFoundException движение не найдено (404)
     * @throws StockMovementOutOfStockOnDateException остаток ушёл в минус (409)
     */
    public function delete(int $id): void;

    /**
     * Текущий остаток товара на складе.
     */
    public function getBalance(int $productId, int $warehouseId, ?DateTimeImmutable $asOf = null): StockBalance;

    /**
     * Остатки: по складу (warehouseId задан) или по всем складам.
     *
     * @return list<StockBalance>
     */
    public function listBalances(?int $warehouseId = null, ?DateTimeImmutable $asOf = null): array;

    /**
     * Оценка запасов (скользящее среднее) на дату.
     */
    public function getValuation(?int $warehouseId = null, ?DateTimeImmutable $asOf = null): InventoryValuation;

    /**
     * Пересчитать unit_cost приходных движений по учётной себестоимости товаров.
     *
     * @return array{dryRun: bool, affectedPositions: int, affectedMovements: int, updatedPositions: int, updatedMovements: int}
     * @throws ProductNotFoundException товар не найден (404)
     * @throws WarehouseNotFoundException склад не найден (404)
     */
    public function recalculateValuation(
        ?int $productId = null,
        ?int $warehouseId = null,
        bool $dryRun = false,
    ): array;
}
