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

export type TrialBalanceRowType = 'income' | 'expense';

export interface TrialBalanceRow {
  categoryId: number;
  categoryName: string;
  type: TrialBalanceRowType;
  openingBalance: Kopecks;
  debit: Kopecks;
  credit: Kopecks;
  closingBalance: Kopecks;
}

export interface TrialBalanceMethodology {
  transfersExcluded: boolean;
  dividendsAsExpense: boolean;
  openingBeforeFrom: boolean;
  openingRateDate: string;
  turnoverRateDate: string;
  closingComputedAs: string;
}

export interface TrialBalance {
  asOf: string;
  from: string;
  to: string;
  baseCurrency: string;
  rows: TrialBalanceRow[];
  warnings: ReportWarning[];
  methodology: TrialBalanceMethodology;
}

export interface AccountCardEntry {
  transactionId: number;
  date: string;
  type: TrialBalanceRowType;
  amount: Kopecks;
  currency: string;
  originalAmount: Kopecks;
  description: string | null;
  counterpartyName: string | null;
  runningBalance: Kopecks;
}

export interface AccountCard {
  categoryId: number;
  categoryName: string;
  type: TrialBalanceRowType;
  openingBalance: Kopecks;
  entries: AccountCardEntry[];
  closingBalance: Kopecks;
  warnings: ReportWarning[];
}

interface TrialBalanceRowRaw {
  categoryId: number;
  categoryName: string;
  type: string;
  openingBalance: number;
  debit: number;
  credit: number;
  closingBalance: number;
}

interface TrialBalanceRaw {
  asOf: string;
  from: string;
  to: string;
  baseCurrency: string;
  rows: TrialBalanceRowRaw[];
  warnings?: Parameters<typeof warningsFromApi>[0];
  methodology?: Partial<TrialBalanceMethodology>;
}

interface AccountCardEntryRaw {
  transactionId: number;
  date: string;
  type: string;
  amount: number;
  currency: string;
  originalAmount: number;
  description: string | null;
  counterpartyName: string | null;
  runningBalance: number;
}

interface AccountCardRaw {
  categoryId: number;
  categoryName: string;
  type: string;
  openingBalance: number;
  entries: AccountCardEntryRaw[];
  closingBalance: number;
  warnings?: Parameters<typeof warningsFromApi>[0];
}

function rowType(value: string): TrialBalanceRowType {
  return value === 'income' ? 'income' : 'expense';
}

export function trialBalanceFromApi(raw: TrialBalanceRaw): TrialBalance {
  return {
    asOf: raw.asOf,
    from: raw.from,
    to: raw.to,
    baseCurrency: raw.baseCurrency,
    rows: raw.rows.map((row) => ({
      categoryId: row.categoryId,
      categoryName: row.categoryName,
      type: rowType(row.type),
      openingBalance: asKopecks(row.openingBalance),
      debit: asKopecks(row.debit),
      credit: asKopecks(row.credit),
      closingBalance: asKopecks(row.closingBalance),
    })),
    warnings: warningsFromApi(raw.warnings),
    methodology: {
      transfersExcluded: raw.methodology?.transfersExcluded ?? true,
      dividendsAsExpense: raw.methodology?.dividendsAsExpense ?? true,
      openingBeforeFrom: raw.methodology?.openingBeforeFrom ?? true,
      openingRateDate: raw.methodology?.openingRateDate ?? 'from-1',
      turnoverRateDate: raw.methodology?.turnoverRateDate ?? 'to',
      closingComputedAs: raw.methodology?.closingComputedAs ?? 'opening+debit-credit',
    },
  };
}

export function accountCardFromApi(raw: AccountCardRaw): AccountCard {
  return {
    categoryId: raw.categoryId,
    categoryName: raw.categoryName,
    type: rowType(raw.type),
    openingBalance: asKopecks(raw.openingBalance),
    entries: raw.entries.map((entry) => ({
      transactionId: entry.transactionId,
      date: entry.date,
      type: rowType(entry.type),
      amount: asKopecks(entry.amount),
      currency: entry.currency,
      originalAmount: asKopecks(entry.originalAmount),
      description: entry.description,
      counterpartyName: entry.counterpartyName,
      runningBalance: asKopecks(entry.runningBalance),
    })),
    closingBalance: asKopecks(raw.closingBalance),
    warnings: warningsFromApi(raw.warnings),
  };
}
