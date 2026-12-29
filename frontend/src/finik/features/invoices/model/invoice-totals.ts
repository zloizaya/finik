/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { InvoiceItem, InvoiceItemPayload } from '../../../entities/invoice';
import type { Product } from '../../../entities/inventory';
import { asKopecks, minorUnitsToInput, parseRublesInput, type Kopecks } from '../../../shared/lib/money';

/**
 * Зеркало серверного расчёта скидок и НДС счёта.
 *
 * Все суммы — целые копейки. Округление — half-up, как в `Rounding::halfUp`.
 * Скидка на счёт распределяется по позициям пропорционально их суммам после
 * скидок позиций методом наибольших остатков (largest remainder), поэтому
 * сумма распределённых скидок всегда точно равна скидке на счёт.
 */

const PERCENT_DIVISOR = 100;
const QUANTITY_SCALE = 10000;

export const VAT_RATE_PRESETS: ReadonlyArray<{ value: string; content: string }> = [
  { value: '', content: 'Без НДС' },
  { value: '0', content: 'НДС 0%' },
  { value: '10', content: 'НДС 10%' },
  { value: '20', content: 'НДС 20%' },
];

export interface InvoiceLineDraft {
  /** Стабильный ключ строки для React. */
  key: string;
  productId: number | null;
  name: string;
  unit: string;
  quantity: string;
  /** Цена в рублях для ввода (строка, «1500,50»). */
  priceInput: string;
  vatRate: number | null;
  /** Скидка по позиции, % (строка ввода, 0..100). */
  discountPercentInput: string;
}

export interface InvoiceLineDraftErrors {
  name?: string;
  unit?: string;
  quantity?: string;
  price?: string;
  vatRate?: string;
  discountPercent?: string;
}

export interface InvoiceTotalsLineInput {
  quantity: string;
  price: number;
  vatRate: number | null;
  discountPercent: number;
}

export interface InvoiceTotalsLine extends InvoiceTotalsLineInput {
  subtotal: Kopecks;
  discountAmount: Kopecks;
  netAmount: Kopecks;
  /** Распределённая на строку скидка счёта. */
  allocatedDiscount: Kopecks;
  /** Итог строки после всех скидок. */
  amount: Kopecks;
  vatAmount: Kopecks;
}

export interface InvoiceTotalsPreview {
  lines: InvoiceTotalsLine[];
  subtotal: Kopecks;
  lineDiscountAmount: Kopecks;
  invoiceDiscountAmount: Kopecks;
  vatAmount: Kopecks;
  totalAmount: Kopecks;
  invoiceDiscountPercent: number;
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

/** Half-up деление целых, аналог `Rounding::halfUp` (знак сохраняется). */
export function halfUpDivide(value: number, divisor: number): number {
  if (!Number.isFinite(value) || !Number.isFinite(divisor) || divisor <= 0) return 0;
  const numerator = toBigInt(value);
  const denominator = toBigInt(divisor);
  const sign = numerator < BigInt(0) ? BigInt(-1) : BigInt(1);
  const absolute = numerator < BigInt(0) ? -numerator : numerator;
  const result =
    (absolute * BigInt(2) + denominator) / (denominator * BigInt(2));
  return bigintToNumber(sign * result);
}

/** Процент от суммы (half-up), аналог `Rounding::percentOf`. */
export function percentOf(amount: number, percent: number): number {
  const numerator = toBigInt(amount) * toBigInt(percent);
  const denominator = toBigInt(PERCENT_DIVISOR);
  const sign = numerator < BigInt(0) ? BigInt(-1) : BigInt(1);
  const absolute = numerator < BigInt(0) ? -numerator : numerator;
  return bigintToNumber(
    sign * ((absolute * BigInt(2) + denominator) / (denominator * BigInt(2))),
  );
}

/** НДС, включённый в сумму, аналог `Vat::included`. */
export function vatIncluded(grossKopecks: number, rate: number | null): number {
  if (rate === null || rate === 0) return 0;
  if (!Number.isFinite(rate) || rate < 0 || rate > 100) return 0;
  const numerator = toBigInt(grossKopecks) * toBigInt(rate);
  const denominator = toBigInt(100 + rate);
  const sign = numerator < BigInt(0) ? BigInt(-1) : BigInt(1);
  const absolute = numerator < BigInt(0) ? -numerator : numerator;
  return bigintToNumber(
    sign * ((absolute * BigInt(2) + denominator) / (denominator * BigInt(2))),
  );
}

/** Количество в масштабе ×10 000 (как `Quantity::toScaled`). */
export function parseQuantityScaled(input: string): number | null {
  const value = input.trim().replace(',', '.');
  if (value === '' || !/^\d{1,11}(?:\.\d{1,4})?$/.test(value)) return null;
  const [integerPart, fractionPart = ''] = value.split('.');
  const integer = Number(integerPart);
  const fraction = fractionPart === '' ? 0 : Number(fractionPart.padEnd(4, '0'));
  const scaled = integer * QUANTITY_SCALE + fraction;
  if (!Number.isSafeInteger(scaled) || scaled <= 0) return null;
  return scaled;
}

/** Стоимость строки: количество × цена, half-up. */
export function multiplyQuantityKopecks(quantity: string, price: number): number {
  const scaled = parseQuantityScaled(quantity);
  if (scaled === null || !Number.isFinite(price) || price <= 0) return 0;
  const numerator = toBigInt(scaled) * toBigInt(price);
  const denominator = toBigInt(QUANTITY_SCALE);
  const result = (numerator * BigInt(2) + denominator) / (denominator * BigInt(2));
  return bigintToNumber(result);
}

/**
 * Распределение суммы `total` пропорционально весам методом наибольших
 * остатков. Сумма результата всегда равна `total` (для неотрицательных весов).
 */
export function allocateLargestRemainder(
  total: number,
  weights: readonly number[],
): number[] {
  if (weights.length === 0) return [];
  const normalizedWeights = weights.map((weight) =>
    Number.isFinite(weight) && weight > 0 ? Math.trunc(weight) : 0,
  );
  const sum = normalizedWeights.reduce((acc, weight) => acc + weight, 0);
  if (total <= 0 || sum <= 0) return normalizedWeights.map(() => 0);

  const totalBig = toBigInt(total);
  const sumBig = toBigInt(sum);
  const rows = normalizedWeights.map((weight, index) => {
    const numerator = totalBig * toBigInt(weight);
    return {
      index,
      floor: bigintToNumber(numerator / sumBig),
      remainder: numerator % sumBig,
    };
  });
  const allocated = rows.reduce((acc, row) => acc + row.floor, 0);
  const remaining = total - allocated;
  const sorted = [...rows].sort((left, right) => {
    if (left.remainder === right.remainder) return left.index - right.index;
    return right.remainder > left.remainder ? 1 : -1;
  });
  const result = rows.map((row) => row.floor);
  for (let index = 0; index < remaining && index < sorted.length; index += 1) {
    result[sorted[index].index] += 1;
  }
  return result;
}

function moneyNumber(value: number): Kopecks {
  return asKopecks(Math.trunc(value));
}

export function calculateInvoiceTotalsPreview(
  lines: readonly InvoiceTotalsLineInput[],
  invoiceDiscountPercent: number,
): InvoiceTotalsPreview {
  const normalizedInvoicePercent = normalizePercent(invoiceDiscountPercent);

  const prepared = lines.map((line) => {
    const linePercent = normalizePercent(line.discountPercent);
    const subtotal = multiplyQuantityKopecks(
      line.quantity,
      Number.isFinite(line.price) && line.price > 0 ? Math.trunc(line.price) : 0,
    );
    const discountAmount = percentOf(subtotal, linePercent);
    const netAmount = Math.max(0, subtotal - discountAmount);
    return {
      quantity: line.quantity,
      price: line.price,
      vatRate: line.vatRate,
      discountPercent: linePercent,
      subtotal,
      discountAmount,
      netAmount,
    };
  });

  const subtotal = prepared.reduce((acc, line) => acc + line.subtotal, 0);
  const lineDiscountAmount = prepared.reduce((acc, line) => acc + line.discountAmount, 0);
  const netTotal = prepared.reduce((acc, line) => acc + line.netAmount, 0);
  const invoiceDiscountAmount = percentOf(netTotal, normalizedInvoicePercent);
  const allocations = allocateLargestRemainder(
    invoiceDiscountAmount,
    prepared.map((line) => line.netAmount),
  );

  const linesResult: InvoiceTotalsLine[] = prepared.map((line, index) => {
    const allocatedDiscount = allocations[index] ?? 0;
    const amount = Math.max(0, line.netAmount - allocatedDiscount);
    return {
      quantity: line.quantity,
      price: line.price,
      vatRate: line.vatRate,
      discountPercent: line.discountPercent,
      subtotal: moneyNumber(line.subtotal),
      discountAmount: moneyNumber(line.discountAmount),
      netAmount: moneyNumber(line.netAmount),
      allocatedDiscount: moneyNumber(allocatedDiscount),
      amount: moneyNumber(amount),
      vatAmount: moneyNumber(vatIncluded(amount, line.vatRate)),
    };
  });

  const totalAmount = linesResult.reduce((acc, line) => acc + line.amount, 0);
  const vatAmount = linesResult.reduce((acc, line) => acc + line.vatAmount, 0);

  return {
    lines: linesResult,
    subtotal: moneyNumber(subtotal),
    lineDiscountAmount: moneyNumber(lineDiscountAmount),
    invoiceDiscountAmount: moneyNumber(invoiceDiscountAmount),
    vatAmount: moneyNumber(vatAmount),
    totalAmount: moneyNumber(totalAmount),
    invoiceDiscountPercent: normalizedInvoicePercent,
  };
}

export function parseDiscountInputForPreview(input: string): number {
  const trimmed = input.trim().replace(',', '.');
  if (trimmed === '') return 0;
  const parsed = Number(trimmed);
  if (!Number.isFinite(parsed)) return 0;
  return normalizePercent(parsed);
}

/**
 * Ручной счёт без позиций: скидка счёта применяется к введённой вручную
 * сумме-подытогу, НДС не рассчитывается (зеркало `InvoiceTotals::manual`).
 */
export function calculateManualInvoicePreview(
  subtotal: number,
  invoiceDiscountPercent: number,
): InvoiceTotalsPreview {
  const normalizedPercent = normalizePercent(invoiceDiscountPercent);
  const base = Number.isFinite(subtotal) && subtotal > 0 ? Math.trunc(subtotal) : 0;
  const discount = percentOf(base, normalizedPercent);
  const total = Math.max(0, base - discount);
  return {
    lines: [],
    subtotal: moneyNumber(base),
    lineDiscountAmount: moneyNumber(0),
    invoiceDiscountAmount: moneyNumber(discount),
    vatAmount: moneyNumber(0),
    totalAmount: moneyNumber(total),
    invoiceDiscountPercent: normalizedPercent,
  };
}

/** Живой предпросмотр по строкам-черновикам (невалидные поля считаются нулём). */
export function calculateDraftPreview(
  lines: readonly InvoiceLineDraft[],
  invoiceDiscountInput: string,
): InvoiceTotalsPreview {
  const parsedInvoiceDiscount = parseDiscountInputForPreview(invoiceDiscountInput);
  return calculateInvoiceTotalsPreview(
    lines.map((line) => {
      const price = parseRublesInput(line.priceInput) ?? 0;
      return {
        quantity: line.quantity,
        price,
        vatRate: line.vatRate,
        discountPercent: parseDiscountInputForPreview(line.discountPercentInput),
      };
    }),
    parsedInvoiceDiscount,
  );
}

export function validateInvoiceDiscountInput(input: string): string | null {
  const trimmed = input.trim();
  if (trimmed === '') return 'Укажите скидку от 0 до 100%';
  if (!/^\d{1,3}$/.test(trimmed)) return 'Скидка должна быть целым числом от 0 до 100';
  const value = Number(trimmed);
  if (value < 0 || value > 100) return 'Скидка должна быть от 0 до 100%';
  return null;
}

export function validateInvoiceLineDraft(line: InvoiceLineDraft): InvoiceLineDraftErrors {
  const errors: InvoiceLineDraftErrors = {};

  const name = line.name.trim();
  if (name === '') errors.name = 'Укажите наименование';
  else if (name.length > 255) errors.name = 'Не более 255 символов';

  const unit = line.unit.trim();
  if (unit === '') errors.unit = 'Укажите единицу';
  else if (unit.length > 16) errors.unit = 'Не более 16 символов';

  if (line.quantity.trim() === '') {
    errors.quantity = 'Укажите количество';
  } else if (parseQuantityScaled(line.quantity) === null) {
    errors.quantity = 'Количество > 0, до 4 знаков после запятой';
  }

  if (line.priceInput.trim() === '') {
    errors.price = 'Укажите цену';
  } else if (parseRublesInput(line.priceInput) === null) {
    errors.price = 'Цена должна быть неотрицательным числом';
  }

  if (line.vatRate !== null && (!Number.isInteger(line.vatRate) || line.vatRate < 0 || line.vatRate > 100)) {
    errors.vatRate = 'Ставка НДС от 0 до 100%';
  }

  const discountError = validateInvoiceDiscountInput(line.discountPercentInput);
  if (discountError !== null) errors.discountPercent = discountError;

  return errors;
}

export function hasLineErrors(errors: InvoiceLineDraftErrors): boolean {
  return Object.keys(errors).length > 0;
}

export function createEmptyDraftLine(key: string): InvoiceLineDraft {
  return {
    key,
    productId: null,
    name: '',
    unit: 'шт',
    quantity: '1',
    priceInput: '',
    vatRate: null,
    discountPercentInput: '0',
  };
}

export function draftLineFromServerItem(item: InvoiceItem, key = `item-${item.id}`): InvoiceLineDraft {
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

export function draftLineFromProduct(product: Product, key: string): InvoiceLineDraft {
  const unit = product.unit || product.uom || 'шт';
  const vatRate =
    product.vatEnabled === false || product.vatRate === null || product.vatRate === undefined
      ? null
      : product.vatRate;
  return {
    key,
    productId: product.id,
    name: product.name,
    unit,
    quantity: '1',
    priceInput: minorUnitsToInput(product.salePrice, 2),
    vatRate,
    discountPercentInput: '0',
  };
}

export function draftLineToApiPayload(
  line: InvoiceLineDraft,
  sortOrder: number,
): InvoiceItemPayload {
  const price = parseRublesInput(line.priceInput) ?? asKopecks(0);
  const discount = parseDiscountInputForPreview(line.discountPercentInput);
  return {
    name: line.name.trim(),
    quantity: line.quantity.trim().replace(',', '.'),
    price,
    unit: line.unit.trim() || 'шт',
    productId: line.productId,
    vatRate: line.vatRate,
    sortOrder,
    discountPercent: discount,
  };
}
