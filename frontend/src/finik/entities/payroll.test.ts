/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  payrollAdjustmentFromApi,
  payrollCalendarFromApi,
  payrollPolicyFromApi,
  payrollProfileFromApi,
  sickLeaveFromApi,
  sickLeavePreviewFromApi,
} from './payroll';

describe('payroll entity mappers', () => {
  it('maps policy, calendar, profile and adjustment payloads', () => {
    const policy = payrollPolicyFromApi({
      id: 1,
      effectiveFrom: '2026-01-01',
      name: 'Политика',
      status: 'active',
      config: {
        ndflBrackets: [{ upToKopecks: null, rateBps: 1300 }],
        contributionBaseLimitKopecks: 1000000,
        contributionTariffs: [{ code: 'default', withinLimitBps: 3000, aboveLimitBps: 0 }],
      },
      createdAt: '2026-01-01T00:00:00+00:00',
      updatedAt: null,
    });
    expect(policy.status).toBe('active');
    expect(policy.config.ndflBrackets[0].rateBps).toBe(1300);

    const calendar = payrollCalendarFromApi({
      year: 2026,
      totalDays: 1,
      workingDays: 0,
      source: 'xmlcalendar.ru',
      fetchedAt: '2026-12-20T10:30:00+03:00',
      forecast: false,
      overridesCount: 1,
      days: [{ date: '2026-01-01', isWorking: false, source: 'manual', isOverride: true }],
    });
    expect(calendar.days[0].note).toBeNull();
    expect(calendar.days[0].source).toBe('manual');
    expect(calendar.days[0].isOverride).toBe(true);
    expect(calendar.source).toBe('xmlcalendar.ru');
    expect(calendar.fetchedAt).toBe('2026-12-20T10:30:00+03:00');
    expect(calendar.forecast).toBe(false);
    expect(calendar.overridesCount).toBe(1);

    const profile = payrollProfileFromApi({
      employeeId: 7,
      employeeName: 'Иванов',
      isDefault: false,
      taxResidency: 'resident',
      insuranceExperienceMonths: 12,
      districtCoefficientBps: 11000,
      contributionTariffCode: 'default',
      monthlyNdflDeduction: 140000,
      regionalMrotKopecks: null,
      dealKpiRateBps: 0,
      createdAt: '2026-01-01T00:00:00+00:00',
      updatedAt: null,
    });
    expect(profile.monthlyNdflDeduction).toBe(140000);
    expect(profile.regionalMrotKopecks).toBeNull();

    const adjustment = payrollAdjustmentFromApi({
      id: 3,
      employeeId: 7,
      period: '2026-09-10',
      kind: 'bonus',
      amount: 200000,
      taxable: true,
      contributionBase: true,
      createdAt: '2026-09-10T00:00:00+00:00',
      updatedAt: null,
    });
    expect(adjustment.employeeName).toBeNull();
    expect(adjustment.comment).toBeNull();
    expect(adjustment.amount).toBe(200000);
  });

  it('maps sick leave entity and preview with kopecks and labels', () => {
    const sickLeave = sickLeaveFromApi({
      id: 9,
      employeeId: 7,
      employeeName: 'Иванов Иван Иванович',
      certificateNumber: 'ЭЛН-1',
      issueDate: '2026-04-01',
      startDate: '2026-04-01',
      endDate: '2026-04-10',
      cause: 'general_illness',
      status: 'draft',
      manualEarningsYear1Kopecks: 36500000,
      manualEarningsYear2Kopecks: null,
      insuranceExperienceMonthsOverride: 120,
      policyId: 2,
      breakdown: { days: { totalCalendarDays: 10 } },
      employerAmount: 300000,
      sfrAmount: 700000,
      grossAmount: 1000000,
      ndfl: 130000,
      ndflEmployer: 39000,
      ndflSfr: 91000,
      contributions: 90000,
      netAmount: 261000,
      netSfrAmount: 609000,
      totalNetAmount: 870000,
      warnings: ['manual_earnings_year_2024_used'],
      createdByUserId: 1,
      createdAt: '2026-04-01T00:00:00+00:00',
      updatedAt: null,
    });

    expect(sickLeave.status).toBe('draft');
    expect(sickLeave.statusLabel).toBe('Черновик');
    expect(sickLeave.causeLabel).toBe('Общее заболевание');
    expect(sickLeave.referenceYear1).toBe(2024);
    expect(sickLeave.referenceYear2).toBe(2025);
    expect(sickLeave.manualEarningsYear2Kopecks).toBeNull();
    expect(sickLeave.employerAmount).toBe(300000);
    expect(sickLeave.warnings).toEqual(['manual_earnings_year_2024_used']);

    const preview = sickLeavePreviewFromApi({
      employeeId: 7,
      employeeName: 'Иванов Иван Иванович',
      certificateNumber: 'ЭЛН-1',
      issueDate: '2026-04-01',
      startDate: '2026-04-01',
      endDate: '2026-04-10',
      cause: 'work_injury',
      policyId: 2,
      policyName: 'Политика 2026',
      currency: 'RUB',
      employerAmount: 300000,
      sfrAmount: 700000,
      grossAmount: 1000000,
      ndfl: 130000,
      ndflEmployer: 39000,
      ndflSfr: 91000,
      contributions: 90000,
      netAmount: 261000,
      netSfrAmount: 609000,
      totalNetAmount: 870000,
      breakdown: { daily: { baseKopecks: 100000, rateBps: 10000, benefitKopecks: 100000, mrotApplied: false } },
      warnings: [],
    });

    expect(preview.causeLabel).toBe('Производственная травма');
    expect(preview.sfrAmount).toBe(700000);
    expect(preview.totalNetAmount).toBe(870000);
    expect(preview.breakdown.daily?.benefitKopecks).toBe(100000);
  });
});
