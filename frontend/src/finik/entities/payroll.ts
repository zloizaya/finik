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

export type ProductionCalendarDayType = 'working' | 'weekend' | 'holiday' | 'shortened';

export const CALENDAR_DAY_TYPE_LABEL: Record<ProductionCalendarDayType, string> = {
  working: 'Рабочий',
  weekend: 'Выходной',
  holiday: 'Праздничный',
  shortened: 'Сокращённый',
};

export const CALENDAR_DAY_TYPE_DEFAULT_HOURS: Record<ProductionCalendarDayType, number> = {
  working: 8,
  weekend: 0,
  holiday: 0,
  shortened: 7,
};

export function isWorkingDayType(type: ProductionCalendarDayType): boolean {
  return type === 'working' || type === 'shortened';
}

export type ProductionCalendarDaySource = 'base' | 'manual' | 'external' | 'forecast';

export const CALENDAR_SOURCE_LABEL: Record<string, string> = {
  base: 'эталонная база',
  manual: 'ручные правки',
  external: 'открытые источники',
  forecast: 'прогноз',
  'xmlcalendar.ru': 'xmlcalendar.ru',
  'isdayoff.ru': 'isdayoff.ru',
  'production-calendar.ru': 'production-calendar.ru',
};

export function calendarSourceLabel(source: string | null | undefined, forecast = false): string {
  if (source && CALENDAR_SOURCE_LABEL[source]) return CALENDAR_SOURCE_LABEL[source];
  if (forecast) return 'прогноз';
  return source && source.trim() !== '' ? source : 'эталонная база';
}

export interface ProductionCalendarDay {
  date: string;
  isWorking: boolean;
  note: string | null;
  dayType: ProductionCalendarDayType;
  hours: number;
  source?: ProductionCalendarDaySource | string;
  isOverride?: boolean;
}

export interface PayrollCalendar {
  year: number;
  totalDays: number;
  workingDays: number;
  weekendDays: number;
  holidayDays: number;
  shortenedDays: number;
  totalHours: number;
  days: ProductionCalendarDay[];
  source?: string;
  fetchedAt?: string | null;
  forecast?: boolean;
  overridesCount?: number;
}

export interface PayrollCalendarPreview {
  year: number;
  source: string;
  fromCache: boolean;
  fetchedAt: string;
  forecast: boolean;
  totalDays: number;
  workingDays: number;
  weekendDays: number;
  holidayDays: number;
  shortenedDays: number;
  totalHours: number;
  conflictsCount: number;
  conflictingDates: string[];
  warnings: string[];
}

export interface PayrollCalendarSyncResult extends PayrollCalendar {
  updated: number;
  skippedOverrides: number;
  warnings: string[];
  fromCache?: boolean;
}

export interface PayrollCalendarMutationResult extends PayrollCalendar {
  affectedCount: number;
}

export type ProductionCalendarBulkAction =
  | 'make_working'
  | 'make_weekend'
  | 'make_holiday'
  | 'make_shortened';

export interface UpdatePayrollCalendarPayload {
  date: string;
  dayType?: ProductionCalendarDayType;
  hours?: number;
  isWorking?: boolean;
  note?: string | null;
}

interface RawPayrollCalendarDay {
  date: string;
  isWorking?: boolean;
  note?: string | null;
  dayType?: string;
  hours?: number;
  source?: string;
  isOverride?: boolean;
}

interface RawPayrollCalendar {
  year: number;
  totalDays?: number;
  workingDays?: number;
  weekendDays?: number;
  holidayDays?: number;
  shortenedDays?: number;
  totalHours?: number;
  days?: RawPayrollCalendarDay[];
  affectedCount?: number;
  source?: string;
  fetchedAt?: string | null;
  forecast?: boolean;
  overridesCount?: number;
  updated?: number;
  skippedOverrides?: number;
  warnings?: string[];
  fromCache?: boolean;
}

export function payrollCalendarFromApi(raw: RawPayrollCalendar): PayrollCalendar {
  const days = (raw.days ?? []).map((day): ProductionCalendarDay => {
    const dayTypeRaw = day.dayType;
    const dayType: ProductionCalendarDayType =
      dayTypeRaw === 'working'
      || dayTypeRaw === 'weekend'
      || dayTypeRaw === 'holiday'
      || dayTypeRaw === 'shortened'
        ? dayTypeRaw
        : day.isWorking === false
          ? 'weekend'
          : 'working';
    const hours =
      typeof day.hours === 'number' && Number.isFinite(day.hours)
        ? day.hours
        : CALENDAR_DAY_TYPE_DEFAULT_HOURS[dayType];
    const source: ProductionCalendarDaySource | string =
      day.source === 'base'
      || day.source === 'manual'
      || day.source === 'external'
      || day.source === 'forecast'
        ? day.source
        : 'base';
    return {
      date: day.date,
      isWorking: day.isWorking ?? isWorkingDayType(dayType),
      note: day.note ?? null,
      dayType,
      hours,
      source,
      isOverride: day.isOverride ?? false,
    };
  });
  const weekendDays = raw.weekendDays ?? days.filter((day) => day.dayType === 'weekend').length;
  const holidayDays = raw.holidayDays ?? days.filter((day) => day.dayType === 'holiday').length;
  const shortenedDays = raw.shortenedDays ?? days.filter((day) => day.dayType === 'shortened').length;
  const workingDays =
    raw.workingDays ?? days.filter((day) => isWorkingDayType(day.dayType)).length;
  const totalDays = raw.totalDays ?? days.length;
  const totalHours =
    raw.totalHours ?? Math.round(days.reduce((sum, day) => sum + day.hours, 0) * 100) / 100;

  return {
    year: raw.year,
    totalDays,
    workingDays,
    weekendDays,
    holidayDays,
    shortenedDays,
    totalHours,
    days,
    source: raw.source ?? 'base',
    fetchedAt: raw.fetchedAt ?? null,
    forecast: raw.forecast ?? false,
    overridesCount: raw.overridesCount ?? days.filter((day) => day.isOverride === true).length,
  };
}

export function payrollCalendarMutationFromApi(raw: RawPayrollCalendar): PayrollCalendarMutationResult {
  return {
    ...payrollCalendarFromApi(raw),
    affectedCount: raw.affectedCount ?? 0,
  };
}

export function payrollCalendarPreviewFromApi(raw: {
  year: number;
  source?: string;
  fromCache?: boolean;
  fetchedAt?: string;
  forecast?: boolean;
  totalDays?: number;
  workingDays?: number;
  weekendDays?: number;
  holidayDays?: number;
  shortenedDays?: number;
  totalHours?: number;
  conflictsCount?: number;
  conflictingDates?: string[];
  warnings?: string[];
}): PayrollCalendarPreview {
  return {
    year: raw.year,
    source: raw.source ?? 'xmlcalendar.ru',
    fromCache: raw.fromCache ?? false,
    fetchedAt: raw.fetchedAt ?? '',
    forecast: raw.forecast ?? false,
    totalDays: raw.totalDays ?? 0,
    workingDays: raw.workingDays ?? 0,
    weekendDays: raw.weekendDays ?? 0,
    holidayDays: raw.holidayDays ?? 0,
    shortenedDays: raw.shortenedDays ?? 0,
    totalHours: raw.totalHours ?? 0,
    conflictsCount: raw.conflictsCount ?? 0,
    conflictingDates: raw.conflictingDates ?? [],
    warnings: raw.warnings ?? [],
  };
}

export function payrollCalendarSyncFromApi(raw: RawPayrollCalendar): PayrollCalendarSyncResult {
  const calendar = payrollCalendarFromApi(raw);
  return {
    ...calendar,
    updated: raw.updated ?? 0,
    skippedOverrides: raw.skippedOverrides ?? 0,
    warnings: raw.warnings ?? [],
    fromCache: raw.fromCache ?? false,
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
  dealKpiRateBps: number;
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
  dealKpiRateBps: number;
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
  dealKpiRateBps?: number;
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

/* ===== Stage 8: отпускные, пособия, увольнение, удержания, НДФЛ ===== */

export type AccrualStatus = 'draft' | 'approved' | 'paid' | 'cancelled';
export const ACCRUAL_STATUS_LABEL: Record<AccrualStatus, string> = {
  draft: 'Черновик',
  approved: 'Утверждён',
  paid: 'Выплачен',
  cancelled: 'Отменён',
};

export interface VacationCalculation {
  id: number;
  employeeId: number;
  employeeName: string;
  hrOrderId: number | null;
  absenceId: number | null;
  policyId: number | null;
  startDate: string;
  endDate: string;
  days: number;
  status: AccrualStatus;
  statusLabel: string;
  manualEarningsKopecks: Kopecks | null;
  manualAverageDailyKopecks: Kopecks | null;
  averageEarningsKopecks: Kopecks;
  averageDailyKopecks: Kopecks;
  grossAmount: Kopecks;
  ndfl: Kopecks;
  contributions: Kopecks;
  netAmount: Kopecks;
  deductionAmount: Kopecks;
  payableAmount: Kopecks;
  currency: string;
  breakdown: Record<string, unknown> | null;
  warnings: string[];
  paidAt: string | null;
  walletId: number | null;
  transactionId: number | null;
  createdAt: string;
  updatedAt: string | null;
}

interface RawVacationCalculation {
  id: number;
  employeeId: number;
  employeeName: string;
  hrOrderId?: number | null;
  absenceId?: number | null;
  policyId?: number | null;
  startDate: string;
  endDate: string;
  days: number;
  status: string;
  statusLabel?: string;
  manualEarningsKopecks?: number | null;
  manualAverageDailyKopecks?: number | null;
  averageEarningsKopecks?: number;
  averageDailyKopecks?: number;
  grossAmount: number;
  ndfl: number;
  contributions: number;
  netAmount: number;
  deductionAmount?: number;
  payableAmount?: number;
  currency?: string;
  breakdown?: Record<string, unknown> | null;
  warnings?: string[];
  paidAt?: string | null;
  walletId?: number | null;
  transactionId?: number | null;
  createdAt: string;
  updatedAt?: string | null;
}

export function vacationCalculationFromApi(raw: RawVacationCalculation): VacationCalculation {
  const status = raw.status as AccrualStatus;
  return {
    ...raw,
    hrOrderId: raw.hrOrderId ?? null,
    absenceId: raw.absenceId ?? null,
    policyId: raw.policyId ?? null,
    status,
    statusLabel: raw.statusLabel ?? ACCRUAL_STATUS_LABEL[status] ?? raw.status,
    manualEarningsKopecks: raw.manualEarningsKopecks == null ? null : asKopecks(raw.manualEarningsKopecks),
    manualAverageDailyKopecks:
      raw.manualAverageDailyKopecks == null ? null : asKopecks(raw.manualAverageDailyKopecks),
    averageEarningsKopecks: asKopecks(raw.averageEarningsKopecks ?? 0),
    averageDailyKopecks: asKopecks(raw.averageDailyKopecks ?? 0),
    grossAmount: asKopecks(raw.grossAmount),
    ndfl: asKopecks(raw.ndfl),
    contributions: asKopecks(raw.contributions),
    netAmount: asKopecks(raw.netAmount),
    deductionAmount: asKopecks(raw.deductionAmount ?? 0),
    payableAmount: asKopecks(raw.payableAmount ?? raw.netAmount),
    currency: raw.currency ?? 'RUB',
    breakdown: raw.breakdown ?? null,
    warnings: raw.warnings ?? [],
    paidAt: raw.paidAt ?? null,
    walletId: raw.walletId ?? null,
    transactionId: raw.transactionId ?? null,
    updatedAt: raw.updatedAt ?? null,
  };
}

export interface VacationPayload {
  employeeId?: number;
  startDate?: string;
  endDate?: string;
  days?: number | null;
  hrOrderId?: number | null;
  absenceId?: number | null;
  manualEarningsKopecks?: number | null;
  manualAverageDailyKopecks?: number | null;
}

export type BenefitKind = 'maternity' | 'childcare';
export type BenefitMode = 'informational' | 'employer_paid';
export const BENEFIT_KIND_LABEL: Record<BenefitKind, string> = {
  maternity: 'Беременность и роды',
  childcare: 'Уход за ребёнком до 1,5 лет',
};
export const BENEFIT_MODE_LABEL: Record<BenefitMode, string> = {
  informational: 'Информационно (СФР)',
  employer_paid: 'Выплата работодателем',
};

export interface BenefitAccrual {
  id: number;
  benefitId: number;
  monthStart: string;
  monthEnd: string;
  periodStart: string;
  periodEnd: string;
  days: number;
  grossAmount: Kopecks;
  ndfl: Kopecks;
  contributions: Kopecks;
  netAmount: Kopecks;
  isInformational: boolean;
}

export interface EmployeeBenefit {
  id: number;
  employeeId: number;
  employeeName: string;
  kind: BenefitKind;
  kindLabel: string;
  mode: BenefitMode;
  modeLabel: string;
  isInformational: boolean;
  affectsPayroll: boolean;
  startDate: string;
  endDate: string | null;
  maternityCase: string | null;
  childOrder: number;
  days: number;
  status: AccrualStatus;
  statusLabel: string;
  grossAmount: Kopecks;
  informationalAmount: Kopecks;
  employerAmount: Kopecks;
  ndfl: Kopecks;
  contributions: Kopecks;
  netAmount: Kopecks;
  deductionAmount: Kopecks;
  payableAmount: Kopecks;
  taxableIncome: Kopecks;
  currency: string;
  accruals: BenefitAccrual[];
  breakdown: Record<string, unknown> | null;
  warnings: string[];
  paidAt: string | null;
  walletId: number | null;
  transactionId: number | null;
  createdAt: string;
  updatedAt: string | null;
}

interface RawEmployeeBenefit extends Record<string, unknown> {
  id: number;
  employeeId: number;
  employeeName: string;
  kind: string;
  startDate: string;
  endDate?: string | null;
  days?: number;
  status: string;
  grossAmount: number;
  informationalAmount?: number;
  employerAmount?: number;
  ndfl: number;
  contributions: number;
  netAmount: number;
  deductionAmount?: number;
  payableAmount?: number;
  taxableIncome?: number;
  accruals?: {
    id: number;
    benefitId: number;
    monthStart: string;
    monthEnd: string;
    periodStart: string;
    periodEnd: string;
    days: number;
    grossAmount: number;
    ndfl: number;
    contributions: number;
    netAmount: number;
    isInformational: boolean;
  }[];
}

export function employeeBenefitFromApi(raw: RawEmployeeBenefit): EmployeeBenefit {
  const kind = raw.kind as BenefitKind;
  const mode = ((raw.mode as BenefitMode | undefined) ?? 'informational') as BenefitMode;
  const status = raw.status as AccrualStatus;
  return {
    id: raw.id,
    employeeId: raw.employeeId,
    employeeName: raw.employeeName,
    kind,
    kindLabel: (raw.kindLabel as string | undefined) ?? BENEFIT_KIND_LABEL[kind] ?? raw.kind,
    mode,
    modeLabel: (raw.modeLabel as string | undefined) ?? BENEFIT_MODE_LABEL[mode] ?? mode,
    isInformational: (raw.isInformational as boolean | undefined) ?? mode === 'informational',
    affectsPayroll: (raw.affectsPayroll as boolean | undefined) ?? mode === 'employer_paid',
    startDate: raw.startDate,
    endDate: raw.endDate ?? null,
    maternityCase: (raw.maternityCase as string | null | undefined) ?? null,
    childOrder: (raw.childOrder as number | undefined) ?? 1,
    days: raw.days ?? 0,
    status,
    statusLabel: (raw.statusLabel as string | undefined) ?? ACCRUAL_STATUS_LABEL[status] ?? raw.status,
    grossAmount: asKopecks(raw.grossAmount),
    informationalAmount: asKopecks(raw.informationalAmount ?? 0),
    employerAmount: asKopecks(raw.employerAmount ?? 0),
    ndfl: asKopecks(raw.ndfl),
    contributions: asKopecks(raw.contributions),
    netAmount: asKopecks(raw.netAmount),
    deductionAmount: asKopecks(raw.deductionAmount ?? 0),
    payableAmount: asKopecks(raw.payableAmount ?? raw.netAmount),
    taxableIncome: asKopecks(raw.taxableIncome ?? 0),
    currency: (raw.currency as string | undefined) ?? 'RUB',
    accruals: (raw.accruals ?? []).map((row) => ({
      ...row,
      grossAmount: asKopecks(row.grossAmount),
      ndfl: asKopecks(row.ndfl),
      contributions: asKopecks(row.contributions),
      netAmount: asKopecks(row.netAmount),
    })),
    breakdown: (raw.breakdown as Record<string, unknown> | null | undefined) ?? null,
    warnings: (raw.warnings as string[] | undefined) ?? [],
    paidAt: (raw.paidAt as string | null | undefined) ?? null,
    walletId: (raw.walletId as number | null | undefined) ?? null,
    transactionId: (raw.transactionId as number | null | undefined) ?? null,
    createdAt: raw.createdAt as string,
    updatedAt: (raw.updatedAt as string | null | undefined) ?? null,
  };
}

export interface BenefitPayload {
  employeeId?: number;
  kind?: BenefitKind;
  mode?: BenefitMode;
  startDate?: string;
  endDate?: string | null;
  maternityCase?: string | null;
  childOrder?: number;
  manualEarningsYear1Kopecks?: number | null;
  manualEarningsYear2Kopecks?: number | null;
  manualExcludedDays?: number | null;
  manualAmountKopecks?: number | null;
}

export interface SeveranceCalculation {
  id: number;
  employeeId: number;
  employeeName: string;
  terminationHrOrderId: number | null;
  contractId: number | null;
  terminationDate: string;
  severanceDays: number;
  severanceMultiplierBps: number;
  unusedVacationDays: number;
  status: AccrualStatus;
  statusLabel: string;
  averageEarningsKopecks: Kopecks;
  averageDailyKopecks: Kopecks;
  severanceAmountKopecks: Kopecks;
  vacationCompensationKopecks: Kopecks;
  exemptAmountKopecks: Kopecks;
  taxableAmountKopecks: Kopecks;
  grossAmount: Kopecks;
  ndfl: Kopecks;
  contributions: Kopecks;
  netAmount: Kopecks;
  deductionAmount: Kopecks;
  payableAmount: Kopecks;
  currency: string;
  breakdown: Record<string, unknown> | null;
  warnings: string[];
  paidAt: string | null;
  walletId: number | null;
  transactionId: number | null;
  createdAt: string;
  updatedAt: string | null;
}

interface RawSeveranceCalculation extends Record<string, unknown> {
  id: number;
  employeeId: number;
  employeeName: string;
  terminationHrOrderId?: number | null;
  contractId?: number | null;
  terminationDate: string;
  severanceDays: number;
  severanceMultiplierBps: number;
  unusedVacationDays: number;
  status: string;
  averageEarningsKopecks?: number;
  averageDailyKopecks?: number;
  severanceAmountKopecks?: number;
  vacationCompensationKopecks?: number;
  exemptAmountKopecks?: number;
  taxableAmountKopecks?: number;
  grossAmount: number;
  ndfl: number;
  contributions: number;
  netAmount: number;
  deductionAmount?: number;
  payableAmount?: number;
  currency?: string;
  breakdown?: Record<string, unknown> | null;
  warnings?: string[];
  paidAt?: string | null;
  walletId?: number | null;
  transactionId?: number | null;
  createdAt: string;
  updatedAt?: string | null;
}

export function severanceCalculationFromApi(raw: RawSeveranceCalculation): SeveranceCalculation {
  const status = raw.status as AccrualStatus;
  return {
    id: raw.id,
    employeeId: raw.employeeId,
    employeeName: raw.employeeName,
    terminationHrOrderId: raw.terminationHrOrderId ?? null,
    contractId: raw.contractId ?? null,
    terminationDate: raw.terminationDate,
    severanceDays: raw.severanceDays,
    severanceMultiplierBps: raw.severanceMultiplierBps,
    unusedVacationDays: raw.unusedVacationDays,
    status,
    statusLabel: (raw.statusLabel as string | undefined) ?? ACCRUAL_STATUS_LABEL[status] ?? raw.status,
    averageEarningsKopecks: asKopecks(raw.averageEarningsKopecks ?? 0),
    averageDailyKopecks: asKopecks(raw.averageDailyKopecks ?? 0),
    severanceAmountKopecks: asKopecks(raw.severanceAmountKopecks ?? 0),
    vacationCompensationKopecks: asKopecks(raw.vacationCompensationKopecks ?? 0),
    exemptAmountKopecks: asKopecks(raw.exemptAmountKopecks ?? 0),
    taxableAmountKopecks: asKopecks(raw.taxableAmountKopecks ?? 0),
    grossAmount: asKopecks(raw.grossAmount),
    ndfl: asKopecks(raw.ndfl),
    contributions: asKopecks(raw.contributions),
    netAmount: asKopecks(raw.netAmount),
    deductionAmount: asKopecks(raw.deductionAmount ?? 0),
    payableAmount: asKopecks(raw.payableAmount ?? raw.netAmount),
    currency: raw.currency ?? 'RUB',
    breakdown: raw.breakdown ?? null,
    warnings: raw.warnings ?? [],
    paidAt: raw.paidAt ?? null,
    walletId: raw.walletId ?? null,
    transactionId: raw.transactionId ?? null,
    createdAt: raw.createdAt,
    updatedAt: raw.updatedAt ?? null,
  };
}

export interface SeverancePayload {
  employeeId?: number;
  terminationDate?: string | null;
  terminationHrOrderId?: number | null;
  contractId?: number | null;
  severanceDays?: number | null;
  severanceMultiplierBps?: number | null;
  unusedVacationDays?: number | null;
}

export type EnforcementDocumentKind = 'alimony' | 'writ' | 'other';
export type EnforcementDocumentStatus = 'active' | 'suspended' | 'closed' | 'cancelled';
export const ENFORCEMENT_KIND_LABEL: Record<EnforcementDocumentKind, string> = {
  alimony: 'Алименты',
  writ: 'Исполнительный лист',
  other: 'Иное удержание',
};

export interface EnforcementDocument {
  id: number;
  employeeId: number;
  employeeName: string;
  kind: EnforcementDocumentKind;
  kindLabel: string;
  recipient: string;
  basisDocument: string;
  percentBps: number | null;
  fixedAmountKopecks: Kopecks | null;
  periodStart: string;
  periodEnd: string | null;
  maxWithholdingBps: number | null;
  priority: number;
  scanAttachmentId: number | null;
  status: EnforcementDocumentStatus;
  statusLabel: string;
  createdAt: string;
  updatedAt: string | null;
}

export function enforcementDocumentFromApi(raw: RawEnforcementDocument): EnforcementDocument {
  const kind = raw.kind as EnforcementDocumentKind;
  const status = raw.status as EnforcementDocumentStatus;
  return {
    ...raw,
    kind,
    kindLabel: raw.kindLabel ?? ENFORCEMENT_KIND_LABEL[kind] ?? raw.kind,
    status,
    statusLabel: raw.statusLabel ?? raw.status,
    percentBps: raw.percentBps ?? null,
    fixedAmountKopecks: raw.fixedAmountKopecks == null ? null : asKopecks(raw.fixedAmountKopecks),
    periodEnd: raw.periodEnd ?? null,
    maxWithholdingBps: raw.maxWithholdingBps ?? null,
    priority: raw.priority ?? 100,
    scanAttachmentId: raw.scanAttachmentId ?? null,
    updatedAt: raw.updatedAt ?? null,
  };
}

interface RawEnforcementDocument extends Record<string, unknown> {
  id: number;
  employeeId: number;
  employeeName: string;
  kind: string;
  kindLabel?: string;
  recipient: string;
  basisDocument: string;
  percentBps?: number | null;
  fixedAmountKopecks?: number | null;
  periodStart: string;
  periodEnd?: string | null;
  maxWithholdingBps?: number | null;
  priority?: number;
  scanAttachmentId?: number | null;
  status: string;
  statusLabel?: string;
  createdAt: string;
  updatedAt?: string | null;
}

export interface EnforcementDocumentPayload {
  employeeId?: number;
  kind?: EnforcementDocumentKind;
  recipient?: string;
  basisDocument?: string;
  percentBps?: number | null;
  fixedAmountKopecks?: number | null;
  periodStart?: string;
  periodEnd?: string | null;
  maxWithholdingBps?: number | null;
  priority?: number;
  scanAttachmentId?: number | null;
  status?: EnforcementDocumentStatus;
}

export type EnforcementWithholdingStatus = 'withheld' | 'transferred' | 'cancelled';
export interface EnforcementWithholding {
  id: number;
  documentId: number;
  employeeId: number;
  sourceType: string;
  sourceId: number;
  accrualDate: string;
  baseAmountKopecks: Kopecks;
  claimedAmountKopecks: Kopecks;
  withheldAmountKopecks: Kopecks;
  transferredAmountKopecks: Kopecks;
  arrearsBeforeKopecks: Kopecks;
  arrearsAfterKopecks: Kopecks;
  priority: number;
  status: EnforcementWithholdingStatus;
  statusLabel: string;
  transferredAt: string | null;
  createdAt: string;
}

export function enforcementWithholdingFromApi(raw: RawEnforcementWithholding): EnforcementWithholding {
  const status = raw.status as EnforcementWithholdingStatus;
  return {
    ...raw,
    status,
    statusLabel: raw.statusLabel ?? raw.status,
    baseAmountKopecks: asKopecks(raw.baseAmountKopecks ?? raw.baseAmount ?? 0),
    claimedAmountKopecks: asKopecks(raw.claimedAmountKopecks ?? raw.claimedAmount ?? 0),
    withheldAmountKopecks: asKopecks(raw.withheldAmountKopecks ?? raw.withheldAmount ?? 0),
    transferredAmountKopecks: asKopecks(raw.transferredAmountKopecks ?? raw.transferredAmount ?? 0),
    arrearsBeforeKopecks: asKopecks(raw.arrearsBeforeKopecks ?? 0),
    arrearsAfterKopecks: asKopecks(raw.arrearsAfterKopecks ?? 0),
    transferredAt: raw.transferredAt ?? null,
  };
}

interface RawEnforcementWithholding extends Record<string, unknown> {
  id: number;
  documentId: number;
  employeeId: number;
  sourceType: string;
  sourceId: number;
  accrualDate: string;
  baseAmountKopecks?: number;
  baseAmount?: number;
  claimedAmountKopecks?: number;
  claimedAmount?: number;
  withheldAmountKopecks?: number;
  withheldAmount?: number;
  transferredAmountKopecks?: number;
  transferredAmount?: number;
  arrearsBeforeKopecks?: number;
  arrearsAfterKopecks?: number;
  priority: number;
  status: string;
  statusLabel?: string;
  transferredAt?: string | null;
  createdAt: string;
}

export interface NdflReportEntry {
  sourceType: string;
  sourceId: number;
  employeeId: number;
  employeeName: string | null;
  incomeDate: string;
  paymentDate: string | null;
  incomeCode: string;
  amountKopecks: Kopecks;
  deductionKopecks: Kopecks;
  taxableBaseKopecks: Kopecks;
  taxAssessedKopecks: Kopecks;
  taxWithheldKopecks: Kopecks;
  rateBps: number;
  legacy: boolean;
  sourceStatus: string;
}

export interface Ndfl6Report {
  year: number;
  quarter: number;
  periodStart: string;
  periodEnd: string;
  generatedAt: string;
  section1: {
    rateBps: number;
    rateLabel: string;
    line020: number;
    line030: number;
    line040: number;
    line060: number;
    line070: number;
    taxableBaseKopecks: number;
  }[];
  section2: {
    incomeCode: string;
    dateOfReceipt: string;
    dateOfWithholding: string;
    paymentDate: string;
    deadlineDate: string;
    amountKopecks: number;
    taxWithheldKopecks: number;
    count: number;
  }[];
  totals: {
    incomeKopecks: number;
    deductionKopecks: number;
    taxableBaseKopecks: number;
    taxAssessedKopecks: number;
    taxWithheldKopecks: number;
  };
  entries: RawNdflEntry[];
  warnings: string[];
}

interface RawNdflEntry {
  sourceType: string;
  sourceId: number;
  employeeId: number;
  employeeName?: string | null;
  incomeDate: string;
  paymentDate?: string | null;
  incomeCode: string;
  amountKopecks: number;
  deductionKopecks: number;
  taxableBaseKopecks: number;
  taxAssessedKopecks: number;
  taxWithheldKopecks: number;
  rateBps?: number;
  legacy?: boolean;
  sourceStatus?: string;
}

export function ndfl6ReportFromApi(raw: Omit<Ndfl6Report, 'entries'> & { entries?: RawNdflEntry[] }): Ndfl6Report {
  return {
    ...raw,
    entries: (raw.entries ?? []).map((entry) => ({
      sourceType: entry.sourceType,
      sourceId: entry.sourceId,
      employeeId: entry.employeeId,
      employeeName: entry.employeeName ?? null,
      incomeDate: entry.incomeDate,
      paymentDate: entry.paymentDate ?? null,
      incomeCode: entry.incomeCode,
      amountKopecks: asKopecks(entry.amountKopecks),
      deductionKopecks: asKopecks(entry.deductionKopecks),
      taxableBaseKopecks: asKopecks(entry.taxableBaseKopecks),
      taxAssessedKopecks: asKopecks(entry.taxAssessedKopecks),
      taxWithheldKopecks: asKopecks(entry.taxWithheldKopecks),
      rateBps: entry.rateBps ?? 1300,
      legacy: entry.legacy ?? false,
      sourceStatus: entry.sourceStatus ?? '',
    })),
  };
}

export interface Ndfl2Item {
  employeeId: number;
  employeeName: string;
  inn: string | null;
  birthDate: string | null;
  address: string | null;
  status: string;
  ready: boolean;
  missingFields: string[];
  incomeCodes: {
    incomeCode: string;
    amountKopecks: Kopecks;
    deductionKopecks: Kopecks;
    taxableBaseKopecks: Kopecks;
    taxAssessedKopecks: Kopecks;
    taxWithheldKopecks: Kopecks;
    entriesCount: number;
  }[];
  totalIncomeKopecks: Kopecks;
  totalDeductionKopecks: Kopecks;
  totalTaxableBaseKopecks: Kopecks;
  totalTaxAssessedKopecks: Kopecks;
  totalTaxWithheldKopecks: Kopecks;
  entriesCount: number;
  warnings: string[];
}

export interface Ndfl2Report {
  year: number;
  employeeId: number | null;
  generatedAt: string;
  items: Ndfl2Item[];
  warnings: string[];
}

interface RawNdfl2Report extends Omit<Ndfl2Report, 'items'> {
  items?: {
    employeeId: number;
    employeeName: string;
    inn?: string | null;
    birthDate?: string | null;
    address?: string | null;
    status: string;
    ready?: boolean;
    missingFields?: string[];
    incomeCodes?: {
      incomeCode: string;
      amountKopecks: number;
      deductionKopecks: number;
      taxableBaseKopecks: number;
      taxAssessedKopecks: number;
      taxWithheldKopecks: number;
      entriesCount?: number;
    }[];
    totalIncomeKopecks?: number;
    totalDeductionKopecks?: number;
    totalTaxableBaseKopecks?: number;
    totalTaxAssessedKopecks?: number;
    totalTaxWithheldKopecks?: number;
    entriesCount?: number;
    warnings?: string[];
  }[];
}

export function ndfl2ReportFromApi(raw: RawNdfl2Report): Ndfl2Report {
  return {
    year: raw.year,
    employeeId: raw.employeeId ?? null,
    generatedAt: raw.generatedAt,
    warnings: raw.warnings ?? [],
    items: (raw.items ?? []).map((item) => ({
      employeeId: item.employeeId,
      employeeName: item.employeeName,
      inn: item.inn ?? null,
      birthDate: item.birthDate ?? null,
      address: item.address ?? null,
      status: item.status,
      ready: item.ready ?? false,
      missingFields: item.missingFields ?? [],
      incomeCodes: (item.incomeCodes ?? []).map((code) => ({
        incomeCode: code.incomeCode,
        amountKopecks: asKopecks(code.amountKopecks),
        deductionKopecks: asKopecks(code.deductionKopecks),
        taxableBaseKopecks: asKopecks(code.taxableBaseKopecks),
        taxAssessedKopecks: asKopecks(code.taxAssessedKopecks),
        taxWithheldKopecks: asKopecks(code.taxWithheldKopecks),
        entriesCount: code.entriesCount ?? 0,
      })),
      totalIncomeKopecks: asKopecks(item.totalIncomeKopecks ?? 0),
      totalDeductionKopecks: asKopecks(item.totalDeductionKopecks ?? 0),
      totalTaxableBaseKopecks: asKopecks(item.totalTaxableBaseKopecks ?? 0),
      totalTaxAssessedKopecks: asKopecks(item.totalTaxAssessedKopecks ?? 0),
      totalTaxWithheldKopecks: asKopecks(item.totalTaxWithheldKopecks ?? 0),
      entriesCount: item.entriesCount ?? 0,
      warnings: item.warnings ?? [],
    })),
  };
}

export interface PayrollReportExport {
  id: number;
  reportType: string;
  year: number;
  quarter: number | null;
  employeeId: number | null;
  warnings: string[];
  fileName: string;
  mimeType: string;
  size: number;
  downloadUrl: string;
  createdAt: string;
}

export function payrollReportExportFromApi(raw: PayrollReportExport): PayrollReportExport {
  return { ...raw, warnings: raw.warnings ?? [] };
}
