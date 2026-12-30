/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ForecastDay, PaymentCalendarTotals, ScheduledPayment } from '../../../entities/payment';
import {
  currentMonthRange,
  currentQuarterRange,
  currentYearRange,
  formatDateRu,
  toApiDate,
} from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';

export type PaymentCalendarPreset = 'month' | 'quarter' | 'year' | 'custom';
export type ForecastSortField = 'date' | 'openingBalance' | 'inflow' | 'outflow' | 'closingBalance';
export type SortOrder = 'asc' | 'desc';

export interface PaymentCalendarFilters {
  from: string;
  to: string;
  walletId: string;
  currency: string;
}

export const PAYMENT_CALENDAR_DEFAULTS: PaymentCalendarFilters = {
  ...currentMonthRange(),
  walletId: '',
  currency: '',
};

const DATE_RE = /^\d{4}-\d{2}-\d{2}$/;
const CURRENCY_RE = /^[A-Za-z]{3}$/;

export function parsePaymentCalendarFilters(params: URLSearchParams): PaymentCalendarFilters {
  const defaults = PAYMENT_CALENDAR_DEFAULTS;
  const rawFrom = params.get('from') ?? '';
  const rawTo = params.get('to') ?? '';
  const from = DATE_RE.test(rawFrom) ? rawFrom : defaults.from;
  const to = DATE_RE.test(rawTo) ? rawTo : defaults.to;
  const validRange = from <= to;
  const rawWallet = params.get('walletId') ?? '';
  const walletId = /^\d+$/.test(rawWallet) && Number(rawWallet) > 0 ? rawWallet : '';
  const rawCurrency = params.get('currency') ?? '';
  const currency = CURRENCY_RE.test(rawCurrency) ? rawCurrency.toUpperCase() : '';

  return validRange
    ? { from, to, walletId, currency }
    : { ...defaults, walletId, currency };
}

export function toPaymentCalendarQuery(filters: PaymentCalendarFilters): {
  from: string;
  to: string;
  walletId: number | null;
  currency: string | null;
} {
  return {
    from: filters.from,
    to: filters.to,
    walletId: filters.walletId === '' ? null : Number(filters.walletId),
    currency: filters.currency === '' ? null : filters.currency,
  };
}

export function presetRange(preset: Exclude<PaymentCalendarPreset, 'custom'>): {
  from: string;
  to: string;
} {
  if (preset === 'quarter') return currentQuarterRange();
  if (preset === 'year') return currentYearRange();
  return currentMonthRange();
}

export function detectPreset(from: string, to: string): PaymentCalendarPreset {
  for (const preset of ['month', 'quarter', 'year'] as const) {
    const range = presetRange(preset);
    if (range.from === from && range.to === to) return preset;
  }
  return 'custom';
}

export function countActivePaymentCalendarFilters(filters: PaymentCalendarFilters): number {
  const defaults = PAYMENT_CALENDAR_DEFAULTS;
  let count = 0;
  if (filters.from !== defaults.from || filters.to !== defaults.to) count += 1;
  if (filters.walletId !== '') count += 1;
  if (filters.currency !== '') count += 1;
  return count;
}

export function isPaymentCalendarFiltered(filters: PaymentCalendarFilters): boolean {
  return countActivePaymentCalendarFilters(filters) > 0;
}

export function rowHasMovement(row: ForecastDay): boolean {
  return row.inflow !== 0 || row.outflow !== 0;
}

export function sortForecastRows(
  rows: readonly ForecastDay[],
  sort: ForecastSortField,
  order: SortOrder,
): ForecastDay[] {
  const direction = order === 'asc' ? 1 : -1;
  return [...rows].sort((left, right) => {
    if (sort === 'date') return left.date.localeCompare(right.date) * direction;
    return (left[sort] - right[sort]) * direction;
  });
}

export function formatCalendarDateLabel(value: string): string {
  return value === '' ? '—' : formatDateRu(value);
}

export function formatPaymentCalendarCsv({
  rows,
  totals,
  baseCurrency,
}: {
  rows: readonly ForecastDay[];
  totals: PaymentCalendarTotals;
  baseCurrency: string;
}): string {
  const escape = (value: string): string => {
    if (value.includes(';') || value.includes('"') || value.includes('\n')) {
      return `"${value.replaceAll('"', '""')}"`;
    }
    return value;
  };
  const lines = [
    ['Дата', 'Остаток на начало', 'Поступления', 'Платежи', 'Остаток на конец', 'Валюта']
      .map(escape)
      .join(';'),
    ...rows.map((row) =>
      [
        row.date,
        (row.openingBalance / 100).toFixed(2),
        (row.inflow / 100).toFixed(2),
        (row.outflow / 100).toFixed(2),
        (row.closingBalance / 100).toFixed(2),
        baseCurrency,
      ]
        .map(escape)
        .join(';'),
    ),
    [
      'Итого',
      (totals.openingBalance / 100).toFixed(2),
      (totals.totalInflow / 100).toFixed(2),
      (totals.totalOutflow / 100).toFixed(2),
      (totals.closingBalance / 100).toFixed(2),
      baseCurrency,
    ]
      .map(escape)
      .join(';'),
  ];
  return `\uFEFF${lines.join('\n')}`;
}

export function downloadPaymentCalendarCsv(content: string, filename: string): void {
  if (typeof window === 'undefined') return;
  const blob = new Blob([content], { type: 'text/csv;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}

export function paymentSearchText(payment: ScheduledPayment): string {
  return [
    payment.description ?? '',
    payment.direction === 'in' ? 'Входящий' : 'Исходящий',
    formatKopecks(payment.amount, payment.currency),
    String(payment.counterpartyId ?? ''),
  ].join(' ');
}

export function calendarRangeFilename(from: string, to: string): string {
  return `payment-calendar-${from}_${to}.csv`;
}

export function calendarRangeLabel(from: string, to: string): string {
  return `${formatCalendarDateLabel(from)} — ${formatCalendarDateLabel(to)}`;
}

export function walletLabel(
  wallets: Array<{ id: number; name: string; isActive?: boolean }>,
  walletId: string,
): string {
  if (walletId === '') return 'Все активные кошельки';
  const wallet = wallets.find((item) => String(item.id) === walletId);
  return wallet ? wallet.name : `Кошелёк #${walletId}`;
}

export { currentMonthRange, currentQuarterRange, currentYearRange, toApiDate };
