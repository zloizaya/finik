/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AuditLog } from '../../../entities/audit';
import { formatDateTimeRu } from '../../../shared/lib/date';

const LONG_DATE_FORMATTER = new Intl.DateTimeFormat('ru-RU', {
  day: 'numeric',
  month: 'long',
  year: 'numeric',
  weekday: 'long',
});

export interface AuditDayGroup {
  key: string;
  label: string;
  logs: AuditLog[];
}

/** `Y-m-d H:i:s` (локальное время бэкенда) или ISO с таймзоной -> Date. */
export function parseAuditDate(value: string): Date | null {
  if (value === '') return null;

  const source = value.includes('T') ? value : value.replace(' ', 'T');
  const parsed = new Date(source);
  return Number.isNaN(parsed.getTime()) ? null : parsed;
}

/** Локальный ключ дня `YYYY-MM-DD` для группировки. */
export function auditDateKey(value: string): string {
  const date = parseAuditDate(value);
  if (date === null) return value.slice(0, 10);

  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

/** «Сегодня», «Вчера» или локализованная дата: «9 декабря 2026, среда». */
export function auditDateLabel(dateKey: string, now: Date = new Date()): string {
  const todayKey = localDateKey(now);
  if (dateKey === todayKey) return 'Сегодня';

  const yesterday = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1);
  if (dateKey === localDateKey(yesterday)) return 'Вчера';

  const [year, month, day] = dateKey.split('-').map(Number);
  if (!year || !month || !day) return dateKey;

  return LONG_DATE_FORMATTER.format(new Date(year, month - 1, day));
}

/** Группирует журнал по локальным дням; одинаковые дни не дублируются. */
export function groupAuditLogs(
  logs: AuditLog[],
  now: Date = new Date(),
  groupOrder: 'asc' | 'desc' = 'desc',
): AuditDayGroup[] {
  const byKey = new Map<string, AuditDayGroup>();

  for (const log of logs) {
    const key = auditDateKey(log.createdAt);
    let group = byKey.get(key);
    if (group === undefined) {
      group = { key, label: auditDateLabel(key, now), logs: [] };
      byKey.set(key, group);
    }
    group.logs.push(log);
  }

  return [...byKey.values()].sort((left, right) =>
    groupOrder === 'asc' ? left.key.localeCompare(right.key) : right.key.localeCompare(left.key),
  );
}

export function formatAuditDateTime(value: string): string {
  return formatDateTimeRu(value);
}

function localDateKey(date: Date): string {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}
