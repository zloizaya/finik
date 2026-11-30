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

import { asKopecks, type Kopecks } from '../shared/lib/money';

/** Вид партии закупки (PurchaseBatchKind). */
export type PurchaseBatchKind = 'purchase' | 'rfq';

/** Статус партии закупки (PurchaseBatchStatus). */
export type PurchaseBatchStatus =
  | 'draft'
  | 'pdf_generated'
  | 'sent'
  | 'closed'
  | 'cancelled';

export const PURCHASE_BATCH_KIND_LABELS: Record<PurchaseBatchKind, string> = {
  purchase: 'Закупка',
  rfq: 'Запрос предложений',
};

export const PURCHASE_BATCH_STATUS_LABELS: Record<PurchaseBatchStatus, string> = {
  draft: 'Черновик',
  pdf_generated: 'PDF сформирован',
  sent: 'Отправлена',
  closed: 'Закрыта',
  cancelled: 'Отменена',
};

export const PURCHASE_BATCH_STATUS_THEMES: Record<
  PurchaseBatchStatus,
  'normal' | 'info' | 'success' | 'utility' | 'unknown'
> = {
  draft: 'normal',
  pdf_generated: 'info',
  sent: 'success',
  closed: 'utility',
  cancelled: 'unknown',
};

/** Ручная отправка доступна только до первой отметки; повтор даёт 409. */
export function canMarkPurchaseBatchSent(status: PurchaseBatchStatus): boolean {
  return status === 'draft' || status === 'pdf_generated';
}

/** Имя файла для fallback, если сервер не прислал Content-Disposition. */
export function purchaseBatchPdfFileName(number: string): string {
  return `purchase-batch-${number}.pdf`;
}

/** Партия закупки (GET /purchase-batches). Суммы — в копейках. */
export interface PurchaseBatch {
  id: number;
  number: string;
  kind: PurchaseBatchKind;
  kindLabel: string;
  status: PurchaseBatchStatus;
  statusLabel: string;
  warehouseId: number | null;
  warehouseName: string | null;
  /** Y-m-d */
  desiredDate: string | null;
  supplierId: number | null;
  supplierName: string | null;
  supplierEmail: string | null;
  buyerId: number | null;
  buyerName: string | null;
  totalAmount: Kopecks;
  currency: string;
  notes: string | null;
  /** ISO 8601 */
  pdfGeneratedAt: string | null;
  /** ISO 8601 */
  sentAt: string | null;
  /** ISO 8601 */
  createdAt: string;
  /** ISO 8601 */
  updatedAt: string | null;
}

/** Позиция партии, собранная из позиции заявки. */
export interface PurchaseBatchItem {
  id: number;
  purchaseBatchId: number;
  purchaseRequestItemId: number;
  productId: number | null;
  productSku: string | null;
  productName: string | null;
  quantity: number;
  unit: string;
  estimatedUnitPrice: Kopecks;
  vatRate: number | null;
  totalAmount: Kopecks;
  note: string | null;
}

/** Связь партии с исходной заявкой (история). */
export interface PurchaseBatchRequestLink {
  id: number;
  purchaseRequestId: number;
  purchaseRequestNumber: string | null;
  /** ISO 8601 */
  includedAt: string;
}

/** Карточка партии: базовые поля + позиции и исходные заявки. */
export interface PurchaseBatchDetail extends PurchaseBatch {
  items: PurchaseBatchItem[];
  requests: PurchaseBatchRequestLink[];
}

interface RawPurchaseBatch {
  id: number;
  number: string;
  kind: string;
  kindLabel: string;
  status: string;
  statusLabel: string;
  warehouseId: number | null;
  warehouseName: string | null;
  desiredDate: string | null;
  supplierId: number | null;
  supplierName: string | null;
  supplierEmail: string | null;
  buyerId: number | null;
  buyerName: string | null;
  totalAmount: number;
  currency: string;
  notes: string | null;
  pdfGeneratedAt: string | null;
  sentAt: string | null;
  createdAt: string;
  updatedAt: string | null;
}

export function purchaseBatchFromApi(raw: RawPurchaseBatch): PurchaseBatch {
  return {
    ...raw,
    kind: raw.kind as PurchaseBatchKind,
    status: raw.status as PurchaseBatchStatus,
    totalAmount: asKopecks(raw.totalAmount),
  };
}

interface RawPurchaseBatchItem {
  id: number;
  purchaseBatchId: number;
  purchaseRequestItemId: number;
  productId: number | null;
  productSku: string | null;
  productName: string | null;
  quantity: number;
  unit: string;
  estimatedUnitPrice: number;
  vatRate: number | null;
  totalAmount: number;
  note: string | null;
}

export function purchaseBatchItemFromApi(raw: RawPurchaseBatchItem): PurchaseBatchItem {
  return {
    ...raw,
    estimatedUnitPrice: asKopecks(raw.estimatedUnitPrice),
    totalAmount: asKopecks(raw.totalAmount),
  };
}

export interface RawPurchaseBatchDetail extends RawPurchaseBatch {
  items?: RawPurchaseBatchItem[];
  requests?: PurchaseBatchRequestLink[];
}

export function purchaseBatchDetailFromApi(raw: RawPurchaseBatchDetail): PurchaseBatchDetail {
  return {
    ...purchaseBatchFromApi(raw),
    items: (raw.items ?? []).map(purchaseBatchItemFromApi),
    requests: raw.requests ?? [],
  };
}

/** Тело позиции POST /purchase-batches. */
export interface CreatePurchaseBatchItemPayload {
  purchaseRequestItemId: number;
  quantity: number;
}

/** Тело POST /purchase-batches. Все поля, кроме items, опциональны. */
export interface CreatePurchaseBatchPayload {
  kind?: PurchaseBatchKind;
  warehouseId?: number | null;
  desiredDate?: string | null;
  supplierId?: number | null;
  notes?: string | null;
  items: CreatePurchaseBatchItemPayload[];
}

export interface PurchaseBatchFilters {
  status?: PurchaseBatchStatus | null;
  warehouseId?: number | null;
  supplierId?: number | null;
  buyerId?: number | null;
  search?: string;
  page?: number;
  perPage?: number;
}

/** Сумма выбранных позиций партии. Округление не нужно — всё в копейках. */
export function purchaseBatchItemsTotal(
  items: ReadonlyArray<{ quantity: number; estimatedUnitPrice: Kopecks }>,
): Kopecks {
  let total = 0;
  for (const item of items) {
    total += item.quantity * item.estimatedUnitPrice;
  }
  return asKopecks(total);
}
