/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AppTabItem as TabsItemProps } from '@/finik/shared/ui/app-tabs';
import { isModuleEnabled, type ModuleKey, type ModuleMap } from '../../../entities/module';

export type ReportTab =
  | 'pnl'
  | 'cash'
  | 'balance'
  | 'trial-balance'
  | 'receivables'
  | 'payables'
  | 'customers';

export interface ReportDefinition {
  id: ReportTab;
  title: string;
  /** Modules that must be enabled for the report to be available. */
  requires?: ModuleKey[];
}

export const REPORT_REGISTRY: readonly ReportDefinition[] = [
  { id: 'pnl', title: 'Прибыли и убытки' },
  { id: 'cash', title: 'Движение денег' },
  { id: 'balance', title: 'Баланс' },
  { id: 'trial-balance', title: 'ОСВ', requires: ['accounting'] },
  { id: 'receivables', title: 'Дебиторка', requires: ['invoice'] },
  { id: 'payables', title: 'Кредиторка', requires: ['invoice'] },
  { id: 'customers', title: 'Клиенты', requires: ['counterparty', 'customer-analytics'] },
];

export function isReportTab(value: string): value is ReportTab {
  return REPORT_REGISTRY.some((report) => report.id === value);
}

export function visibleReportTabs(modules: ModuleMap | undefined): TabsItemProps[] {
  return REPORT_REGISTRY.filter((report) =>
    (report.requires ?? []).every((moduleKey) => isModuleEnabled(modules, moduleKey)),
  ).map(({ id, title }) => ({ id, title }));
}
