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

export interface ReportPeriod {
  from: string;
  to: string;
}

export interface CategorySplit {
  categoryId: number | null;
  categoryName: string;
  amount: Kopecks;
}

/** GET /reports/income-statement */
export interface IncomeStatement {
  period: ReportPeriod;
  income: Kopecks;
  expense: Kopecks;
  profit: Kopecks;
  incomeByCategory: CategorySplit[];
  expenseByCategory: CategorySplit[];
}

/** GET /reports/cash-flow */
export interface CashFlow {
  period: ReportPeriod;
  operating: Kopecks;
  investing: Kopecks;
  financing: Kopecks;
  netChange: Kopecks;
}

/** GET /reports/balance-sheet */
export interface BalanceSheet {
  asOf: string;
  assets: Kopecks;
  liabilities: Kopecks;
  equity: Kopecks;
  wallets: BalanceSheetWallet[];
}

export interface BalanceSheetWallet {
  id: number;
  name: string;
  currency: string;
  balance: Kopecks;
}

/** IBAN-бакеты просрочки: дни 0-30 / 31-60 / 61-90 / 90+. */
export interface ArApBuckets {
  d0_30: Kopecks;
  d31_60: Kopecks;
  d61_90: Kopecks;
  d90plus: Kopecks;
}

export type ArApKind = 'receivable' | 'payable';

/** Строка разбивки Дебиторки/Кредиторки по контрагенту. */
export interface ArApCounterpartyRow {
  counterpartyId: number;
  counterpartyName: string;
  amount: Kopecks;
  overdueAmount: Kopecks;
  buckets: ArApBuckets;
}

/** GET /reports/receivables и GET /reports/payables. */
export interface ArApReport {
  asOf: string;
  kind: ArApKind;
  total: Kopecks;
  byCounterparty: ArApCounterpartyRow[];
}

export function arApFromApi(raw: {
  asOf: string;
  kind: ArApKind;
  total: number;
  byCounterparty: {
    counterpartyId: number;
    counterpartyName: string;
    amount: number;
    overdueAmount: number;
    buckets: { d0_30: number; d31_60: number; d61_90: number; d90plus: number };
  }[];
}): ArApReport {
  return {
    asOf: raw.asOf,
    kind: raw.kind,
    total: asKopecks(raw.total),
    byCounterparty: raw.byCounterparty.map((row) => ({
      counterpartyId: row.counterpartyId,
      counterpartyName: row.counterpartyName,
      amount: asKopecks(row.amount),
      overdueAmount: asKopecks(row.overdueAmount),
      buckets: {
        d0_30: asKopecks(row.buckets.d0_30),
        d31_60: asKopecks(row.buckets.d31_60),
        d61_90: asKopecks(row.buckets.d61_90),
        d90plus: asKopecks(row.buckets.d90plus),
      },
    })),
  };
}

function splitFromApi(raw: { categoryId: number | null; categoryName: string; amount: number }): CategorySplit {
  return { categoryId: raw.categoryId, categoryName: raw.categoryName, amount: asKopecks(raw.amount) };
}

export function incomeStatementFromApi(raw: {
  period: ReportPeriod;
  income: number;
  expense: number;
  profit: number;
  incomeByCategory: { categoryId: number | null; categoryName: string; amount: number }[];
  expenseByCategory: { categoryId: number | null; categoryName: string; amount: number }[];
}): IncomeStatement {
  return {
    period: raw.period,
    income: asKopecks(raw.income),
    expense: asKopecks(raw.expense),
    profit: asKopecks(raw.profit),
    incomeByCategory: raw.incomeByCategory.map(splitFromApi),
    expenseByCategory: raw.expenseByCategory.map(splitFromApi),
  };
}

export function cashFlowFromApi(raw: {
  period: ReportPeriod;
  operating: number;
  investing: number;
  financing: number;
  netChange: number;
}): CashFlow {
  return {
    period: raw.period,
    operating: asKopecks(raw.operating),
    investing: asKopecks(raw.investing),
    financing: asKopecks(raw.financing),
    netChange: asKopecks(raw.netChange),
  };
}

export function balanceSheetFromApi(raw: {
  asOf: string;
  assets: number;
  liabilities: number;
  equity: number;
  wallets: { id: number; name: string; currency: string; balance: number }[];
}): BalanceSheet {
  return {
    asOf: raw.asOf,
    assets: asKopecks(raw.assets),
    liabilities: asKopecks(raw.liabilities),
    equity: asKopecks(raw.equity),
    wallets: raw.wallets.map((w) => ({
      id: w.id,
      name: w.name,
      currency: w.currency,
      balance: asKopecks(w.balance),
    })),
  };
}
