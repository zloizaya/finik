/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { DealItem, DealItemPayload } from '../../../entities/deal';
import type { Product } from '../../../entities/inventory';
import {
  asKopecks,
  minorUnitsToInput,
  parseMinorUnitsInput,
  type Kopecks,
} from '../../../shared/lib/money';

/**
 * Черновик позиции сделки и зеркало серверного расчёта `LineTotals`.
 *
 * Все суммы — целые копейки (минорные единицы валюты), без float.
 * `subtotal = quantity × price`, `discount = halfUp(subtotal × discount% / 100)`,
 * `amount = subtotal − discount`, `vatAmount = VAT included(amount, vatRate)`.
 */

const QUANTITY_SCALE = 10000;
const QUANTITY_PATTERN = /^\d{1,11}(?:[.,]\d{1,4})?$/;

export interface DealItemDraft {
  key: string;
  id: number | null;
  productId: number | null;
  name: string;
  unit: string;
  quantity: string;
  /** Цена в major-единицах для ввода («1500,50»). */
  priceInput: string;
  /** Скидка позиции, % (строка ввода, 0..100). */
  discountPercentInput: string;
  vatRate: number | null;
  sortOrder: number;
}

export interface DealItemDraftErrors {
  name?: string;
  unit?: string;
  quantity?: string;
  price?: string;
  vatRate?: string;
  discountPercent?: string;
}

export interface DealItemLineTotals {
  subtotal: Kopecks;
  discountAmount: Kopecks;
  amount: Kopecks;
  vatAmount: Kopecks;
}

export interface DealItemDraftPreview extends DealItemLineTotals {
  price: Kopecks;
  discountPercent: number;
}

export interface DealItemsTotals {
  lines: DealItemDraftPreview[];
  subtotal: Kopecks;
  discountAmount: Kopecks;
  vatAmount: Kopecks;
  totalAmount: Kopecks;
}

export const DEAL_VAT_RATE_PRESETS: ReadonlyArray<{ value: string; content: string }> = [
  { value: '', content: 'Без НДС' },
  { value: '0', content: 'НДС 0%' },
  { value: '10', content: 'НДС 10%' },
  { value: '20', content: 'НДС 20%' },
];

export function dealVatOptions(rate: number | null): Array<{ value: string; content: string }> {
  const options = [...DEAL_VAT_RATE_PRESETS];
  if (rate !== null && !['0', '10', '20'].includes(String(rate))) {
    options.push({ value: String(rate), content: `НДС ${rate}%` });
  }
  return options;
}

export function dealVatLabel(rate: number | null): string {
  return rate === null ? 'Без НДС' : `${rate}%`;
}

function normalizePercent(value: number): number {
  if (!Number.isFinite(value)) return 0;
  return Math.min(100, Math.max(0, Math.trunc(value)));
}

function toBigInt(value: number): bigint {
  return BigInt(Math.trunc(value));
}

function bigintToNumber(value: bigint): number {
  return Number(value);
}

/** Half-up деление целых, аналог `Rounding::halfUp`. */
export function dealHalfUpDivide(value: number, divisor: number): number {
  if (!Number.isFinite(value) || !Number.isFinite(divisor) || divisor <= 0) return 0;
  const numerator = toBigInt(value);
  const denominator = toBigInt(divisor);
  const sign = numerator < BigInt(0) ? BigInt(-1) : BigInt(1);
  const absolute = numerator < BigInt(0) ? -numerator : numerator;
  const result = (absolute * BigInt(2) + denominator) / (denominator * BigInt(2));
  return bigintToNumber(sign * result);
}

/** Процент от суммы (half-up), аналог `Rounding::percentOf`. */
export function dealPercentOf(amount: number, percent: number): number {
  const numerator = toBigInt(amount) * toBigInt(percent);
  const denominator = BigInt(100);
  const sign = numerator < BigInt(0) ? BigInt(-1) : BigInt(1);
  const absolute = numerator < BigInt(0) ? -numerator : numerator;
  return bigintToNumber((absolute * BigInt(2) + denominator) / (denominator * BigInt(2)) * sign);
}

/** НДС, включённый в сумму, аналог `Vat::included`. */
export function dealVatIncluded(grossKopecks: number, rate: number | null): number {
  if (rate === null || rate === 0) return 0;
  if (!Number.isFinite(rate) || rate < 0 || rate > 100) return 0;
  const numerator = toBigInt(grossKopecks) * toBigInt(rate);
  const denominator = toBigInt(100 + rate);
  const sign = numerator < BigInt(0) ? BigInt(-1) : BigInt(1);
  const absolute = numerator < BigInt(0) ? -numerator : numerator;
  return bigintToNumber((absolute * BigInt(2) + denominator) / (denominator * BigInt(2)) * sign);
}

/** Количество в масштабе ×10 000 (как `Quantity::toScaled`); null для <= 0 / ошибок. */
export function parseDealQuantityScaled(input: string): number | null {
  const value = input.trim().replace(/\s/g, '').replace(',', '.');
  if (!QUANTITY_PATTERN.test(value)) return null;
  const [integerPart, fractionPart = ''] = value.split('.');
  const integer = Number(integerPart);
  const fraction = fractionPart === '' ? 0 : Number(fractionPart.padEnd(4, '0'));
  const scaled = integer * QUANTITY_SCALE + fraction;
  if (!Number.isSafeInteger(scaled) || scaled <= 0) return null;
  return scaled;
}

/** Стоимость строки: количество × цена, half-up. */
export function multiplyDealQuantityKopecks(quantity: string, price: number): number {
  const scaled = parseDealQuantityScaled(quantity);
  if (scaled === null || !Number.isFinite(price) || price < 0) return 0;
  const numerator = toBigInt(scaled) * toBigInt(price);
  const denominator = toBigInt(QUANTITY_SCALE);
  return bigintToNumber((numerator * BigInt(2) + denominator) / (denominator * BigInt(2)));
}

export function calculateDealLineTotals(
  quantity: string,
  price: number,
  discountPercent: number,
  vatRate: number | null,
): DealItemLineTotals {
  const percent = normalizePercent(discountPercent);
  const subtotal = multiplyDealQuantityKopecks(
    quantity,
    Number.isFinite(price) && price > 0 ? Math.trunc(price) : 0,
  );
  const discountAmount = dealPercentOf(subtotal, percent);
  const amount = Math.max(0, subtotal - discountAmount);
  return {
    subtotal: asKopecks(subtotal),
    discountAmount: asKopecks(discountAmount),
    amount: asKopecks(amount),
    vatAmount: asKopecks(dealVatIncluded(amount, vatRate)),
  };
}

export function parseDealDiscountInput(input: string): number {
  const trimmed = input.trim();
  if (trimmed === '') return 0;
  const parsed = Number(trimmed);
  if (!Number.isFinite(parsed)) return 0;
  return normalizePercent(parsed);
}

export function parseDealPriceInput(input: string, minorUnits = 2): Kopecks {
  const parsed = parseMinorUnitsInput(input, minorUnits);
  return parsed ?? asKopecks(0);
}

export function previewDealItemDraft(
  line: DealItemDraft,
  minorUnits = 2,
): DealItemDraftPreview {
  const price = parseDealPriceInput(line.priceInput, minorUnits);
  const discountPercent = parseDealDiscountInput(line.discountPercentInput);
  const totals = calculateDealLineTotals(
    line.quantity,
    price,
    discountPercent,
    line.vatRate,
  );
  return { ...totals, price, discountPercent };
}

export function calculateDealItemsTotals(
  lines: readonly DealItemDraft[],
  minorUnits = 2,
): DealItemsTotals {
  const previews = lines.map((line) => previewDealItemDraft(line, minorUnits));
  return {
    lines: previews,
    subtotal: asKopecks(previews.reduce((sum, line) => sum + line.subtotal, 0)),
    discountAmount: asKopecks(previews.reduce((sum, line) => sum + line.discountAmount, 0)),
    vatAmount: asKopecks(previews.reduce((sum, line) => sum + line.vatAmount, 0)),
    totalAmount: asKopecks(previews.reduce((sum, line) => sum + line.amount, 0)),
  };
}

export function validateDealDiscountInput(input: string): string | null {
  const trimmed = input.trim();
  if (trimmed === '') return 'Укажите скидку от 0 до 100%';
  if (!/^\d{1,3}$/.test(trimmed)) return 'Скидка должна быть целым числом от 0 до 100';
  const value = Number(trimmed);
  if (value < 0 || value > 100) return 'Скидка должна быть от 0 до 100%';
  return null;
}

export function validateDealItemDraft(
  line: DealItemDraft,
  minorUnits = 2,
): DealItemDraftErrors {
  const errors: DealItemDraftErrors = {};

  const name = line.name.trim();
  if (name === '') errors.name = 'Укажите наименование';
  else if (name.length > 255) errors.name = 'Не более 255 символов';

  const unit = line.unit.trim();
  if (unit === '') errors.unit = 'Укажите единицу';
  else if (unit.length > 16) errors.unit = 'Не более 16 символов';

  if (line.quantity.trim() === '') {
    errors.quantity = 'Укажите количество';
  } else if (parseDealQuantityScaled(line.quantity) === null) {
    errors.quantity = 'Количество > 0, до 4 знаков после запятой';
  }

  if (line.priceInput.trim() === '') {
    errors.price = 'Укажите цену';
  } else if (parseMinorUnitsInput(line.priceInput, minorUnits) === null) {
    errors.price = 'Цена должна быть неотрицательным числом';
  }

  if (
    line.vatRate !== null &&
    (!Number.isInteger(line.vatRate) || line.vatRate < 0 || line.vatRate > 100)
  ) {
    errors.vatRate = 'Ставка НДС от 0 до 100%';
  }

  const discountError = validateDealDiscountInput(line.discountPercentInput);
  if (discountError !== null) errors.discountPercent = discountError;

  return errors;
}

export function hasDealItemErrors(errors: DealItemDraftErrors): boolean {
  return Object.keys(errors).length > 0;
}

export function createEmptyDealItemDraft(key: string, sortOrder = 0): DealItemDraft {
  return {
    key,
    id: null,
    productId: null,
    name: '',
    unit: 'шт',
    quantity: '1',
    priceInput: '',
    discountPercentInput: '0',
    vatRate: null,
    sortOrder,
  };
}

export function draftFromDealItem(item: DealItem, minorUnits = 2): DealItemDraft {
  return {
    key: `item-${item.id}`,
    id: item.id,
    productId: item.productId,
    name: item.name,
    unit: item.unit || 'шт',
    quantity: item.quantity,
    priceInput: minorUnitsToInput(item.price, minorUnits),
    discountPercentInput: String(item.discountPercent ?? 0),
    vatRate: item.vatRate,
    sortOrder: item.sortOrder,
  };
}

export function draftFromProduct(
  product: Product,
  key: string,
  sortOrder = 0,
  minorUnits = 2,
): DealItemDraft {
  const unit = product.unit || product.uom || 'шт';
  const vatRate =
    product.vatEnabled === false || product.vatRate === null || product.vatRate === undefined
      ? null
      : product.vatRate;
  return {
    key,
    id: null,
    productId: product.id,
    name: product.name,
    unit,
    quantity: '1',
    priceInput: minorUnitsToInput(product.salePrice, minorUnits),
    discountPercentInput: '0',
    vatRate,
    sortOrder,
  };
}

export function draftToDealItemPayload(
  line: DealItemDraft,
  sortOrder: number,
  minorUnits = 2,
): DealItemPayload {
  return {
    name: line.name.trim(),
    quantity: line.quantity.trim().replace(',', '.'),
    price: parseDealPriceInput(line.priceInput, minorUnits),
    unit: line.unit.trim() || 'шт',
    productId: line.productId,
    vatRate: line.vatRate,
    sortOrder,
    discountPercent: parseDealDiscountInput(line.discountPercentInput),
  };
}

export function serializeDealItemDrafts(lines: readonly DealItemDraft[]): string {
  return JSON.stringify(
    lines.map((line) => ({
      id: line.id,
      productId: line.productId,
      name: line.name,
      unit: line.unit,
      quantity: line.quantity,
      priceInput: line.priceInput,
      discountPercentInput: line.discountPercentInput,
      vatRate: line.vatRate,
      sortOrder: line.sortOrder,
    })),
  );
}
