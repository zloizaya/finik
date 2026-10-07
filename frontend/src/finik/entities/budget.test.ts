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

import { describe, expect, it } from 'vitest';
import { budgetFromApi, budgetUsageFromApi, planVsFactFromApi } from './budget';

describe('budgetFromApi', () => {
  it('converts limit/planAmount to kopecks and keeps null plan', () => {
    const budget = budgetFromApi({
      id: 5,
      limit: 500000,
      periodStart: '2026-10-01',
      periodEnd: '2026-10-31',
      thresholdPercent: 80,
      planAmount: 450000,
      categoryId: 9,
      categoryName: 'Аренда',
      categoryType: 'expense',
      projectId: 3,
    });

    expect(budget.limit).toBe(500000);
    expect(budget.planAmount).toBe(450000);
    expect(budget.periodStart).toBe('2026-10-01');
    expect(budget.categoryType).toBe('expense');
  });

  it('keeps a missing plan as null (not 0)', () => {
    const budget = budgetFromApi({
      id: 6,
      limit: 100000,
      periodStart: '2026-10-01',
      periodEnd: '2026-10-31',
      thresholdPercent: 90,
      planAmount: null,
      categoryId: null,
      categoryName: null,
      categoryType: null,
      projectId: null,
    });

    expect(budget.planAmount).toBeNull();
    expect(budget.categoryId).toBeNull();
  });
});

describe('budgetUsageFromApi', () => {
  it('converts spent/limit to kopecks and keeps threshold flags', () => {
    const usage = budgetUsageFromApi({
      spent: 400000,
      limit: 500000,
      percent: 80,
      thresholdPercent: 80,
      thresholdExceeded: true,
    });

    expect(usage).toEqual({
      spent: 400000,
      limit: 500000,
      percent: 80,
      thresholdPercent: 80,
      thresholdExceeded: true,
    });
  });
});

describe('planVsFactFromApi', () => {
  it('converts planned/actual/variance to kopecks and keeps periods', () => {
    const report = planVsFactFromApi({
      planned: 500000,
      actual: 450000,
      variance: 50000,
      variancePercent: 10,
      byPeriod: [
        {
          periodStart: '2026-10-01',
          periodEnd: '2026-10-31',
          planned: 500000,
          actual: 450000,
          variance: 50000,
          variancePercent: 10,
        },
      ],
    });

    expect(report.planned).toBe(500000);
    expect(report.variance).toBe(50000);
    expect(report.byPeriod).toHaveLength(1);
    expect(report.byPeriod[0]?.periodStart).toBe('2026-10-01');
    expect(report.byPeriod[0]?.periodEnd).toBe('2026-10-31');
    expect(report.byPeriod[0]?.actual).toBe(450000);
  });
});
