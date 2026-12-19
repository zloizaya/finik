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
      days: [{ date: '2026-01-01', isWorking: false }],
    });
    expect(calendar.days[0].note).toBeNull();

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
});
