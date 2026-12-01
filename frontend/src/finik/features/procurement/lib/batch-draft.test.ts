/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { PurchaseRequestDetail, PurchaseRequestItem } from '../../../entities/purchase-request';
import { asKopecks } from '../../../shared/lib/money';
import {
  batchDraftTotal,
  buildBatchDraftLines,
  buildPurchaseBatchPayload,
  parseBatchQuantity,
  setAllBatchDraftLines,
  updateBatchDraftLine,
  validateBatchDraft,
} from './batch-draft';

function item(id: number, overrides: Partial<PurchaseRequestItem> = {}): PurchaseRequestItem {
  return {
    id,
    purchaseRequestId: 1,
    productId: 10 + id,
    productSku: `SKU-${id}`,
    productName: `Товар ${id}`,
    quantity: 10,
    unit: 'шт',
    estimatedUnitPrice: asKopecks(12_500),
    vatRate: 22,
    totalAmount: asKopecks(125_000),
    note: null,
    procuredQuantity: 2,
    remainingQuantity: 8,
    createdAt: '2026-01-01T00:00:00+00:00',
    updatedAt: null,
    ...overrides,
  };
}

function request(id: number, number: string, items: PurchaseRequestItem[]): PurchaseRequestDetail {
  return {
    id,
    number,
    status: 'approved',
    statusLabel: 'Согласована',
    priority: 'normal',
    priorityLabel: 'Обычный',
    requestedByUserId: 1,
    requestedByName: 'Иванов Иван',
    departmentId: null,
    departmentName: null,
    projectId: null,
    projectName: null,
    justification: null,
    totalAmount: asKopecks(125_000),
    currency: 'RUB',
    decidedByUserId: 2,
    decidedByName: 'Петров Пётр',
    decidedAt: '2026-01-02T00:00:00+00:00',
    createdAt: '2026-01-01T00:00:00+00:00',
    updatedAt: null,
    items,
    approvals: [],
  };
}

describe('purchase batch draft', () => {
  it('takes only remaining quantities and selects them by default', () => {
    const lines = buildBatchDraftLines([
      request(1, 'PRQ-1', [item(1), item(2, { remainingQuantity: 0 })]),
    ]);

    expect(lines).toHaveLength(1);
    expect(lines[0]).toMatchObject({
      itemId: 1,
      requestNumber: 'PRQ-1',
      remaining: 8,
      selected: true,
      quantity: '8',
    });
  });

  it('validates quantity against the remaining amount', () => {
    expect(parseBatchQuantity('8', 8)).toBe(8);
    expect(parseBatchQuantity('9', 8)).toBeNull();
    expect(parseBatchQuantity('0', 8)).toBeNull();
    expect(parseBatchQuantity('1,5', 8)).toBeNull();
  });

  it('computes the preview total and disables invalid rows', () => {
    const lines = buildBatchDraftLines([request(1, 'PRQ-1', [item(1), item(2)])]);
    const withInvalid = updateBatchDraftLine(lines, 2, { quantity: '20' });

    expect(batchDraftTotal(lines)).toBe(2 * 8 * 12_500);
    expect(batchDraftTotal(withInvalid)).toBe(8 * 12_500);
    expect(validateBatchDraft(withInvalid).errors[2]).toContain('до 8');
  });

  it('requires at least one selected line', () => {
    const lines = buildBatchDraftLines([request(1, 'PRQ-1', [item(1)])]);
    const result = validateBatchDraft(setAllBatchDraftLines(lines, false));

    expect(result.valid).toBe(false);
    expect(result.formError).toBe('Выберите хотя бы одну позицию');
  });

  it('builds the create payload with only selected lines and optional fields', () => {
    const lines = buildBatchDraftLines([request(1, 'PRQ-1', [item(1), item(2)])]);
    const payload = buildPurchaseBatchPayload(
      updateBatchDraftLine(lines, 2, { selected: false }),
      {
        kind: 'rfq',
        warehouseId: 3,
        desiredDate: '2026-12-15',
        supplierId: null,
        notes: '  Основная поставка  ',
      },
    );

    expect(payload).toEqual({
      kind: 'rfq',
      warehouseId: 3,
      desiredDate: '2026-12-15',
      supplierId: null,
      notes: 'Основная поставка',
      items: [{ purchaseRequestItemId: 1, quantity: 8 }],
    });
  });
});
