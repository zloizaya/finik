/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { Product } from '../../../entities/inventory';
import { asKopecks } from '../../../shared/lib/money';
import {
  applyProductToDraftLine,
  buildPurchaseRequestPayload,
  createPurchaseRequestDraftLine,
  maskDraftQuantityInput,
  parseDraftQuantity,
  purchaseRequestDraftLineHasData,
  purchaseRequestDraftLinePricing,
  purchaseRequestDraftLinesFromDetail,
  purchaseRequestDraftTotals,
  validatePurchaseRequestDraft,
  vatRateLabel,
  type PurchaseRequestDraftLine,
} from './purchase-request-form';
import type { PurchaseRequestDetail } from '../../../entities/purchase-request';

const PRODUCT: Product = {
  id: 7,
  sku: 'PAPER-A4',
  name: 'Бумага А4',
  unit: 'пачка',
  costPrice: asKopecks(45_000),
  costPriceSet: true,
  salePrice: asKopecks(55_000),
  vatRate: 22,
  isActive: true,
  createdAt: '2026-01-01T00:00:00+00:00',
  updatedAt: null,
};

function line(overrides: Partial<PurchaseRequestDraftLine> = {}): PurchaseRequestDraftLine {
  return {
    ...createPurchaseRequestDraftLine('line-1'),
    product: PRODUCT,
    quantity: '2',
    unit: PRODUCT.unit,
    ...overrides,
  };
}

describe('purchase request draft', () => {
  it('prefills the unit from the selected product', () => {
    const empty = createPurchaseRequestDraftLine('line-1');
    const selected = applyProductToDraftLine(empty, PRODUCT);

    expect(selected.product).toEqual(PRODUCT);
    expect(selected.unit).toBe('пачка');
  });

  it('parses quantity strictly and masks non-digits', () => {
    expect(parseDraftQuantity('3')).toBe(3);
    expect(parseDraftQuantity('0')).toBeNull();
    expect(parseDraftQuantity('2,5')).toBeNull();
    expect(parseDraftQuantity('')).toBeNull();
    expect(maskDraftQuantityInput('1a2,3')).toBe('123');
  });

  it('calculates a line from product costPrice and vatRate', () => {
    const pricing = purchaseRequestDraftLinePricing(line());

    expect(pricing).toEqual({
      quantity: 2,
      unitPrice: 45_000,
      vatRate: 22,
      amount: 90_000,
      vatAmount: 19_800,
      totalAmount: 109_800,
    });
    expect(vatRateLabel(22)).toBe('22%');
    expect(vatRateLabel(null)).toBe('Без НДС');
  });

  it('does not calculate a line without product, valid quantity or known price', () => {
    expect(purchaseRequestDraftLinePricing(line({ product: null }))).toBeNull();
    expect(purchaseRequestDraftLinePricing(line({ quantity: '0' }))).toBeNull();
    expect(
      purchaseRequestDraftLinePricing(
        line({ product: { ...PRODUCT, costPriceSet: false, costPrice: asKopecks(0) } }),
      ),
    ).toBeNull();
  });

  it('treats explicit zero costPrice as a known price', () => {
    const pricing = purchaseRequestDraftLinePricing(
      line({ product: { ...PRODUCT, costPriceSet: true, costPrice: asKopecks(0) } }),
    );

    expect(pricing).toEqual({
      quantity: 2,
      unitPrice: 0,
      vatRate: 22,
      amount: 0,
      vatAmount: 0,
      totalAmount: 0,
    });
  });

  it('sums only calculated lines and skips lines without product', () => {
    const totals = purchaseRequestDraftTotals([
      line({ key: 'a' }),
      line({ key: 'b', quantity: '3' }),
      line({ key: 'c', product: null, quantity: '5' }),
    ]);

    expect(totals).toEqual({
      amount: 225_000,
      vatAmount: 49_500,
      totalAmount: 274_500,
      pricedLines: 2,
    });
  });

  it('detects lines with data before deletion', () => {
    expect(purchaseRequestDraftLineHasData(createPurchaseRequestDraftLine('empty'))).toBe(false);
    expect(purchaseRequestDraftLineHasData(line())).toBe(true);
    expect(
      purchaseRequestDraftLineHasData({ ...createPurchaseRequestDraftLine('qty'), quantity: '2' }),
    ).toBe(true);
    expect(
      purchaseRequestDraftLineHasData({ ...createPurchaseRequestDraftLine('note'), note: 'x' }),
    ).toBe(true);
  });

  it('reports per-line validation errors', () => {
    const result = validatePurchaseRequestDraft(
      [
        line({ key: 'a' }),
        line({ key: 'b', product: null, quantity: '0', note: 'x'.repeat(1_001) }),
      ],
      '',
    );

    expect(result.valid).toBe(false);
    expect(result.lineErrors.a).toBeUndefined();
    expect(result.lineErrors.b).toEqual({
      product: 'Выберите товар',
      quantity: 'Укажите количество больше нуля',
      note: 'Не больше 1000 символов',
    });
  });

  it('rejects an empty request and overlong justification', () => {
    expect(validatePurchaseRequestDraft([], '').formError).toBe('Добавьте хотя бы одну позицию');
    expect(validatePurchaseRequestDraft([line()], 'x'.repeat(10_001)).valid).toBe(false);
  });

  it('builds the exact payload shape without price and VAT, trimming optional fields', () => {
    const payload = buildPurchaseRequestPayload(
      'high',
      '  Нужно для склада  ',
      [line({ note: '  срочно  ' })],
      { projectId: 12, departmentId: 3 },
    );

    expect(payload).toEqual({
      priority: 'high',
      justification: 'Нужно для склада',
      projectId: 12,
      departmentId: 3,
      currency: 'RUB',
      items: [
        {
          productId: 7,
          quantity: 2,
          unit: 'пачка',
          note: 'срочно',
        },
      ],
    });
  });

  it('prefills an edit draft from saved request items', () => {
    const request = {
      id: 5,
      number: 'PRQ-20261130-005',
      status: 'new',
      statusLabel: 'Новая',
      priority: 'high',
      priorityLabel: 'Высокий',
      requestedByUserId: 2,
      requestedByName: 'Борисов Борис',
      departmentId: 3,
      departmentName: 'Склад',
      projectId: 12,
      projectName: 'Проект',
      justification: 'Нужно',
      totalAmount: asKopecks(300_100),
      currency: 'RUB',
      decidedByUserId: null,
      decidedByName: null,
      decidedAt: null,
      createdAt: '2026-01-01T00:00:00+00:00',
      updatedAt: null,
      items: [
        {
          id: 51,
          purchaseRequestId: 5,
          productId: 7,
          productSku: 'PAPER-A4',
          productName: 'Бумага А4',
          quantity: 2,
          unit: 'пачка',
          estimatedUnitPrice: asKopecks(150_050),
          vatRate: null,
          totalAmount: asKopecks(300_100),
          note: 'срочно',
          procuredQuantity: 0,
          remainingQuantity: 2,
          createdAt: '2026-01-01T00:00:00+00:00',
          updatedAt: null,
        },
      ],
      approvals: [],
    } satisfies PurchaseRequestDetail;

    const [draft] = purchaseRequestDraftLinesFromDetail(request);

    expect(draft.product).toMatchObject({ id: 7, name: 'Бумага А4', sku: 'PAPER-A4' });
    expect(draft.quantity).toBe('2');
    expect(draft.unit).toBe('пачка');
    expect(draft.note).toBe('срочно');
  });
});
