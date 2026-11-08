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

/** Fund entity (GET /funds). All amounts are kopecks. */
export interface Fund {
  id: number;
  name: string;
  description: string | null;
  targetAmount: Kopecks | null;
  walletId: number | null;
  walletName: string | null;
  walletCurrency: string | null;
  legalEntityId: number | null;
  legalEntityName: string | null;
  isActive: boolean;
  sortOrder: number;
  currency: string;
  balance: Kopecks;
  progressPercent: number | null;
  createdAt: string;
  updatedAt: string | null;
}

export function fundFromApi(raw: {
  id: number;
  name: string;
  description: string | null;
  targetAmount: number | null;
  walletId: number | null;
  walletName: string | null;
  walletCurrency: string | null;
  legalEntityId: number | null;
  legalEntityName: string | null;
  isActive: boolean;
  sortOrder: number;
  currency: string;
  balance: number;
  progressPercent: number | null;
  createdAt: string;
  updatedAt: string | null;
}): Fund {
  return {
    id: raw.id,
    name: raw.name,
    description: raw.description,
    targetAmount: raw.targetAmount === null ? null : asKopecks(raw.targetAmount),
    walletId: raw.walletId,
    walletName: raw.walletName,
    walletCurrency: raw.walletCurrency,
    legalEntityId: raw.legalEntityId,
    legalEntityName: raw.legalEntityName,
    isActive: raw.isActive,
    sortOrder: raw.sortOrder,
    currency: raw.currency,
    balance: asKopecks(raw.balance),
    progressPercent: raw.progressPercent,
    createdAt: raw.createdAt,
    updatedAt: raw.updatedAt,
  };
}

/** Fund allocation (GET /funds/{id}/allocations). Negative amount = withdrawal. */
export interface FundAllocation {
  id: number;
  fundId: number;
  /** Y-m-d */
  date: string;
  amount: Kopecks;
  description: string | null;
  createdBy: number | null;
  createdByName: string | null;
  createdAt: string;
}

export function fundAllocationFromApi(raw: {
  id: number;
  fundId: number;
  date: string;
  amount: number;
  description: string | null;
  createdBy: number | null;
  createdByName: string | null;
  createdAt: string;
}): FundAllocation {
  return {
    id: raw.id,
    fundId: raw.fundId,
    date: raw.date,
    amount: asKopecks(raw.amount),
    description: raw.description,
    createdBy: raw.createdBy,
    createdByName: raw.createdByName,
    createdAt: raw.createdAt,
  };
}

/** GET /funds/balances — fund balances in native and base currencies. */
export interface FundBalanceRow {
  id: number;
  name: string;
  currency: string;
  balance: Kopecks;
  balanceBase: Kopecks;
  targetAmount: Kopecks | null;
  progressPercent: number | null;
  walletId: number | null;
  legalEntityId: number | null;
  isActive: boolean;
  sortOrder: number;
}

export interface FundBalances {
  asOf: string;
  baseCurrency: string;
  funds: FundBalanceRow[];
  totalAllocated: Kopecks;
  warnings: ReportWarning[];
}

export function fundBalancesFromApi(raw: {
  asOf: string;
  baseCurrency: string;
  funds: Array<{
    id: number;
    name: string;
    currency: string;
    balance: number;
    balanceBase: number;
    targetAmount: number | null;
    progressPercent: number | null;
    walletId: number | null;
    legalEntityId: number | null;
    isActive: boolean;
    sortOrder: number;
  }>;
  totalAllocated: number;
  warnings?: Parameters<typeof warningsFromApi>[0];
}): FundBalances {
  return {
    asOf: raw.asOf,
    baseCurrency: raw.baseCurrency,
    funds: raw.funds.map((fund) => ({
      ...fund,
      balance: asKopecks(fund.balance),
      balanceBase: asKopecks(fund.balanceBase),
      targetAmount: fund.targetAmount === null ? null : asKopecks(fund.targetAmount),
    })),
    totalAllocated: asKopecks(raw.totalAllocated),
    warnings: warningsFromApi(raw.warnings),
  };
}

/** GET /funds/free-cash — wallet cash minus active fund allocations. */
export interface FundFreeCash {
  asOf: string;
  baseCurrency: string;
  total: Kopecks;
  allocated: Kopecks;
  free: Kopecks;
  safetyRatioPermille: number;
  warnings: ReportWarning[];
}

export function fundFreeCashFromApi(raw: {
  asOf: string;
  baseCurrency: string;
  total: number;
  allocated: number;
  free: number;
  safetyRatioPermille: number;
  warnings?: Parameters<typeof warningsFromApi>[0];
}): FundFreeCash {
  return {
    asOf: raw.asOf,
    baseCurrency: raw.baseCurrency,
    total: asKopecks(raw.total),
    allocated: asKopecks(raw.allocated),
    free: asKopecks(raw.free),
    safetyRatioPermille: raw.safetyRatioPermille,
    warnings: warningsFromApi(raw.warnings),
  };
}

/** Preview the balance after an allocation; negative amounts withdraw. */
export function previewFundBalance(balance: number, amount: number): number {
  return balance + amount;
}

/** Свободные деньги по методологии фондов: кошельки − закреплено. */
export function freeCashFromTotals(total: number, allocated: number): number {
  return total - allocated;
}
