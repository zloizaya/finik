/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  PAYMENT_CALENDAR_DEFAULTS,
  countActivePaymentCalendarFilters,
  detectPreset,
  formatPaymentCalendarCsv,
  parsePaymentCalendarFilters,
  presetRange,
  rowHasMovement,
  sortForecastRows,
} from './payment-calendar-model';
import type { ForecastDay } from '../../../entities/payment';
import { asKopecks } from '../../../shared/lib/money';

const ROWS: ForecastDay[] = [
  { date: '2026-12-01', openingBalance: asKopecks(90000), inflow: asKopecks(0), outflow: asKopecks(0), closingBalance: asKopecks(90000) },
  { date: '2026-12-02', openingBalance: asKopecks(90000), inflow: asKopecks(10000), outflow: asKopecks(0), closingBalance: asKopecks(100000) },
  { date: '2026-12-03', openingBalance: asKopecks(100000), inflow: asKopecks(0), outflow: asKopecks(150000), closingBalance: asKopecks(-50000) },
];

describe('payment calendar model', () => {
  it('parses filters with defaults and validates wallet/currency', () => {
    expect(parsePaymentCalendarFilters(new URLSearchParams())).toEqual(PAYMENT_CALENDAR_DEFAULTS);
    expect(
      parsePaymentCalendarFilters(new URLSearchParams({ from: '2026-12-01', to: '2026-12-31', walletId: '5', currency: 'rub' })),
    ).toEqual({ from: '2026-12-01', to: '2026-12-31', walletId: '5', currency: 'RUB' });
    expect(
      parsePaymentCalendarFilters(new URLSearchParams({ from: '2026-12-31', to: '2026-12-01', walletId: 'bad', currency: 'X' })),
    ).toEqual(PAYMENT_CALENDAR_DEFAULTS);
  });

  it('detects presets and counts active filters', () => {
    expect(presetRange('year')).toMatchObject({ from: expect.stringMatching(/^\d{4}-01-01$/), to: expect.stringMatching(/^\d{4}-12-31$/) });
    const month = presetRange('month');
    expect(detectPreset(month.from, month.to)).toBe('month');
    expect(detectPreset('2026-12-05', '2026-12-20')).toBe('custom');
    expect(countActivePaymentCalendarFilters(PAYMENT_CALENDAR_DEFAULTS)).toBe(0);
    expect(
      countActivePaymentCalendarFilters({ from: '2026-12-05', to: '2026-12-20', walletId: '5', currency: 'USD' }),
    ).toBe(3);
  });

  it('filters movement days, sorts rows and builds CSV totals', () => {
    expect(ROWS.filter(rowHasMovement).map((row) => row.date)).toEqual(['2026-12-02', '2026-12-03']);
    expect(sortForecastRows(ROWS, 'closingBalance', 'asc').map((row) => row.closingBalance)).toEqual([asKopecks(-50000), asKopecks(90000), asKopecks(100000)]);
    const csv = formatPaymentCalendarCsv({
      rows: ROWS,
      totals: { openingBalance: asKopecks(90000), totalInflow: asKopecks(10000), totalOutflow: asKopecks(150000), closingBalance: asKopecks(-50000) },
      baseCurrency: 'RUB',
    });
    expect(csv).toContain('Дата;Остаток на начало;Поступления;Платежи;Остаток на конец;Валюта');
    expect(csv).toContain('Итого;900.00;100.00;1500.00;-500.00;RUB');
  });
});
