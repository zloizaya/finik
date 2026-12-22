/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { VatRetroSuggestion } from '../../../entities/vat-retro';
import { computeVatRetroTotals } from './vat-retro-totals';

function suggestion(overrides: Partial<VatRetroSuggestion> & { transactionId: number }): VatRetroSuggestion {
  return {
    date: '2026-01-10',
    amount: 12000,
    description: null,
    currentRate: 20,
    currentIncluded: true,
    suggestedRate: 20,
    suggestedIncluded: true,
    confidence: 0.9,
    matchedRule: 'counterparty',
    reason: 'test',
    ...overrides,
  };
}

describe('computeVatRetroTotals', () => {
  it('extracts included VAT and calculates VAT on top of the amount', () => {
    const rows = [
      suggestion({
        transactionId: 1,
        amount: 12000,
        currentRate: 20,
        currentIncluded: true,
        suggestedRate: 10,
        suggestedIncluded: false,
      }),
    ];
    expect(computeVatRetroTotals(rows, new Set([1]))).toEqual({
      before: 2000,
      after: 1200,
      delta: -800,
    });
  });

  it('treats missing and zero current rates as zero VAT', () => {
    const rows = [
      suggestion({
        transactionId: 1,
        currentRate: null,
        currentIncluded: false,
        suggestedRate: 20,
        suggestedIncluded: false,
      }),
      suggestion({
        transactionId: 2,
        currentRate: 0,
        currentIncluded: true,
        suggestedRate: 0,
        suggestedIncluded: true,
      }),
    ];
    expect(computeVatRetroTotals(rows, new Set([1, 2]))).toEqual({
      before: 0,
      after: 2400,
      delta: 2400,
    });
  });

  it('matches the backend half-up rounding for included VAT', () => {
    const rows = [
      suggestion({
        transactionId: 1,
        amount: 3,
        currentRate: 20,
        currentIncluded: true,
        suggestedRate: 20,
        suggestedIncluded: false,
      }),
    ];
    // backend: net = halfUp(3 * 100, 120) = 3, VAT = 3 - 3 = 0
    expect(computeVatRetroTotals(rows, new Set([1]))).toEqual({
      before: 0,
      after: 1,
      delta: 1,
    });
  });

  it('includes only selected suggestions', () => {
    const rows = [
      suggestion({
        transactionId: 1,
        amount: 12000,
        currentRate: 20,
        currentIncluded: true,
        suggestedRate: 10,
        suggestedIncluded: true,
      }),
      suggestion({
        transactionId: 2,
        amount: 50000,
        currentRate: 20,
        currentIncluded: false,
        suggestedRate: 10,
        suggestedIncluded: false,
      }),
      suggestion({
        transactionId: 3,
        amount: 10000,
        currentRate: 5,
        currentIncluded: false,
        suggestedRate: 20,
        suggestedIncluded: false,
      }),
    ];
    expect(computeVatRetroTotals(rows, new Set([1, 3]))).toEqual({
      before: 2500,
      after: 3091,
      delta: 591,
    });
  });

  it('returns zero totals for an empty selection', () => {
    expect(computeVatRetroTotals([suggestion({ transactionId: 1 })], new Set())).toEqual({
      before: 0,
      after: 0,
      delta: 0,
    });
  });
});
