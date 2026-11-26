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

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Budget\Domain\Entity\Budget;
use App\Module\Budget\Domain\Entity\BudgetPlan;
use App\Module\Budget\Domain\Exception\BudgetInvalidLimitException;
use App\Module\Budget\Domain\Exception\BudgetNotFoundException;
use App\Module\Budget\Domain\Exception\BudgetPlanNotFoundException;
use App\Module\Budget\Domain\Repository\BudgetPlanRepositoryInterface;
use App\Module\Budget\Domain\Repository\BudgetRepositoryInterface;
use App\Module\Budget\Domain\Service\BudgetServiceInterface;
use App\Module\Budget\Domain\ValueObject\BudgetUsage;
use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Domain\Money\Money;
use App\Shared\Event\BusinessEvent;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;

final class BudgetService implements BudgetServiceInterface
{
    private const ENTITY_TYPE = 'budget';

    public function __construct(
        private readonly BudgetRepositoryInterface $budgetRepository,
        private readonly BudgetPlanRepositoryInterface $budgetPlanRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly AuditServiceInterface $auditService,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ProjectRepositoryInterface $projectRepository,
        private readonly ?DepartmentRepositoryInterface $departmentRepository = null,
    ) {
    }

    public function create(
        int $limit,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        int $thresholdPercent = 80,
        ?int $categoryId = null,
        ?int $projectId = null,
        ?int $departmentId = null,
    ): Budget {
        $money = Money::fromKopecks($limit);

        if (!$money->isPositive()) {
            throw BudgetInvalidLimitException::create($limit);
        }

        if ($categoryId !== null) {
            $this->getCategory($categoryId);
        }

        if ($projectId !== null && $this->projectRepository->findById($projectId) === null) {
            throw ProjectNotFoundException::forId($projectId);
        }

        $this->assertDepartment($departmentId);

        $budget = new Budget(
            $money->toKopecks(),
            $periodStart,
            $periodEnd,
            $thresholdPercent,
            $categoryId,
            $projectId,
        );
        $budget->changeDepartment($departmentId);
        $this->budgetRepository->save($budget);

        $this->auditService->log(self::ENTITY_TYPE, (string) $budget->getId(), AuditAction::Create);

        return $budget;
    }

    public function findById(int $id): ?Budget
    {
        return $this->budgetRepository->findById($id);
    }

    public function findAll(bool $includeDeleted = false, ?int $departmentId = null): array
    {
        return $this->budgetRepository->findAll($includeDeleted, $departmentId);
    }

    public function findPage(
        PaginationParams $params,
        bool $includeDeleted = false,
        ?array $allowedIds = null,
        ?int $projectId = null,
        ?int $departmentId = null,
    ): PaginatedResult {
        return $this->budgetRepository->findPage($params, $includeDeleted, $allowedIds, $projectId, $departmentId);
    }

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
    ): void {
        $budget = $this->getBudget($id);
        $before = $this->snapshot($budget);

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
            if ($categoryId !== null) {
                $this->getCategory($categoryId);
            }

            $budget->changeCategory($categoryId);
        }

        if ($replaceProject) {
            if ($projectId !== null && $this->projectRepository->findById($projectId) === null) {
                throw ProjectNotFoundException::forId($projectId);
            }

            $budget->changeProject($projectId);
        }

        if ($departmentId !== null) {
            $this->assertDepartment($departmentId);
            $budget->changeDepartment($departmentId);
        }

        $this->budgetRepository->save($budget);
        $this->auditUpdateWithDiff($budget, $before);
    }

    public function changeLimit(int $id, int $newLimit): void
    {
        $budget = $this->getBudget($id);
        $before = $this->snapshot($budget);
        $budget->changeLimit($newLimit);
        $this->budgetRepository->save($budget);
        $this->auditUpdateWithDiff($budget, $before);
    }

    public function usagePercent(int $id): int
    {
        return $this->usage($id)->percent;
    }

    public function usage(int $id): BudgetUsage
    {
        $budget = $this->getBudget($id);

        $categoryId = $budget->getCategoryId();

        $spent = $this->transactionRepository->sumExpensesTotal(
            $categoryId,
            $budget->getPeriodStart(),
            $budget->getPeriodEnd(),
        );

        $limit = $budget->getLimit();

        $usage = new BudgetUsage(
            $spent,
            $limit,
            $budget->getThresholdPercent(),
            $limit > 0 ? Rounding::halfUp($spent * 100, $limit) : 0,
        );

        // Событие публикуется из read-path (`GET /budgets/{id}/usage`), поэтому
        // повторы гасит троттлинг в NotificationService (ключ по id бюджета).
        if ($usage->isThresholdExceeded()) {
            $category = $categoryId === null
                ? null
                : $this->categoryRepository->findById($categoryId);

            $this->eventDispatcher->dispatch(new BusinessEvent(
                'budget.threshold',
                [
                    'budgetId' => $budget->getId(),
                    'budgetName' => $category?->getName(),
                    'categoryId' => $categoryId,
                    'percent' => $usage->percent,
                    'thresholdPercent' => $usage->getThresholdPercent(),
                    'limit' => $usage->getLimit(),
                    'spent' => $usage->getSpent(),
                ],
                'budget:' . (string) $budget->getId(),
            ));
        }

        return $usage;
    }

    public function delete(int $id): void
    {
        $budget = $this->getBudget($id);
        $this->budgetRepository->delete($budget);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
    }

    public function restore(int $id): void
    {
        $budget = $this->budgetRepository->findWithDeleted($id);

        if ($budget === null) {
            throw BudgetNotFoundException::forId($id);
        }

        $this->budgetRepository->restore($budget);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Restore);
    }

    public function getPlan(int $id): array
    {
        $budget = $this->getBudget($id);

        return [
            'planAmount' => $budget->getPlanAmount(),
            'plans' => $this->budgetPlanRepository->findByBudget($id),
        ];
    }

    public function setPlanAmount(int $id, ?int $amount): void
    {
        $budget = $this->getBudget($id);
        $before = $this->snapshot($budget);

        if ($amount === null) {
            $budget->changePlanAmount(null);
        } else {
            $money = Money::fromKopecks($amount);

            if (!$money->isPositive()) {
                throw BudgetInvalidLimitException::create($amount);
            }

            $budget->changePlanAmount($money->toKopecks());
        }

        $this->budgetRepository->save($budget);
        $this->auditUpdateWithDiff($budget, $before);
    }

    public function upsertPlan(
        int $id,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        int $amount,
    ): BudgetPlan {
        $this->getBudget($id);

        $money = Money::fromKopecks($amount);

        if (!$money->isPositive()) {
            throw BudgetInvalidLimitException::create($amount);
        }

        $plan = $this->budgetPlanRepository->findByBudgetAndPeriodStart($id, $periodStart);

        if ($plan === null) {
            $plan = new BudgetPlan($id, $periodStart, $periodEnd, $money->toKopecks());
        } else {
            $plan->changePeriod($periodStart, $periodEnd);
            $plan->changeAmount($money->toKopecks());
        }

        $this->budgetPlanRepository->save($plan);

        return $plan;
    }

    public function deletePlan(int $id, int $planId): void
    {
        $this->getBudget($id);

        $plan = $this->budgetPlanRepository->findById($planId);

        if ($plan === null || $plan->getBudgetId() !== $id) {
            throw BudgetPlanNotFoundException::forId($planId);
        }

        $this->budgetPlanRepository->delete($plan);
    }

    public function planVsFact(int $id, DateTimeImmutable $from, DateTimeImmutable $to, ?int $projectId = null): array
    {
        $budget = $this->getBudget($id);

        if ($from > $to) {
            throw new \InvalidArgumentException('From must be less than or equal to to');
        }

        $categoryId = $budget->getCategoryId();
        $planAmount = $budget->getPlanAmount();

        $rows = [];
        $totalPlanned = 0;
        $totalActual = 0;

        $cursor = DateTimeImmutable::createFromFormat('!Y-m-d', $from->format('Y-m-d'));
        $cursor = $cursor === false ? $from : $cursor;

        while ($cursor <= $to) {
            $monthStart = new DateTimeImmutable($cursor->format('Y-m-01'));
            $monthEnd = new DateTimeImmutable($monthStart->format('Y-m-t'));

            if ($monthEnd > $to) {
                $monthEnd = $to;
            }

            $planned = $this->plannedForMonth($id, $monthStart, $monthEnd, $planAmount);
            $actual = $this->transactionRepository->sumExpensesTotal(
                $categoryId,
                $monthStart,
                $monthEnd,
                $projectId,
            );
            $variance = $planned - $actual;

            $rows[] = [
                'periodStart' => $monthStart->format('Y-m-d'),
                'periodEnd' => $monthEnd->format('Y-m-d'),
                'planned' => $planned,
                'actual' => $actual,
                'variance' => $variance,
                'variancePercent' => $planned > 0 ? Rounding::halfUp($variance * 100, $planned) : null,
            ];

            $totalPlanned += $planned;
            $totalActual += $actual;

            $cursor = new DateTimeImmutable($monthStart->format('Y-m-d') . ' +1 month');
        }

        $variance = $totalPlanned - $totalActual;

        return [
            'rows' => $rows,
            'totals' => [
                'planned' => $totalPlanned,
                'actual' => $totalActual,
                'variance' => $variance,
                'variancePercent' => $totalPlanned > 0 ? Rounding::halfUp($variance * 100, $totalPlanned) : null,
            ],
        ];
    }

    /**
     * План на месяц: сумма явных периодических планов, пересекающих месяц,
     * либо дефолтный месячный план бюджета, если явных планов нет.
     */
    private function plannedForMonth(
        int $budgetId,
        DateTimeImmutable $monthStart,
        DateTimeImmutable $monthEnd,
        ?int $planAmount,
    ): int {
        $overlapping = $this->budgetPlanRepository->findOverlapping($budgetId, $monthStart, $monthEnd);

        if ($overlapping !== []) {
            $total = 0;

            foreach ($overlapping as $plan) {
                $total += $plan->getAmount();
            }

            return $total;
        }

        return $planAmount ?? 0;
    }

    private function getBudget(int $id): Budget
    {
        $budget = $this->budgetRepository->findById($id);

        if ($budget === null) {
            throw BudgetNotFoundException::forId($id);
        }

        return $budget;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Budget $budget): array
    {
        return [
            'limit' => $budget->getLimit(),
            'periodStart' => $budget->getPeriodStart()->format('Y-m-d'),
            'periodEnd' => $budget->getPeriodEnd()->format('Y-m-d'),
            'thresholdPercent' => $budget->getThresholdPercent(),
            'categoryId' => $budget->getCategoryId(),
            'planAmount' => $budget->getPlanAmount(),
        ];
    }

    /**
     * @param array<string, mixed> $before
     */
    private function auditUpdateWithDiff(Budget $budget, array $before): void
    {
        $changes = $this->auditService->diff($before, $this->snapshot($budget));

        if ($changes === []) {
            return;
        }

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $budget->getId(),
            AuditAction::Update,
            null,
            $changes,
        );
    }

    private function getCategory(int $id): Category
    {
        $category = $this->categoryRepository->findById($id);

        if ($category === null) {
            throw CategoryNotFoundException::forId($id);
        }

        return $category;
    }

    private function assertDepartment(?int $departmentId): void
    {
        if ($departmentId !== null && $this->departmentRepository?->findById($departmentId) === null) {
            throw DepartmentValidationException::invalidField('departmentId');
        }
    }

}