/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { DealItem } from '../../../entities/deal';
import { minorUnitsToInput } from '../../../shared/lib/money';
import { parseQuantityScaled, type InvoiceLineDraft } from './invoice-totals';

const QUANTITY_SCALE = 10000;

export interface InvoiceDraftRowStats {
  positions: number;
  unitsScaled: number;
  unitsText: string;
}

/** Форматирует количество в масштабе ×10 000 без лишних нулей («2», «1,5»). */
export function formatScaledQuantity(scaled: number): string {
  if (!Number.isFinite(scaled) || scaled <= 0) return '0';
  const normalized = Math.trunc(scaled);
  const whole = Math.floor(normalized / QUANTITY_SCALE);
  const fraction = normalized % QUANTITY_SCALE;
  if (fraction === 0) return String(whole);
  const fractionText = String(fraction).padStart(4, '0').replace(/0+$/, '');
  return `${whole},${fractionText}`;
}

/** Счётчики секции позиций по текущему черновику. */
export function invoiceDraftRowStats(lines: readonly InvoiceLineDraft[]): InvoiceDraftRowStats {
  let unitsScaled = 0;
  for (const line of lines) {
    const parsed = parseQuantityScaled(line.quantity);
    if (parsed !== null) unitsScaled += parsed;
  }
  return {
    positions: lines.length,
    unitsScaled,
    unitsText: formatScaledQuantity(unitsScaled),
  };
}

/** Копирует позицию сделки в строку черновика счёта без сохранения на сервер. */
export function draftLineFromDealItem(item: DealItem, key: string): InvoiceLineDraft {
  return {
    key,
    productId: item.productId,
    name: item.name,
    unit: item.unit || 'шт',
    quantity: item.quantity,
    priceInput: minorUnitsToInput(item.price, 2),
    vatRate: item.vatRate,
    discountPercentInput: String(item.discountPercent ?? 0),
  };
}
