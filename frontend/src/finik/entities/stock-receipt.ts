/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { asKopecks, type Kopecks } from '../shared/lib/money';

export type StockReceiptStatus = 'draft' | 'posted';

export type StockReceiptSortField = 'date' | 'number' | 'status' | 'id';

export interface StockReceiptItem {
  id: number;
  productId: number | null;
  sku: string | null;
  name: string | null;
  unit: string;
  quantity: number;
  /** Копейки без НДС. */
  unitCost: Kopecks;
  /** Ставка НДС в процентах; null — без НДС. */
  vatRate: number | null;
  /** Количество × цена закупки, копейки. */
  amount: Kopecks;
  /** НДС позиции, копейки. */
  vatAmount: Kopecks;
  series: string | null;
  expiresAt: string | null;
  position: number;
}

export interface StockReceipt {
  id: number;
  number: string;
  date: string;
  warehouseId: number;
  warehouseName: string | null;
  counterpartyId: number | null;
  counterpartyName: string | null;
  comment: string | null;
  status: StockReceiptStatus;
  statusLabel: string;
  totalQuantity: number;
  /** Сумма поставки без НДС, копейки. */
  totalAmount: Kopecks;
  /** НДС, копейки. */
  totalVat: Kopecks;
  items: StockReceiptItem[];
  createdById: number | null;
  createdByName: string | null;
  createdBy: number | null;
  postedById: number | null;
  postedByName: string | null;
  postedBy: number | null;
  postedAt: string | null;
  createdAt: string;
  updatedAt: string | null;
}

export interface RawStockReceiptItem {
  id?: number;
  productId?: number | null;
  sku?: string | null;
  name?: string | null;
  unit?: string | null;
  quantity?: number | null;
  unitCost?: number | null;
  vatRate?: number | null;
  amount?: number | null;
  vatAmount?: number | null;
  series?: string | null;
  expiresAt?: string | null;
  position?: number | null;
}

export interface RawStockReceipt {
  id?: number;
  number?: string | null;
  date?: string | null;
  warehouseId?: number | null;
  warehouseName?: string | null;
  counterpartyId?: number | null;
  counterpartyName?: string | null;
  comment?: string | null;
  status?: string | null;
  statusLabel?: string | null;
  totalQuantity?: number | null;
  totalAmount?: number | null;
  totalVat?: number | null;
  items?: RawStockReceiptItem[] | null;
  createdById?: number | null;
  createdByName?: string | null;
  createdBy?: number | null;
  postedById?: number | null;
  postedByName?: string | null;
  postedBy?: number | null;
  postedAt?: string | null;
  createdAt?: string | null;
  updatedAt?: string | null;
}

function integerOrZero(value: unknown): number {
  const parsed = typeof value === 'number' ? value : Number(value);
  return Number.isFinite(parsed) ? Math.trunc(parsed) : 0;
}

function kopecksOrZero(value: unknown): Kopecks {
  return asKopecks(integerOrZero(value));
}

function nullableNumber(value: unknown): number | null {
  if (value === null || value === undefined || value === '') return null;
  const parsed = typeof value === 'number' ? value : Number(value);
  return Number.isFinite(parsed) ? Math.trunc(parsed) : null;
}

function nullableString(value: unknown): string | null {
  return typeof value === 'string' && value !== '' ? value : null;
}

export function stockReceiptItemFromApi(raw: RawStockReceiptItem): StockReceiptItem {
  const quantity = integerOrZero(raw.quantity);
  const unitCost = kopecksOrZero(raw.unitCost);
  const fallbackAmount = quantity * unitCost;
  const amount = raw.amount === undefined || raw.amount === null
    ? asKopecks(fallbackAmount)
    : kopecksOrZero(raw.amount);
  const vatRate = nullableNumber(raw.vatRate);
  const fallbackVat = vatRate && vatRate > 0
    ? asKopecks(Math.floor((amount * vatRate + 50) / 100))
    : asKopecks(0);

  return {
    id: integerOrZero(raw.id),
    productId: nullableNumber(raw.productId),
    sku: nullableString(raw.sku),
    name: nullableString(raw.name),
    unit: typeof raw.unit === 'string' && raw.unit !== '' ? raw.unit : 'шт',
    quantity,
    unitCost,
    vatRate,
    amount,
    vatAmount: raw.vatAmount === undefined || raw.vatAmount === null
      ? fallbackVat
      : kopecksOrZero(raw.vatAmount),
    series: nullableString(raw.series),
    expiresAt: nullableString(raw.expiresAt),
    position: integerOrZero(raw.position) || 1,
  };
}

export function stockReceiptFromApi(raw: RawStockReceipt): StockReceipt {
  const items = (raw.items ?? []).map(stockReceiptItemFromApi);
  const status: StockReceiptStatus = raw.status === 'posted' ? 'posted' : 'draft';
  const totalQuantity = raw.totalQuantity === undefined || raw.totalQuantity === null
    ? items.reduce((sum, item) => sum + item.quantity, 0)
    : integerOrZero(raw.totalQuantity);
  const totalAmount = raw.totalAmount === undefined || raw.totalAmount === null
    ? asKopecks(items.reduce((sum, item) => sum + item.amount, 0))
    : kopecksOrZero(raw.totalAmount);
  const totalVat = raw.totalVat === undefined || raw.totalVat === null
    ? asKopecks(items.reduce((sum, item) => sum + item.vatAmount, 0))
    : kopecksOrZero(raw.totalVat);

  return {
    id: integerOrZero(raw.id),
    number: typeof raw.number === 'string' ? raw.number : '',
    date: typeof raw.date === 'string' ? raw.date : '',
    warehouseId: integerOrZero(raw.warehouseId),
    warehouseName: nullableString(raw.warehouseName),
    counterpartyId: nullableNumber(raw.counterpartyId),
    counterpartyName: nullableString(raw.counterpartyName),
    comment: nullableString(raw.comment),
    status,
    statusLabel:
      raw.statusLabel ?? (status === 'posted' ? 'Проведена' : 'Черновик'),
    totalQuantity,
    totalAmount,
    totalVat,
    items,
    createdById: nullableNumber(raw.createdById),
    createdByName: nullableString(raw.createdByName),
    createdBy: nullableNumber(raw.createdBy),
    postedById: nullableNumber(raw.postedById),
    postedByName: nullableString(raw.postedByName),
    postedBy: nullableNumber(raw.postedBy),
    postedAt: nullableString(raw.postedAt),
    createdAt: typeof raw.createdAt === 'string' ? raw.createdAt : '',
    updatedAt: nullableString(raw.updatedAt),
  };
}

export interface StockReceiptListFilters {
  status?: StockReceiptStatus | null;
  warehouseId?: number | null;
  dateFrom?: string;
  dateTo?: string;
  q?: string;
  sort?: StockReceiptSortField;
  order?: 'asc' | 'desc';
  page?: number;
  perPage?: number;
}

export interface StockReceiptItemPayload {
  productId: number;
  quantity: number;
  /** Копейки без НДС. */
  unitCost: number;
  vatRate?: number | null;
  series?: string | null;
  expiresAt?: string | null;
}

export interface StockReceiptPayload {
  number?: string | null;
  date?: string;
  warehouseId: number;
  counterpartyId?: number | null;
  comment?: string | null;
  items: StockReceiptItemPayload[];
}
