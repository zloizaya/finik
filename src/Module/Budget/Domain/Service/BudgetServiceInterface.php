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

namespace App\Module\Budget\Domain\Service;

use App\Module\Budget\Domain\Entity\Budget;
use App\Module\Budget\Domain\Entity\BudgetPlan;
use App\Module\Budget\Domain\ValueObject\BudgetUsage;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface BudgetServiceInterface
{
    public function create(
        int $limit,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        int $thresholdPercent = 80,
        ?int $categoryId = null,
        ?int $projectId = null,
        ?int $departmentId = null,
    ): Budget;

    public function findById(int $id): ?Budget;

    /**
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return list<Budget>
     */
    public function findAll(bool $includeDeleted = false, ?int $departmentId = null): array;

    /**
     * @param PaginationParams $params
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

    public function update(
        int $id,
        ?int $limit = null,
        ?DateTimeImmutable $periodStart = null,
        ?DateTimeImmutable $periodEnd = null,
        ?int $thresholdPercent = null,
        ?int $categoryId = null,
        bool $replaceCategory = false,
        ?int $projectId = null,
        bool $replaceProject = false,
        ?int $departmentId = null,
    ): void;

    public function changeLimit(int $id, int $newLimit): void;

    /**
     * Использование бюджета в процентах (0..100+).
     */
    public function usagePercent(int $id): int;

    /**
     * Подробное использование бюджета по транзакциям за период.
     */
    public function usage(int $id): BudgetUsage;

    /**
     * План бюджета: дефолтный месячный план (planAmount) и периодические планы.
     *
     * @return array{planAmount: int|null, plans: list<BudgetPlan>}
     */
    public function getPlan(int $id): array;

    /**
     * Установить/очистить дефолтный месячный план бюджета (null — очистить).
     */
    public function setPlanAmount(int $id, ?int $amount): void;

    /**
     * Upsert периодического плана бюджета (уникальность budget_id + period_start).
     */
    public function upsertPlan(
        int $id,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        int $amount,
    ): BudgetPlan;

    public function deletePlan(int $id, int $planId): void;

    /**
     * План-факт: по каждому месяцу периода план (явные планы, иначе planAmount)
     * сравнивается с фактическими расходами категории бюджета.
     *
     * @return array{
     *     rows: list<array{periodStart: string, periodEnd: string, planned: int, actual: int, variance: int, variancePercent: int|null}>,
     *     totals: array{planned: int, actual: int, variance: int, variancePercent: int|null}
     * }
     */
    public function planVsFact(int $id, DateTimeImmutable $from, DateTimeImmutable $to, ?int $projectId = null): array;

    public function delete(int $id): void;

    /**
     * Восстанавливает мягко удалённый бюджет.
     */
    public function restore(int $id): void;
}