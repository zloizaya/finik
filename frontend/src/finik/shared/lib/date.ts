/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';

/**
 * Date helpers. The API uses `Y-m-d`, the UI shows `dd.MM.yyyy`.
 * All work goes through @gravity-ui/date-utils DateTime (never raw Date objects
 * where avoidable).
 */

export const API_DATE_FORMAT = 'YYYY-MM-DD';
export const UI_DATE_FORMAT = 'DD.MM.YYYY';

/** DateTime -> API string (Y-m-d). */
export function toApiDate(value: DateTime): string {
  return value.format(API_DATE_FORMAT);
}

/** API string (Y-m-d) -> DateTime, or null when invalid. */
export function fromApiDate(value: string): DateTime | null {
  const parsed = dateTime({ input: value, format: API_DATE_FORMAT });
  return isDateTimeValid(parsed) ? parsed : null;
}

/** API string (Y-m-d) -> UI string (dd.MM.yyyy). */
export function formatDateRu(value: string): string {
  // API may return a plain date (Y-m-d) or an ISO datetime for audit fields.
  const datePart = value.includes('T') ? value.slice(0, 10) : value.split(' ')[0];
  const parsed = fromApiDate(datePart);
  return parsed ? parsed.format(UI_DATE_FORMAT) : value;
}

/** API string (Y-m-d H:i:s) -> UI string (dd.MM.yyyy HH:mm). */
export function formatDateTimeRu(value: string): string {
  const [datePart, timePart = ''] = value.split(' ');
  const formattedDate = formatDateRu(datePart);
  return timePart.slice(0, 5) ? `${formattedDate} ${timePart.slice(0, 5)}` : formattedDate;
}

export interface DateRange {
  start: DateTime;
  end: DateTime;
}

/** Current calendar month as { start, end } API dates. */
export function currentMonthRange(): { from: string; to: string } {
  const now = dateTime();
  return {
    from: now.startOf('month').format(API_DATE_FORMAT),
    to: now.endOf('month').format(API_DATE_FORMAT),
  };
}

/** Current calendar quarter as API date range. */
export function currentQuarterRange(): { from: string; to: string } {
  const now = dateTime();
  const start = now.startOf('month').subtract(now.month() % 3, 'month');
  return {
    from: start.format(API_DATE_FORMAT),
    to: start.add(2, 'month').endOf('month').format(API_DATE_FORMAT),
  };
}

/** Current calendar year as API date range. */
export function currentYearRange(): { from: string; to: string } {
  const now = dateTime();
  return {
    from: now.startOf('year').format(API_DATE_FORMAT),
    to: now.endOf('year').format(API_DATE_FORMAT),
  };
}

/** Last N calendar months (including current) as API date ranges. */
export function lastMonthsRanges(count: number): { from: string; to: string; label: string }[] {
  const now = dateTime();
  const result: { from: string; to: string; label: string }[] = [];
  for (let i = count - 1; i >= 0; i -= 1) {
    const month = now.subtract(i, 'month');
    result.push({
      from: month.startOf('month').format(API_DATE_FORMAT),
      to: month.endOf('month').format(API_DATE_FORMAT),
      label: month.format('MMM YYYY'),
    });
  }
  return result;
}

export function today(): string {
  return dateTime().format(API_DATE_FORMAT);
}

/** Client-side check `from <= to` on API-formatted strings (ISO strings compare lexicographically). */
export function isRangeValid(from: string, to: string): boolean {
  return from <= to;
}
