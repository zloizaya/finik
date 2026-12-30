'use client';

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

export type ScheduledPaymentDirection = 'in' | 'out';

export type ScheduledPaymentStatus =
  | 'planned'
  | 'partially_paid'
  | 'paid'
  | 'cancelled'
  | 'overdue';

/** ScheduledPayment entity (GET /scheduled-payments). Amounts are kopecks. */
export interface ScheduledPayment {
  id: number;
  /** Y-m-d */
  dueDate: string;
  amount: Kopecks;
  currency: string;
  direction: ScheduledPaymentDirection;
  counterpartyId: number | null;
  contractId: number | null;
  invoiceId: number | null;
  walletId: number | null;
  categoryId: number | null;
  description: string | null;
  status: ScheduledPaymentStatus;
  paidAmount: Kopecks;
  outstanding: Kopecks;
  projectId: number | null;
  departmentId?: number | null;
}

export function scheduledPaymentFromApi(raw: {
  id: number;
  dueDate: string;
  amount: number;
  currency: string;
  direction: string;
  counterpartyId: number | null;
  contractId: number | null;
  invoiceId: number | null;
  walletId: number | null;
  categoryId: number | null;
  description: string | null;
  status: string;
  paidAmount: number;
  outstanding: number;
  projectId: number | null;
}): ScheduledPayment {
  return {
    id: raw.id,
    dueDate: raw.dueDate,
    amount: asKopecks(raw.amount),
    currency: raw.currency,
    direction: raw.direction as ScheduledPaymentDirection,
    counterpartyId: raw.counterpartyId,
    contractId: raw.contractId,
    invoiceId: raw.invoiceId,
    walletId: raw.walletId,
    categoryId: raw.categoryId,
    description: raw.description,
    status: raw.status as ScheduledPaymentStatus,
    paidAmount: asKopecks(raw.paidAmount),
    outstanding: asKopecks(raw.outstanding),
    projectId: raw.projectId,
  };
}

/** One forecast day (GET /reports/payment-calendar). Amounts are kopecks. */
export interface ForecastDay {
  date: string;
  openingBalance: Kopecks;
  inflow: Kopecks;
  outflow: Kopecks;
  closingBalance: Kopecks;
}

export interface PaymentCalendarTotals {
  openingBalance: Kopecks;
  totalInflow: Kopecks;
  totalOutflow: Kopecks;
  closingBalance: Kopecks;
}

export interface PaymentCalendarWalletMeta {
  id: number;
  name: string;
  currency: string;
  balance: Kopecks;
  balanceBase: Kopecks;
  isActive: boolean;
}

export interface PaymentCalendarMeta {
  openingBalanceDate: string;
  actualBalance: Kopecks;
  actualBalanceDate: string;
  baseCurrency: string;
  wallets: PaymentCalendarWalletMeta[];
  warnings: string[];
}

export interface PaymentCalendar {
  rows: ForecastDay[];
  totals: PaymentCalendarTotals;
  meta: PaymentCalendarMeta;
}

export function paymentCalendarFromApi(raw: {
  rows: Array<{
    date: string;
    openingBalance: number;
    inflow: number;
    outflow: number;
    closingBalance: number;
  }>;
  totals: {
    openingBalance: number;
    totalInflow: number;
    totalOutflow: number;
    closingBalance: number;
  };
  meta?: {
    openingBalanceDate?: string;
    actualBalance?: number;
    actualBalanceDate?: string;
    baseCurrency?: string;
    wallets?: Array<{
      id: number;
      name: string;
      currency: string;
      balance: number;
      balanceBase: number;
      isActive: boolean;
    }>;
    warnings?: string[];
  };
}): PaymentCalendar {
  return {
    rows: raw.rows.map((row) => ({
      date: row.date,
      openingBalance: asKopecks(row.openingBalance),
      inflow: asKopecks(row.inflow),
      outflow: asKopecks(row.outflow),
      closingBalance: asKopecks(row.closingBalance),
    })),
    totals: {
      openingBalance: asKopecks(raw.totals.openingBalance),
      totalInflow: asKopecks(raw.totals.totalInflow),
      totalOutflow: asKopecks(raw.totals.totalOutflow),
      closingBalance: asKopecks(raw.totals.closingBalance),
    },
    meta: {
      openingBalanceDate: raw.meta?.openingBalanceDate ?? '',
      actualBalance: asKopecks(raw.meta?.actualBalance ?? raw.totals.openingBalance),
      actualBalanceDate: raw.meta?.actualBalanceDate ?? '',
      baseCurrency: (raw.meta?.baseCurrency ?? 'RUB').toUpperCase(),
      wallets: (raw.meta?.wallets ?? []).map((wallet) => ({
        id: wallet.id,
        name: wallet.name,
        currency: wallet.currency,
        balance: asKopecks(wallet.balance),
        balanceBase: asKopecks(wallet.balanceBase),
        isActive: wallet.isActive,
      })),
      warnings: raw.meta?.warnings ?? [],
    },
  };
}
