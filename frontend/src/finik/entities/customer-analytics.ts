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
import { warningsFromApi, type ReportWarning } from './report';

/** Методология отчёта: считаются только прямые расходы по контрагенту. */
export type CustomerAnalyticsMethodology = 'direct_costs_only';

/** Строка рентабельности одного контрагента (GET /reports/customer-profitability). */
export interface CustomerProfitabilityRow {
  counterpartyId: number;
  counterpartyName: string;
  income: Kopecks;
  directExpense: Kopecks;
  margin: Kopecks;
  /** Целые проценты; null, когда доход за период равен нулю. */
  marginPercent: number | null;
  invoiceCount: number;
  avgInvoiceAmount: Kopecks;
  /** Y-m-d первой поступившей оплаты за период. */
  firstIncomeAt: string | null;
  lastIncomeAt: string | null;
  /** Дней между первой и последней оплатой включительно. */
  lifetimeDays: number | null;
  currency: string;
  /** Причина неполной конвертации суммы (нет курса), иначе null. */
  warning: string | null;
}

export interface CustomerProfitabilityTotals {
  income: Kopecks;
  expense: Kopecks;
  margin: Kopecks;
  marginPercent: number | null;
  customers: number;
}

export interface CustomerProfitabilityReport {
  from: string;
  to: string;
  baseCurrency: string;
  methodology: CustomerAnalyticsMethodology;
  totals: CustomerProfitabilityTotals;
  byCounterparty: CustomerProfitabilityRow[];
  warnings: ReportWarning[];
}

/** Ячейка когортной матрицы: когорта × месяц наблюдения. */
export interface CustomerCohortCell {
  /** Месяц первой оплаты, Y-m-01. */
  cohortMonth: string;
  /** Месяц наблюдения, Y-m-01. */
  month: string;
  newCustomers: number;
  activeCustomers: number;
  retainedCustomers: number;
  /** Целые проценты: retained / new. */
  retentionPercent: number;
  income: Kopecks;
  margin: Kopecks;
  /** LTV когорты: маржа за окно / число клиентов когорты. */
  ltv: Kopecks;
}

export interface CustomerCohortReport {
  from: string;
  to: string;
  baseCurrency: string;
  /** Месяцы окна наблюдения, Y-m-01, по возрастанию. */
  months: string[];
  cohorts: CustomerCohortCell[];
  warnings: ReportWarning[];
}

/** GET /reports/customer-profitability */
export function customerProfitabilityFromApi(raw: {
  from: string;
  to: string;
  baseCurrency: string;
  methodology: string;
  totals: {
    income: number;
    expense: number;
    margin: number;
    marginPercent: number | null;
    customers: number;
  };
  byCounterparty: Array<{
    counterpartyId: number;
    counterpartyName: string;
    income: number;
    directExpense: number;
    margin: number;
    marginPercent: number | null;
    invoiceCount: number;
    avgInvoiceAmount: number;
    firstIncomeAt: string | null;
    lastIncomeAt: string | null;
    lifetimeDays: number | null;
    currency: string;
    warning: string | null;
  }>;
  warnings?: Parameters<typeof warningsFromApi>[0];
  page?: number;
  perPage?: number;
  total?: number;
  pages?: number;
}): CustomerProfitabilityReport & {
  page: number;
  perPage: number;
  total: number;
  pages: number;
} {
  return {
    from: raw.from,
    to: raw.to,
    baseCurrency: raw.baseCurrency,
    methodology: raw.methodology as CustomerAnalyticsMethodology,
    totals: {
      income: asKopecks(raw.totals.income),
      expense: asKopecks(raw.totals.expense),
      margin: asKopecks(raw.totals.margin),
      marginPercent: raw.totals.marginPercent,
      customers: raw.totals.customers,
    },
    byCounterparty: raw.byCounterparty.map((row) => ({
      counterpartyId: row.counterpartyId,
      counterpartyName: row.counterpartyName,
      income: asKopecks(row.income),
      directExpense: asKopecks(row.directExpense),
      margin: asKopecks(row.margin),
      marginPercent: row.marginPercent,
      invoiceCount: row.invoiceCount,
      avgInvoiceAmount: asKopecks(row.avgInvoiceAmount),
      firstIncomeAt: row.firstIncomeAt,
      lastIncomeAt: row.lastIncomeAt,
      lifetimeDays: row.lifetimeDays,
      currency: row.currency,
      warning: row.warning,
    })),
    warnings: warningsFromApi(raw.warnings),
    page: raw.page ?? 1,
    perPage: raw.perPage ?? 50,
    total: raw.total ?? 0,
    pages: raw.pages ?? 0,
  };
}

/** GET /reports/customer-cohorts */
export function customerCohortsFromApi(raw: {
  from: string;
  to: string;
  baseCurrency: string;
  months: string[];
  cohorts: Array<{
    cohortMonth: string;
    month: string;
    newCustomers: number;
    activeCustomers: number;
    retainedCustomers: number;
    retentionPercent: number;
    income: number;
    margin: number;
    ltv: number;
  }>;
  warnings?: Parameters<typeof warningsFromApi>[0];
}): CustomerCohortReport {
  return {
    from: raw.from,
    to: raw.to,
    baseCurrency: raw.baseCurrency,
    months: raw.months,
    cohorts: raw.cohorts.map((cell) => ({
      cohortMonth: cell.cohortMonth,
      month: cell.month,
      newCustomers: cell.newCustomers,
      activeCustomers: cell.activeCustomers,
      retainedCustomers: cell.retainedCustomers,
      retentionPercent: cell.retentionPercent,
      income: asKopecks(cell.income),
      margin: asKopecks(cell.margin),
      ltv: asKopecks(cell.ltv),
    })),
    warnings: warningsFromApi(raw.warnings),
  };
}
