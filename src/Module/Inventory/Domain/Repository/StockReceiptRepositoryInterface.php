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

use App\Module\Inventory\Domain\Entity\StockReceipt;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface StockReceiptRepositoryInterface
{
    public function findById(int $id): ?StockReceipt;

    public function findByNumber(string $number): ?StockReceipt;

    /**
     * Блокирует приёмку до конца транзакции (SELECT ... FOR UPDATE).
     */
    public function lockById(int $id): ?StockReceipt;

    /**
     * @return PaginatedResult<StockReceipt>
     */
    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?int $warehouseId = null,
        ?DateTimeImmutable $dateFrom = null,
        ?DateTimeImmutable $dateTo = null,
        ?string $q = null,
        ?string $sort = null,
        ?string $order = null,
    ): PaginatedResult;

    /**
     * @return list<StockReceipt>
     */
    public function findAll(
        ?string $status = null,
        ?int $warehouseId = null,
        ?DateTimeImmutable $dateFrom = null,
        ?DateTimeImmutable $dateTo = null,
        ?string $q = null,
        ?string $sort = null,
        ?string $order = null,
    ): array;

    public function existsNumber(string $number, ?int $excludeId = null): bool;

    public function save(StockReceipt $receipt): void;

    public function delete(StockReceipt $receipt): void;

    /** Жёсткое удаление всех приёмок (техническая подчистка БД). */
    public function deleteAll(): void;
}
