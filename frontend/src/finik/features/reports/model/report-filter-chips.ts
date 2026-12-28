/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { formatDateRu } from '../../../shared/lib/date';
import type { ReportsBaseline, ReportsFilters } from './reports-view-state';

export type ReportFilterChipKey = 'period' | 'asOf' | 'project' | 'department' | 'method';

export interface ReportFilterChip {
  key: ReportFilterChipKey;
  label: string;
  patch: Partial<ReportsBaseline>;
}

export interface ReportFilterChipNames {
  projectName?: string | null;
  departmentName?: string | null;
}

/** Активные (отличающиеся от базовых) фильтры в виде чипов с действием сброса. */
export function buildReportFilterChips(
  filters: Pick<ReportsFilters, 'from' | 'to' | 'asOf' | 'projectId' | 'departmentId' | 'method'>,
  baseline: ReportsBaseline,
  names: ReportFilterChipNames = {},
): ReportFilterChip[] {
  const chips: ReportFilterChip[] = [];
  if (filters.from !== baseline.from || filters.to !== baseline.to) {
    chips.push({
      key: 'period',
      label: `Период: ${formatDateRu(filters.from)} — ${formatDateRu(filters.to)}`,
      patch: { from: baseline.from, to: baseline.to },
    });
  }
  if (filters.asOf !== baseline.asOf) {
    chips.push({
      key: 'asOf',
      label: `На дату: ${formatDateRu(filters.asOf)}`,
      patch: { asOf: baseline.asOf },
    });
  }
  if (filters.projectId !== null) {
    chips.push({
      key: 'project',
      label: `Проект: ${names.projectName ?? `#${filters.projectId}`}`,
      patch: { projectId: null },
    });
  }
  if (filters.departmentId !== null) {
    chips.push({
      key: 'department',
      label: `Подразделение: ${names.departmentName ?? `#${filters.departmentId}`}`,
      patch: { departmentId: null },
    });
  }
  if (filters.method !== baseline.method) {
    chips.push({
      key: 'method',
      label: `Метод учёта: ${filters.method === 'accrual' ? 'Начисления' : 'Кассовый'}`,
      patch: { method: baseline.method },
    });
  }
  return chips;
}
