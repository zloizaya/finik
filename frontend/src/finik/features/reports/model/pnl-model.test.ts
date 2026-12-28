/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { asKopecks } from '../../../shared/lib/money';
import {
  buildPnlCategoryRows,
  buildPnlCsvLines,
  formatPnlFlow,
  formatPnlMoney,
  formatPnlPercent,
  isUncategorizedSplit,
  pnlSharePercent,
  pnlSplitsTotal,
} from './pnl-model';

const SPLITS = [
  { categoryId: 1, categoryName: 'Аренда', amount: asKopecks(300000) },
  { categoryId: null, categoryName: 'Без категории', amount: asKopecks(100000) },
  { categoryId: 2, categoryName: 'Зарплата', amount: asKopecks(600000) },
];

describe('pnl-model', () => {
  it('formats money with typographic minus and flow signs', () => {
    expect(formatPnlMoney(asKopecks(-123456))).toContain('−');
    expect(formatPnlMoney(asKopecks(-123456))).not.toMatch(/^-/);
    expect(formatPnlFlow(asKopecks(100000), 'income')).toMatch(/^\+/);
    expect(formatPnlFlow(asKopecks(100000), 'expense')).toMatch(/^−/);
    expect(formatPnlPercent(null)).toBe('—');
    expect(formatPnlPercent(-12.34)).toBe('−12,3%');
  });

  it('sums splits and computes shares safely', () => {
    expect(pnlSplitsTotal(SPLITS)).toBe(1000000);
    expect(pnlSharePercent(300000, 1000000)).toBeCloseTo(30, 5);
    expect(pnlSharePercent(0, 0)).toBeNull();
    expect(
      isUncategorizedSplit({ categoryId: null, categoryName: 'Прочее' }),
    ).toBe(true);
    expect(
      isUncategorizedSplit({ categoryId: 1, categoryName: 'Без категории' }),
    ).toBe(true);
    expect(
      isUncategorizedSplit({ categoryId: 1, categoryName: 'Аренда' }),
    ).toBe(false);
  });

  it('sorts category rows by amount, name and share', () => {
    const byAmount = buildPnlCategoryRows(SPLITS, 'amount', 'desc');
    expect(byAmount.map((row) => row.categoryName)).toEqual([
      'Зарплата',
      'Аренда',
      'Без категории',
    ]);
    expect(byAmount[0].sharePercent).toBeCloseTo(60, 5);
    expect(byAmount[2].isUncategorized).toBe(true);

    const byName = buildPnlCategoryRows(SPLITS, 'categoryName', 'asc');
    expect(byName.map((row) => row.categoryName)).toEqual([
      'Аренда',
      'Без категории',
      'Зарплата',
    ]);

    const byShare = buildPnlCategoryRows(SPLITS, 'share', 'asc');
    expect(byShare.map((row) => row.categoryName)).toEqual([
      'Без категории',
      'Аренда',
      'Зарплата',
    ]);
  });

  it('builds CSV with a total row in rubles', () => {
    const rows = buildPnlCategoryRows(SPLITS, 'amount', 'desc');
    const csv = buildPnlCsvLines(rows, pnlSplitsTotal(SPLITS));
    expect(csv[0]).toEqual(['Категория', 'Сумма, RUB', 'Доля, %']);
    expect(csv[1]).toEqual(['Зарплата', '6000,00', '60,0']);
    expect(csv[csv.length - 1]).toEqual(['Итого', '10000,00', '100,0']);
  });
});
