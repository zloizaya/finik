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
  grossAmount: Kopecks;
  grossPaidAmount: Kopecks;
  grossRemainingAmount: Kopecks;
  paidAmount: Kopecks;
  remainingAmount: Kopecks;
  lastPaidAt: string | null;
  payouts: PayrollDebtPayout[];
}

export interface PayrollDebtTotals {
  currency: string;
  accrued: Kopecks;
  grossAccrued: Kopecks;
  grossPaid: Kopecks;
  grossRemaining: Kopecks;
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
  grossAmount?: number;
  grossPaidAmount?: number;
  grossRemainingAmount?: number;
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
    remaining?: number; grossAccrued?: number; grossPaid?: number; grossRemaining?: number;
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
      grossAmount: asKopecks(Number(item.grossAmount ?? item.accruedAmount ?? 0)),
      grossPaidAmount: asKopecks(Number(item.grossPaidAmount ?? item.paidAmount ?? 0)),
      grossRemainingAmount: asKopecks(Number(item.grossRemainingAmount ?? item.remainingAmount ?? 0)),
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
      grossAccrued: asKopecks(Number(total.grossAccrued ?? total.accrued ?? 0)),
      paid: asKopecks(Number(total.paid ?? 0)),
      grossPaid: asKopecks(Number(total.grossPaid ?? total.paid ?? 0)),
      remaining: asKopecks(Number(total.remaining ?? 0)),
      grossRemaining: asKopecks(Number(total.grossRemaining ?? total.remaining ?? 0)),
    })),
    total: Number(raw.total ?? 0),
  };
}


export type PayrollDebtEmployeeStatus = 'has_debt' | 'overdue' | 'partially_paid';

export interface PayrollDebtEmployeeSummary {
  employeeId: number;
  employeeName: string;
  position: string | null;
  departmentId: number | null;
  currency: string;
  documentsCount: number;
  accruedAmount: Kopecks;
  grossAccruedAmount: Kopecks;
  grossPaidAmount: Kopecks;
  grossRemainingAmount: Kopecks;
  paidAmount: Kopecks;
  remainingAmount: Kopecks;
  lastPaidAt: string | null;
  lastPaymentAmount: Kopecks;
  hasOverdue: boolean;
  hasPartial: boolean;
  status: PayrollDebtEmployeeStatus;
}

export interface PayrollDebtEmployeeTotals {
  currency: string;
  accrued: Kopecks;
  grossAccrued: Kopecks;
  grossPaid: Kopecks;
  grossRemaining: Kopecks;
  paid: Kopecks;
  remaining: Kopecks;
  employeesCount: number;
  documentsCount: number;
}

export interface PayrollDebtEmployeeReport {
  items: PayrollDebtEmployeeSummary[];
  totalsByCurrency: PayrollDebtEmployeeTotals[];
  total: number;
  documentsTotal: number;
  page: number;
  perPage: number;
  pages: number;
}

export interface PayrollDebtPaymentHistoryItem {
  id: number;
  amount: Kopecks;
  paidAt: string;
  sourceType: PayrollPayoutSourceType;
  sourceLabel: string;
  sourceId: number;
  documentLabel: string;
  walletId: number | null;
  walletName: string | null;
  transactionId: number | null;
  authorName: string | null;
}

export interface PayrollDebtEmployeeDetail {
  employee: {
    id: number;
    fullName: string;
    position: string | null;
    departmentId: number | null;
    currency: string;
  };
  summary: PayrollDebtEmployeeSummary;
  documents: PayrollDebtItem[];
  payments: PayrollDebtPaymentHistoryItem[];
  totalsByCurrency: PayrollDebtTotals[];
}

interface RawPayrollDebtEmployeeSummary {
  employeeId?: number;
  employeeName?: string;
  position?: string | null;
  departmentId?: number | null;
  currency?: string;
  documentsCount?: number;
  accruedAmount?: number;
  grossAccruedAmount?: number;
  grossPaidAmount?: number;
  grossRemainingAmount?: number;
  paidAmount?: number;
  remainingAmount?: number;
  lastPaidAt?: string | null;
  lastPaymentAmount?: number;
  hasOverdue?: boolean;
  hasPartial?: boolean;
  status?: string;
}

interface RawPayrollDebtEmployeeReport {
  items?: RawPayrollDebtEmployeeSummary[];
  totalsByCurrency?: Array<{
    currency?: string;
    accrued?: number;
    paid?: number;
    remaining?: number; grossAccrued?: number; grossPaid?: number; grossRemaining?: number;
    employeesCount?: number;
    documentsCount?: number;
  }>;
  total?: number;
  documentsTotal?: number;
  page?: number;
  perPage?: number;
  pages?: number;
}

function mapEmployeeSummary(raw: RawPayrollDebtEmployeeSummary): PayrollDebtEmployeeSummary {
  return {
    employeeId: Number(raw.employeeId ?? 0),
    employeeName: raw.employeeName ?? '',
    position: raw.position ?? null,
    departmentId: raw.departmentId ?? null,
    currency: raw.currency ?? 'RUB',
    documentsCount: Number(raw.documentsCount ?? 0),
    accruedAmount: asKopecks(Number(raw.accruedAmount ?? 0)),
    grossAccruedAmount: asKopecks(Number(raw.grossAccruedAmount ?? raw.accruedAmount ?? 0)),
    paidAmount: asKopecks(Number(raw.paidAmount ?? 0)),
    grossPaidAmount: asKopecks(Number(raw.grossPaidAmount ?? raw.paidAmount ?? 0)),
    remainingAmount: asKopecks(Number(raw.remainingAmount ?? 0)),
    grossRemainingAmount: asKopecks(Number(raw.grossRemainingAmount ?? raw.remainingAmount ?? 0)),
    lastPaidAt: raw.lastPaidAt ?? null,
    lastPaymentAmount: asKopecks(Number(raw.lastPaymentAmount ?? 0)),
    hasOverdue: raw.hasOverdue === true,
    hasPartial: raw.hasPartial === true,
    status: (raw.status ?? 'has_debt') as PayrollDebtEmployeeStatus,
  };
}

export function payrollDebtEmployeeReportFromApi(raw: RawPayrollDebtEmployeeReport): PayrollDebtEmployeeReport {
  return {
    items: (raw.items ?? []).map(mapEmployeeSummary),
    totalsByCurrency: (raw.totalsByCurrency ?? []).map((total) => ({
      currency: total.currency ?? 'RUB',
      accrued: asKopecks(Number(total.accrued ?? 0)),
      grossAccrued: asKopecks(Number(total.grossAccrued ?? total.accrued ?? 0)),
      paid: asKopecks(Number(total.paid ?? 0)),
      grossPaid: asKopecks(Number(total.grossPaid ?? total.paid ?? 0)),
      remaining: asKopecks(Number(total.remaining ?? 0)),
      grossRemaining: asKopecks(Number(total.grossRemaining ?? total.remaining ?? 0)),
      employeesCount: Number(total.employeesCount ?? 0),
      documentsCount: Number(total.documentsCount ?? 0),
    })),
    total: Number(raw.total ?? 0),
    documentsTotal: Number(raw.documentsTotal ?? 0),
    page: Number(raw.page ?? 1),
    perPage: Number(raw.perPage ?? 50),
    pages: Number(raw.pages ?? 0),
  };
}

export function payrollDebtEmployeeDetailFromApi(raw: Record<string, unknown>): PayrollDebtEmployeeDetail {
  const employeeRaw = (raw.employee ?? {}) as Record<string, unknown>;
  const summaryRaw = (raw.summary ?? {}) as RawPayrollDebtEmployeeSummary;
  const paymentsRaw = (raw.payments ?? []) as Array<Record<string, unknown>>;
  return {
    employee: {
      id: Number(employeeRaw.id ?? 0),
      fullName: String(employeeRaw.fullName ?? ''),
      position: (employeeRaw.position ?? null) as string | null,
      departmentId: (employeeRaw.departmentId ?? null) as number | null,
      currency: String(employeeRaw.currency ?? 'RUB'),
    },
    summary: mapEmployeeSummary(summaryRaw),
    documents: payrollDebtReportFromApi({ items: (raw.documents ?? []) as RawPayrollDebtItem[] }).items,
    payments: paymentsRaw.map((item) => ({
      id: Number(item.id ?? 0),
      amount: asKopecks(Number(item.amount ?? 0)),
      paidAt: String(item.paidAt ?? ''),
      sourceType: (item.sourceType ?? 'payroll') as PayrollPayoutSourceType,
      sourceLabel: String(item.sourceLabel ?? ''),
      sourceId: Number(item.sourceId ?? 0),
      documentLabel: String(item.documentLabel ?? `${item.sourceLabel ?? ''} #${item.sourceId ?? 0}`),
      walletId: (item.walletId ?? null) as number | null,
      walletName: (item.walletName ?? null) as string | null,
      transactionId: (item.transactionId ?? null) as number | null,
      authorName: (item.authorName ?? null) as string | null,
    })),
    totalsByCurrency: ((raw.totalsByCurrency ?? []) as Array<Record<string, unknown>>).map((total) => {
      const row = total as Record<string, unknown>;
      return {
        currency: String(row.currency ?? 'RUB'),
        accrued: asKopecks(Number(row.accrued ?? 0)),
        paid: asKopecks(Number(row.paid ?? 0)),
        remaining: asKopecks(Number(row.remaining ?? 0)),
        grossAccrued: asKopecks(Number(row.grossAccrued ?? row.accrued ?? 0)),
        grossPaid: asKopecks(Number(row.grossPaid ?? row.paid ?? 0)),
        grossRemaining: asKopecks(Number(row.grossRemaining ?? row.remaining ?? 0)),
      };
    }),
  };
}
