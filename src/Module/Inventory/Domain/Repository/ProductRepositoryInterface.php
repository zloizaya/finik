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

namespace App\Module\Inventory\Domain\Repository;

use App\Module\Inventory\Domain\Entity\Product;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface ProductRepositoryInterface
{
    public function findById(int $id): ?Product;

    public function findBySku(string $sku): ?Product;

    /**
     * @return list<Product>
     */
    public function findAll(?bool $activeOnly = null, ?string $search = null): array;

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
    public function findByIds(array $ids): array;

    public function existsSku(string $sku, ?int $exceptId = null): bool;

    public function save(Product $product): void;

    public function delete(Product $product): void;

    /** Жёсткое удаление всех товаров (техническая подчистка БД). */
    public function deleteAll(): void;
}
