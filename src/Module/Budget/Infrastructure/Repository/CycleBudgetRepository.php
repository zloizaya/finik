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

use App\Module\Budget\Domain\Entity\Budget;
use App\Module\Budget\Domain\Repository\BudgetRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;

final class CycleBudgetRepository extends AbstractCycleRepository implements BudgetRepositoryInterface
{
    protected function entityClass(): string
    {
        return Budget::class;
    }

    public function findById(int $id): ?Budget
    {
        $budget = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $budget instanceof Budget ? $budget : null;
    }

    public function findAll(bool $includeDeleted = false): array
    {
        $select = $this->repository()->select()->orderBy('id', 'ASC');

        if (!$includeDeleted) {
            $select->where('deleted_at', null);
        }

        /** @var list<Budget> $budgets */
        $budgets = iterator_to_array($select, false);

        return $budgets;
    }

    public function findWithDeleted(int $id): ?Budget
    {
        $budget = $this->repository()->findByPK($id);

        return $budget instanceof Budget ? $budget : null;
    }

    public function findByCategory(?int $categoryId): array
    {
        if ($categoryId === null) {
            $select = $this->repository()->select()->where('category_id', null);
            $select->andWhere('deleted_at', null);

            /** @var list<Budget> $budgets */
            $budgets = $select->fetchAll();

            return $budgets;
        }

        /** @var list<Budget> $budgets */
        $budgets = iterator_to_array(
            $this->repository()->findAll(['category_id' => $categoryId, 'deleted_at' => null]),
            false,
        );

        return $budgets;
    }

    public function findByPeriod(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<Budget> $budgets */
        $budgets = $this->repository()
            ->select()
            ->where('period_start', '<=', $to)
            ->andWhere('period_end', '>=', $from)
            ->andWhere('deleted_at', null)
            ->fetchAll();

        return $budgets;
    }

    public function save(Budget $budget): void
    {
        $this->persist($budget);
    }

    public function delete(Budget $budget): void
    {
        $budget->markDeleted();
        $this->persist($budget);
    }

    public function restore(Budget $budget): void
    {
        $budget->restore();
        $this->persist($budget);
    }
}