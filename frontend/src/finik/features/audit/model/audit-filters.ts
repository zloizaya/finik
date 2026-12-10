/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
  AUDIT_ACTION_LABELS,
  type AuditAction,
  type AuditFilters,
  type AuditOrder,
  type AuditSort,
} from '../../../entities/audit';
import { formatDateRu } from '../../../shared/lib/date';

export type AuditPeriodPreset = 'all' | 'today' | 'yesterday' | 'week' | 'month' | 'custom';

export type AuditActionFilter = 'all' | AuditAction;

/** Состояние фильтров журнала аудита. Хранится в hash-строке (`#/audit?...`). */
export interface AuditFilterState {
  entityType: string;
  entityId: string;
  userId: string;
  action: AuditActionFilter;
  period: AuditPeriodPreset;
  /** Заполнены только для `period === 'custom'`. */
  from: string;
  to: string;
  sort: AuditSort;
  order: AuditOrder;
  page: number;
  perPage: number;
}

export interface AuditPeriodOption {
  value: AuditPeriodPreset;
  label: string;
}

export const AUDIT_PERIOD_OPTIONS: readonly AuditPeriodOption[] = [
  { value: 'all', label: 'Все время' },
  { value: 'today', label: 'Сегодня' },
  { value: 'yesterday', label: 'Вчера' },
  { value: 'week', label: '7 дней' },
  { value: 'month', label: '30 дней' },
  { value: 'custom', label: 'Свой период' },
];

export const AUDIT_PER_PAGE_OPTIONS = [20, 50, 100, 200] as const;

export const DEFAULT_AUDIT_FILTERS: AuditFilterState = {
  entityType: '',
  entityId: '',
  userId: '',
  action: 'all',
  period: 'all',
  from: '',
  to: '',
  sort: 'createdAt',
  order: 'desc',
  page: 1,
  perPage: 50,
};

const ACTION_VALUES = new Set<string>(Object.keys(AUDIT_ACTION_LABELS));
const ENTITY_TYPE_RE = /^[a-z0-9_]{1,64}$/;
const ENTITY_ID_RE = /^\d{1,18}$/;
const USER_ID_RE = /^\d{1,18}$/;
const ISO_DATE_RE = /^\d{4}-\d{2}-\d{2}$/;

const PERIOD_VALUES = new Set<string>(AUDIT_PERIOD_OPTIONS.map((option) => option.value));
const SORT_VALUES = new Set<string>(['createdAt', 'user']);
const ORDER_VALUES = new Set<string>(['asc', 'desc']);

/**
 * Разбирает hash-параметры. Неизвестные значения заменяются дефолтными —
 * ссылку можно безопасно редактировать вручную.
 */
export function parseAuditFilters(params: URLSearchParams): AuditFilterState {
  const entityType = (params.get('entityType') ?? '').toLowerCase();
  const entityId = params.get('entityId') ?? '';
  const userId = params.get('userId') ?? '';
  const action = params.get('action') ?? 'all';
  const period = params.get('period') ?? 'all';
  const sort = params.get('sort') ?? DEFAULT_AUDIT_FILTERS.sort;
  const order = params.get('order') ?? DEFAULT_AUDIT_FILTERS.order;

  const from = params.get('from') ?? '';
  const to = params.get('to') ?? '';
  const validCustomRange =
    ISO_DATE_RE.test(from) && ISO_DATE_RE.test(to) && from <= to;
  const parsedPeriod: AuditPeriodPreset =
    PERIOD_VALUES.has(period) && period !== 'custom'
      ? (period as AuditPeriodPreset)
      : period === 'custom' && validCustomRange
        ? 'custom'
        : 'all';

  return {
    entityType: ENTITY_TYPE_RE.test(entityType) ? entityType : '',
    entityId: ENTITY_ID_RE.test(entityId) ? entityId : '',
    userId: USER_ID_RE.test(userId) ? userId : '',
    action: ACTION_VALUES.has(action) ? (action as AuditActionFilter) : 'all',
    period: parsedPeriod,
    from: parsedPeriod === 'custom' ? from : '',
    to: parsedPeriod === 'custom' ? to : '',
    sort: SORT_VALUES.has(sort) ? (sort as AuditSort) : DEFAULT_AUDIT_FILTERS.sort,
    order: ORDER_VALUES.has(order) ? (order as AuditOrder) : DEFAULT_AUDIT_FILTERS.order,
    page: positiveInteger(params.get('page'), 1),
    perPage: perPageValue(params.get('perPage')),
  };
}

export interface AuditPeriodRange {
  from: string;
  to: string;
}

/** Диапазон дат для API. Для пресетов считается от текущей локальной даты. */
export function buildAuditPeriodRange(
  state: Pick<AuditFilterState, 'period' | 'from' | 'to'>,
  now: Date = new Date(),
): AuditPeriodRange | null {
  const today = startOfLocalDay(now);

  switch (state.period) {
    case 'today': {
      const value = formatLocalDate(today);
      return { from: value, to: value };
    }
    case 'yesterday': {
      const value = formatLocalDate(addDays(today, -1));
      return { from: value, to: value };
    }
    case 'week':
      return {
        from: formatLocalDate(addDays(today, -6)),
        to: formatLocalDate(today),
      };
    case 'month':
      return {
        from: formatLocalDate(addDays(today, -29)),
        to: formatLocalDate(today),
      };
    case 'custom':
      if (ISO_DATE_RE.test(state.from) && ISO_DATE_RE.test(state.to) && state.from <= state.to) {
        return { from: state.from, to: state.to };
      }
      return null;
    case 'all':
    default:
      return null;
  }
}

/** Параметры запроса `GET /audit` (без `page`/`perPage`). */
export function toAuditFilters(state: AuditFilterState, now: Date = new Date()): AuditFilters {
  const range = buildAuditPeriodRange(state, now);
  return {
    entityType: state.entityType === '' ? null : state.entityType,
    entityId: state.entityId === '' ? null : state.entityId,
    userId: state.userId === '' ? null : state.userId,
    action: state.action === 'all' ? null : state.action,
    from: range?.from ?? null,
    to: range?.to ?? null,
    sort: state.sort,
    order: state.order,
  };
}

/** Полный набор query-параметров, включая пагинацию. */
export function toAuditQuery(
  state: AuditFilterState,
  now: Date = new Date(),
): AuditFilters & { page: number; perPage: number } {
  return { ...toAuditFilters(state, now), page: state.page, perPage: state.perPage };
}

/** Сколько фильтров отличается от дефолта (для кнопки «Сбросить» и popover). */
export function countActiveAuditFilters(state: AuditFilterState): number {
  let count = 0;
  if (state.entityType !== '') count += 1;
  if (state.entityId !== '') count += 1;
  if (state.userId !== '') count += 1;
  if (state.action !== 'all') count += 1;
  if (state.period !== 'all') count += 1;
  if (state.sort !== DEFAULT_AUDIT_FILTERS.sort || state.order !== DEFAULT_AUDIT_FILTERS.order) {
    count += 1;
  }
  return count;
}

/** Подпись периода для счётчика/сводки. */
export function auditPeriodLabel(state: Pick<AuditFilterState, 'period' | 'from' | 'to'>): string {
  if (state.period === 'custom') {
    if (ISO_DATE_RE.test(state.from) && ISO_DATE_RE.test(state.to)) {
      return `${formatDateRu(state.from)} — ${formatDateRu(state.to)}`;
    }
    return 'Свой период';
  }

  return AUDIT_PERIOD_OPTIONS.find((option) => option.value === state.period)?.label ?? 'Все время';
}

/** Склонение существительных: 1 событие, 2 события, 5 событий. */
export function pluralizeRu(
  value: number,
  forms: readonly [one: string, few: string, many: string],
): string {
  const abs = Math.abs(value) % 100;
  const last = abs % 10;
  if (abs > 10 && abs < 20) return forms[2];
  if (last > 1 && last < 5) return forms[1];
  if (last === 1) return forms[0];
  return forms[2];
}

function positiveInteger(value: string | null, fallback: number): number {
  if (value === null) return fallback;
  const parsed = Number(value);
  return Number.isFinite(parsed) && parsed > 0 ? Math.floor(parsed) : fallback;
}

function perPageValue(value: string | null): number {
  if (value === null) return DEFAULT_AUDIT_FILTERS.perPage;
  const parsed = Number(value);
  return (AUDIT_PER_PAGE_OPTIONS as readonly number[]).includes(parsed)
    ? parsed
    : DEFAULT_AUDIT_FILTERS.perPage;
}

function startOfLocalDay(value: Date): Date {
  return new Date(value.getFullYear(), value.getMonth(), value.getDate());
}

function addDays(value: Date, days: number): Date {
  const result = new Date(value);
  result.setDate(result.getDate() + days);
  return result;
}

function formatLocalDate(value: Date): string {
  const year = value.getFullYear();
  const month = String(value.getMonth() + 1).padStart(2, '0');
  const day = String(value.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}
