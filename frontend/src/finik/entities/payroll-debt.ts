/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { asKopecks, type Kopecks } from '../shared/lib/money';

export type PayrollPayoutSourceType = 'payroll' | 'vacation' | 'benefit' | 'severance';

export interface PayrollDebtPayout {
  id: number;
  amount: Kopecks;
  paidAt: string;
  walletId: number | null;
  transactionId: number | null;
}

export interface PayrollDebtItem {
  employeeId: number;
  employeeName: string;
  position: string | null;
  departmentId: number | null;
  currency: string;
  sourceType: PayrollPayoutSourceType;
  sourceLabel: string;
  sourceId: number;
  documentDate: string;
  periodStart: string | null;
  periodEnd: string | null;
  accruedAmount: Kopecks;
  paidAmount: Kopecks;
  remainingAmount: Kopecks;
  lastPaidAt: string | null;
  payouts: PayrollDebtPayout[];
}

export interface PayrollDebtTotals {
  currency: string;
  accrued: Kopecks;
  paid: Kopecks;
  remaining: Kopecks;
}

export interface PayrollDebtReport {
  items: PayrollDebtItem[];
  totalsByCurrency: PayrollDebtTotals[];
  total: number;
}

interface RawPayrollDebtPayout {
  id?: number;
  amount?: number;
  paidAt?: string;
  walletId?: number | null;
  transactionId?: number | null;
}

interface RawPayrollDebtItem {
  employeeId?: number;
  employeeName?: string;
  position?: string | null;
  departmentId?: number | null;
  currency?: string;
  sourceType?: string;
  sourceLabel?: string;
  sourceId?: number;
  documentDate?: string;
  periodStart?: string | null;
  periodEnd?: string | null;
  accruedAmount?: number;
  paidAmount?: number;
  remainingAmount?: number;
  lastPaidAt?: string | null;
  payouts?: RawPayrollDebtPayout[];
}

interface RawPayrollDebtReport {
  items?: RawPayrollDebtItem[];
  totalsByCurrency?: Array<{
    currency?: string;
    accrued?: number;
    paid?: number;
    remaining?: number;
  }>;
  total?: number;
}

export function payrollDebtReportFromApi(raw: RawPayrollDebtReport): PayrollDebtReport {
  return {
    items: (raw.items ?? []).map((item) => ({
      employeeId: Number(item.employeeId ?? 0),
      employeeName: item.employeeName ?? '',
      position: item.position ?? null,
      departmentId: item.departmentId ?? null,
      currency: item.currency ?? 'RUB',
      sourceType: (item.sourceType ?? 'payroll') as PayrollPayoutSourceType,
      sourceLabel: item.sourceLabel ?? '',
      sourceId: Number(item.sourceId ?? 0),
      documentDate: item.documentDate ?? '',
      periodStart: item.periodStart ?? null,
      periodEnd: item.periodEnd ?? null,
      accruedAmount: asKopecks(Number(item.accruedAmount ?? 0)),
      paidAmount: asKopecks(Number(item.paidAmount ?? 0)),
      remainingAmount: asKopecks(Number(item.remainingAmount ?? 0)),
      lastPaidAt: item.lastPaidAt ?? null,
      payouts: (item.payouts ?? []).map((payout) => ({
        id: Number(payout.id ?? 0),
        amount: asKopecks(Number(payout.amount ?? 0)),
        paidAt: payout.paidAt ?? '',
        walletId: payout.walletId ?? null,
        transactionId: payout.transactionId ?? null,
      })),
    })),
    totalsByCurrency: (raw.totalsByCurrency ?? []).map((total) => ({
      currency: total.currency ?? 'RUB',
      accrued: asKopecks(Number(total.accrued ?? 0)),
      paid: asKopecks(Number(total.paid ?? 0)),
      remaining: asKopecks(Number(total.remaining ?? 0)),
    })),
    total: Number(raw.total ?? 0),
  };
}
