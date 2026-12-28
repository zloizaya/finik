/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { asKopecks, type Kopecks } from '../shared/lib/money';
import type { PayrollPayoutSourceType } from './payroll-debt';

export type PayrollHistoryItemType = 'accrual' | 'payment';

export interface PayrollHistoryEmployee {
  id: number;
  fullName: string;
  position: string | null;
  departmentId: number | null;
  currency: string;
  status: string;
}

export interface PayrollHistoryTotals {
  currency: string;
  accrued: Kopecks;
  grossAccrued: Kopecks;
  paid: Kopecks;
  grossPaid: Kopecks;
  remaining: Kopecks;
  grossRemaining: Kopecks;
}

export interface PayrollHistoryItem {
  id: string;
  date: string;
  type: PayrollHistoryItemType;
  amount: Kopecks;
  grossAmount: Kopecks;
  grossPaidAmount: Kopecks;
  grossRemainingAmount: Kopecks;
  currency: string;
  status: string;
  sourceType: PayrollPayoutSourceType;
  sourceLabel: string;
  sourceId: number;
  document: string;
  periodStart: string | null;
  periodEnd: string | null;
  walletId: number | null;
  transactionId: number | null;
}

export interface PayrollEmployeeHistory {
  employee: PayrollHistoryEmployee;
  totalsByCurrency: PayrollHistoryTotals[];
  items: PayrollHistoryItem[];
  total: number;
  page: number;
  perPage: number;
  pages: number;
}

interface RawPayrollHistoryItem {
  id?: string | number;
  date?: string;
  type?: string;
  amount?: number;
  grossAmount?: number;
  grossPaidAmount?: number;
  grossRemainingAmount?: number;
  currency?: string;
  status?: string;
  sourceType?: string;
  sourceLabel?: string;
  sourceId?: number;
  document?: string;
  periodStart?: string | null;
  periodEnd?: string | null;
  walletId?: number | null;
  transactionId?: number | null;
}

interface RawPayrollHistory {
  employee?: {
    id?: number;
    fullName?: string;
    position?: string | null;
    departmentId?: number | null;
    currency?: string;
    status?: string;
  };
  totalsByCurrency?: Array<{
    currency?: string;
    accrued?: number;
    paid?: number;
    remaining?: number; grossAccrued?: number; grossPaid?: number; grossRemaining?: number;
  }>;
  items?: RawPayrollHistoryItem[];
  total?: number;
  page?: number;
  perPage?: number;
  pages?: number;
}

export function payrollEmployeeHistoryFromApi(raw: RawPayrollHistory): PayrollEmployeeHistory {
  const employee = raw.employee ?? {};
  return {
    employee: {
      id: Number(employee.id ?? 0),
      fullName: employee.fullName ?? '',
      position: employee.position ?? null,
      departmentId: employee.departmentId ?? null,
      currency: employee.currency ?? 'RUB',
      status: employee.status ?? '',
    },
    totalsByCurrency: (raw.totalsByCurrency ?? []).map((total) => ({
      currency: total.currency ?? 'RUB',
      accrued: asKopecks(Number(total.accrued ?? 0)),
      grossAccrued: asKopecks(Number(total.grossAccrued ?? total.accrued ?? 0)),
      paid: asKopecks(Number(total.paid ?? 0)),
      grossPaid: asKopecks(Number(total.grossPaid ?? total.paid ?? 0)),
      remaining: asKopecks(Number(total.remaining ?? 0)),
      grossRemaining: asKopecks(Number(total.grossRemaining ?? total.remaining ?? 0)),
    })),
    items: (raw.items ?? []).map((item) => ({
      id: String(item.id ?? ''),
      date: item.date ?? '',
      type: item.type === 'payment' ? 'payment' : 'accrual',
      amount: asKopecks(Number(item.amount ?? 0)),
      grossAmount: asKopecks(Number(item.grossAmount ?? item.amount ?? 0)),
      grossPaidAmount: asKopecks(Number(item.grossPaidAmount ?? (item.type === 'payment' ? item.amount ?? 0 : 0))),
      grossRemainingAmount: asKopecks(Number(item.grossRemainingAmount ?? (item.type === 'payment' ? 0 : item.amount ?? 0))),
      currency: item.currency ?? employee.currency ?? 'RUB',
      status: item.status ?? '',
      sourceType: (item.sourceType ?? 'payroll') as PayrollPayoutSourceType,
      sourceLabel: item.sourceLabel ?? '',
      sourceId: Number(item.sourceId ?? 0),
      document: item.document ?? '',
      periodStart: item.periodStart ?? null,
      periodEnd: item.periodEnd ?? null,
      walletId: item.walletId ?? null,
      transactionId: item.transactionId ?? null,
    })),
    total: Number(raw.total ?? 0),
    page: Number(raw.page ?? 1),
    perPage: Number(raw.perPage ?? 50),
    pages: Number(raw.pages ?? 0),
  };
}
