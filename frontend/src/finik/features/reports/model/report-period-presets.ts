/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
  currentMonthRange,
  currentQuarterRange,
  currentYearRange,
} from '../../../shared/lib/date';

export type ReportPeriodPreset = 'month' | 'quarter' | 'year' | 'custom';

export const REPORT_PERIOD_PRESETS: readonly { id: Exclude<ReportPeriodPreset, 'custom'>; label: string }[] = [
  { id: 'month', label: 'Месяц' },
  { id: 'quarter', label: 'Квартал' },
  { id: 'year', label: 'Год' },
];

export function periodPresetRange(
  preset: Exclude<ReportPeriodPreset, 'custom'>,
): { from: string; to: string } {
  if (preset === 'month') return currentMonthRange();
  if (preset === 'quarter') return currentQuarterRange();
  return currentYearRange();
}

export function detectPeriodPreset(from: string, to: string): ReportPeriodPreset {
  for (const preset of REPORT_PERIOD_PRESETS) {
    const range = periodPresetRange(preset.id);
    if (range.from === from && range.to === to) return preset.id;
  }
  return 'custom';
}
