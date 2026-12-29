/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { InvoiceKind, InvoiceStatus } from '../../../entities/invoice';
import {
  currentMonthRange,
  currentQuarterRange,
  currentYearRange,
  formatDateRu,
  isRangeValid,
} from '../../../shared/lib/date';

export interface InvoiceListState {
  q: string;
  kind: '' | InvoiceKind;
  status: '' | InvoiceStatus;
  counterpartyId: number | null;
  from: string;
  to: string;
  sort: string;
  order: 'asc' | 'desc';
  page: number;
  perPage: number;
}

export const INVOICE_KINDS: InvoiceKind[] = ['receivable', 'payable'];
export const INVOICE_STATUSES: InvoiceStatus[] = [
  'draft',
  'sent',
  'partially_paid',
  'paid',
  'overdue',
  'cancelled',
];
export const INVOICE_SORT_FIELDS = ['issuedAt', 'number', 'amount', 'dueAt', 'status', 'id'] as const;

export const INVOICE_LIST_DEFAULTS: InvoiceListState = {
  q: '',
  kind: '',
  status: '',
  counterpartyId: null,
  from: '',
  to: '',
  sort: 'issuedAt',
  order: 'desc',
  page: 1,
  perPage: 20,
};

const DATE_RX = /^\d{4}-\d{2}-\d{2}$/;

function positiveInt(value: string | null): number | null {
  if (value === null || !/^\d+$/.test(value)) return null;
  return Number(value) > 0 ? Number(value) : null;
}

export function parseInvoiceListState(params: URLSearchParams): InvoiceListState {
  const rawKind = params.get('kind');
  const rawStatus = params.get('status');
  const rawFrom = params.get('from');
  const rawTo = params.get('to');
  const from = rawFrom && DATE_RX.test(rawFrom) ? rawFrom : '';
  const to = rawTo && DATE_RX.test(rawTo) ? rawTo : '';
  const validRange = from !== '' && to !== '' && isRangeValid(from, to);
  const rawSort = params.get('sort') ?? '';
  const rawPerPage = Number(params.get('perPage'));
  const allowedPerPage = [20, 50, 100, 200];
  return {
    q: (params.get('q') ?? '').trim().slice(0, 255),
    kind: INVOICE_KINDS.includes(rawKind as InvoiceKind) ? (rawKind as InvoiceKind) : '',
    status: INVOICE_STATUSES.includes(rawStatus as InvoiceStatus) ? (rawStatus as InvoiceStatus) : '',
    counterpartyId: positiveInt(params.get('counterpartyId')),
    from: validRange ? from : '',
    to: validRange ? to : '',
    sort: (INVOICE_SORT_FIELDS as readonly string[]).includes(rawSort) ? rawSort : INVOICE_LIST_DEFAULTS.sort,
    order: params.get('order') === 'asc' ? 'asc' : 'desc',
    page: positiveInt(params.get('page')) ?? 1,
    perPage: allowedPerPage.includes(rawPerPage) ? rawPerPage : INVOICE_LIST_DEFAULTS.perPage,
  };
}

export function invoiceFilterCount(state: InvoiceListState): number {
  let count = 0;
  if (state.q !== '') count += 1;
  if (state.kind !== '') count += 1;
  if (state.status !== '') count += 1;
  if (state.counterpartyId !== null) count += 1;
  if (state.from !== '' || state.to !== '') count += 1;
  return count;
}

export interface InvoiceFilterChip {
  key: string;
  label: string;
  patch: Partial<InvoiceListState>;
}

export function buildInvoiceFilterChips(
  state: InvoiceListState,
  names: { counterpartyName?: string | null } = {},
): InvoiceFilterChip[] {
  const chips: InvoiceFilterChip[] = [];
  if (state.q !== '') {
    chips.push({ key: 'q', label: `Поиск: ${state.q}`, patch: { q: '', page: 1 } });
  }
  if (state.kind !== '') {
    chips.push({
      key: 'kind',
      label: `Направление: ${state.kind === 'receivable' ? 'Дебиторка' : 'Кредиторка'}`,
      patch: { kind: '', page: 1 },
    });
  }
  if (state.status !== '') {
    const labels: Record<InvoiceStatus, string> = {
      draft: 'Черновик',
      sent: 'Отправлен',
      partially_paid: 'Частично оплачен',
      paid: 'Оплачен',
      overdue: 'Просрочен',
      cancelled: 'Отменён',
    };
    chips.push({ key: 'status', label: `Статус: ${labels[state.status]}`, patch: { status: '', page: 1 } });
  }
  if (state.counterpartyId !== null) {
    chips.push({
      key: 'counterparty',
      label: `Контрагент: ${names.counterpartyName ?? `#${state.counterpartyId}`}`,
      patch: { counterpartyId: null, page: 1 },
    });
  }
  if (state.from !== '' || state.to !== '') {
    chips.push({
      key: 'period',
      label: `Период: ${state.from ? formatDateRu(state.from) : '…'} — ${state.to ? formatDateRu(state.to) : '…'}`,
      patch: { from: '', to: '', page: 1 },
    });
  }
  return chips;
}

export type InvoicePeriodPreset = 'month' | 'quarter' | 'year' | 'custom';

export function invoicePresetRange(preset: 'month' | 'quarter' | 'year'): { from: string; to: string } {
  if (preset === 'month') return currentMonthRange();
  if (preset === 'quarter') return currentQuarterRange();
  return currentYearRange();
}

export function detectInvoicePreset(from: string, to: string): InvoicePeriodPreset {
  for (const preset of ['month', 'quarter', 'year'] as const) {
    const range = invoicePresetRange(preset);
    if (range.from === from && range.to === to) return preset;
  }
  return 'custom';
}
