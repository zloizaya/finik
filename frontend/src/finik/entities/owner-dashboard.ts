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

export interface OwnerWalletBalance {
  walletId: number;
  name: string;
  currency: string;
  balance: Kopecks;
  balanceBase: Kopecks;
  rate: number | null;
}

export interface OwnerReserved {
  vat: Kopecks;
  payroll: Kopecks;
  payrollPayable: Kopecks;
  scheduled: Kopecks;
  approvals: Kopecks;
  payables: Kopecks;
  totalReserved: Kopecks;
}

export interface OwnerDashboard {
  asOf: string;
  baseCurrency: string;
  methodology: string;
  cash: {
    total: Kopecks;
    byWallet: OwnerWalletBalance[];
    reserved: OwnerReserved;
  };
  freeCash: Kopecks;
  fundsAllocated: Kopecks;
  freeCashAfterFunds: Kopecks;
  profit: {
    periodStart: string;
    periodEnd: string;
    netProfit: Kopecks;
    ytdNetProfit: Kopecks;
  };
  dividends: {
    declared: Kopecks;
    paid: Kopecks;
    potential: Kopecks;
    safeRatio: number;
  };
  safetyMonths: number | null;
  warnings: ReportWarning[];
}

interface OwnerWalletBalanceRaw {
  walletId: number;
  name: string;
  currency: string;
  balance: number;
  balanceBase: number;
  rate: number | null;
}

interface OwnerReservedRaw {
  vat: number;
  payroll: number;
  payrollPayable: number;
  scheduled: number;
  approvals: number;
  payables: number;
  totalReserved: number;
}

export interface OwnerDashboardRaw {
  asOf: string;
  baseCurrency: string;
  methodology: string;
  cash: {
    total: number;
    byWallet: OwnerWalletBalanceRaw[];
    reserved: OwnerReservedRaw;
  };
  freeCash: number;
  fundsAllocated: number;
  freeCashAfterFunds: number;
  profit: {
    periodStart: string;
    periodEnd: string;
    netProfit: number;
    ytdNetProfit: number;
  };
  dividends: {
    declared: number;
    paid: number;
    potential: number;
    safeRatio: number;
  };
  safetyMonths: number | null;
  warnings?: Parameters<typeof warningsFromApi>[0];
}

/** GET /reports/owner-dashboard (этап P4): копейки → Kopecks, warnings через общий маппер. */
export function ownerDashboardFromApi(raw: OwnerDashboardRaw): OwnerDashboard {
  const reserved = raw.cash.reserved;
  return {
    asOf: raw.asOf,
    baseCurrency: raw.baseCurrency,
    methodology: raw.methodology,
    cash: {
      total: asKopecks(raw.cash.total),
      byWallet: raw.cash.byWallet.map((wallet) => ({
        walletId: wallet.walletId,
        name: wallet.name,
        currency: wallet.currency,
        balance: asKopecks(wallet.balance),
        balanceBase: asKopecks(wallet.balanceBase),
        rate: wallet.rate,
      })),
      reserved: {
        vat: asKopecks(reserved.vat),
        payroll: asKopecks(reserved.payroll),
        payrollPayable: asKopecks(reserved.payrollPayable),
        scheduled: asKopecks(reserved.scheduled),
        approvals: asKopecks(reserved.approvals),
        payables: asKopecks(reserved.payables),
        totalReserved: asKopecks(reserved.totalReserved),
      },
    },
    freeCash: asKopecks(raw.freeCash),
    fundsAllocated: asKopecks(raw.fundsAllocated),
    freeCashAfterFunds: asKopecks(raw.freeCashAfterFunds),
    profit: {
      periodStart: raw.profit.periodStart,
      periodEnd: raw.profit.periodEnd,
      netProfit: asKopecks(raw.profit.netProfit),
      ytdNetProfit: asKopecks(raw.profit.ytdNetProfit),
    },
    dividends: {
      declared: asKopecks(raw.dividends.declared),
      paid: asKopecks(raw.dividends.paid),
      potential: asKopecks(raw.dividends.potential),
      safeRatio: raw.dividends.safeRatio,
    },
    safetyMonths: raw.safetyMonths === null ? null : Number(raw.safetyMonths),
    warnings: warningsFromApi(raw.warnings),
  };
}
