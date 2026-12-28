/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { buildReportFilterChips } from './report-filter-chips';
import type { ReportsBaseline } from './reports-view-state';

const BASELINE: ReportsBaseline = {
  from: '2026-03-01',
  to: '2026-03-31',
  asOf: '2026-03-15',
  projectId: null,
  departmentId: null,
  method: 'cash',
};

describe('report-filter-chips', () => {
  it('returns no chips for baseline filters', () => {
    expect(buildReportFilterChips(BASELINE, BASELINE)).toEqual([]);
  });

  it('builds chips with reset patches for every active filter', () => {
    const chips = buildReportFilterChips(
      {
        ...BASELINE,
        from: '2026-01-01',
        to: '2026-01-31',
        projectId: 7,
        departmentId: 5,
        method: 'accrual',
      },
      BASELINE,
      { projectName: 'Сайт', departmentName: 'Продажи' },
    );
    expect(chips.map((chip) => chip.key)).toEqual([
      'period',
      'project',
      'department',
      'method',
    ]);
    expect(chips[0].label).toContain('01.01.2026');
    expect(chips[1]).toMatchObject({ label: 'Проект: Сайт', patch: { projectId: null } });
    expect(chips[2]).toMatchObject({
      label: 'Подразделение: Продажи',
      patch: { departmentId: null },
    });
    expect(chips[3]).toMatchObject({
      label: 'Метод учёта: Начисления',
      patch: { method: 'cash' },
    });
    expect(chips[0].patch).toEqual({ from: BASELINE.from, to: BASELINE.to });
  });

  it('shows a chip for an overridden as-of date', () => {
    const chips = buildReportFilterChips({ ...BASELINE, asOf: '2026-02-20' }, BASELINE);
    expect(chips).toEqual([
      { key: 'asOf', label: 'На дату: 20.02.2026', patch: { asOf: BASELINE.asOf } },
    ]);
  });
});
