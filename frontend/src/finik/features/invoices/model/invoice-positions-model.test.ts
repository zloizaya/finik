/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { DealItem } from '../../../entities/deal';
import { asKopecks } from '../../../shared/lib/money';
import {
  draftLineFromDealItem,
  formatScaledQuantity,
  invoiceDraftRowStats,
} from './invoice-positions-model';
import { createEmptyDraftLine } from './invoice-totals';

function draftLine(overrides: Partial<ReturnType<typeof createEmptyDraftLine>> = {}) {
  return { ...createEmptyDraftLine('line'), ...overrides };
}

describe('invoice-positions-model', () => {
  it('formats scaled quantities without trailing zeros', () => {
    expect(formatScaledQuantity(0)).toBe('0');
    expect(formatScaledQuantity(20000)).toBe('2');
    expect(formatScaledQuantity(15000)).toBe('1,5');
    expect(formatScaledQuantity(12345)).toBe('1,2345');
  });

  it('counts draft positions and units from current rows', () => {
    const stats = invoiceDraftRowStats([
      draftLine({ quantity: '2' }),
      draftLine({ quantity: '1,5' }),
      draftLine({ quantity: 'invalid' }),
      draftLine({ quantity: '0' }),
    ]);
    expect(stats.positions).toBe(4);
    expect(stats.unitsText).toBe('3,5');
    expect(stats.unitsScaled).toBe(35000);
  });

  it('copies a deal item into an unsaved draft line', () => {
    const item: DealItem = {
      id: 10,
      dealId: 3,
      productId: 7,
      name: 'Разработка',
      unit: 'ч',
      quantity: '2',
      price: asKopecks(50000),
      vatRate: 20,
      vatAmount: asKopecks(15000),
      discountPercent: 10,
      amount: asKopecks(90000),
      sortOrder: 0,
      source: 'manual',
      externalId: null,
      createdAt: '',
      updatedAt: null,
    };

    expect(draftLineFromDealItem(item, 'deal-10')).toEqual({
      key: 'deal-10',
      productId: 7,
      name: 'Разработка',
      unit: 'ч',
      quantity: '2',
      priceInput: '500,00',
      vatRate: 20,
      discountPercentInput: '10',
    });
  });
});
