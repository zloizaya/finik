/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  groupHumanizedPayrollWarnings,
  humanizePayrollWarning,
  humanizePayrollWarnings,
  payrollWarningGroup,
} from './payroll-warnings';

describe('payroll warning mapper', () => {
  it('maps sick leave manual warnings to human texts', () => {
    expect(humanizePayrollWarning('manual_earnings_year_2024_used')).toBe(
      'Использован ручной доход за 2024 год',
    );
    expect(humanizePayrollWarning('manual_earnings_year_2025_used')).toBe(
      'Использован ручной доход за 2025 год',
    );
    expect(humanizePayrollWarning('manual_experience_override_used')).toBe(
      'Использован ручной страховой стаж',
    );
    expect(humanizePayrollWarning('reference_year_2024_limit_applied')).toBe(
      'Применён предельный лимит доходов за 2024 год',
    );
    expect(humanizePayrollWarning('mrot_daily_floor_applied')).toContain('МРОТ');
    expect(humanizePayrollWarning('sick_leave_monthly_limit_applied:2026-04')).toBe(
      'Применён месячный лимит пособия',
    );
    expect(humanizePayrollWarning('payroll_recalculation_failed:42; missing calendar')).toContain('№42');
    expect(humanizePayrollWarning('payroll_recalculation_failed:42; missing calendar')).not.toContain('payroll_recalculation_failed');
  });

  it('hides raw codes for unknown warnings with neutral fallback', () => {
    const message = humanizePayrollWarning('some_unknown_code_xyz');
    expect(message).toBe(
      'Есть замечание к расчёту — проверьте исходные данные и настройки профиля.',
    );
    expect(message).not.toContain('some_unknown_code_xyz');
    expect(humanizePayrollWarning('unknown_contribution_tariff_code:custom')).not.toContain(
      'unknown_contribution_tariff_code',
    );
  });

  it('deduplicates and groups warnings', () => {
    const warnings = [
      'manual_earnings_year_2024_used',
      'manual_earnings_year_2024_used',
      'manual_experience_override_used',
      'mrot_daily_floor_applied',
      'mystery_code',
    ];
    expect(humanizePayrollWarnings(warnings)).toEqual([
      'Использован ручной доход за 2024 год',
      'Использован ручной страховой стаж',
      'Средний дневной заработок ниже МРОТ — применён МРОТ-минимум',
      'Есть замечание к расчёту — проверьте исходные данные и настройки профиля.',
    ]);

    const groups = groupHumanizedPayrollWarnings(warnings);
    expect(groups).toEqual([
      {
        group: 'manual',
        label: 'Ручные данные',
        warnings: ['Использован ручной доход за 2024 год', 'Использован ручной страховой стаж'],
      },
      {
        group: 'limits',
        label: 'Лимиты и МРОТ',
        warnings: ['Средний дневной заработок ниже МРОТ — применён МРОТ-минимум'],
      },
      {
        group: 'other',
        label: 'Прочее',
        warnings: ['Есть замечание к расчёту — проверьте исходные данные и настройки профиля.'],
      },
    ]);
    expect(payrollWarningGroup('manual_experience_override_used')).toBe('manual');
    expect(payrollWarningGroup('mrot_daily_floor_applied')).toBe('limits');
  });
});
