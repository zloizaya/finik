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

namespace App\Module\Budget\Application\Service;

use App\Module\Budget\Domain\Entity\Budget;
use App\Module\Budget\Domain\Exception\BudgetInvalidLimitException;
use App\Module\Budget\Domain\Exception\BudgetNotFoundException;
use App\Module\Budget\Domain\Repository\BudgetRepositoryInterface;
use App\Module\Budget\Domain\Service\BudgetServiceInterface;
use App\Module\Budget\Domain\ValueObject\BudgetUsage;
use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Shared\Domain\Money\Money;
use DateTimeImmutable;

final class BudgetService implements BudgetServiceInterface
{
    public function __construct(
        private readonly BudgetRepositoryInterface $budgetRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly CategoryRepositoryInterface $categoryRepository,
    ) {
    }

    public function create(
        int $limit,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        int $thresholdPercent = 80,
        ?int $categoryId = null,
    ): Budget {
        $money = Money::fromKopecks($limit);

        if (!$money->isPositive()) {
            throw BudgetInvalidLimitException::create($limit);
        }

        $category = $categoryId === null
            ? null
            : $this->getCategory($categoryId);

        $budget = new Budget(
            $money->toKopecks(),
            $periodStart,
            $periodEnd,
            $thresholdPercent,
            $category,
        );
        $this->budgetRepository->save($budget);

        return $budget;
    }

    public function findById(int $id): ?Budget
    {
        return $this->budgetRepository->findById($id);
    }

    public function findAll(): array
    {
        return $this->budgetRepository->findAll();
    }

    public function update(
        int $id,
        ?int $limit = null,
        ?DateTimeImmutable $periodStart = null,
        ?DateTimeImmutable $periodEnd = null,
        ?int $thresholdPercent = null,
        ?int $categoryId = null,
        bool $replaceCategory = false,
    ): void {
        $budget = $this->getBudget($id);

        if ($limit !== null) {
            $money = Money::fromKopecks($limit);

            if (!$money->isPositive()) {
                throw BudgetInvalidLimitException::create($limit);
            }

            $budget->changeLimit($money->toKopecks());
        }

        if ($periodStart !== null && $periodEnd !== null) {
            $budget->changePeriod($periodStart, $periodEnd);
        }

        if ($thresholdPercent !== null) {
            $budget->changeThresholdPercent($thresholdPercent);
        }

        if ($replaceCategory) {
            $budget->changeCategory($categoryId === null ? null : $this->getCategory($categoryId));
        }

        $this->budgetRepository->save($budget);
    }

    public function changeLimit(int $id, int $newLimit): void
    {
        $budget = $this->getBudget($id);
        $budget->changeLimit($newLimit);
        $this->budgetRepository->save($budget);
    }

    public function usagePercent(int $id): int
    {
        return $this->usage($id)->getPercent();
    }

    public function usage(int $id): BudgetUsage
    {
        $budget = $this->getBudget($id);

        $spent = $this->sumExpenses(
            $this->transactionRepository->findExpensesByPeriod(
                $budget->getCategory()?->getId(),
                $budget->getPeriodStart(),
                $budget->getPeriodEnd(),
            ),
        );

        $limit = $budget->getLimit();

        return new BudgetUsage(
            $spent,
            $limit,
            $limit > 0 ? (int) round($spent / $limit * 100) : 0,
            $budget->getThresholdPercent(),
        );
    }

    public function delete(int $id): void
    {
        $budget = $this->getBudget($id);
        $this->budgetRepository->delete($budget);
    }

    private function getBudget(int $id): Budget
    {
        $budget = $this->budgetRepository->findById($id);

        if ($budget === null) {
            throw BudgetNotFoundException::forId($id);
        }

        return $budget;
    }

    private function getCategory(int $id): Category
    {
        $category = $this->categoryRepository->findById($id);

        if ($category === null) {
            throw CategoryNotFoundException::forId($id);
        }

        return $category;
    }

    /**
     * @param list<Transaction> $transactions
     */
    private function sumExpenses(array $transactions): int
    {
        $total = 0;

        foreach ($transactions as $transaction) {
            $total += $transaction->getAmount();
        }

        return $total;
    }
}