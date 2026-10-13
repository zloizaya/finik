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

namespace App\Module\Project\Application\Service;

use App\Module\Project\Domain\ValueObject\ProjectPlanVsFact;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;

/**
 * Чистый расчёт план-факта проекта: принимает массивы, не ходит в БД —
 * юнит-тестируется отдельно от ProjectService.
 *
 * План на период:
 *  - Σ бюджетов проекта, пересекающих период (пропорция дней overlap к
 *    длительности бюджета), если такие бюджеты есть;
 *  - иначе Project.budgetAmount, пропорционально overlap периода с проектом
 *    (при отсутствии дат — весь бюджет);
 *  - иначе 0.
 *
 * Расходы вне плана — только при наличии бюджетов: операции, чья категория
 * не покрыта бюджетами (без категорийного бюджета покрыты вообще все
 * расходы). Если бюджетов нет — список пуст, а варианция считается как
 * plan − expense против бюджета проекта.
 */
final class ProjectPlanVsFactCalculator
{
    private const CATEGORY_NAME_FALLBACK = 'Без категории';

    private const DAYS_IN_PROJECT_YEAR = 365;

    /**
     * @param array{budgetAmount: ?int, startsAt: ?DateTimeImmutable, endsAt: ?DateTimeImmutable} $project
     * @param list<array{limit: int, periodStart: DateTimeImmutable, periodEnd: DateTimeImmutable, categoryId: int|null, categoryName: string|null}> $budgets уже пересекающие период
     * @param list<array{type: string, categoryId: int|null, categoryName: string|null, total: int}> $factRows строки агрегации (income|expense), сгруппированные по типу+категории
     * @param list<array{id: int, date: string, amount: int, categoryId: int|null, categoryName: string|null, description: string|null}> $expenses расходы проекта за период (amount > 0)
     */
    public static function calculate(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        array $project,
        array $budgets,
        array $factRows,
        array $expenses,
    ): ProjectPlanVsFact {
        $income = 0;
        $expense = 0;
        $expenseByCategory = [];

        foreach ($factRows as $row) {
            if ($row['type'] === 'income') {
                $income += $row['total'];
                continue;
            }

            $expense += $row['total'];
            $key = $row['categoryId'] ?? -1;
            $expenseByCategory[$key] = ($expenseByCategory[$key] ?? 0) + $row['total'];
        }

        $planByCategory = self::planByCategory($budgets, $from, $to);
        $plan = $budgets !== []
            ? array_sum($planByCategory)
            : self::projectBudgetTotal($project, $from, $to);

        // Строки: расходы по категориям (факт ∪ план), доходы — по факту.
        $categoryNames = [];
        foreach ($factRows as $row) {
            if ($row['categoryId'] !== null) {
                $categoryNames[$row['categoryId']] = $row['categoryName'] ?? self::CATEGORY_NAME_FALLBACK;
            }
        }
        foreach ($budgets as $budget) {
            if ($budget['categoryId'] !== null) {
                $categoryNames[$budget['categoryId']] = $budget['categoryName']
                    ?? self::CATEGORY_NAME_FALLBACK;
            }
        }

        $byCategory = [];
        // План безкатегорийного бюджета (ключ -1) участвует только в общем
        // итоге — в строки по категориям он не попадает.
        $planRows = $planByCategory;
        unset($planRows[-1]);
        $expenseKeys = array_unique(array_merge(
            array_keys($expenseByCategory),
            array_keys($planRows),
        ));
        foreach ($expenseKeys as $key) {
            $categoryId = $key === -1 ? null : $key;
            $actual = $expenseByCategory[$key] ?? 0;
            $categoryPlan = $planRows[$key] ?? 0;
            $byCategory[] = [
                'categoryId' => $categoryId,
                'categoryName' => $categoryId === null
                    ? self::CATEGORY_NAME_FALLBACK
                    : ($categoryNames[$categoryId] ?? self::CATEGORY_NAME_FALLBACK),
                'type' => 'expense',
                'plan' => $categoryPlan,
                'actual' => $actual,
                'variance' => $categoryPlan - $actual,
            ];
        }

        foreach ($factRows as $row) {
            if ($row['type'] !== 'income') {
                continue;
            }
            $byCategory[] = [
                'categoryId' => $row['categoryId'],
                'categoryName' => $row['categoryId'] === null
                    ? self::CATEGORY_NAME_FALLBACK
                    : ($row['categoryName'] ?? self::CATEGORY_NAME_FALLBACK),
                'type' => 'income',
                'plan' => 0,
                'actual' => $row['total'],
                'variance' => 0,
            ];
        }

        usort(
            $byCategory,
            static function (array $a, array $b): int {
                if ($a['type'] !== $b['type']) {
                    return $a['type'] === 'expense' ? -1 : 1;
                }

                return ($a['categoryId'] ?? PHP_INT_MAX) <=> ($b['categoryId'] ?? PHP_INT_MAX);
            },
        );

        $outOfPlan = $budgets === [] ? [] : self::filterOutOfPlan($budgets, $expenses);
        $outOfPlanAmount = 0;
        foreach ($outOfPlan as $row) {
            $outOfPlanAmount += $row['amount'];
        }

        $margin = $income - $expense;

        return new ProjectPlanVsFact(
            from: $from->format('Y-m-d'),
            to: $to->format('Y-m-d'),
            plan: $plan,
            income: $income,
            expense: $expense,
            margin: $margin,
            marginPercent: $income !== 0 ? Rounding::halfUp($margin * 100, $income) : null,
            variance: $plan - $expense,
            outOfPlanAmount: $outOfPlanAmount,
            outOfPlanCount: count($outOfPlan),
            byCategory: $byCategory,
            outOfPlan: $outOfPlan,
        );
    }

    /**
     * План проекта за период (бюджеты проекта, иначе бюджет проекта).
     *
     * @param array{budgetAmount: ?int, startsAt: ?DateTimeImmutable, endsAt: ?DateTimeImmutable} $project
     * @param list<array{limit: int, periodStart: DateTimeImmutable, periodEnd: DateTimeImmutable, categoryId: int|null, categoryName: string|null}> $budgets
     */
    public static function planTotal(
        array $project,
        array $budgets,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): int {
        if ($budgets !== []) {
            return array_sum(self::planByCategory($budgets, $from, $to));
        }

        return self::projectBudgetTotal($project, $from, $to);
    }

    /**
     * План на категорию: Σ пропорциональных бюджетов по категории.
     * Бюджеты без категории в разбивку не входят (они покрывают всё и
     * учтены только в общем плане).
     *
     * @param list<array{limit: int, periodStart: DateTimeImmutable, periodEnd: DateTimeImmutable, categoryId: int|null, categoryName: string|null}> $budgets
     * @return array<int, int> ключ -1 = «Без категории» (для факта без категории)
     */
    private static function planByCategory(array $budgets, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $result = [];
        foreach ($budgets as $budget) {
            $duration = self::inclusiveDays($budget['periodStart'], $budget['periodEnd']);
            if ($duration <= 0) {
                continue;
            }
            $overlap = self::overlapDays(
                $budget['periodStart'],
                $budget['periodEnd'],
                $from,
                $to,
            );
            if ($overlap <= 0) {
                continue;
            }

            $key = $budget['categoryId'] ?? -1;
            $result[$key] = ($result[$key] ?? 0) + Rounding::halfUp($budget['limit'] * $overlap, $duration);
        }

        return $result;
    }

    /**
     * Бюджет проекта с пропорцией к периоду; без дат — весь.
     *
     * @param array{budgetAmount: ?int, startsAt: ?DateTimeImmutable, endsAt: ?DateTimeImmutable} $project
     */
    private static function projectBudgetTotal(
        array $project,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): int {
        $budgetAmount = $project['budgetAmount'];
        if ($budgetAmount === null || $budgetAmount <= 0) {
            return 0;
        }

        $startsAt = $project['startsAt'];
        $endsAt = $project['endsAt'];

        if ($startsAt === null && $endsAt === null) {
            return $budgetAmount;
        }

        // При отсутствии одной из дат длительность проекта принимается
        // условно равной году (как и в TZ: fallback 365 дней).
        $effectiveStart = $startsAt ?? $endsAt->modify('-' . (self::DAYS_IN_PROJECT_YEAR - 1) . ' days');
        $effectiveEnd = $endsAt ?? $startsAt->modify('+' . (self::DAYS_IN_PROJECT_YEAR - 1) . ' days');

        $duration = self::inclusiveDays($effectiveStart, $effectiveEnd);
        if ($duration <= 0) {
            return 0;
        }

        $overlap = self::overlapDays($effectiveStart, $effectiveEnd, $from, $to);
        if ($overlap <= 0) {
            return 0;
        }

        return Rounding::halfUp($budgetAmount * $overlap, $duration);
    }

    /**
     * Расходы вне плана: не покрыты бюджетами проекта. Бюджет без категории
     * покрывает все расходы.
     *
     * @param list<array{limit: int, periodStart: DateTimeImmutable, periodEnd: DateTimeImmutable, categoryId: int|null, categoryName: string|null}> $budgets
     * @param list<array{id: int, date: string, amount: int, categoryId: int|null, categoryName: string|null, description: string|null}> $expenses
     * @return list<array{id: int, date: string, amount: int, categoryId: int|null, categoryName: string|null, description: string|null}>
     */
    private static function filterOutOfPlan(array $budgets, array $expenses): array
    {
        $coversEverything = false;
        $covered = [];
        foreach ($budgets as $budget) {
            if ($budget['categoryId'] === null) {
                $coversEverything = true;
                break;
            }
            $covered[$budget['categoryId']] = true;
        }

        if ($coversEverything) {
            return [];
        }

        $result = [];
        foreach ($expenses as $expense) {
            $categoryId = $expense['categoryId'];
            if ($categoryId !== null && isset($covered[$categoryId])) {
                continue;
            }
            $result[] = $expense;
        }

        return $result;
    }

    /**
     * Дней включительно.
     */
    private static function inclusiveDays(DateTimeImmutable $start, DateTimeImmutable $end): int
    {
        if ($start > $end) {
            return 0;
        }

        return (int) (($end->getTimestamp() - $start->getTimestamp()) / 86400) + 1;
    }

    /**
     * Дней пересечения [startA..endA] и [startB..endB] включительно (0 — пусто).
     */
    private static function overlapDays(
        DateTimeImmutable $startA,
        DateTimeImmutable $endA,
        DateTimeImmutable $startB,
        DateTimeImmutable $endB,
    ): int {
        $start = $startA > $startB ? $startA : $startB;
        $end = $endA < $endB ? $endA : $endB;

        return self::inclusiveDays($start, $end);
    }
}
