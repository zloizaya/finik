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

use App\Module\Inventory\Domain\Entity\Product;
use App\Module\Inventory\Domain\Exception\InsufficientStockException;
use App\Module\Inventory\Domain\Exception\ProductHasMovementsException;
use App\Module\Inventory\Domain\Exception\ProductNotFoundException;
use App\Module\Inventory\Domain\Exception\ProductSkuAlreadyExistsException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface ProductServiceInterface
{
    /**
     * @return PaginatedResult<Product>
     */
    public function findPage(
        PaginationParams $params,
        ?bool $activeOnly = null,
        ?string $search = null,
    ): PaginatedResult;

    /**
     * @return list<Product>
     */
    public function findAll(?bool $activeOnly = null, ?string $search = null): array;

    /**
     * @param array<string, mixed> $filters
     * @return PaginatedResult<Product>
     */
    public function filteredPage(array $filters, PaginationParams $params): PaginatedResult;

    /** @return array{units: list<string>, folders: list<array{id:int,name:string}>, warehouses: list<array{id:int,name:string}>, trackingTypes: list<array{value:string,label:string}>} */
    public function filterOptions(): array;

    public function nextSku(): string;

    public function findById(int $id): ?Product;

    /**
     * @throws ProductNotFoundException товар не найден (404)
     */
    public function findOrFail(int $id): Product;

    /**
     * @throws ProductSkuAlreadyExistsException артикул уже занят (409)
     * @throws WarehouseNotFoundException склад не найден (404)
     * @throws InsufficientStockException нехватка остатка (422)
     * @throws \InvalidArgumentException некорректные значения полей (422)
     */
    public function create(
        string $sku,
        string $name,
        string $unit,
        ?int $costPrice,
        int $salePrice,
        ?int $vatRate,
        ?string $article = null,
        ?string $code = null,
        array $barcodes = [],
        bool $isWeighted = false,
        bool $isSerialTrackable = false,
        ?string $trackingType = null,
        bool $vatEnabled = true,
        ?int $folderId = null,
        array $salePrices = [],
        ?string $description = null,
        ?int $minStock = null,
        ?int $warehouseId = null,
        ?int $quantity = null,
        bool $writeOffStock = true,
    ): Product;

    /**
     * @param array<string, mixed> $fields
     * @throws ProductNotFoundException товар не найден (404)
     * @throws ProductSkuAlreadyExistsException артикул уже занят (409)
     * @throws WarehouseNotFoundException склад не найден (404)
     * @throws InsufficientStockException нехватка остатка (422)
     * @throws \InvalidArgumentException некорректные значения полей (422)
     */
    public function update(int $id, array $fields): Product;

    /** Есть ли по товару складские движения. */
    public function hasMovements(int $id): bool;

    public function activate(int $id): Product;

    public function deactivate(int $id): Product;

    /**
     * @throws ProductNotFoundException товар не найден (404)
     * @throws ProductHasMovementsException по товару есть движения (409)
     */
    public function delete(int $id): void;
}
