/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, describe, expect, it } from 'vitest';
import { act, renderHook } from '@testing-library/react';
import type { ReportTab } from './report-registry';
import {
  REPORTS_TAB_STORAGE_KEY,
  formatReportsPeriod,
  parseReportsFilters,
  reportsActiveFilterCount,
  reportsBaselineFilters,
  serializeReportsFilters,
  useReportsViewState,
  type ReportsFilters,
} from './reports-view-state';

const ALL_TABS: readonly ReportTab[] = [
  'pnl',
  'cash',
  'balance',
  'trial-balance',
  'receivables',
  'payables',
  'customers',
];

const DEFAULTS: ReportsFilters = {
  tab: 'pnl',
  from: '2026-03-01',
  to: '2026-03-31',
  asOf: '2026-03-15',
  projectId: null,
  departmentId: null,
  method: 'cash',
};

const BASELINE = reportsBaselineFilters('2026-03-15');

afterEach(() => {
  window.localStorage.clear();
  window.history.replaceState(null, '', '#/');
});

describe('parseReportsFilters', () => {
  it('parses valid URL filters', () => {
    const params = new URLSearchParams(
      'tab=receivables&from=2026-01-01&to=2026-01-31&asOf=2026-01-20&projectId=12&departmentId=5&method=accrual',
    );
    expect(parseReportsFilters(params, DEFAULTS, ALL_TABS)).toEqual({
      tab: 'receivables',
      from: '2026-01-01',
      to: '2026-01-31',
      asOf: '2026-01-20',
      projectId: 12,
      departmentId: 5,
      method: 'accrual',
    });
  });

  it('falls back to defaults for invalid, hidden and reversed values', () => {
    const params = new URLSearchParams(
      'tab=unknown&from=nope&to=2026-02-31&asOf=bad&projectId=0&departmentId=-4&method=other',
    );
    expect(parseReportsFilters(params, DEFAULTS, ALL_TABS)).toEqual(DEFAULTS);

    const hidden = new URLSearchParams('tab=trial-balance');
    expect(parseReportsFilters(hidden, DEFAULTS, ['pnl', 'cash']).tab).toBe('pnl');

    const reversed = new URLSearchParams('from=2026-04-01&to=2026-03-01');
    const parsed = parseReportsFilters(reversed, DEFAULTS, ALL_TABS);
    expect(parsed.from).toBe(DEFAULTS.from);
    expect(parsed.to).toBe(DEFAULTS.to);
  });

  it('uses pnl when the default tab is no longer available', () => {
    const params = new URLSearchParams('tab=receivables');
    const result = parseReportsFilters(params, { ...DEFAULTS, tab: 'receivables' }, ['pnl', 'cash']);
    expect(result.tab).toBe('pnl');
  });
});

describe('serializeReportsFilters', () => {
  it('always keeps tab and omits baseline filters', () => {
    expect(serializeReportsFilters({ ...BASELINE, tab: 'pnl' }, BASELINE)).toBe(
      '#/reports?tab=pnl',
    );
  });

  it('writes all active filters in a stable order', () => {
    const filters: ReportsFilters = {
      tab: 'payables',
      from: '2026-01-01',
      to: '2026-01-31',
      asOf: '2026-01-20',
      projectId: 12,
      departmentId: 5,
      method: 'accrual',
    };
    expect(serializeReportsFilters(filters, BASELINE)).toBe(
      '#/reports?tab=payables&from=2026-01-01&to=2026-01-31&asOf=2026-01-20&projectId=12&departmentId=5&method=accrual',
    );
  });
});

describe('reportsActiveFilterCount', () => {
  it('counts period as one filter and each other deviation separately', () => {
    expect(reportsActiveFilterCount(BASELINE, BASELINE)).toBe(0);
    expect(reportsActiveFilterCount({ ...BASELINE, from: '2026-01-01' }, BASELINE)).toBe(1);
    expect(
      reportsActiveFilterCount(
        {
          from: '2026-01-01',
          to: '2026-01-31',
          asOf: '2026-01-20',
          projectId: 7,
          departmentId: 3,
          method: 'accrual',
        },
        BASELINE,
      ),
    ).toBe(5);
  });

  it('formats the period in Russian UI dates', () => {
    expect(formatReportsPeriod({ from: '2026-03-01', to: '2026-03-31' })).toBe(
      '01.03.2026 — 31.03.2026',
    );
  });
});

describe('useReportsViewState', () => {
  it('prefers the URL tab over localStorage and legacy initialTab', () => {
    window.localStorage.setItem(REPORTS_TAB_STORAGE_KEY, 'cash');
    window.history.replaceState(null, '', '#/reports?tab=balance');
    const { result } = renderHook(() =>
      useReportsViewState({
        initialTab: 'receivables',
        availableTabs: ALL_TABS,
      }),
    );
    expect(result.current.activeTab).toBe('balance');
    expect(result.current.filters.tab).toBe('balance');
  });

  it('uses initialTab for legacy routes, then stored tab, then pnl', () => {
    const legacy = renderHook(() =>
      useReportsViewState({ initialTab: 'receivables', availableTabs: ALL_TABS }),
    );
    expect(legacy.result.current.activeTab).toBe('receivables');
    legacy.unmount();
    window.history.replaceState(null, '', '#/reports');

    window.localStorage.setItem(REPORTS_TAB_STORAGE_KEY, 'customers');
    const stored = renderHook(() =>
      useReportsViewState({ availableTabs: ALL_TABS }),
    );
    expect(stored.result.current.activeTab).toBe('customers');
    stored.unmount();
    window.history.replaceState(null, '', '#/reports');

    window.localStorage.setItem(REPORTS_TAB_STORAGE_KEY, 'receivables');
    const hidden = renderHook(() =>
      useReportsViewState({ availableTabs: ['pnl', 'cash'] }),
    );
    expect(hidden.result.current.activeTab).toBe('pnl');
    expect(window.location.hash).toBe('#/reports?tab=pnl');
  });

  it('writes canonical #/reports tab URLs and persists the tab', () => {
    window.history.replaceState(null, '', '#/reports/receivables');
    const { result } = renderHook(() =>
      useReportsViewState({ initialTab: 'receivables', availableTabs: ALL_TABS }),
    );
    expect(result.current.activeTab).toBe('receivables');
    expect(window.location.hash).toBe('#/reports?tab=receivables');

    act(() => {
      result.current.setTab('cash');
    });

    expect(window.location.hash).toBe('#/reports?tab=cash');
    expect(window.localStorage.getItem(REPORTS_TAB_STORAGE_KEY)).toBe('cash');
    expect(result.current.activeTab).toBe('cash');
  });

  it('updates URL filters, counts active filters and resets them', () => {
    const { result } = renderHook(() =>
      useReportsViewState({
        availableTabs: ALL_TABS,
        initialMethod: 'cash',
      }),
    );
    expect(result.current.canResetFilters).toBe(false);

    act(() => {
      result.current.updateFilters({ projectId: 7, method: 'accrual' });
    });

    expect(result.current.filters.projectId).toBe(7);
    expect(result.current.filters.method).toBe('accrual');
    expect(result.current.activeFilterCount).toBe(2);
    expect(result.current.canResetFilters).toBe(true);
    expect(window.location.hash).toBe('#/reports?tab=pnl&projectId=7&method=accrual');

    act(() => {
      result.current.resetFilters();
    });

    expect(result.current.filters.projectId).toBeNull();
    expect(result.current.filters.method).toBe('cash');
    expect(result.current.activeFilterCount).toBe(0);
    expect(window.location.hash).toBe('#/reports?tab=pnl');
  });

  it('reacts to browser hash changes', () => {
    const { result } = renderHook(() =>
      useReportsViewState({ availableTabs: ALL_TABS }),
    );
    act(() => {
      window.history.replaceState(null, '', '#/reports?tab=balance&projectId=9');
      window.dispatchEvent(new HashChangeEvent('hashchange'));
    });
    expect(result.current.activeTab).toBe('balance');
    expect(result.current.filters.projectId).toBe(9);
    expect(result.current.activeFilterCount).toBe(1);
  });

  it('does not rewrite a hash that belongs to another page', () => {
    renderHook(() => useReportsViewState({ availableTabs: ALL_TABS }));
    act(() => {
      window.history.replaceState(null, '', '#/deals?view=table');
      window.dispatchEvent(new HashChangeEvent('hashchange'));
    });
    expect(window.location.hash).toBe('#/deals?view=table');
  });
});
