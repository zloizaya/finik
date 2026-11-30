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
  draftLinesTotal,
  parseDraftQuantity,
  parseDraftVatRate,
  purchaseRequestDraftLinesFromDetail,
  validatePurchaseRequestDraft,
  type PurchaseRequestDraftLine,
} from './purchase-request-form';
import type { PurchaseRequestDetail } from '../../../entities/purchase-request';

const PRODUCT: Product = {
  id: 7,
  sku: 'PAPER-A4',
  name: 'Бумага А4',
  unit: 'пачка',
  costPrice: asKopecks(45_000),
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
    estimatedPrice: '1500,50',
    ...overrides,
  };
}

describe('purchase request draft', () => {
  it('prefills unit and price from the selected product without overwriting entered price', () => {
    const empty = createPurchaseRequestDraftLine('line-1');
    const selected = applyProductToDraftLine(empty, PRODUCT);

    expect(selected.product).toEqual(PRODUCT);
    expect(selected.unit).toBe('пачка');
    expect(selected.estimatedPrice).toBe('450,00');

    const withPrice = applyProductToDraftLine(
      { ...empty, estimatedPrice: '999' },
      PRODUCT,
    );
    expect(withPrice.estimatedPrice).toBe('999');
  });

  it('parses quantity and VAT strictly', () => {
    expect(parseDraftQuantity('3')).toBe(3);
    expect(parseDraftQuantity('0')).toBeNull();
    expect(parseDraftQuantity('2,5')).toBeNull();
    expect(parseDraftQuantity('')).toBeNull();

    expect(parseDraftVatRate('')).toBeNull();
    expect(parseDraftVatRate('22')).toBe(22);
    expect(parseDraftVatRate('101')).toBeUndefined();
    expect(parseDraftVatRate('-1')).toBeUndefined();
  });

  it('sums lines in kopecks without VAT', () => {
    const lines = [
      line({ key: 'a', quantity: '2', estimatedPrice: '1500,50' }),
      line({ key: 'b', quantity: '3', estimatedPrice: '100' }),
    ];

    expect(draftLinesTotal(lines)).toBe(2 * 150_050 + 3 * 10_000);
  });

  it('reports per-line validation errors', () => {
    const result = validatePurchaseRequestDraft(
      [
        line({ key: 'a' }),
        line({ key: 'b', product: null, quantity: '0', estimatedPrice: 'abc', vatRate: '120' }),
      ],
      '',
    );

    expect(result.valid).toBe(false);
    expect(result.lineErrors.a).toBeUndefined();
    expect(result.lineErrors.b).toEqual({
      product: 'Выберите товар',
      quantity: 'Количество должно быть целым больше нуля',
      estimatedPrice: 'Введите сумму в рублях, например 1500 или 1500,50',
      vatRate: 'НДС — целое число от 0 до 100',
    });
  });

  it('rejects an empty request and overlong justification', () => {
    expect(validatePurchaseRequestDraft([], '').formError).toBe('Добавьте хотя бы одну позицию');
    expect(validatePurchaseRequestDraft([line()], 'x'.repeat(10_001)).valid).toBe(false);
  });

  it('builds the exact payload shape, trimming optional fields', () => {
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
          estimatedUnitPrice: 150_050,
          vatRate: null,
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
    expect(draft.estimatedPrice).toBe('1500,50');
    expect(draft.vatRate).toBe('');
    expect(draft.note).toBe('срочно');
  });
});
