/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
  addDays,
  addMonths,
  addWeeks,
  endOfMonth,
  endOfWeek,
  format,
  parseISO,
  startOfMonth,
  startOfWeek,
} from 'date-fns';

export type EmployeeCalendarView = 'month' | 'week';

const API_DATE = 'yyyy-MM-dd';
const WEEK_STARTS_ON = 1 as const;

export function calendarMonthRange(anchor: string): { from: string; to: string } {
  const date = parseISO(anchor);
  return {
    from: format(startOfMonth(date), API_DATE),
    to: format(endOfMonth(date), API_DATE),
  };
}

export function calendarWeekRange(anchor: string): { from: string; to: string } {
  const date = parseISO(anchor);
  return {
    from: format(startOfWeek(date, { weekStartsOn: WEEK_STARTS_ON }), API_DATE),
    to: format(endOfWeek(date, { weekStartsOn: WEEK_STARTS_ON }), API_DATE),
  };
}

export function calendarPeriodRange(
  anchor: string,
  view: EmployeeCalendarView,
): { from: string; to: string } {
  return view === 'month' ? calendarMonthRange(anchor) : calendarWeekRange(anchor);
}

export function shiftCalendarAnchor(
  anchor: string,
  view: EmployeeCalendarView,
  direction: -1 | 1,
): string {
  const date = parseISO(anchor);
  const shifted = view === 'month' ? addMonths(date, direction) : addWeeks(date, direction);
  return format(
    view === 'month'
      ? startOfMonth(shifted)
      : startOfWeek(shifted, { weekStartsOn: WEEK_STARTS_ON }),
    API_DATE,
  );
}

export function calendarPeriodTitle(anchor: string, view: EmployeeCalendarView): string {
  const { from, to } = calendarPeriodRange(anchor, view);
  if (view === 'month') {
    return new Intl.DateTimeFormat('ru-RU', { month: 'long', year: 'numeric' }).format(
      parseISO(from),
    );
  }

  const start = parseISO(from);
  const end = parseISO(to);
  const sameMonth = start.getMonth() === end.getMonth();
  const startLabel = new Intl.DateTimeFormat('ru-RU', {
    day: 'numeric',
    month: sameMonth ? undefined : 'long',
  }).format(start);
  const endLabel = new Intl.DateTimeFormat('ru-RU', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(end);

  return `${startLabel} — ${endLabel}`;
}

export function calendarToday(): string {
  return format(new Date(), API_DATE);
}

export function calendarHorizon(days: number, from = calendarToday()): string {
  return format(addDays(parseISO(from), days), API_DATE);
}
