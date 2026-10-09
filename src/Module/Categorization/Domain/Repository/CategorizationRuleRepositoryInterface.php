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

namespace App\Module\Categorization\Domain\Repository;

use App\Module\Categorization\Domain\Entity\CategorizationRule;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface CategorizationRuleRepositoryInterface
{
    public function findById(int $id): ?CategorizationRule;

    /**
     * @param int|null $categoryId фильтр по категории
     * @param int|null $counterpartyId фильтр по ограничению правила контрагентом
     * @return PaginatedResult<CategorizationRule>
     */
    public function findAll(
        ?bool $isActive = null,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        PaginationParams $params = new PaginationParams(1, PaginationParams::DEFAULT_PER_PAGE),
    ): PaginatedResult;

    /**
     * Активные правила в порядке применения: priority ASC, id ASC.
     *
     * @return list<CategorizationRule>
     */
    public function findActiveOrdered(): array;

    public function save(CategorizationRule $rule): void;

    public function delete(CategorizationRule $rule): void;

    /**
     * @return iterable<CategorizationRule>
     */
    public function findAllActive(): iterable;
}
