/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CategorySplit, IncomeStatementMethodology } from '../../../entities/report';
import { formatKopecks, kopecksToRubles, type Kopecks } from '../../../shared/lib/money';

export type PnlSplitSortField = 'categoryName' | 'amount' | 'share';
export type PnlSortOrder = 'asc' | 'desc';

export interface PnlCategoryRow extends CategorySplit {
  sharePercent: number | null;
  isUncategorized: boolean;
}

const RU_NUMBER_ONE_DECIMAL = new Intl.NumberFormat('ru-RU', {
  minimumFractionDigits: 1,
  maximumFractionDigits: 1,
});

/** Форматирует сумму в рублях, заменяя дефис на типографский минус. */
export function formatPnlMoney(kopecks: Kopecks): string {
  return formatKopecks(kopecks).replace(/^-/, '−');
}

/** Доходы показываем с «+», расходы — с «−». */
export function formatPnlFlow(kopecks: Kopecks, kind: 'income' | 'expense'): string {
  if (kind === 'income') {
    return kopecks >= 0 ? `+${formatPnlMoney(kopecks)}` : formatPnlMoney(kopecks);
  }
  return kopecks >= 0 ? `−${formatPnlMoney(kopecks)}` : formatPnlMoney(kopecks);
}

export function formatPnlPercent(value: number | null): string {
  if (value === null) return '—';
  return `${RU_NUMBER_ONE_DECIMAL.format(value).replace('-', '−')}%`;
}

export function isUncategorizedSplit(split: Pick<CategorySplit, 'categoryId' | 'categoryName'>): boolean {
  return (
    split.categoryId === null ||
    split.categoryName.trim().toLocaleLowerCase('ru-RU') === 'без категории'
  );
}

export function pnlSplitsTotal(splits: readonly CategorySplit[]): Kopecks {
  return splits.reduce((sum, split) => sum + split.amount, 0) as Kopecks;
}

export function pnlSharePercent(amount: number, total: number): number | null {
  if (total === 0) return null;
  return (amount / total) * 100;
}

export function buildPnlCategoryRows(
  splits: readonly CategorySplit[],
  field: PnlSplitSortField = 'amount',
  order: PnlSortOrder = 'desc',
): PnlCategoryRow[] {
  const total = pnlSplitsTotal(splits);
  const rows: PnlCategoryRow[] = splits.map((split) => ({
    ...split,
    sharePercent: pnlSharePercent(split.amount, total),
    isUncategorized: isUncategorizedSplit(split),
  }));

  const direction = order === 'asc' ? 1 : -1;
  rows.sort((left, right) => {
    let result = 0;
    if (field === 'categoryName') {
      result = left.categoryName.localeCompare(right.categoryName, 'ru-RU');
    } else {
      const leftValue = field === 'share' ? (left.sharePercent ?? 0) : left.amount;
      const rightValue = field === 'share' ? (right.sharePercent ?? 0) : right.amount;
      result = leftValue - rightValue;
    }
    if (result === 0) {
      result = left.categoryName.localeCompare(right.categoryName, 'ru-RU');
    }
    if (result === 0) {
      result = (left.categoryId ?? Number.MAX_SAFE_INTEGER) - (right.categoryId ?? Number.MAX_SAFE_INTEGER);
    }
    return result * direction;
  });

  return rows;
}

export type PnlCsvCell = string | number;

/** Строки CSV для категорийной таблицы доходов/расходов (суммы в рублях). */
export function buildPnlCsvLines(
  rows: readonly PnlCategoryRow[],
  total: Kopecks,
): PnlCsvCell[][] {
  const toRubles = (value: Kopecks): string => kopecksToRubles(value).toFixed(2).replace('.', ',');
  const lines: PnlCsvCell[][] = [['Категория', 'Сумма, RUB', 'Доля, %']];
  for (const row of rows) {
    lines.push([
      row.categoryName,
      toRubles(row.amount),
      row.sharePercent === null ? '' : row.sharePercent.toFixed(1).replace('.', ','),
    ]);
  }
  lines.push(['Итого', toRubles(total), total === 0 ? '0,0' : '100,0']);
  return lines;
}

export function pnlMethodologyLines(
  method: 'cash' | 'accrual',
  methodology?: IncomeStatementMethodology,
): string[] {
  const methodLine =
    method === 'cash'
      ? 'Метод учёта: кассовый — доходы и расходы учитываются по факту движения денег.'
      : 'Метод учёта: начисленный — доходы и расходы учитываются по документам периода.';
  const lines = [
    methodLine,
    'Доходы — поступления по категориям доходов; расходы — затраты по категориям расходов.',
    'Прибыль = доходы − расходы.',
    'EBITDA = прибыль + амортизация + налоги.',
    'EBITDA margin = EBITDA / доходы × 100%.',
  ];
  if (methodology) {
    lines.push(
      `В расчёте EBITDA: амортизация ${methodology.amortizationIncluded ? 'включена' : 'не включена'}, налоги ${methodology.taxesIncluded ? 'включены' : 'не включены'} (база: ${methodology.taxesBasis === 'cash' ? 'кассовый метод' : methodology.taxesBasis}), проценты ${methodology.interestsIncluded ? 'включены' : 'не включены'}.`,
    );
  }
  return lines;
}

export const PNL_FORMULA_HINTS = {
  income: 'Доходы за выбранный период по данным отчёта о прибылях и убытках.',
  expense: 'Расходы за выбранный период по данным отчёта о прибылях и убытках.',
  profit: 'Прибыль = доходы − расходы.',
  ebitda: 'EBITDA = прибыль + амортизация + налоги.',
  ebitdaMargin: 'EBITDA margin = EBITDA / доходы × 100%.',
} as const;

export const PNL_NEGATIVE_HINTS = {
  profit: 'Отрицательная прибыль — убыток: расходы превысили доходы за период.',
  ebitda: 'Отрицательная EBITDA: прибыль с учётом амортизации и налогов ниже нуля.',
  ebitdaMargin: 'Отрицательная рентабельность EBITDA: маржа ниже нуля.',
} as const;
