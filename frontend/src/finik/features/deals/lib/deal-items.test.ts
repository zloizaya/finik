/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { asKopecks } from '../../../shared/lib/money';
import {
  calculateDealItemsTotals,
  calculateDealLineTotals,
  createEmptyDealItemDraft,
  dealPercentOf,
  dealVatIncluded,
  draftFromDealItem,
  draftToDealItemPayload,
  parseDealQuantityScaled,
  validateDealItemDraft,
} from './deal-items';

describe('deal items totals', () => {
  it('computes line totals with discount and included VAT in integer kopecks', () => {
    const line = calculateDealLineTotals('2', 150_050, 10, 20);

    expect(line.subtotal).toBe(300_100);
    expect(line.discountAmount).toBe(30_010);
    expect(line.amount).toBe(270_090);
    expect(line.vatAmount).toBe(45_015);
  });

  it('rounds half-up without float drift', () => {
    expect(dealPercentOf(100_050, 10)).toBe(10_005);
    expect(dealPercentOf(1_005, 50)).toBe(503);
    expect(dealVatIncluded(100_000, 20)).toBe(16_667);
    expect(dealVatIncluded(100_000, null)).toBe(0);
  });

  it('handles fractional quantity up to 4 decimal places', () => {
    expect(parseDealQuantityScaled('1,5')).toBe(15_000);
    expect(parseDealQuantityScaled('0.0001')).toBe(1);
    expect(parseDealQuantityScaled('0')).toBeNull();
    expect(parseDealQuantityScaled('-1')).toBeNull();
    expect(parseDealQuantityScaled('abc')).toBeNull();
    expect(calculateDealLineTotals('1,5', 100_000, 0, null).amount).toBe(150_000);
  });

  it('sums subtotal, discount, VAT and total for all drafts', () => {
    const first = { ...createEmptyDealItemDraft('a'), name: 'Товар', priceInput: '1000', quantity: '2', vatRate: 20 };
    const second = {
      ...createEmptyDealItemDraft('b'),
      name: 'Услуга',
      priceInput: '500',
      quantity: '1',
      discountPercentInput: '50',
      vatRate: 10,
    };

    const totals = calculateDealItemsTotals([first, second], 2);
    expect(totals.subtotal).toBe(250_000);
    expect(totals.discountAmount).toBe(25_000);
    expect(totals.vatAmount).toBe(35_606);
    expect(totals.totalAmount).toBe(225_000);
    expect(totals.lines.map((line) => line.amount)).toEqual([200_000, 25_000]);
  });

  it('treats invalid draft fields as zero in preview', () => {
    const draft = { ...createEmptyDealItemDraft('a'), priceInput: '', quantity: 'oops', discountPercentInput: '10' };
    const totals = calculateDealItemsTotals([draft], 2);
    expect(totals.totalAmount).toBe(0);
  });
});

describe('deal items validation and mapping', () => {
  it('validates quantity > 0, price >= 0 and discount 0..100', () => {
    const empty = createEmptyDealItemDraft('a');
    const errors = validateDealItemDraft(empty, 2);
    expect(errors.name).toBeDefined();
    expect(errors.price).toBeDefined();
    expect(errors.quantity).toBeUndefined();
    expect(errors.discountPercent).toBeUndefined();

    const invalid = {
      ...empty,
      name: 'Товар',
      quantity: '0',
      priceInput: '-10',
      discountPercentInput: '101',
    };
    const invalidErrors = validateDealItemDraft(invalid, 2);
    expect(invalidErrors.quantity).toContain('Количество > 0');
    expect(invalidErrors.price).toBeDefined();
    expect(invalidErrors.discountPercent).toContain('0 до 100');

    const valid = {
      ...empty,
      name: 'Товар',
      quantity: '2',
      priceInput: '0',
      discountPercentInput: '100',
    };
    expect(validateDealItemDraft(valid, 2)).toEqual({});
  });

  it('maps item from API with fallbacks for old responses without discounts', () => {
    const draft = draftFromDealItem(
      {
        id: 3,
        dealId: 1,
        productId: null,
        name: 'Товар',
        unit: 'шт',
        quantity: '2',
        price: asKopecks(100_000),
        amount: asKopecks(200_000),
        discountPercent: 0,
        vatRate: null,
        vatAmount: asKopecks(0),
        sortOrder: 10,
        source: 'manual',
        externalId: null,
        createdAt: '',
        updatedAt: null,
      },
      2,
    );

    expect(draft).toMatchObject({
      key: 'item-3',
      id: 3,
      quantity: '2',
      priceInput: '1000,00',
      discountPercentInput: '0',
      vatRate: null,
    });
  });

  it('builds PUT payload with normalized quantity and discount', () => {
    const draft = {
      ...createEmptyDealItemDraft('a'),
      name: ' Услуга ',
      quantity: '1,5',
      priceInput: '1500,50',
      discountPercentInput: '5',
      vatRate: 20,
      productId: 7,
    };
    expect(draftToDealItemPayload(draft, 10, 2)).toEqual({
      name: 'Услуга',
      quantity: '1.5',
      price: asKopecks(150_050),
      unit: 'шт',
      productId: 7,
      vatRate: 20,
      sortOrder: 10,
      discountPercent: 5,
    });
  });
});
