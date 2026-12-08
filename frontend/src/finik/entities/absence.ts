/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** Справочник типов отсутствий (`GET /absence-types`). */
export interface AbsenceType {
  id: number;
  name: string;
  code: string;
  color: string;
  isActive: boolean;
  sortOrder: number;
  usageCount: number;
  createdAt?: string;
  updatedAt?: string | null;
}

/** Отсутствие сотрудника; даты включительно (`GET /absences`). */
export interface Absence {
  id: number;
  employeeId: number;
  employeeName: string | null;
  typeId: number;
  typeName: string | null;
  color: string;
  startDate: string;
  endDate: string;
  comment: string | null;
  createdByUserId: number | null;
  createdByName: string | null;
  createdAt: string;
  updatedAt: string | null;
  deletedAt: string | null;
}

/** Сотрудник для фильтров и календаря (`GET /absences/employees`). */
export interface AbsenceEmployee {
  employeeId: number;
  fullName: string;
  position: string;
  status: string;
}

/** Один день отсутствия в календаре. */
export interface AbsenceCalendarDay {
  date: string;
  employeeId: number;
  absenceId: number;
  typeId: number;
  color: string;
  isStart: boolean;
  isEnd: boolean;
}

/** Ответ `GET /absences/calendar`. */
export interface AbsenceCalendar {
  from: string;
  to: string;
  employees: AbsenceEmployee[];
  days: AbsenceCalendarDay[];
}

export interface AbsenceFilters {
  from?: string;
  to?: string;
  employeeId?: number | null;
  typeId?: number | null;
}

export interface AbsencePayload {
  employeeId: number;
  typeId: number;
  startDate: string;
  endDate: string;
  comment?: string | null;
}

export interface AbsenceTypePayload {
  name?: string;
  code?: string;
  color?: string | null;
  sortOrder?: number;
  isActive?: boolean;
}

/** Конфликт из 409 `ABSENCE_OVERLAP`. */
export interface AbsenceOverlapConflict {
  id: number;
  employeeId: number;
  employeeName: string | null;
  typeId: number;
  typeName: string;
  startDate: string;
  endDate: string;
}

export const ABSENCE_TYPE_DEFAULT_COLOR = '#9E9E9E';

/** Приводит тип из API к доменному виду (аддитивно к старым ответам). */
export function absenceTypeFromApi(raw: AbsenceType): AbsenceType {
  return {
    ...raw,
    color: raw.color || ABSENCE_TYPE_DEFAULT_COLOR,
    sortOrder: raw.sortOrder ?? 0,
    isActive: raw.isActive ?? true,
    usageCount: raw.usageCount ?? 0,
  };
}

/** Приводит отсутствие из API к доменному виду. */
export function absenceFromApi(raw: Absence): Absence {
  return {
    ...raw,
    startDate: raw.startDate.slice(0, 10),
    endDate: raw.endDate.slice(0, 10),
    employeeName: raw.employeeName ?? null,
    typeName: raw.typeName ?? null,
    color: raw.color || ABSENCE_TYPE_DEFAULT_COLOR,
    comment: raw.comment ?? null,
    createdByUserId: raw.createdByUserId ?? null,
    createdByName: raw.createdByName ?? null,
    deletedAt: raw.deletedAt ?? null,
  };
}

/** Нормализует конфликт из `ApiError.details.conflict`. */
export function absenceOverlapConflictFromApi(raw: unknown): AbsenceOverlapConflict | null {
  if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) return null;
  const data = raw as Record<string, unknown>;
  const id = Number(data.id);
  const employeeId = Number(data.employeeId);
  const typeId = Number(data.typeId);

  if (!Number.isInteger(id) || !Number.isInteger(employeeId) || !Number.isInteger(typeId)) {
    return null;
  }
  if (typeof data.startDate !== 'string' || typeof data.endDate !== 'string') {
    return null;
  }

  return {
    id,
    employeeId,
    employeeName: typeof data.employeeName === 'string' ? data.employeeName : null,
    typeId,
    typeName: typeof data.typeName === 'string' ? data.typeName : 'Отсутствие',
    startDate: data.startDate.slice(0, 10),
    endDate: data.endDate.slice(0, 10),
  };
}
