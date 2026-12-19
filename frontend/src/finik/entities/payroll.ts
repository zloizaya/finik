/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { asKopecks, type Kopecks } from '../shared/lib/money';

export type PayrollPolicyStatus = 'active' | 'archived';
export type PayrollAdjustmentKind = 'bonus' | 'deduction' | 'other';
export type TaxResidency = 'resident' | 'non_resident';

export interface PayrollNdflBracket {
  upToKopecks: number | null;
  rateBps: number;
}

export interface PayrollContributionTariff {
  code: string;
  withinLimitBps: number;
  aboveLimitBps: number;
}

export interface PayrollPolicyConfig {
  ndflBrackets: PayrollNdflBracket[];
  contributionBaseLimitKopecks: number;
  contributionTariffs: PayrollContributionTariff[];
  mrotKopecks?: number;
  districtCoefficientBps?: number;
  nonResidentNdflBps?: number;
  sickLeaveEmployerPaidDays?: number;
  sickLeaveMonthlyReferenceLimitKopecks?: number | null;
  sickLeaveBaseLimits?: { year: number; limitKopecks: number }[];
  sickLeaveExperienceRules?: { maxExperienceMonths: number | null; rateBps: number }[];
  sickLeaveCauseRatesBps?: Record<string, number>;
}

export interface PayrollPolicy {
  id: number;
  effectiveFrom: string;
  name: string;
  status: PayrollPolicyStatus;
  config: PayrollPolicyConfig;
  createdAt: string;
  updatedAt: string | null;
}

interface RawPayrollPolicy {
  id: number;
  effectiveFrom: string;
  name: string;
  status: string;
  config: PayrollPolicyConfig;
  createdAt: string;
  updatedAt: string | null;
}

export function payrollPolicyFromApi(raw: RawPayrollPolicy): PayrollPolicy {
  return { ...raw, status: raw.status as PayrollPolicyStatus };
}

export interface ProductionCalendarDay {
  date: string;
  isWorking: boolean;
  note: string | null;
}

export interface PayrollCalendar {
  year: number;
  totalDays: number;
  workingDays: number;
  days: ProductionCalendarDay[];
}

interface RawPayrollCalendar {
  year: number;
  totalDays: number;
  workingDays: number;
  days: { date: string; isWorking: boolean; note?: string | null }[];
}

export function payrollCalendarFromApi(raw: RawPayrollCalendar): PayrollCalendar {
  return {
    ...raw,
    days: raw.days.map((day) => ({ ...day, note: day.note ?? null })),
  };
}

export interface PayrollProfile {
  employeeId: number;
  employeeName: string;
  isDefault: boolean;
  taxResidency: TaxResidency;
  insuranceExperienceMonths: number;
  districtCoefficientBps: number | null;
  contributionTariffCode: string;
  monthlyNdflDeduction: Kopecks;
  regionalMrotKopecks: Kopecks | null;
  createdAt: string;
  updatedAt: string | null;
}

interface RawPayrollProfile {
  employeeId: number;
  employeeName: string;
  isDefault: boolean;
  taxResidency: string;
  insuranceExperienceMonths: number;
  districtCoefficientBps: number | null;
  contributionTariffCode: string;
  monthlyNdflDeduction: number;
  regionalMrotKopecks: number | null;
  createdAt: string;
  updatedAt: string | null;
}

export function payrollProfileFromApi(raw: RawPayrollProfile): PayrollProfile {
  return {
    ...raw,
    taxResidency: raw.taxResidency as TaxResidency,
    monthlyNdflDeduction: asKopecks(raw.monthlyNdflDeduction),
    regionalMrotKopecks: raw.regionalMrotKopecks === null ? null : asKopecks(raw.regionalMrotKopecks),
  };
}

export interface PayrollAdjustment {
  id: number;
  employeeId: number;
  employeeName: string | null;
  period: string;
  kind: PayrollAdjustmentKind;
  amount: Kopecks;
  taxable: boolean;
  contributionBase: boolean;
  comment: string | null;
  authorUserId: number | null;
  createdAt: string;
  updatedAt: string | null;
}

interface RawPayrollAdjustment {
  id: number;
  employeeId: number;
  employeeName?: string | null;
  period: string;
  kind: string;
  amount: number;
  taxable: boolean;
  contributionBase: boolean;
  comment?: string | null;
  authorUserId?: number | null;
  createdAt: string;
  updatedAt: string | null;
}

export function payrollAdjustmentFromApi(raw: RawPayrollAdjustment): PayrollAdjustment {
  return {
    ...raw,
    employeeName: raw.employeeName ?? null,
    kind: raw.kind as PayrollAdjustmentKind,
    amount: asKopecks(raw.amount),
    comment: raw.comment ?? null,
    authorUserId: raw.authorUserId ?? null,
  };
}

export interface PayrollProfilePayload {
  taxResidency?: TaxResidency;
  insuranceExperienceMonths?: number;
  districtCoefficientBps?: number | null;
  contributionTariffCode?: string;
  monthlyNdflDeduction?: number;
  regionalMrotKopecks?: number | null;
}

export interface PayrollAdjustmentPayload {
  employeeId?: number;
  period?: string;
  kind?: PayrollAdjustmentKind;
  amount?: number;
  taxable?: boolean;
  contributionBase?: boolean;
  comment?: string | null;
}

export interface PayrollPolicyPayload {
  name: string;
  effectiveFrom: string;
  status?: PayrollPolicyStatus;
  config: PayrollPolicyConfig;
}

export type SickLeaveStatus = 'draft' | 'approved' | 'cancelled';
export type SickLeaveCause = 'general_illness' | 'work_injury' | 'childcare' | 'other';

export const SICK_LEAVE_STATUS_LABEL: Record<SickLeaveStatus, string> = {
  draft: 'Черновик',
  approved: 'Утверждён',
  cancelled: 'Отменён',
};

export const SICK_LEAVE_CAUSE_LABEL: Record<SickLeaveCause, string> = {
  general_illness: 'Общее заболевание',
  work_injury: 'Производственная травма',
  childcare: 'Уход за ребёнком',
  other: 'Иное',
};

export interface SickLeaveDayDetail {
  date: string;
  payer: 'employer' | 'sfr';
  amountKopecks: number;
}

export interface SickLeaveMonthBreakdown {
  month: string;
  startDate: string;
  endDate: string;
  calendarDays: number;
  employerDays: number;
  sfrDays: number;
  rawEmployerAmount?: number;
  rawSfrAmount?: number;
  rawTotalAmount?: number;
  employerAmount: number;
  sfrAmount: number;
  totalAmount: number;
  limitApplied?: boolean;
  limitKopecks?: number | null;
}

export interface SickLeaveBreakdown {
  version?: number;
  calculatedAt?: string;
  policy?: { id: number | null; name: string; effectiveFrom: string } | null;
  employee?: { id: number | null; fullName?: string; currency?: string };
  certificateNumber?: string;
  issueDate?: string;
  startDate?: string;
  endDate?: string;
  cause?: string;
  causeLabel?: string;
  days?: {
    totalCalendarDays?: number;
    employerPaidDays?: number;
    employerDays?: number;
    sfrDays?: number;
  };
  reference?: {
    year1?: {
      year: number;
      earningsKopecks: number;
      cappedEarningsKopecks: number;
      limitKopecks: number | null;
      manual: boolean;
    };
    year2?: {
      year: number;
      earningsKopecks: number;
      cappedEarningsKopecks: number;
      limitKopecks: number | null;
      manual: boolean;
    };
    totalCappedEarningsKopecks?: number;
    averageDailyKopecks?: number;
  };
  mrot?: {
    monthlyKopecks: number;
    dailyKopecks: number;
    source: 'policy' | 'profile';
    applied: boolean;
  };
  experience?: {
    months: number;
    source: 'profile' | 'manual';
    overrideMonths: number | null;
    rateBps: number;
    rateSource: 'experience' | 'cause';
  };
  daily?: {
    baseKopecks: number;
    rateBps: number;
    benefitKopecks: number;
    mrotApplied: boolean;
  };
  months?: SickLeaveMonthBreakdown[];
  dailyDetail?: SickLeaveDayDetail[];
  employerAmount?: number;
  sfrAmount?: number;
  grossAmount?: number;
  ndfl?: number;
  ndflEmployer?: number;
  ndflSfr?: number;
  contributions?: number;
  netAmount?: number;
  netSfrAmount?: number;
  totalNetAmount?: number;
  ndflDetail?: {
    taxResidency?: string;
    employer?: Record<string, unknown>;
    sfr?: Record<string, unknown>;
  };
  contributionsDetail?: {
    tariffCode?: string;
    tariffRequestedCode?: string;
    withinLimitBps?: number;
    aboveLimitBps?: number;
    limitKopecks?: number;
    priorBaseYtd?: number;
    base?: number;
    withinLimitBase?: number;
    aboveLimitBase?: number;
    withheld?: number;
  };
  approval?: {
    approvedAt?: string;
    approvedByUserId?: number | null;
    overlappingPayments?: {
      paymentId: number;
      status: string;
      periodStart: string;
      periodEnd: string;
    }[];
  };
  cancellation?: {
    cancelledAt?: string;
    cancelledByUserId?: number | null;
  };
  warnings?: string[];
  [key: string]: unknown;
}

export interface SickLeave {
  id: number;
  employeeId: number;
  employeeName: string;
  certificateNumber: string;
  issueDate: string;
  startDate: string;
  endDate: string;
  cause: SickLeaveCause;
  causeLabel: string;
  status: SickLeaveStatus;
  statusLabel: string;
  manualEarningsYear1Kopecks: Kopecks | null;
  manualEarningsYear2Kopecks: Kopecks | null;
  insuranceExperienceMonthsOverride: number | null;
  referenceYear1: number;
  referenceYear2: number;
  policyId: number | null;
  breakdown: SickLeaveBreakdown | null;
  employerAmount: Kopecks;
  sfrAmount: Kopecks;
  grossAmount: Kopecks;
  ndfl: Kopecks;
  ndflEmployer: Kopecks;
  ndflSfr: Kopecks;
  contributions: Kopecks;
  netAmount: Kopecks;
  netSfrAmount: Kopecks;
  totalNetAmount: Kopecks;
  warnings: string[];
  createdByUserId: number | null;
  createdAt: string;
  updatedAt: string | null;
}

interface RawSickLeave {
  id: number;
  employeeId: number;
  employeeName?: string | null;
  certificateNumber: string;
  issueDate: string;
  startDate: string;
  endDate: string;
  cause: string;
  causeLabel?: string;
  status: string;
  statusLabel?: string;
  manualEarningsYear1Kopecks?: number | null;
  manualEarningsYear2Kopecks?: number | null;
  insuranceExperienceMonthsOverride?: number | null;
  referenceYear1?: number;
  referenceYear2?: number;
  policyId?: number | null;
  breakdown?: SickLeaveBreakdown | null;
  employerAmount: number;
  sfrAmount: number;
  grossAmount: number;
  ndfl: number;
  ndflEmployer: number;
  ndflSfr: number;
  contributions: number;
  netAmount: number;
  netSfrAmount: number;
  totalNetAmount: number;
  warnings?: string[];
  createdByUserId?: number | null;
  createdAt: string;
  updatedAt: string | null;
}

export function sickLeaveFromApi(raw: RawSickLeave): SickLeave {
  const cause = raw.cause as SickLeaveCause;
  const status = raw.status as SickLeaveStatus;
  return {
    ...raw,
    employeeName: raw.employeeName ?? '',
    cause,
    causeLabel: raw.causeLabel ?? SICK_LEAVE_CAUSE_LABEL[cause] ?? raw.cause,
    status,
    statusLabel: raw.statusLabel ?? SICK_LEAVE_STATUS_LABEL[status] ?? raw.status,
    manualEarningsYear1Kopecks:
      raw.manualEarningsYear1Kopecks === null || raw.manualEarningsYear1Kopecks === undefined
        ? null
        : asKopecks(raw.manualEarningsYear1Kopecks),
    manualEarningsYear2Kopecks:
      raw.manualEarningsYear2Kopecks === null || raw.manualEarningsYear2Kopecks === undefined
        ? null
        : asKopecks(raw.manualEarningsYear2Kopecks),
    insuranceExperienceMonthsOverride: raw.insuranceExperienceMonthsOverride ?? null,
    referenceYear1:
      raw.referenceYear1 ?? (Number(raw.startDate.slice(0, 4)) || new Date().getFullYear()) - 2,
    referenceYear2:
      raw.referenceYear2 ?? (Number(raw.startDate.slice(0, 4)) || new Date().getFullYear()) - 1,
    policyId: raw.policyId ?? null,
    breakdown: raw.breakdown ?? null,
    employerAmount: asKopecks(raw.employerAmount),
    sfrAmount: asKopecks(raw.sfrAmount),
    grossAmount: asKopecks(raw.grossAmount),
    ndfl: asKopecks(raw.ndfl),
    ndflEmployer: asKopecks(raw.ndflEmployer),
    ndflSfr: asKopecks(raw.ndflSfr),
    contributions: asKopecks(raw.contributions),
    netAmount: asKopecks(raw.netAmount),
    netSfrAmount: asKopecks(raw.netSfrAmount),
    totalNetAmount: asKopecks(raw.totalNetAmount),
    warnings: raw.warnings ?? [],
    createdByUserId: raw.createdByUserId ?? null,
  };
}

export interface SickLeavePreview {
  employeeId: number | null;
  employeeName: string | null;
  certificateNumber: string;
  issueDate: string | null;
  startDate: string | null;
  endDate: string | null;
  cause: SickLeaveCause | null;
  causeLabel: string | null;
  policyId: number | null;
  policyName: string | null;
  currency: string;
  employerAmount: Kopecks;
  sfrAmount: Kopecks;
  grossAmount: Kopecks;
  ndfl: Kopecks;
  ndflEmployer: Kopecks;
  ndflSfr: Kopecks;
  contributions: Kopecks;
  netAmount: Kopecks;
  netSfrAmount: Kopecks;
  totalNetAmount: Kopecks;
  breakdown: SickLeaveBreakdown;
  warnings: string[];
}

interface RawSickLeavePreview {
  employeeId?: number | null;
  employeeName?: string | null;
  certificateNumber: string;
  issueDate?: string | null;
  startDate?: string | null;
  endDate?: string | null;
  cause?: string | null;
  causeLabel?: string | null;
  policyId?: number | null;
  policyName?: string | null;
  currency: string;
  employerAmount: number;
  sfrAmount: number;
  grossAmount: number;
  ndfl: number;
  ndflEmployer: number;
  ndflSfr: number;
  contributions: number;
  netAmount: number;
  netSfrAmount: number;
  totalNetAmount: number;
  breakdown?: SickLeaveBreakdown | null;
  warnings?: string[];
}

export function sickLeavePreviewFromApi(raw: RawSickLeavePreview): SickLeavePreview {
  const cause = raw.cause ? (raw.cause as SickLeaveCause) : null;
  return {
    ...raw,
    employeeId: raw.employeeId ?? null,
    employeeName: raw.employeeName ?? null,
    issueDate: raw.issueDate ?? null,
    startDate: raw.startDate ?? null,
    endDate: raw.endDate ?? null,
    cause,
    causeLabel: raw.causeLabel ?? (cause ? SICK_LEAVE_CAUSE_LABEL[cause] : null),
    policyId: raw.policyId ?? null,
    policyName: raw.policyName ?? null,
    employerAmount: asKopecks(raw.employerAmount),
    sfrAmount: asKopecks(raw.sfrAmount),
    grossAmount: asKopecks(raw.grossAmount),
    ndfl: asKopecks(raw.ndfl),
    ndflEmployer: asKopecks(raw.ndflEmployer),
    ndflSfr: asKopecks(raw.ndflSfr),
    contributions: asKopecks(raw.contributions),
    netAmount: asKopecks(raw.netAmount),
    netSfrAmount: asKopecks(raw.netSfrAmount),
    totalNetAmount: asKopecks(raw.totalNetAmount),
    breakdown: raw.breakdown ?? {},
    warnings: raw.warnings ?? [],
  };
}

export interface SickLeavePayload {
  employeeId?: number;
  certificateNumber?: string;
  issueDate?: string | null;
  startDate?: string;
  endDate?: string;
  cause?: SickLeaveCause;
  manualEarningsYear1Kopecks?: number | null;
  manualEarningsYear2Kopecks?: number | null;
  insuranceExperienceMonthsOverride?: number | null;
}

export interface SickLeaveFilters {
  employeeId?: number | null;
  status?: SickLeaveStatus | null;
  cause?: SickLeaveCause | null;
  from?: string | null;
  to?: string | null;
}
