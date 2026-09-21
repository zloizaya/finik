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
  categoryId: number | null;
  categoryName: string | null;
  categoryType: string | null;
}

export function budgetFromApi(raw: {
  id: number;
  limit: number;
  periodStart: string;
  periodEnd: string;
  thresholdPercent: number;
  categoryId: number | null;
  categoryName: string | null;
  categoryType: string | null;
}): Budget {
  return {
    id: raw.id,
    limit: asKopecks(raw.limit),
    periodStart: raw.periodStart,
    periodEnd: raw.periodEnd,
    thresholdPercent: raw.thresholdPercent,
    categoryId: raw.categoryId,
    categoryName: raw.categoryName,
    categoryType: raw.categoryType,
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
