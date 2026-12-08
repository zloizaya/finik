/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
  addDays,
  addMonths,
  addWeeks,
  eachDayOfInterval,
  endOfMonth,
  endOfWeek,
  format,
  parseISO,
  startOfMonth,
  startOfWeek,
} from 'date-fns';
import type { AbsenceCalendarDay } from '../../../entities/absence';

export type AbsenceView = 'month' | 'week';

const API_DATE = 'yyyy-MM-dd';
const WEEK_STARTS_ON = 1 as const;

/** Первый и последний день месяца, в котором находится `anchor` (Y-m-d). */
export function monthRange(anchor: string): { from: string; to: string } {
  const date = parseISO(anchor);
  return {
    from: format(startOfMonth(date), API_DATE),
    to: format(endOfMonth(date), API_DATE),
  };
}

/** Понедельник–воскресенье недели, в которую попадает `anchor`. */
export function weekRange(anchor: string): { from: string; to: string } {
  const date = parseISO(anchor);
  return {
    from: format(startOfWeek(date, { weekStartsOn: WEEK_STARTS_ON }), API_DATE),
    to: format(endOfWeek(date, { weekStartsOn: WEEK_STARTS_ON }), API_DATE),
  };
}

/** Диапазон текущего вида (месяц/неделя). */
export function periodRange(anchor: string, view: AbsenceView): { from: string; to: string } {
  return view === 'month' ? monthRange(anchor) : weekRange(anchor);
}

/** Сдвиг периода на ±1 месяц/неделю; якорь остаётся первой датой нового периода. */
export function shiftAnchor(anchor: string, view: AbsenceView, direction: -1 | 1): string {
  const date = parseISO(anchor);
  const shifted = view === 'month'
    ? addMonths(date, direction)
    : addWeeks(date, direction);
  return format(view === 'month' ? startOfMonth(shifted) : startOfWeek(shifted, { weekStartsOn: WEEK_STARTS_ON }), API_DATE);
}

/** Все даты диапазона включительно (Y-m-d). */
export function rangeDays(from: string, to: string): string[] {
  if (from > to) return [];
  return eachDayOfInterval({ start: parseISO(from), end: parseISO(to) }).map((date) =>
    format(date, API_DATE),
  );
}

export function previousDate(date: string): string {
  return format(addDays(parseISO(date), -1), API_DATE);
}

export function nextDate(date: string): string {
  return format(addDays(parseISO(date), 1), API_DATE);
}

/** Ключ ячейки «сотрудник + день». */
export function calendarDayKey(employeeId: number, date: string): string {
  return `${employeeId}:${date}`;
}

/** Индекс дней календаря по ключу `employeeId:date`. */
export function buildCalendarDayIndex(
  days: readonly AbsenceCalendarDay[],
): Map<string, AbsenceCalendarDay> {
  const index = new Map<string, AbsenceCalendarDay>();
  for (const day of days) {
    index.set(calendarDayKey(day.employeeId, day.date), day);
  }
  return index;
}

/** День недели (пн, вт, …) для заголовка колонки. */
export function weekdayShort(date: string): string {
  return new Intl.DateTimeFormat('ru-RU', { weekday: 'short' }).format(parseISO(date));
}

/** Число месяца для заголовка колонки. */
export function dayNumber(date: string): string {
  return format(parseISO(date), 'd');
}

/** Заголовок периода: «Декабрь 2026» / «7–13 декабря 2026». */
export function periodTitle(anchor: string, view: AbsenceView): string {
  const { from, to } = periodRange(anchor, view);
  if (view === 'month') {
    return new Intl.DateTimeFormat('ru-RU', { month: 'long', year: 'numeric' }).format(parseISO(from));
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

/** Выходной ли день (для подсветки колонки). */
export function isWeekend(date: string): boolean {
  const weekday = parseISO(date).getDay();
  return weekday === 0 || weekday === 6;
}

/** Сегодняшняя дата в API-формате. */
export function todayApiDate(): string {
  return format(new Date(), API_DATE);
}
