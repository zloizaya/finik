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

use App\Module\Inventory\Domain\Entity\PurchaseBatch;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface PurchaseBatchRepositoryInterface
{
    public function findById(int $id): ?PurchaseBatch;

    /**
     * Заблокировать партию на время смены статуса (SELECT ... FOR UPDATE).
     */
    public function findByIdForUpdate(int $id): ?PurchaseBatch;

    /**
     * @return PaginatedResult<PurchaseBatch>
     */
    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?int $warehouseId = null,
        ?int $supplierId = null,
        ?int $buyerId = null,
        ?string $search = null,
    ): PaginatedResult;

    public function countByNumberPrefix(string $prefix): int;

    public function save(PurchaseBatch $batch): void;
}
