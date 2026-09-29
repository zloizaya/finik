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

namespace App\Module\Category\Domain\Service;

use App\Module\Category\Domain\Entity\Category;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface CategoryServiceInterface
{
    public function create(string $name, string $type, ?int $parentId = null): Category;

    /**
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return list<Category>
     */
    public function findAll(bool $includeDeleted = false): array;

    /**
     * @param PaginationParams $params
     * @param string|null $type фильтр по типу (income|expense)
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return PaginatedResult<Category>
     */
    public function findPage(
        PaginationParams $params,
        ?string $type = null,
        bool $includeDeleted = false,
    ): PaginatedResult;

    public function findById(int $id): ?Category;

    /**
     * @return list<Category>
     */
    public function findChildren(int $parentId): array;

    /**
     * @return list<Category>
     */
    public function findRoot(): array;

    public function rename(int $id, string $newName): void;

    public function move(int $id, ?int $parentId): void;

    /**
     * Удаляет категорию (мягкое удаление). При наличии дочерних категорий или транзакций выбрасывается исключение.
     */
    public function delete(int $id): void;

    /**
     * Восстанавливает мягко удалённую категорию.
     */
    public function restore(int $id): void;
}