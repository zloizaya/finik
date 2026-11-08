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

namespace App\Module\Budget\Domain\Repository;

use App\Module\Budget\Domain\Entity\Budget;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface BudgetRepositoryInterface
{
    public function findById(int $id): ?Budget;

    /**
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return list<Budget>
     */
    public function findAll(bool $includeDeleted = false, ?int $departmentId = null): array;

    /**
     * @param PaginationParams $params
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @param list<int>|null $allowedIds ограничение по объектам (null — без ограничений)
     * @return PaginatedResult<Budget>
     */
    public function findPage(
        PaginationParams $params,
        bool $includeDeleted = false,
        ?array $allowedIds = null,
        ?int $projectId = null,
        ?int $departmentId = null,
    ): PaginatedResult;

    public function findWithDeleted(int $id): ?Budget;

    /**
     * @return list<Budget>
     */
    public function findByCategory(?int $categoryId): array;

    /**
     * @return list<Budget>
     */
    public function findByPeriod(DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * Бюджеты проекта (включая soft-deleted, если параметр true).
     *
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return list<Budget>
     */
    public function findByProject(int $projectId, bool $includeDeleted = false): array;

    public function save(Budget $budget): void;

    public function delete(Budget $budget): void;

    public function restore(Budget $budget): void;
}