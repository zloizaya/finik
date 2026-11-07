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

import { asKopecks, type Kopecks } from '../shared/lib/money';

/** Budget entity (GET /budgets). `limit` is kopecks. */
export interface Budget {
  id: number;
  limit: Kopecks;
  /** Y-m-d */
  periodStart: string;
  /** Y-m-d */
  periodEnd: string;
  thresholdPercent: number;
  /** Дефолтный месячный план в копейках или null. */
  planAmount: Kopecks | null;
  categoryId: number | null;
  categoryName: string | null;
  categoryType: string | null;
  projectId: number | null;
  departmentId: number | null;
  departmentName: string | null;
}

export function budgetFromApi(raw: {
  id: number;
  limit: number;
  periodStart: string;
  periodEnd: string;
  thresholdPercent: number;
  planAmount: number | null;
  categoryId: number | null;
  categoryName: string | null;
  categoryType: string | null;
  projectId: number | null;
  departmentId?: number | null;
  departmentName?: string | null;
}): Budget {
  return {
    id: raw.id,
    limit: asKopecks(raw.limit),
    periodStart: raw.periodStart,
    periodEnd: raw.periodEnd,
    thresholdPercent: raw.thresholdPercent,
    planAmount: raw.planAmount === null ? null : asKopecks(raw.planAmount),
    categoryId: raw.categoryId,
    categoryName: raw.categoryName,
    categoryType: raw.categoryType,
    projectId: raw.projectId,
    departmentId: raw.departmentId ?? null,
    departmentName: raw.departmentName ?? null,
  };
}

/** Периодический план бюджета (GET /budgets/{id}/plan). */
export interface BudgetPlan {
  id: number;
  budgetId: number;
  /** Y-m-d */
  periodStart: string;
  /** Y-m-d */
  periodEnd: string;
  amount: Kopecks;
}

/** Полный план бюджета: дефолтный месячный + периодические планы. */
export interface BudgetPlanInfo {
  planAmount: Kopecks | null;
  plans: BudgetPlan[];
}

export function budgetPlanInfoFromApi(raw: {
  planAmount: number | null;
  plans: Array<{
    id: number;
    budgetId: number;
    periodStart: string;
    periodEnd: string;
    amount: number;
  }>;
}): BudgetPlanInfo {
  return {
    planAmount: raw.planAmount === null ? null : asKopecks(raw.planAmount),
    plans: raw.plans.map((plan) => ({
      id: plan.id,
      budgetId: plan.budgetId,
      periodStart: plan.periodStart,
      periodEnd: plan.periodEnd,
      amount: asKopecks(plan.amount),
    })),
  };
}

/** План-факт бюджета по месяцам (GET /budgets/{id}/plan-vs-fact). */
export interface PlanVsFactRow {
  /** Y-m-d */
  periodStart: string;
  /** Y-m-d */
  periodEnd: string;
  planned: Kopecks;
  actual: Kopecks;
  variance: Kopecks;
  variancePercent: number | null;
}

export interface PlanVsFact {
  planned: Kopecks;
  actual: Kopecks;
  variance: Kopecks;
  variancePercent: number | null;
  byPeriod: PlanVsFactRow[];
}

export function planVsFactFromApi(raw: {
  planned: number;
  actual: number;
  variance: number;
  variancePercent: number | null;
  byPeriod: Array<{
    periodStart: string;
    periodEnd: string;
    planned: number;
    actual: number;
    variance: number;
    variancePercent: number | null;
  }>;
}): PlanVsFact {
  return {
    planned: asKopecks(raw.planned),
    actual: asKopecks(raw.actual),
    variance: asKopecks(raw.variance),
    variancePercent: raw.variancePercent,
    byPeriod: raw.byPeriod.map((row) => ({
      periodStart: row.periodStart,
      periodEnd: row.periodEnd,
      planned: asKopecks(row.planned),
      actual: asKopecks(row.actual),
      variance: asKopecks(row.variance),
      variancePercent: row.variancePercent,
    })),
  };
}

/** Budget usage (GET /budgets/{id}/usage). */
export interface BudgetUsage {
  spent: Kopecks;
  limit: Kopecks;
  percent: number;
  thresholdPercent: number;
  thresholdExceeded: boolean;
}

export function budgetUsageFromApi(raw: {
  spent: number;
  limit: number;
  percent: number;
  thresholdPercent: number;
  thresholdExceeded: boolean;
}): BudgetUsage {
  return {
    spent: asKopecks(raw.spent),
    limit: asKopecks(raw.limit),
    percent: raw.percent,
    thresholdPercent: raw.thresholdPercent,
    thresholdExceeded: raw.thresholdExceeded,
  };
}
