/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import type {
  PurchaseBatchKind,
  CreatePurchaseBatchPayload,
} from '../../../entities/purchase-batch';
import type {
  PurchaseRequestDetail,
  PurchaseRequestItem,
} from '../../../entities/purchase-request';
import { asKopecks, type Kopecks } from '../../../shared/lib/money';

export interface BatchDraftLine {
  itemId: number;
  requestId: number;
  requestNumber: string;
  productName: string;
  productSku: string | null;
  unit: string;
  remaining: number;
  estimatedUnitPrice: Kopecks;
  vatRate: number | null;
  selected: boolean;
  quantity: string;
}

export interface BatchDraftValidation {
  valid: boolean;
  errors: Record<number, string>;
  formError: string | null;
}

function productName(item: PurchaseRequestItem): string {
  return item.productName ?? item.productSku ?? `Позиция #${item.id}`;
}

/** Остаток позиции, который ещё можно включить в партию. */
export function remainingRequestQuantity(item: PurchaseRequestItem): number {
  return Math.max(0, item.remainingQuantity);
}

/**
 * Строки выбора из карточек заявок. В партию попадают только позиции
 * с ненулевым остатком; по умолчанию все они выбраны и количество = остаток.
 */
export function buildBatchDraftLines(requests: readonly PurchaseRequestDetail[]): BatchDraftLine[] {
  const seen = new Set<number>();
  const lines: BatchDraftLine[] = [];

  for (const request of requests) {
    for (const item of request.items) {
      if (seen.has(item.id)) continue;
      seen.add(item.id);

      const remaining = remainingRequestQuantity(item);
      if (remaining === 0) continue;

      lines.push({
        itemId: item.id,
        requestId: request.id,
        requestNumber: request.number,
        productName: productName(item),
        productSku: item.productSku,
        unit: item.unit,
        remaining,
        estimatedUnitPrice: item.estimatedUnitPrice,
        vatRate: item.vatRate,
        selected: true,
        quantity: String(remaining),
      });
    }
  }

  return lines.sort(
    (left, right) =>
      left.requestNumber.localeCompare(right.requestNumber, 'ru') || left.itemId - right.itemId,
  );
}

/** Целое количество в пределах остатка или null. */
export function parseBatchQuantity(value: string, remaining: number): number | null {
  const trimmed = value.trim();
  if (!/^\d+$/.test(trimmed)) return null;
  const quantity = Number(trimmed);
  return Number.isSafeInteger(quantity) && quantity > 0 && quantity <= remaining
    ? quantity
    : null;
}

export function updateBatchDraftLine(
  lines: readonly BatchDraftLine[],
  itemId: number,
  patch: Partial<Pick<BatchDraftLine, 'selected' | 'quantity'>>,
): BatchDraftLine[] {
  return lines.map((line) => (line.itemId === itemId ? { ...line, ...patch } : line));
}

export function setAllBatchDraftLines(
  lines: readonly BatchDraftLine[],
  selected: boolean,
): BatchDraftLine[] {
  return lines.map((line) => ({ ...line, selected }));
}

/** Живой итог по выбранным и корректно заполненным строкам. */
export function batchDraftTotal(lines: readonly BatchDraftLine[]): Kopecks {
  let total = 0;
  for (const line of lines) {
    if (!line.selected) continue;
    const quantity = parseBatchQuantity(line.quantity, line.remaining);
    if (quantity === null) continue;
    total += quantity * line.estimatedUnitPrice;
  }
  return asKopecks(total);
}

export function validateBatchDraft(lines: readonly BatchDraftLine[]): BatchDraftValidation {
  const errors: Record<number, string> = {};
  let selectedCount = 0;

  for (const line of lines) {
    if (!line.selected) continue;
    selectedCount += 1;
    if (parseBatchQuantity(line.quantity, line.remaining) === null) {
      errors[line.itemId] = `Введите целое количество от 1 до ${line.remaining}`;
    }
  }

  const formError =
    selectedCount === 0
      ? 'Выберите хотя бы одну позицию'
      : Object.keys(errors).length > 0
        ? 'Проверьте количество в выбранных позициях'
        : null;

  return {
    valid: formError === null,
    errors,
    formError,
  };
}

export interface BuildPurchaseBatchOptions {
  kind: PurchaseBatchKind;
  warehouseId: number | null;
  desiredDate: string | null;
  supplierId: number | null;
  notes: string;
}

/** Тело POST /purchase-batches из выбранных строк. */
export function buildPurchaseBatchPayload(
  lines: readonly BatchDraftLine[],
  options: BuildPurchaseBatchOptions,
): CreatePurchaseBatchPayload {
  const selected = lines.filter((line) => line.selected);
  if (selected.length === 0) {
    throw new Error('Purchase batch must contain at least one item');
  }

  const items = selected.map((line) => {
    const quantity = parseBatchQuantity(line.quantity, line.remaining);
    if (quantity === null) {
      throw new Error('Purchase batch draft contains invalid quantity');
    }
    return { purchaseRequestItemId: line.itemId, quantity };
  });

  const notes = options.notes.trim();

  return {
    kind: options.kind,
    warehouseId: options.warehouseId,
    desiredDate: options.desiredDate,
    supplierId: options.supplierId,
    notes: notes === '' ? null : notes,
    items,
  };
}
