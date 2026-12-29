/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { asKopecks } from '../../../shared/lib/money';
import type { CustomerCohortCell, CustomerProfitabilityReport } from '../../../entities/customer-analytics';
import {
  buildCohortsCsv,
  buildCustomersCsv,
  formatCustomerMoney,
  formatCustomerPercent,
  formatCustomerRange,
  sortCohortCells,
  sortCustomerRows,
} from './customers-model';

const ROWS = [
  {
    counterpartyId: 1,
    counterpartyName: 'ООО Ромашка',
    income: asKopecks(100000),
    directExpense: asKopecks(50000),
    margin: asKopecks(50000),
    marginPercent: 50,
    invoiceCount: 2,
    avgInvoiceAmount: asKopecks(50000),
    firstIncomeAt: '2026-03-01',
    lastIncomeAt: '2026-03-20',
    lifetimeDays: 19,
    currency: 'RUB',
    warning: null,
  },
  {
    counterpartyId: 2,
    counterpartyName: 'ООО Убыток',
    income: asKopecks(10000),
    directExpense: asKopecks(40000),
    margin: asKopecks(-30000),
    marginPercent: -300,
    invoiceCount: 1,
    avgInvoiceAmount: asKopecks(10000),
    firstIncomeAt: '2026-03-02',
    lastIncomeAt: '2026-03-02',
    lifetimeDays: 1,
    currency: 'USD',
    warning: 'Нет курса',
  },
  {
    counterpartyId: 3,
    counterpartyName: 'ИП Нет дохода',
    income: asKopecks(0),
    directExpense: asKopecks(0),
    margin: asKopecks(0),
    marginPercent: null,
    invoiceCount: 0,
    avgInvoiceAmount: asKopecks(0),
    firstIncomeAt: null,
    lastIncomeAt: null,
    lifetimeDays: null,
    currency: 'RUB',
    warning: null,
  },
];

const REPORT = {
  from: '2026-03-01',
  to: '2026-03-31',
  baseCurrency: 'RUB',
  methodology: 'direct_costs_only',
  totals: { income: 110000, expense: 90000, margin: 20000, marginPercent: 18.2, customers: 3 },
  byCounterparty: ROWS,
  warnings: [],
  page: 1,
  perPage: 50,
  total: 3,
  pages: 1,
} as unknown as CustomerProfitabilityReport;

const COHORTS: CustomerCohortCell[] = [
  { cohortMonth: '2026-02-01', month: '2026-03-01', newCustomers: 3, activeCustomers: 2, retainedCustomers: 1, retentionPercent: 33.3, income: asKopecks(50000), margin: asKopecks(20000), ltv: asKopecks(16667) },
  { cohortMonth: '2026-01-01', month: '2026-02-01', newCustomers: 5, activeCustomers: 4, retainedCustomers: 2, retentionPercent: 40, income: asKopecks(80000), margin: asKopecks(30000), ltv: asKopecks(16000) },
];

describe('customers-model', () => {
  it('formats money, percents and pagination range', () => {
    expect(formatCustomerMoney(asKopecks(-123450), 'RUB')).toMatch(/^−/);
    expect(formatCustomerMoney(asKopecks(123450), 'RUB')).toContain('₽');
    expect(formatCustomerPercent(-12.345)).toBe('−12,3%');
    expect(formatCustomerPercent(33.3)).toBe('33,3%');
    expect(formatCustomerPercent(null)).toBe('—');
    expect(formatCustomerRange(2, 20, 55, 20)).toBe('Показано 21–40 из 55');
    expect(formatCustomerRange(1, 20, 0, 0)).toBe('Показано 0 из 0');
  });

  it('sorts profitability rows and keeps nullable values at the end', () => {
    const byMargin = sortCustomerRows(ROWS, 'margin', 'desc').map((r) => r.counterpartyId);
    expect(byMargin).toEqual([1, 3, 2]);
    const byPercent = sortCustomerRows(ROWS, 'marginPercent', 'asc').map((r) => r.counterpartyId);
    expect(byPercent[0]).toBe(2);
    expect(byPercent[byPercent.length - 1]).toBe(3);
  });

  it('sorts cohort cells and builds CSV exports', () => {
    const sorted = sortCohortCells(COHORTS, 'cohortMonth', 'asc');
    expect(sorted.map((c) => c.cohortMonth)).toEqual(['2026-01-01', '2026-02-01']);
    const csv = buildCustomersCsv(REPORT, { methodLabel: 'Кассовый', projectId: 5, departmentId: null });
    expect(csv.some((line) => line[0] === 'Период')).toBe(true);
    expect(csv.some((line) => line[0] === 'Итого')).toBe(true);
    expect(csv.find((line) => line[0] === 'Контрагент')?.[0]).toBe('Контрагент');
    const cohortCsv = buildCohortsCsv({ from: '2026-01-01', to: '2026-03-31', baseCurrency: 'RUB', cohorts: COHORTS });
    expect(cohortCsv.some((line) => line[0] === 'Когорта')).toBe(true);
    expect(cohortCsv.length).toBeGreaterThanOrEqual(4);
  });
});
