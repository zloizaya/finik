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

namespace App\Tests\Unit\Project;

use App\Module\Project\Application\Service\ProjectPlanVsFactCalculator;
use App\Module\Project\Domain\ValueObject\ProjectPlanVsFact;
use Codeception\Test\Unit;
use DateTimeImmutable;

/**
 * Чистый расчёт план-факта проекта: план из бюджета проекта либо из бюджетов,
 * агрегация доходов/расходов по категориям и классификация расходов вне плана.
 */
final class ProjectPlanVsFactCalculatorTest extends Unit
{
    public function testPlanFromProjectBudgetWithoutDates(): void
    {
        $result = ProjectPlanVsFactCalculator::calculate(
            from: new DateTimeImmutable('2026-01-01'),
            to: new DateTimeImmutable('2026-03-31'),
            project: ['budgetAmount' => 1000000, 'startsAt' => null, 'endsAt' => null],
            budgets: [],
            factRows: [
                ['type' => 'income', 'categoryId' => 1, 'categoryName' => 'Доход', 'total' => 200000],
                ['type' => 'expense', 'categoryId' => 2, 'categoryName' => 'Расход', 'total' => 40000],
            ],
            expenses: [],
        );

        $this->assertSame(1000000, $result->plan);
        $this->assertSame(200000, $result->income);
        $this->assertSame(40000, $result->expense);
        $this->assertSame(160000, $result->margin);
        $this->assertSame(80, $result->marginPercent);
        $this->assertSame(960000, $result->variance);
        $this->assertSame([], $result->outOfPlan);
    }

    public function testPlanFromProjectBudgetProportionalToPeriod(): void
    {
        $result = ProjectPlanVsFactCalculator::calculate(
            from: new DateTimeImmutable('2026-01-01'),
            to: new DateTimeImmutable('2026-01-31'),
            project: [
                'budgetAmount' => 36500000,
                'startsAt' => new DateTimeImmutable('2026-01-01'),
                'endsAt' => new DateTimeImmutable('2026-12-31'),
            ],
            budgets: [],
            factRows: [],
            expenses: [],
        );

        // 36500000 * 31 / 365 = 3100000.
        $this->assertSame(3100000, $result->plan);
    }

    public function testPlanFromCategoryBudgetIsProportional(): void
    {
        $result = ProjectPlanVsFactCalculator::calculate(
            from: new DateTimeImmutable('2026-01-15'),
            to: new DateTimeImmutable('2026-01-15'),
            project: ['budgetAmount' => null, 'startsAt' => null, 'endsAt' => null],
            budgets: [
                [
                    'limit' => 3100000,
                    'periodStart' => new DateTimeImmutable('2026-01-01'),
                    'periodEnd' => new DateTimeImmutable('2026-01-31'),
                    'categoryId' => 5,
                    'categoryName' => 'Аренда',
                ],
            ],
            factRows: [
                ['type' => 'expense', 'categoryId' => 5, 'categoryName' => 'Аренда', 'total' => 100000],
            ],
            expenses: [],
        );

        // 3100000 / 31 день = 100000 на выбранный день.
        $this->assertSame(100000, $result->plan);
        $this->assertSame(100000, $result->expense);
        $this->assertSame(0, $result->variance);
        $this->assertSame(
            [['categoryId' => 5, 'categoryName' => 'Аренда', 'type' => 'expense', 'plan' => 100000, 'actual' => 100000, 'variance' => 0]],
            $result->byCategory,
        );
    }

    public function testBudgetWithoutCategoryCoversAllExpenses(): void
    {
        $result = ProjectPlanVsFactCalculator::calculate(
            from: new DateTimeImmutable('2026-02-01'),
            to: new DateTimeImmutable('2026-02-28'),
            project: ['budgetAmount' => null, 'startsAt' => null, 'endsAt' => null],
            budgets: [
                [
                    'limit' => 1000000,
                    'periodStart' => new DateTimeImmutable('2026-02-01'),
                    'periodEnd' => new DateTimeImmutable('2026-02-28'),
                    'categoryId' => null,
                    'categoryName' => null,
                ],
            ],
            factRows: [
                ['type' => 'expense', 'categoryId' => 1, 'categoryName' => 'Аренда', 'total' => 50000],
                ['type' => 'expense', 'categoryId' => 2, 'categoryName' => 'Зарплата', 'total' => 30000],
            ],
            expenses: [],
        );

        $this->assertSame(1000000, $result->plan);
        $this->assertSame([], $result->outOfPlan);
        $this->assertSame(0, $result->outOfPlanCount);
        $this->assertSame([
            ['categoryId' => 1, 'categoryName' => 'Аренда', 'type' => 'expense', 'plan' => 0, 'actual' => 50000, 'variance' => -50000],
            ['categoryId' => 2, 'categoryName' => 'Зарплата', 'type' => 'expense', 'plan' => 0, 'actual' => 30000, 'variance' => -30000],
        ], $result->byCategory);
    }

    public function testCategoryBudgetFlagsUncoveredExpenseAsOutOfPlan(): void
    {
        $coversOnlyRent = [
            [
                'limit' => 100000,
                'periodStart' => new DateTimeImmutable('2026-03-01'),
                'periodEnd' => new DateTimeImmutable('2026-03-31'),
                'categoryId' => 5,
                'categoryName' => 'Аренда',
            ],
        ];

        $result = ProjectPlanVsFactCalculator::calculate(
            from: new DateTimeImmutable('2026-03-01'),
            to: new DateTimeImmutable('2026-03-31'),
            project: ['budgetAmount' => null, 'startsAt' => null, 'endsAt' => null],
            budgets: $coversOnlyRent,
            factRows: [
                ['type' => 'expense', 'categoryId' => 5, 'categoryName' => 'Аренда', 'total' => 40000],
                ['type' => 'expense', 'categoryId' => 6, 'categoryName' => 'Прочее', 'total' => 5000],
            ],
            expenses: [
                ['id' => 11, 'date' => '2026-03-05', 'amount' => 5000, 'categoryId' => 6, 'categoryName' => 'Прочее', 'description' => 'Канцтовары'],
            ],
        );

        $this->assertSame(100000, $result->plan);
        $this->assertSame(45000, $result->expense);
        $this->assertSame(55000, $result->variance);
        $this->assertSame(1, $result->outOfPlanCount);
        $this->assertSame(5000, $result->outOfPlanAmount);
        $this->assertSame(11, $result->outOfPlan[0]['id']);
        $this->assertSame(['categoryId' => 6, 'categoryName' => 'Прочее', 'type' => 'expense', 'plan' => 0, 'actual' => 5000, 'variance' => -5000], $result->byCategory[1]);
    }

    public function testCategoryNameFallsBackForNullCategory(): void
    {
        $result = ProjectPlanVsFactCalculator::calculate(
            from: new DateTimeImmutable('2026-04-01'),
            to: new DateTimeImmutable('2026-04-30'),
            project: ['budgetAmount' => null, 'startsAt' => null, 'endsAt' => null],
            budgets: [],
            factRows: [
                ['type' => 'expense', 'categoryId' => null, 'categoryName' => null, 'total' => 1000],
                ['type' => 'income', 'categoryId' => null, 'categoryName' => null, 'total' => 2000],
            ],
            expenses: [],
        );

        $this->assertSame('Без категории', $result->byCategory[0]['categoryName']);
        $this->assertNull($result->byCategory[0]['categoryId']);
        $this->assertSame('income', $result->byCategory[1]['type']);
    }

    public function testMarginPercentIsNullWhenNoIncome(): void
    {
        $result = ProjectPlanVsFactCalculator::calculate(
            from: new DateTimeImmutable('2026-05-01'),
            to: new DateTimeImmutable('2026-05-31'),
            project: ['budgetAmount' => null, 'startsAt' => null, 'endsAt' => null],
            budgets: [],
            factRows: [
                ['type' => 'expense', 'categoryId' => 1, 'categoryName' => 'Расход', 'total' => 5000],
            ],
            expenses: [],
        );

        $this->assertSame(-5000, $result->margin);
        $this->assertNull($result->marginPercent);
    }

    public function testPlanTotalSumsProportionOfBudgets(): void
    {
        $budgets = [
            [
                'limit' => 3100000,
                'periodStart' => new DateTimeImmutable('2026-01-01'),
                'periodEnd' => new DateTimeImmutable('2026-01-31'),
                'categoryId' => 5,
                'categoryName' => 'Аренда',
            ],
            [
                'limit' => 3100000,
                'periodStart' => new DateTimeImmutable('2026-01-01'),
                'periodEnd' => new DateTimeImmutable('2026-01-31'),
                'categoryId' => 6,
                'categoryName' => 'Зарплата',
            ],
        ];

        $plan = ProjectPlanVsFactCalculator::planTotal(
            ['budgetAmount' => 999999999, 'startsAt' => null, 'endsAt' => null],
            $budgets,
            new DateTimeImmutable('2026-01-15'),
            new DateTimeImmutable('2026-01-15'),
        );

        // Оба бюджета покрывают выбранный день: 100000 + 100000.
        $this->assertSame(200000, $plan);
    }

    public function testCalculateReturnsValueObjectWithPeriod(): void
    {
        $result = ProjectPlanVsFactCalculator::calculate(
            from: new DateTimeImmutable('2026-06-01'),
            to: new DateTimeImmutable('2026-06-30'),
            project: ['budgetAmount' => 1200000, 'startsAt' => null, 'endsAt' => null],
            budgets: [],
            factRows: [],
            expenses: [],
        );

        $this->assertInstanceOf(ProjectPlanVsFact::class, $result);
        $this->assertSame('2026-06-01', $result->from);
        $this->assertSame('2026-06-30', $result->to);
        $this->assertSame(1200000, $result->plan);
    }
}