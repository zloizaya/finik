/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Product } from '../../../entities/inventory';
import type {
  StockReceipt,
  StockReceiptItem,
  StockReceiptPayload,
} from '../../../entities/stock-receipt';
import {
  asKopecks,
  minorUnitsToInput,
  parseRublesInput,
  type Kopecks,
} from '../../../shared/lib/money';

export interface VatOption {
  value: string;
  label: string;
}

export const STOCK_RECEIPT_VAT_OPTIONS: readonly VatOption[] = [
  { value: 'none', label: 'Без НДС' },
  { value: '0', label: '0%' },
  { value: '5', label: '5%' },
  { value: '7', label: '7%' },
  { value: '10', label: '10%' },
  { value: '20', label: '20%' },
  { value: '22', label: '22%' },
];

export const MAX_RECEIPT_ITEMS = 200;
export const MAX_COMMENT_LENGTH = 5000;
export const MAX_SERIES_LENGTH = 128;
export const MAX_NUMBER_LENGTH = 64;

export interface StockReceiptFormRow {
  key: string;
  productId: string;
  sku: string;
  name: string;
  unit: string;
  quantity: string;
  unitCost: string;
  vatRate: string;
  series: string;
  expiresAt: string;
  isSerialTrackable: boolean;
}

export interface StockReceiptFormState {
  number: string;
  date: string;
  warehouseId: string;
  counterpartyId: string;
  comment: string;
  items: StockReceiptFormRow[];
}

export interface StockReceiptRowErrors {
  productId?: string;
  quantity?: string;
  unitCost?: string;
  vatRate?: string;
  series?: string;
  expiresAt?: string;
}

export interface StockReceiptFormErrors {
  number?: string;
  date?: string;
  warehouseId?: string;
  counterpartyId?: string;
  comment?: string;
  items: Record<string, StockReceiptRowErrors>;
  general?: string;
}

let rowCounter = 0;

export function nextStockReceiptRowKey(): string {
  rowCounter += 1;
  return `receipt-row-${rowCounter}`;
}

export function createEmptyReceiptRow(overrides: Partial<StockReceiptFormRow> = {}): StockReceiptFormRow {
  return {
    key: nextStockReceiptRowKey(),
    productId: '',
    sku: '',
    name: '',
    unit: '',
    quantity: '',
    unitCost: '',
    vatRate: 'none',
    series: '',
    expiresAt: '',
    isSerialTrackable: false,
    ...overrides,
  };
}

export function rowFromReceiptItem(item: StockReceiptItem): StockReceiptFormRow {
  return {
    key: nextStockReceiptRowKey(),
    productId: item.productId === null ? '' : String(item.productId),
    sku: item.sku ?? '',
    name: item.name ?? '',
    unit: item.unit,
    quantity: String(item.quantity),
    unitCost: minorUnitsToInput(item.unitCost, 2),
    vatRate: item.vatRate === null ? 'none' : String(item.vatRate),
    series: item.series ?? '',
    expiresAt: item.expiresAt ?? '',
    isSerialTrackable: false,
  };
}

export function stockReceiptFormFromReceipt(receipt: StockReceipt): StockReceiptFormState {
  const items = [...receipt.items]
    .sort((a, b) => a.position - b.position)
    .map(rowFromReceiptItem);
  return {
    number: receipt.number,
    date: receipt.date,
    warehouseId: receipt.warehouseId ? String(receipt.warehouseId) : '',
    counterpartyId: receipt.counterpartyId === null ? '' : String(receipt.counterpartyId),
    comment: receipt.comment ?? '',
    items: items.length > 0 ? items : [createEmptyReceiptRow()],
  };
}

export function initialNewReceiptForm(date: string): StockReceiptFormState {
  return {
    number: '',
    date,
    warehouseId: '',
    counterpartyId: '',
    comment: '',
    items: [createEmptyReceiptRow()],
  };
}

export function applyProductToReceiptRow(
  row: StockReceiptFormRow,
  product: Product,
): StockReceiptFormRow {
  const serial = product.isSerialTrackable === true;
  const prefilledCost =
    product.costPriceSet === false || typeof product.costPrice !== 'number'
      ? ''
      : minorUnitsToInput(product.costPrice, 2);
  return {
    ...row,
    productId: String(product.id),
    sku: product.sku ?? '',
    name: product.name ?? '',
    unit: product.unit ?? 'шт',
    unitCost: prefilledCost,
    vatRate: product.vatRate === null || product.vatRate === undefined
      ? 'none'
      : String(product.vatRate),
    series: serial ? row.series : '',
    expiresAt: serial ? row.expiresAt : '',
    isSerialTrackable: serial,
  };
}

export function clearReceiptRowProduct(row: StockReceiptFormRow): StockReceiptFormRow {
  return {
    ...createEmptyReceiptRow({ key: row.key }),
    quantity: row.quantity,
  };
}

export function rowHasData(row: StockReceiptFormRow): boolean {
  return (
    row.productId !== '' ||
    row.sku !== '' ||
    row.name !== '' ||
    row.quantity !== '' ||
    row.unitCost !== '' ||
    row.series !== '' ||
    row.expiresAt !== '' ||
    (row.vatRate !== 'none' && row.vatRate !== '')
  );
}

export function maskIntegerInput(value: string): string {
  return value.replace(/\D+/g, '');
}

export function parsePositiveInteger(value: string): number | null {
  const trimmed = value.trim();
  if (!/^\d+$/.test(trimmed)) return null;
  const parsed = Number(trimmed);
  return Number.isSafeInteger(parsed) && parsed > 0 ? parsed : null;
}

export function parseVatRate(value: string): number | null | 'invalid' {
  if (value === '' || value === 'none') return null;
  if (!/^\d+$/.test(value.trim())) return 'invalid';
  const parsed = Number(value);
  if (!Number.isInteger(parsed) || parsed < 0 || parsed > 100) return 'invalid';
  return parsed;
}

export function vatRateLabel(value: string): string {
  if (value === '' || value === 'none') return 'Без НДС';
  return `${value}%`;
}

export function vatOptionsForRate(rate: string): VatOption[] {
  const options = [...STOCK_RECEIPT_VAT_OPTIONS];
  if (
    rate !== '' &&
    rate !== 'none' &&
    !options.some((option) => option.value === rate)
  ) {
    options.push({ value: rate, label: `${rate}%` });
  }
  return options;
}

export interface StockReceiptRowPricing {
  quantity: number;
  unitCost: Kopecks;
  vatRate: number | null;
  amount: Kopecks;
  vatAmount: Kopecks;
  totalAmount: Kopecks;
}

export function calculateVatAmount(amount: Kopecks, rate: number | null): Kopecks {
  if (rate === null || rate <= 0) return asKopecks(0);
  return asKopecks(Math.floor((amount * rate + 50) / 100));
}

export function receiptRowPricing(row: StockReceiptFormRow): StockReceiptRowPricing | null {
  const quantity = parsePositiveInteger(row.quantity);
  const unitCost = parseRublesInput(row.unitCost);
  if (quantity === null || unitCost === null) return null;
  const vatRate = parseVatRate(row.vatRate);
  if (vatRate === 'invalid') return null;
  const amount = asKopecks(quantity * unitCost);
  const vatAmount = calculateVatAmount(amount, vatRate);
  return {
    quantity,
    unitCost,
    vatRate,
    amount,
    vatAmount,
    totalAmount: asKopecks(amount + vatAmount),
  };
}

export interface StockReceiptTotals {
  positions: number;
  quantity: number;
  amount: Kopecks;
  vat: Kopecks;
  total: Kopecks;
}

export function stockReceiptTotals(rows: readonly StockReceiptFormRow[]): StockReceiptTotals {
  let quantity = 0;
  let amount = 0;
  let vat = 0;
  for (const row of rows) {
    const pricing = receiptRowPricing(row);
    if (pricing === null) continue;
    quantity += pricing.quantity;
    amount += pricing.amount;
    vat += pricing.vatAmount;
  }
  return {
    positions: rows.length,
    quantity,
    amount: asKopecks(amount),
    vat: asKopecks(vat),
    total: asKopecks(amount + vat),
  };
}

export function emptyReceiptErrors(): StockReceiptFormErrors {
  return { items: {} };
}

export function validateStockReceiptForm(
  form: StockReceiptFormState,
): { valid: boolean; errors: StockReceiptFormErrors } {
  const errors = emptyReceiptErrors();
  const number = form.number.trim();
  if (number === '') {
    errors.number = 'Укажите номер приёмки';
  } else if (number.length > MAX_NUMBER_LENGTH) {
    errors.number = `Не больше ${MAX_NUMBER_LENGTH} символов`;
  }
  if (!/^\d{4}-\d{2}-\d{2}$/.test(form.date)) {
    errors.date = 'Укажите дату приёмки';
  }
  if (form.warehouseId === '') {
    errors.warehouseId = 'Выберите склад';
  }
  if (form.comment.length > MAX_COMMENT_LENGTH) {
    errors.comment = `Не больше ${MAX_COMMENT_LENGTH} символов`;
  }
  if (form.items.length === 0) {
    errors.general = 'Добавьте хотя бы одну позицию';
  } else if (form.items.length > MAX_RECEIPT_ITEMS) {
    errors.general = `В приёмке не может быть больше ${MAX_RECEIPT_ITEMS} позиций`;
  }

  for (const row of form.items) {
    const rowErrors: StockReceiptRowErrors = {};
    if (row.productId === '' || !/^\d+$/.test(row.productId)) {
      rowErrors.productId = 'Выберите товар';
    }
    if (parsePositiveInteger(row.quantity) === null) {
      rowErrors.quantity =
        row.quantity.trim() === '' || /^0+$/.test(row.quantity.trim())
          ? 'Укажите количество больше нуля'
          : 'Количество должно быть целым положительным числом';
    }
    if (row.unitCost.trim() === '') {
      rowErrors.unitCost = 'Укажите цену закупки';
    } else if (parseRublesInput(row.unitCost) === null) {
      rowErrors.unitCost = row.unitCost.trim().startsWith('-')
        ? 'Цена не может быть отрицательной'
        : 'Введите сумму в рублях, например 1500 или 1500,50';
    }
    if (parseVatRate(row.vatRate) === 'invalid') {
      rowErrors.vatRate = 'Ставка НДС должна быть от 0 до 100';
    }
    if (row.series.length > MAX_SERIES_LENGTH) {
      rowErrors.series = `Не больше ${MAX_SERIES_LENGTH} символов`;
    }
    if (row.expiresAt !== '' && !/^\d{4}-\d{2}-\d{2}$/.test(row.expiresAt)) {
      rowErrors.expiresAt = 'Некорректная дата';
    }
    if (Object.keys(rowErrors).length > 0) {
      errors.items[row.key] = rowErrors;
    }
  }

  const hasErrors =
    errors.number !== undefined ||
    errors.date !== undefined ||
    errors.warehouseId !== undefined ||
    errors.counterpartyId !== undefined ||
    errors.comment !== undefined ||
    errors.general !== undefined ||
    Object.keys(errors.items).length > 0;

  return { valid: !hasErrors, errors };
}

export function buildStockReceiptPayload(form: StockReceiptFormState): StockReceiptPayload {
  const errors = validateStockReceiptForm(form).errors;
  if (
    errors.number ||
    errors.date ||
    errors.warehouseId ||
    errors.counterpartyId ||
    errors.comment ||
    errors.general ||
    Object.keys(errors.items).length > 0
  ) {
    throw new Error('Проверьте корректность полей приёмки.');
  }

  const warehouseId = Number(form.warehouseId);
  const items = form.items.map((row) => {
    const quantity = parsePositiveInteger(row.quantity);
    const unitCost = parseRublesInput(row.unitCost);
    const vatRate = parseVatRate(row.vatRate);
    if (quantity === null || unitCost === null || vatRate === 'invalid') {
      throw new Error('Проверьте корректность позиций приёмки.');
    }
    return {
      productId: Number(row.productId),
      quantity,
      unitCost,
      vatRate,
      series: row.series.trim() === '' ? null : row.series.trim(),
      expiresAt: row.expiresAt === '' ? null : row.expiresAt,
    };
  });

  return {
    number: form.number.trim(),
    date: form.date,
    warehouseId,
    counterpartyId: form.counterpartyId === '' ? null : Number(form.counterpartyId),
    comment: form.comment.trim() === '' ? null : form.comment,
    items,
  };
}

/** Maps backend validation keys like `items.0.quantity` to a row key. */
export function rowKeyFromServerField(
  field: string,
  rows: readonly StockReceiptFormRow[],
): { rowKey: string; rowField: keyof StockReceiptRowErrors } | null {
  const match = /^items[.[](\d+)[.\]]?(\w+)?/.exec(field);
  if (!match) return null;
  const index = Number(match[1]);
  const row = rows[index];
  if (!row) return null;
  const rawField = match[2] ?? '';
  const fieldMap: Record<string, keyof StockReceiptRowErrors> = {
    productId: 'productId',
    product: 'productId',
    quantity: 'quantity',
    unitCost: 'unitCost',
    cost: 'unitCost',
    vatRate: 'vatRate',
    vat: 'vatRate',
    series: 'series',
    expiresAt: 'expiresAt',
  };
  return { rowKey: row.key, rowField: fieldMap[rawField] ?? 'productId' };
}
