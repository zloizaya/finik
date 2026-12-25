/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export type EmployeeCalendarEventType =
  | 'birthday'
  | 'work_anniversary'
  | 'probation_end'
  | 'contract_end'
  | 'document_expiring'
  | 'certification_expiring'
  | 'consent_expiring'
  | 'absence';

export const EMPLOYEE_CALENDAR_EVENT_TYPES: EmployeeCalendarEventType[] = [
  'birthday',
  'work_anniversary',
  'probation_end',
  'contract_end',
  'document_expiring',
  'certification_expiring',
  'consent_expiring',
  'absence',
];

export const EMPLOYEE_CALENDAR_EVENT_LABEL: Record<EmployeeCalendarEventType, string> = {
  birthday: 'День рождения',
  work_anniversary: 'Годовщина работы',
  probation_end: 'Конец испытательного срока',
  contract_end: 'Окончание договора',
  document_expiring: 'Истекает документ',
  certification_expiring: 'Истекает сертификация',
  consent_expiring: 'Истекает согласие',
  absence: 'Отсутствие',
};

export type EmployeeCalendarMetaValue = string | number | boolean | null;

export interface EmployeeCalendarEvent {
  date: string;
  type: EmployeeCalendarEventType;
  employeeId: number;
  employeeName: string;
  title: string;
  meta: Record<string, EmployeeCalendarMetaValue>;
}

export interface EmployeeCalendarResponse {
  events: EmployeeCalendarEvent[];
}

interface RawEmployeeCalendarEvent {
  date: string;
  type: string;
  employeeId: number;
  employeeName?: string | null;
  title: string;
  meta?: Record<string, unknown> | null;
}

/** Приводит событие календаря из API к доменному виду. */
export function employeeCalendarEventFromApi(raw: RawEmployeeCalendarEvent): EmployeeCalendarEvent {
  const meta: Record<string, EmployeeCalendarMetaValue> = {};
  for (const [key, value] of Object.entries(raw.meta ?? {})) {
    if (value === null || ['string', 'number', 'boolean'].includes(typeof value)) {
      meta[key] = value as EmployeeCalendarMetaValue;
    }
  }

  return {
    date: raw.date.slice(0, 10),
    type: raw.type as EmployeeCalendarEventType,
    employeeId: raw.employeeId,
    employeeName: raw.employeeName ?? `Сотрудник #${raw.employeeId}`,
    title: raw.title,
    meta,
  };
}

/** Короткая подпись к метаданным события для таблицы/виджета. */
export function employeeCalendarMetaSummary(event: EmployeeCalendarEvent): string {
  const { meta } = event;
  const parts: string[] = [];
  if (typeof meta.age === 'number') parts.push(`Возраст: ${meta.age}`);
  if (typeof meta.years === 'number') parts.push(`Стаж: ${meta.years}`);
  if (typeof meta.contractTypeLabel === 'string') parts.push(`Тип: ${meta.contractTypeLabel}`);
  if (typeof meta.kindName === 'string') parts.push(`Вид: ${meta.kindName}`);
  if (typeof meta.consentTypeLabel === 'string') parts.push(`Тип: ${meta.consentTypeLabel}`);
  if (typeof meta.startDate === 'string' && typeof meta.endDate === 'string') {
    parts.push(`${meta.startDate} — ${meta.endDate}`);
  }
  if (parts.length > 0) return parts.join(' · ');
  return Object.entries(meta)
    .filter(([key, value]) => value !== null && !['expiresAt', 'date'].includes(key))
    .slice(0, 2)
    .map(([key, value]) => `${key}: ${String(value)}`)
    .join(' · ');
}
