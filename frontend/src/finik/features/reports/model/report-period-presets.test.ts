/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { currentMonthRange, currentQuarterRange, currentYearRange } from '../../../shared/lib/date';
import { detectPeriodPreset, periodPresetRange } from './report-period-presets';

describe('report-period-presets', () => {
  it('recognizes current month, quarter and year ranges', () => {
    expect(periodPresetRange('month')).toEqual(currentMonthRange());
    expect(periodPresetRange('quarter')).toEqual(currentQuarterRange());
    expect(periodPresetRange('year')).toEqual(currentYearRange());

    const month = currentMonthRange();
    const quarter = currentQuarterRange();
    const year = currentYearRange();
    expect(detectPeriodPreset(month.from, month.to)).toBe('month');
    expect(detectPeriodPreset(quarter.from, quarter.to)).toBe('quarter');
    expect(detectPeriodPreset(year.from, year.to)).toBe('year');
    expect(detectPeriodPreset('2020-01-01', '2020-01-31')).toBe('custom');
  });
});
