/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useCallback, useEffect, useMemo, useState } from 'react';
import { hashPath, hashSearchParams } from '../../../app/router';
import type { ReportMethod } from '../../../entities/report';
import {
  currentMonthRange,
  formatDateRu,
  isRangeValid,
  today,
} from '../../../shared/lib/date';
import { isReportTab, type ReportTab } from './report-registry';

export const REPORTS_TAB_STORAGE_KEY = 'finik.reports.tab';

export interface ReportsFilters {
  tab: ReportTab;
  from: string;
  to: string;
  asOf: string;
  projectId: number | null;
  departmentId: number | null;
  method: ReportMethod;
}

export type ReportsBaseline = Omit<ReportsFilters, 'tab'>;

export interface ReportsViewOptions {
  /** Стартовая вкладка из legacy-маршрута (`/reports/receivables|payables`). */
  initialTab?: ReportTab;
  /** Доступные роли/модули вкладки — скрытые вкладки не выбираются. */
  availableTabs: readonly ReportTab[];
  initialDepartmentId?: number | null;
  initialMethod?: ReportMethod;
}

function safeReadStoredTab(): ReportTab | null {
  if (typeof window === 'undefined') return null;
  try {
    const raw = window.localStorage.getItem(REPORTS_TAB_STORAGE_KEY);
    return raw !== null && isReportTab(raw) ? raw : null;
  } catch {
    return null;
  }
}

function writeStoredTab(tab: ReportTab): void {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(REPORTS_TAB_STORAGE_KEY, tab);
  } catch {
    // localStorage может быть недоступен (private mode / политика браузера).
  }
}

function parsePositiveInt(value: string | null): number | null {
  if (value === null || !/^\d+$/.test(value)) return null;
  const parsed = Number(value);
  return parsed > 0 ? parsed : null;
}

function isValidApiDate(value: string | null): value is string {
  return value !== null && /^\d{4}-\d{2}-\d{2}$/.test(value);
}

function resolveInitialTab(options: ReportsViewOptions): ReportTab {
  if (options.initialTab && options.availableTabs.includes(options.initialTab)) {
    return options.initialTab;
  }
  const stored = safeReadStoredTab();
  if (stored && options.availableTabs.includes(stored)) return stored;
  return options.availableTabs.includes('pnl') ? 'pnl' : (options.availableTabs[0] ?? 'pnl');
}

/** Базовые значения фильтров для расчёта активных отличий и кнопки сброса. */
export function reportsBaselineFilters(now: string = today()): ReportsBaseline {
  const range = currentMonthRange();
  return {
    from: range.from,
    to: range.to,
    asOf: now,
    projectId: null,
    departmentId: null,
    method: 'cash',
  };
}

/** Читает фильтры отчётов из query hash-URL; некорректные значения → дефолты. */
export function parseReportsFilters(
  params: URLSearchParams,
  defaults: ReportsFilters,
  availableTabs: readonly ReportTab[],
): ReportsFilters {
  const fallbackTab: ReportTab = availableTabs.includes(defaults.tab)
    ? defaults.tab
    : availableTabs.includes('pnl')
      ? 'pnl'
      : (availableTabs[0] ?? 'pnl');

  const rawTab = params.get('tab');
  const tab: ReportTab =
    rawTab !== null && isReportTab(rawTab) && availableTabs.includes(rawTab)
      ? rawTab
      : fallbackTab;

  const rawFrom = params.get('from');
  const rawTo = params.get('to');
  const from = isValidApiDate(rawFrom) ? rawFrom : defaults.from;
  const to = isValidApiDate(rawTo) ? rawTo : defaults.to;
  // Невалидный диапазон не должен попадать в запросы: оставляем дефолтный.
  const safeRange = isRangeValid(from, to) ? { from, to } : { from: defaults.from, to: defaults.to };

  const rawAsOf = params.get('asOf');
  const rawMethod = params.get('method');
  return {
    tab,
    from: safeRange.from,
    to: safeRange.to,
    asOf: isValidApiDate(rawAsOf) ? rawAsOf : defaults.asOf,
    projectId: parsePositiveInt(params.get('projectId')) ?? defaults.projectId,
    departmentId: parsePositiveInt(params.get('departmentId')) ?? defaults.departmentId,
    method:
      rawMethod === 'cash' || rawMethod === 'accrual'
        ? rawMethod
        : defaults.method,
  };
}

/** Сериализует фильтры в canonical hash URL `#/reports?...` (всегда с `tab`). */
export function serializeReportsFilters(
  filters: ReportsFilters,
  baseline: ReportsBaseline = reportsBaselineFilters(),
): string {
  const params = new URLSearchParams();
  params.set('tab', filters.tab);
  if (filters.from !== baseline.from || filters.to !== baseline.to) {
    params.set('from', filters.from);
    params.set('to', filters.to);
  }
  if (filters.asOf !== baseline.asOf) params.set('asOf', filters.asOf);
  if (filters.projectId !== null) params.set('projectId', String(filters.projectId));
  if (filters.departmentId !== null) params.set('departmentId', String(filters.departmentId));
  if (filters.method !== baseline.method) params.set('method', filters.method);
  return `#/reports?${params.toString()}`;
}

/** Количество активных (отличающихся от базовых) фильтров. */
export function reportsActiveFilterCount(
  filters: ReportsBaseline,
  baseline: ReportsBaseline,
): number {
  let count = 0;
  if (filters.from !== baseline.from || filters.to !== baseline.to) count += 1;
  if (filters.asOf !== baseline.asOf) count += 1;
  if (filters.projectId !== null) count += 1;
  if (filters.departmentId !== null) count += 1;
  if (filters.method !== baseline.method) count += 1;
  return count;
}

/** Подпись периода для фильтров/подзаголовков. */
export function formatReportsPeriod(filters: Pick<ReportsFilters, 'from' | 'to'>): string {
  return `${formatDateRu(filters.from)} — ${formatDateRu(filters.to)}`;
}

/**
 * URL-состояние раздела «Отчёты»: `?tab=` и фильтры в hash-query,
 * вкладка дополнительно запоминается в localStorage. URL имеет приоритет,
 * legacy-маршруты `/reports/receivables|payables` продолжают открываться.
 */
export function useReportsViewState(options: ReportsViewOptions) {
  const availableKey = options.availableTabs.join(',');
  const available = useMemo<readonly ReportTab[]>(
    () => availableKey.split(',').filter((item): item is ReportTab => isReportTab(item)),
    [availableKey],
  );

  const [initialDefaults] = useState<ReportsFilters>(() => {
    const baseline = reportsBaselineFilters();
    return {
      tab: resolveInitialTab(options),
      ...baseline,
      departmentId: options.initialDepartmentId ?? null,
      method: options.initialMethod === 'accrual' ? 'accrual' : 'cash',
    };
  });

  const read = useCallback((): ReportsFilters => {
    if (typeof window === 'undefined') return initialDefaults;
    return parseReportsFilters(
      hashSearchParams(window.location.hash),
      initialDefaults,
      available,
    );
  }, [initialDefaults, available]);

  const [storedFilters, setFilters] = useState<ReportsFilters>(() => read());

  useEffect(() => {
    const sync = () => setFilters(read());
    window.addEventListener('hashchange', sync);
    window.addEventListener('popstate', sync);
    return () => {
      window.removeEventListener('hashchange', sync);
      window.removeEventListener('popstate', sync);
    };
  }, [read]);

  const activeTab: ReportTab = useMemo(() => {
    if (available.includes(storedFilters.tab)) return storedFilters.tab;
    if (available.includes(initialDefaults.tab)) return initialDefaults.tab;
    if (available.includes('pnl')) return 'pnl';
    return available[0] ?? 'pnl';
  }, [available, initialDefaults.tab, storedFilters.tab]);

  const filters = useMemo<ReportsFilters>(
    () => (storedFilters.tab === activeTab ? storedFilters : { ...storedFilters, tab: activeTab }),
    [activeTab, storedFilters],
  );

  useEffect(() => {
    if (safeReadStoredTab() !== activeTab) writeStoredTab(activeTab);
  }, [activeTab]);

  const baseline = useMemo(() => reportsBaselineFilters(), []);

  // Канонизируем адрес раздела при входе/исправлении ссылки: `#/reports?tab=...`
  // (включая legacy-маршруты и отброшенные дефолтные/невалидные параметры).
  useEffect(() => {
    if (typeof window === 'undefined') return;
    const path = hashPath(window.location.hash);
    if (path !== 'reports' && !path.startsWith('reports/')) return;
    const canonical = serializeReportsFilters(filters, baseline);
    if (window.location.hash !== canonical) {
      window.history.replaceState(null, '', canonical);
    }
  }, [baseline, filters]);

  const commit = useCallback(
    (next: ReportsFilters, mode: 'push' | 'replace' = 'replace') => {
      if (typeof window === 'undefined') return;
      const hash = serializeReportsFilters(next, baseline);
      if (window.location.hash !== hash) {
        if (mode === 'push') window.history.pushState(null, '', hash);
        else window.history.replaceState(null, '', hash);
        window.dispatchEvent(new HashChangeEvent('hashchange'));
      }
      writeStoredTab(next.tab);
      setFilters(next);
    },
    [baseline],
  );

  const activeFilterCount = useMemo(
    () => reportsActiveFilterCount(filters, baseline),
    [filters, baseline],
  );

  const setTab = useCallback(
    (tab: ReportTab) => {
      if (!available.includes(tab)) return;
      commit({ ...read(), tab }, 'push');
    },
    [available, commit, read],
  );

  const updateFilters = useCallback(
    (patch: Partial<ReportsBaseline>, mode: 'push' | 'replace' = 'replace') => {
      commit({ ...read(), ...patch }, mode);
    },
    [commit, read],
  );

  const resetFilters = useCallback(() => {
    commit({ ...read(), ...reportsBaselineFilters() }, 'replace');
  }, [commit, read]);

  return {
    filters,
    activeTab,
    defaults: initialDefaults,
    baseline,
    activeFilterCount,
    canResetFilters: activeFilterCount > 0,
    setTab,
    updateFilters,
    resetFilters,
  };
}
