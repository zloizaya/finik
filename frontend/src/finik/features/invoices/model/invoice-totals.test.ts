/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { asKopecks, type Kopecks } from '../../../shared/lib/money';
import {
  allocateLargestRemainder,
  calculateDraftPreview,
  calculateInvoiceTotalsPreview,
  calculateManualInvoicePreview,
  createEmptyDraftLine,
  draftLineFromServerItem,
  draftLineToApiPayload,
  percentOf,
  validateInvoiceDiscountInput,
  validateInvoiceLineDraft,
  vatIncluded,
} from './invoice-totals';

function line(overrides: Partial<{
  quantity: string;
  price: number;
  vatRate: number | null;
  discountPercent: number;
}> = {}) {
  return {
    quantity: '1',
    price: 10000,
    vatRate: null,
    discountPercent: 0,
    ...overrides,
  };
}

describe('invoice-totals', () => {
  it('keeps legacy zero-discount totals and half-up rounding', () => {
    const preview = calculateInvoiceTotalsPreview(
      [line({ quantity: '2', price: 10000, vatRate: 20 })],
      0,
    );
    expect(preview.subtotal).toBe(20000);
    expect(preview.lineDiscountAmount).toBe(0);
    expect(preview.invoiceDiscountAmount).toBe(0);
    expect(preview.totalAmount).toBe(20000);
    expect(preview.vatAmount).toBe(3333);
    expect(preview.lines[0]).toMatchObject({
      subtotal: 20000,
      discountAmount: 0,
      netAmount: 20000,
      allocatedDiscount: 0,
      amount: 20000,
      vatAmount: 3333,
    });

    expect(percentOf(335, 10)).toBe(34);
    expect(percentOf(333, 10)).toBe(33);
    expect(vatIncluded(12000, 20)).toBe(2000);
    expect(vatIncluded(11000, 10)).toBe(1000);
    expect(vatIncluded(10000, null)).toBe(0);
  });

  it('rounds fractional quantity half-up to kopecks', () => {
    const preview = calculateInvoiceTotalsPreview(
      [line({ quantity: '1,5', price: 333 })],
      0,
    );
    expect(preview.subtotal).toBe(500);
    expect(preview.lines[0].subtotal).toBe(500);
  });

  it('applies line and invoice discounts with largest-remainder allocation', () => {
    const preview = calculateInvoiceTotalsPreview(
      [
        line({ price: 333, vatRate: 20 }),
        line({ price: 333, vatRate: 20 }),
        line({ price: 334, vatRate: 20 }),
      ],
      10,
    );
    expect(preview.subtotal).toBe(1000);
    expect(preview.lineDiscountAmount).toBe(0);
    expect(preview.invoiceDiscountAmount).toBe(100);
    expect(preview.lines.map((item) => item.allocatedDiscount)).toEqual([33, 33, 34]);
    expect(preview.lines.map((item) => item.amount)).toEqual([300, 300, 300]);
    expect(preview.totalAmount).toBe(900);
    expect(preview.vatAmount).toBe(
      preview.lines.reduce((sum, item) => sum + item.vatAmount, 0),
    );

    const discountedLines = calculateInvoiceTotalsPreview(
      [
        line({ price: 1000, vatRate: 20, discountPercent: 10 }),
        line({ price: 2000, vatRate: 10, discountPercent: 0 }),
      ],
      5,
    );
    expect(discountedLines.lineDiscountAmount).toBe(100);
    expect(discountedLines.lines[0]).toMatchObject({
      subtotal: 1000,
      discountAmount: 100,
      netAmount: 900,
    });
    expect(discountedLines.invoiceDiscountAmount).toBe(145); // 5% от 2900 = 145
    expect(discountedLines.lines[0].allocatedDiscount).toBe(45); // 145 * 900 / 2900 = 45
    expect(discountedLines.lines[1].allocatedDiscount).toBe(100);
    expect(discountedLines.totalAmount).toBe(2755);
  });

  it('allocates largest remainders deterministically with remainder tie-break by index', () => {
    expect(allocateLargestRemainder(100, [1, 1, 1])).toEqual([34, 33, 33]);
    expect(allocateLargestRemainder(2, [1, 1, 1])).toEqual([1, 1, 0]);
    expect(allocateLargestRemainder(0, [100, 200])).toEqual([0, 0]);
    expect(allocateLargestRemainder(10, [0, 0])).toEqual([0, 0]);
  });

  it('handles mixed VAT rates after discounts', () => {
    const preview = calculateInvoiceTotalsPreview(
      [
        line({ price: 12000, vatRate: 20 }),
        line({ quantity: '2', price: 5500, vatRate: 10 }),
        line({ price: 500, vatRate: null }),
      ],
      0,
    );
    expect(preview.subtotal).toBe(23500);
    expect(preview.totalAmount).toBe(23500);
    expect(preview.lines[0].vatAmount).toBe(2000);
    expect(preview.lines[1].vatAmount).toBe(1000);
    expect(preview.lines[2].vatAmount).toBe(0);
    expect(preview.vatAmount).toBe(3000);
  });

  it('clamps percent preview and parses draft inputs without floats', () => {
    const draft = {
      ...createEmptyDraftLine('line-1'),
      name: 'Услуга',
      quantity: '2',
      priceInput: '1250,50',
      discountPercentInput: '10',
      vatRate: 20,
    };
    const invalid = calculateDraftPreview([{ ...draft, priceInput: 'abc' }], '');
    expect(invalid.subtotal).toBe(0);

    const preview = calculateDraftPreview([{ ...draft, priceInput: '1250,50' }], '150');
    expect(preview.subtotal).toBe(250100); // 2 × 1250,50 ₽
    expect(preview.lines[0].discountAmount).toBe(25010);
    expect(preview.invoiceDiscountPercent).toBe(100);
    expect(preview.totalAmount).toBe(0);
  });

  it('validates line fields, invoice discount and builds API payload', () => {
    const empty = createEmptyDraftLine('line-1');
    expect(validateInvoiceLineDraft(empty).name).toBeDefined();
    expect(validateInvoiceLineDraft(empty).price).toBeDefined();
    expect(validateInvoiceDiscountInput('101')).toBeDefined();
    expect(validateInvoiceDiscountInput('')).toBeDefined();
    expect(validateInvoiceDiscountInput('0')).toBeNull();
    expect(validateInvoiceDiscountInput('100')).toBeNull();
    expect(validateInvoiceLineDraft({ ...empty, name: 'Товар', priceInput: '0' }).name).toBeUndefined();
    expect(
      validateInvoiceLineDraft({
        ...empty,
        name: 'Товар',
        quantity: '0',
        priceInput: '100',
        discountPercentInput: '15',
      }).quantity,
    ).toBeDefined();

    const item = draftLineFromServerItem({
      id: 5,
      invoiceId: 1,
      productId: 9,
      name: 'Товар',
      unit: 'шт',
      quantity: '2',
      price: asKopecks(12345),
      subtotal: asKopecks(24690),
      discountPercent: 5,
      discountAmount: asKopecks(1235),
      netAmount: asKopecks(23455),
      amount: asKopecks(23455),
      vatRate: 20,
      vatAmount: asKopecks(3909),
      sortOrder: 0,
      createdAt: '',
      updatedAt: null,
    });
    expect(item.priceInput).toBe('123,45');
    expect(item.discountPercentInput).toBe('5');

    expect(draftLineToApiPayload({ ...item, name: '  Товар  ', quantity: '2,5', priceInput: '123,45' }, 20)).toEqual({
      name: 'Товар',
      quantity: '2.5',
      price: asKopecks(12345),
      unit: 'шт',
      productId: 9,
      vatRate: 20,
      sortOrder: 20,
      discountPercent: 5,
    });
  });

  it('accepts branded kopecks without changes', () => {
    const price: Kopecks = asKopecks(1000);
    const preview = calculateInvoiceTotalsPreview([line({ price })], 0);
    expect(preview.totalAmount).toBe(price);
  });

  it('matches the server contract examples for line, invoice and manual discounts', () => {
    // Пример из InvoiceDiscountsCest: 2×10000 со скидкой 10% (НДС 20%)
    // и 1×30000 без скидки (НДС 10%), скидка счёта 5%.
    const preview = calculateInvoiceTotalsPreview(
      [
        line({ quantity: '2', price: 10000, vatRate: 20, discountPercent: 10 }),
        line({ quantity: '1', price: 30000, vatRate: 10, discountPercent: 0 }),
      ],
      5,
    );
    expect(preview).toMatchObject({
      subtotal: 50000,
      lineDiscountAmount: 2000,
      invoiceDiscountAmount: 2400,
      totalAmount: 45600,
      vatAmount: 5441,
    });
    expect(preview.lines[0]).toMatchObject({
      netAmount: 18000,
      allocatedDiscount: 900,
      amount: 17100,
      vatAmount: 2850,
    });
    expect(preview.lines[1]).toMatchObject({
      netAmount: 30000,
      allocatedDiscount: 1500,
      amount: 28500,
      vatAmount: 2591,
    });

    expect(calculateManualInvoicePreview(10000, 10)).toMatchObject({
      subtotal: 10000,
      lineDiscountAmount: 0,
      invoiceDiscountAmount: 1000,
      vatAmount: 0,
      totalAmount: 9000,
    });
    expect(calculateManualInvoicePreview(10000, 25)).toMatchObject({
      invoiceDiscountAmount: 2500,
      totalAmount: 7500,
    });
  });
});
