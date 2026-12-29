/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  INVOICE_LIST_DEFAULTS,
  buildInvoiceFilterChips,
  detectInvoicePreset,
  invoiceFilterCount,
  invoicePresetRange,
  parseInvoiceListState,
} from './invoice-list-model';

describe('invoice-list-model', () => {
  it('parses valid URL state and falls back on invalid values', () => {
    const state = parseInvoiceListState(
      new URLSearchParams('q=  ИНВ-1  &kind=payable&status=paid&counterpartyId=7&from=2026-01-01&to=2026-01-31&sort=amount&order=asc&page=2&perPage=50'),
    );
    expect(state).toEqual({
      q: 'ИНВ-1',
      kind: 'payable',
      status: 'paid',
      counterpartyId: 7,
      from: '2026-01-01',
      to: '2026-01-31',
      sort: 'amount',
      order: 'asc',
      page: 2,
      perPage: 50,
    });
    const fallback = parseInvoiceListState(new URLSearchParams('kind=bad&status=bad&counterpartyId=0&from=2026-02-01&to=2026-01-01&sort=bad&order=up&page=-1&perPage=33'));
    expect(fallback).toEqual(INVOICE_LIST_DEFAULTS);
  });

  it('counts filters and builds removal chips', () => {
    const state = {
      ...INVOICE_LIST_DEFAULTS,
      q: 'счёт',
      kind: 'receivable' as const,
      status: 'draft' as const,
      counterpartyId: 3,
      from: '2026-03-01',
      to: '2026-03-31',
    };
    expect(invoiceFilterCount(state)).toBe(5);
    const chips = buildInvoiceFilterChips(state, { counterpartyName: 'ООО Ромашка' });
    expect(chips.map((chip) => chip.key)).toEqual(['q', 'kind', 'status', 'counterparty', 'period']);
    expect(chips[3]).toMatchObject({ label: 'Контрагент: ООО Ромашка', patch: { counterpartyId: null, page: 1 } });
    expect(chips[4].patch).toEqual({ from: '', to: '', page: 1 });
  });

  it('detects period presets', () => {
    const month = invoicePresetRange('month');
    expect(detectInvoicePreset(month.from, month.to)).toBe('month');
    expect(detectInvoicePreset('2020-01-01', '2020-01-31')).toBe('custom');
  });
});
