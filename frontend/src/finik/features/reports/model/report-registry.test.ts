/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { visibleReportTabs } from './report-registry';

function tabIds(modules: Record<string, boolean> = {}): string[] {
  return visibleReportTabs(modules).map((tab) => String(tab.id));
}

describe('visibleReportTabs', () => {
  it('shows every report when all modules are enabled', () => {
    expect(tabIds()).toEqual([
      'pnl',
      'cash',
      'balance',
      'trial-balance',
      'receivables',
      'payables',
      'customers',
    ]);
  });

  it('hides the trial balance when accounting is disabled', () => {
    expect(tabIds({ accounting: false })).not.toContain('trial-balance');
  });

  it('hides receivables and payables when invoices are disabled', () => {
    const ids = tabIds({ invoice: false });

    expect(ids).not.toContain('receivables');
    expect(ids).not.toContain('payables');
  });

  it('hides customer analytics when counterparties are disabled', () => {
    expect(tabIds({ counterparty: false })).not.toContain('customers');
  });

  it('hides customer analytics when the customer analytics module is disabled', () => {
    expect(tabIds({ 'customer-analytics': false })).not.toContain('customers');
  });

  it('keeps core management reports available', () => {
    const ids = tabIds({
      accounting: false,
      invoice: false,
      counterparty: false,
      'customer-analytics': false,
    });

    expect(ids).toEqual(['pnl', 'cash', 'balance']);
  });
});
