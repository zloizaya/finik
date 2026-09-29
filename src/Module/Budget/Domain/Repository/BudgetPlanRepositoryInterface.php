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

use App\Module\Budget\Domain\Entity\BudgetPlan;
use DateTimeImmutable;

interface BudgetPlanRepositoryInterface
{
    public function findById(int $id): ?BudgetPlan;

    /**
     * @return list<BudgetPlan>
     */
    public function findByBudget(int $budgetId): array;

    /**
     * Периодические планы бюджета, пересекающиеся с отрезком [from; to].
     *
     * @return list<BudgetPlan>
     */
    public function findOverlapping(int $budgetId, DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * Единственный план с заданным началом периода (уникальность budget_id + period_start).
     */
    public function findByBudgetAndPeriodStart(int $budgetId, DateTimeImmutable $periodStart): ?BudgetPlan;

    public function save(BudgetPlan $budgetPlan): void;

    public function delete(BudgetPlan $budgetPlan): void;
}