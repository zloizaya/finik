/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type {
  CustomerCohortCell,
  CustomerProfitabilityReport,
  CustomerProfitabilityRow,
} from '../../../entities/customer-analytics';
import { formatKopecks, kopecksToRubles, type Kopecks } from '../../../shared/lib/money';
import { formatDateRu } from '../../../shared/lib/date';

export type CustomerProfitabilitySortField =
  | 'counterpartyName'
  | 'income'
  | 'directExpense'
  | 'margin'
  | 'marginPercent'
  | 'invoiceCount'
  | 'avgInvoiceAmount'
  | 'firstIncomeAt'
  | 'lastIncomeAt'
  | 'lifetimeDays';

export type CustomerCohortSortField =
  | 'cohortMonth'
  | 'month'
  | 'newCustomers'
  | 'activeCustomers'
  | 'retainedCustomers'
  | 'retentionPercent'
  | 'income'
  | 'margin'
  | 'ltv';

export type CustomerSortOrder = 'asc' | 'desc';

const PERCENT_FORMAT = new Intl.NumberFormat('ru-RU', {
  maximumFractionDigits: 1,
});

export function formatCustomerMoney(value: Kopecks, currency = 'RUB'): string {
  return formatKopecks(value, currency).replace(/^-/, '−');
}

export function formatCustomerPercent(value: number | null): string {
  if (value === null) return '—';
  return `${PERCENT_FORMAT.format(value).replace('-', '−')}%`;
}

export function formatCustomerRange(
  page: number,
  perPage: number,
  total: number,
  shownCount: number,
): string {
  if (total <= 0) return 'Показано 0 из 0';
  const start = (Math.max(1, page) - 1) * perPage + 1;
  const end = Math.min(total, start + Math.max(0, shownCount) - 1);
  return `Показано ${start}–${end} из ${total}`;
}

export function formatCustomerMonth(value: string): string {
  return value.slice(0, 7);
}

function compareNullable(
  left: string | number | null,
  right: string | number | null,
  direction: number,
): number {
  if (left === right) return 0;
  if (left === null) return 1;
  if (right === null) return -1;
  if (typeof left === 'number' && typeof right === 'number') {
    return (left - right) * direction;
  }
  return String(left).localeCompare(String(right), 'ru-RU') * direction;
}

export function sortCustomerRows(
  rows: readonly CustomerProfitabilityRow[],
  field: CustomerProfitabilitySortField,
  order: CustomerSortOrder,
): CustomerProfitabilityRow[] {
  const direction = order === 'asc' ? 1 : -1;
  return [...rows].sort((left, right) => {
    const result = compareNullable(left[field] as string | number | null, right[field] as string | number | null, direction);
    return result !== 0 ? result : left.counterpartyId - right.counterpartyId;
  });
}

export function sortCohortCells(
  cells: readonly CustomerCohortCell[],
  field: CustomerCohortSortField = 'cohortMonth',
  order: CustomerSortOrder = 'asc',
): CustomerCohortCell[] {
  const direction = order === 'asc' ? 1 : -1;
  return [...cells].sort((left, right) => {
    const result = compareNullable(left[field], right[field], direction);
    if (result !== 0) return result;
    const byCohort = left.cohortMonth.localeCompare(right.cohortMonth);
    if (byCohort !== 0) return byCohort;
    return left.month.localeCompare(right.month);
  });
}

function rubles(value: Kopecks): string {
  return kopecksToRubles(value).toFixed(2).replace('.', ',');
}

export type CustomerCsvCell = string | number;

export function buildCustomersCsv(
  report: CustomerProfitabilityReport,
  meta: { methodLabel?: string; projectId?: number | null; departmentId?: number | null } = {},
): CustomerCsvCell[][] {
  const lines: CustomerCsvCell[][] = [
    ['Отчёт', 'Рентабельность по контрагентам'],
    [
      'Период',
      `${formatDateRu(report.from)} — ${formatDateRu(report.to)}`,
      'Метод',
      meta.methodLabel ?? '',
      'Проект',
      meta.projectId ?? 'все',
      'Подразделение',
      meta.departmentId ?? 'все',
    ],
    [
      'Контрагент',
      'Доход',
      'Прямые расходы',
      'Маржа',
      'Маржа, %',
      'Оплат',
      'Средний чек',
      'Первая оплата',
      'Последняя оплата',
      'Жизнь, дн.',
      'Валюта',
    ],
  ];
  for (const row of report.byCounterparty) {
    lines.push([
      row.counterpartyName,
      rubles(row.income),
      rubles(row.directExpense),
      rubles(row.margin),
      row.marginPercent === null ? '' : row.marginPercent.toFixed(0),
      row.invoiceCount,
      rubles(row.avgInvoiceAmount),
      row.firstIncomeAt ? formatDateRu(row.firstIncomeAt) : '',
      row.lastIncomeAt ? formatDateRu(row.lastIncomeAt) : '',
      row.lifetimeDays ?? '',
      row.currency,
    ]);
  }
  lines.push([
    'Итого',
    rubles(report.totals.income),
    rubles(report.totals.expense),
    rubles(report.totals.margin),
    report.totals.marginPercent === null ? '' : report.totals.marginPercent.toFixed(0),
    '',
    '',
    '',
    '',
    '',
    `Клиентов: ${report.totals.customers}`,
  ]);
  return lines;
}

export function buildCohortsCsv(report: {
  from: string;
  to: string;
  baseCurrency: string;
  cohorts: readonly CustomerCohortCell[];
}): CustomerCsvCell[][] {
  const lines: CustomerCsvCell[][] = [
    ['Отчёт', 'Когорты и LTV'],
    ['Период', `${formatDateRu(report.from)} — ${formatDateRu(report.to)}`, 'Валюта', report.baseCurrency],
    [
      'Когорта',
      'Месяц',
      'Новых',
      'Активных',
      'С поступлениями',
      'Retention, %',
      'Доход',
      'Маржа',
      'LTV',
    ],
  ];
  const ordered = sortCohortCells(report.cohorts);
  for (const cell of ordered) {
    lines.push([
      formatCustomerMonth(cell.cohortMonth),
      formatCustomerMonth(cell.month),
      cell.newCustomers,
      cell.activeCustomers,
      cell.retainedCustomers,
      cell.retentionPercent,
      rubles(cell.income),
      rubles(cell.margin),
      rubles(cell.ltv),
    ]);
  }
  return lines;
}

export const CUSTOMER_FORMULA_HINTS = {
  directExpense: 'Прямые расходы — расходы, отнесённые к контрагенту в операциях за период. Косвенные расходы здесь не распределяются.',
  margin: 'Маржа = доходы − прямые расходы по контрагенту.',
  marginPercent: 'Маржа, % = маржа / доходы × 100%. Если доходов за период не было, процент не рассчитывается.',
  retention: 'Retention = клиенты с поступлениями в месяце / новые клиенты когорты × 100%.',
  ltv: 'LTV = маржа когорты за окно наблюдения / число клиентов когорты.',
} as const;
