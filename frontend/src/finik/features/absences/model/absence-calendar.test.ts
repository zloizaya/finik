/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  buildCalendarDayIndex,
  calendarDayKey,
  monthRange,
  periodTitle,
  rangeDays,
  shiftAnchor,
  weekRange,
} from './absence-calendar';
import type { AbsenceCalendarDay } from '../../../entities/absence';

describe('absence calendar model', () => {
  it('builds an inclusive month range and handles leap February', () => {
    expect(monthRange('2026-02-15')).toEqual({ from: '2026-02-01', to: '2026-02-28' });
    expect(monthRange('2024-02-15')).toEqual({ from: '2024-02-01', to: '2024-02-29' });
    expect(rangeDays('2024-02-28', '2024-03-01')).toEqual([
      '2024-02-28',
      '2024-02-29',
      '2024-03-01',
    ]);
  });

  it('builds a Monday-based week range', () => {
    expect(weekRange('2026-12-07')).toEqual({ from: '2026-12-07', to: '2026-12-13' });
    expect(weekRange('2026-12-13')).toEqual({ from: '2026-12-07', to: '2026-12-13' });
  });

  it('shifts month and week anchors', () => {
    expect(shiftAnchor('2026-01-31', 'month', 1)).toBe('2026-02-01');
    expect(shiftAnchor('2026-01-01', 'month', -1)).toBe('2025-12-01');
    expect(shiftAnchor('2026-12-09', 'week', 1)).toBe('2026-12-14');
  });

  it('indexes calendar days by employee and date', () => {
    const day: AbsenceCalendarDay = {
      date: '2026-12-10',
      employeeId: 2,
      absenceId: 7,
      typeId: 1,
      color: '#4CAF50',
      isStart: true,
      isEnd: false,
    };
    const index = buildCalendarDayIndex([day]);

    expect(index.get(calendarDayKey(2, '2026-12-10'))).toEqual(day);
    expect(index.get(calendarDayKey(2, '2026-12-11'))).toBeUndefined();
  });

  it('labels periods in Russian', () => {
    expect(periodTitle('2026-12-07', 'month')).toContain('2026');
    expect(periodTitle('2026-12-07', 'week')).toContain('декабря');
  });
});
