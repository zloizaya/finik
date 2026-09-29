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

namespace App\Module\Budget\Infrastructure\Repository;

use App\Module\Budget\Domain\Entity\BudgetPlan;
use App\Module\Budget\Domain\Repository\BudgetPlanRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;

final class CycleBudgetPlanRepository extends AbstractCycleRepository implements BudgetPlanRepositoryInterface
{
    protected function entityClass(): string
    {
        return BudgetPlan::class;
    }

    public function findById(int $id): ?BudgetPlan
    {
        $plan = $this->repository()->findByPK($id);

        return $plan instanceof BudgetPlan ? $plan : null;
    }

    public function findByBudget(int $budgetId): array
    {
        /** @var list<BudgetPlan> $plans */
        $plans = iterator_to_array(
            $this->repository()->findAll(['budget_id' => $budgetId], ['period_start' => 'ASC']),
            false,
        );

        return $plans;
    }

    public function findOverlapping(int $budgetId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<BudgetPlan> $plans */
        $plans = $this->repository()
            ->select()
            ->where('budget_id', $budgetId)
            ->andWhere('period_start', '<=', $to)
            ->andWhere('period_end', '>=', $from)
            ->orderBy(['period_start' => 'ASC'])
            ->fetchAll();

        return $plans;
    }

    public function findByBudgetAndPeriodStart(int $budgetId, DateTimeImmutable $periodStart): ?BudgetPlan
    {
        $plan = $this->repository()
            ->select()
            ->where('budget_id', $budgetId)
            ->andWhere('period_start', $periodStart)
            ->fetchOne();

        return $plan instanceof BudgetPlan ? $plan : null;
    }

    public function save(BudgetPlan $budgetPlan): void
    {
        $this->persist($budgetPlan);
    }

    public function delete(BudgetPlan $budgetPlan): void
    {
        $this->deleteEntity($budgetPlan);
    }
}