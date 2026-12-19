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
