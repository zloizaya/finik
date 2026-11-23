/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { formatDateRu } from '../../../shared/lib/date';

const RELATIVE_FORMATTER = new Intl.RelativeTimeFormat('ru-RU', {
  numeric: 'always',
  style: 'long',
});

const LONG_DATE_FORMATTER = new Intl.DateTimeFormat('ru-RU', {
  day: 'numeric',
  month: 'long',
  year: 'numeric',
});

/** Дата из аудита: `Y-m-d H:i:s` (локально) или ISO с таймзоной. */
export function parseHistoryDate(value: string): Date | null {
  if (!value) return null;

  const source = value.includes('T') ? value : value.replace(' ', 'T');
  const parsed = new Date(source);

  return Number.isNaN(parsed.getTime()) ? null : parsed;
}

/** `23.11.2026, 14:05:09`; секунды показываем, если бэкенд их отдал. */
export function formatHistoryDateTime(value: string): string {
  if (!value) return '—';

  const datePart = value.includes('T') ? value.slice(0, 10) : value.split(' ')[0] ?? '';
  const timePart = value.includes('T') ? value.slice(11, 19) : value.split(' ')[1] ?? '';
  const date = formatDateRu(datePart);
  const time = timePart.slice(0, 8);

  return time ? `${date}, ${time}` : date;
}

/** `2 часа назад`; для свежих событий — «только что». */
export function formatHistoryRelative(value: string, now: number = Date.now()): string {
  const date = parseHistoryDate(value);
  if (date === null) return '';

  const diffSeconds = (date.getTime() - now) / 1000;
  if (Math.abs(diffSeconds) < 45) return 'только что';

  const absoluteSeconds = Math.abs(diffSeconds);
  const target: { divisor: number; unit: Intl.RelativeTimeFormatUnit } =
    absoluteSeconds < 60 * 60
      ? { divisor: 60, unit: 'minute' }
      : absoluteSeconds < 24 * 60 * 60
        ? { divisor: 60 * 60, unit: 'hour' }
        : absoluteSeconds < 7 * 24 * 60 * 60
          ? { divisor: 24 * 60 * 60, unit: 'day' }
          : absoluteSeconds < 30 * 24 * 60 * 60
            ? { divisor: 7 * 24 * 60 * 60, unit: 'week' }
            : absoluteSeconds < 365 * 24 * 60 * 60
              ? { divisor: 30 * 24 * 60 * 60, unit: 'month' }
              : { divisor: 365 * 24 * 60 * 60, unit: 'year' };
  const amount = Math.round(diffSeconds / target.divisor);

  return RELATIVE_FORMATTER.format(amount, target.unit);
}

/** Локальный ключ дня `YYYY-MM-DD` для группировки. */
export function historyDateKey(value: string): string {
  const date = parseHistoryDate(value);
  if (date === null) return value.slice(0, 10);

  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');

  return `${year}-${month}-${day}`;
}

/** «Сегодня», «Вчера» или полная дата. */
export function historyDateLabel(dateKey: string, now: Date = new Date()): string {
  const todayKey = localDateKey(now);
  const yesterday = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1);

  if (dateKey === todayKey) return 'Сегодня';
  if (dateKey === localDateKey(yesterday)) return 'Вчера';

  const [year, month, day] = dateKey.split('-').map(Number);
  if (!year || !month || !day) return dateKey;

  return LONG_DATE_FORMATTER.format(new Date(year, month - 1, day));
}

export interface HistoryGroup<T> {
  key: string;
  label: string;
  entries: T[];
}

/** Группирует уже отсортированную ленту по локальным дням, сохраняя порядок. */
export function groupHistoryEntries<T extends { occurredAt: string }>(
  entries: T[],
  now: Date = new Date(),
): HistoryGroup<T>[] {
  const groups: HistoryGroup<T>[] = [];

  for (const entry of entries) {
    const key = historyDateKey(entry.occurredAt);
    const last = groups[groups.length - 1];
    if (last?.key === key) {
      last.entries.push(entry);
      continue;
    }
    groups.push({ key, label: historyDateLabel(key, now), entries: [entry] });
  }

  return groups;
}

function localDateKey(date: Date): string {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');

  return `${year}-${month}-${day}`;
}
