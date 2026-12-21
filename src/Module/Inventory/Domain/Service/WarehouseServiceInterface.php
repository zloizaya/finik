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

use App\Module\Inventory\Domain\Entity\Warehouse;
use App\Module\Inventory\Domain\Exception\WarehouseNameAlreadyExistsException;
use App\Module\Inventory\Domain\Exception\WarehouseNotEmptyException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface WarehouseServiceInterface
{
    /**
     * @return PaginatedResult<Warehouse>
     */
    public function findPage(PaginationParams $params, ?string $search = null): PaginatedResult;

    /**
     * @return list<Warehouse>
     */
    public function findAll(?string $search = null): array;

    public function findById(int $id): ?Warehouse;

    /**
     * @throws WarehouseNotFoundException склад не найден (404)
     */
    public function findOrFail(int $id): Warehouse;

    /**
     * @throws WarehouseNameAlreadyExistsException название уже занято (409)
     */
    public function create(
        string $name,
        ?string $address,
        ?string $code = null,
        bool $isActive = true,
        ?int $legalEntityId = null,
    ): Warehouse;

    /**
     * @param array<string, mixed> $fields
     * @throws WarehouseNotFoundException склад не найден (404)
     * @throws WarehouseNameAlreadyExistsException название уже занято (409)
     * @throws \InvalidArgumentException некорректные значения полей (422)
     */
    public function update(int $id, array $fields): Warehouse;

    /**
     * @throws WarehouseNotFoundException склад не найден (404)
     * @throws WarehouseNotEmptyException по складу есть движения (409)
     */
    public function delete(int $id): void;
}
