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

/** Статус заявки на закупку (PurchaseRequestStatus). */
export type PurchaseRequestStatus =
  | 'new'
  | 'approved'
  | 'rejected'
  | 'in_procurement'
  | 'closed'
  | 'cancelled';

/** Приоритет заявки на закупку (PurchasePriority). */
export type PurchasePriority = 'low' | 'normal' | 'high' | 'urgent';

/** Статус строки согласования (PurchaseApprovalStatus). */
export type PurchaseApprovalStatus = 'pending' | 'approved' | 'rejected' | 'cancelled';

export const PURCHASE_REQUEST_STATUS_LABELS: Record<PurchaseRequestStatus, string> = {
  new: 'Новая',
  approved: 'Согласована',
  rejected: 'Отклонена',
  in_procurement: 'В закупке',
  closed: 'Закрыта',
  cancelled: 'Отменена',
};

export const PURCHASE_REQUEST_STATUS_THEMES: Record<
  PurchaseRequestStatus,
  'info' | 'success' | 'danger' | 'warning' | 'utility' | 'unknown'
> = {
  new: 'info',
  approved: 'success',
  rejected: 'danger',
  in_procurement: 'warning',
  closed: 'utility',
  cancelled: 'unknown',
};

export const PURCHASE_PRIORITY_LABELS: Record<PurchasePriority, string> = {
  low: 'Низкий',
  normal: 'Обычный',
  high: 'Высокий',
  urgent: 'Срочный',
};

export const PURCHASE_PRIORITY_THEMES: Record<
  PurchasePriority,
  'unknown' | 'info' | 'warning' | 'danger'
> = {
  low: 'unknown',
  normal: 'info',
  high: 'warning',
  urgent: 'danger',
};

export const PURCHASE_APPROVAL_STATUS_LABELS: Record<PurchaseApprovalStatus, string> = {
  pending: 'Ожидает решения',
  approved: 'Согласовано',
  rejected: 'Отклонено',
  cancelled: 'Отменено',
};

export const PURCHASE_APPROVAL_STATUS_THEMES: Record<
  PurchaseApprovalStatus,
  'warning' | 'success' | 'danger' | 'unknown'
> = {
  pending: 'warning',
  approved: 'success',
  rejected: 'danger',
  cancelled: 'unknown',
};

/** Заявка на закупку (GET /purchase-requests). Суммы — в копейках. */
export interface PurchaseRequest {
  id: number;
  number: string;
  status: PurchaseRequestStatus;
  statusLabel: string;
  priority: PurchasePriority;
  priorityLabel: string;
  requestedByUserId: number | null;
  requestedByName: string | null;
  departmentId: number | null;
  departmentName: string | null;
  projectId: number | null;
  projectName: string | null;
  justification: string | null;
  totalAmount: Kopecks;
  currency: string;
  decidedByUserId: number | null;
  decidedByName: string | null;
  /** ISO 8601 */
  decidedAt: string | null;
  /** ISO 8601 */
  createdAt: string;
  /** ISO 8601 */
  updatedAt: string | null;
}

/** Позиция заявки на закупку. */
export interface PurchaseRequestItem {
  id: number;
  purchaseRequestId: number;
  productId: number | null;
  productSku: string | null;
  productName: string | null;
  quantity: number;
  unit: string;
  estimatedUnitPrice: Kopecks;
  vatRate: number | null;
  totalAmount: Kopecks;
  note: string | null;
  procuredQuantity: number;
  remainingQuantity: number;
  /** ISO 8601 */
  createdAt: string;
  /** ISO 8601 */
  updatedAt: string | null;
}

/** Строка согласования заявки. Шаги упорядочены полем `step`. */
export interface PurchaseRequestApproval {
  id: number;
  purchaseRequestId: number;
  /** Порядковый номер шага, начиная с 1. */
  step: number;
  status: PurchaseApprovalStatus;
  statusLabel: string;
  decidedByUserId: number | null;
  decidedByName: string | null;
  comment: string | null;
  /** ISO 8601 */
  decidedAt: string | null;
  /** ISO 8601 */
  createdAt: string;
  /** ISO 8601 */
  updatedAt: string | null;
}

/** Карточка заявки: базовые поля + позиции и строки согласования. */
export interface PurchaseRequestDetail extends PurchaseRequest {
  items: PurchaseRequestItem[];
  approvals: PurchaseRequestApproval[];
  /** Текущий нерешённый шаг согласования; null — решений больше нет. */
  currentApprovalStep?: number | null;
  approvalStepsTotal?: number;
  /** Право, которым должен обладать текущий согласующий. */
  currentApproverPermission?: string | null;
}

interface RawPurchaseRequest {
  id: number;
  number: string;
  status: string;
  statusLabel: string;
  priority: string;
  priorityLabel: string;
  requestedByUserId: number | null;
  requestedByName: string | null;
  departmentId: number | null;
  departmentName: string | null;
  projectId: number | null;
  projectName: string | null;
  justification: string | null;
  totalAmount: number;
  currency: string;
  decidedByUserId: number | null;
  decidedByName: string | null;
  decidedAt: string | null;
  createdAt: string;
  updatedAt: string | null;
}

export function purchaseRequestFromApi(raw: RawPurchaseRequest): PurchaseRequest {
  return {
    ...raw,
    status: raw.status as PurchaseRequestStatus,
    priority: raw.priority as PurchasePriority,
    totalAmount: asKopecks(raw.totalAmount),
  };
}

interface RawPurchaseRequestItem {
  id: number;
  purchaseRequestId: number;
  productId: number | null;
  productSku: string | null;
  productName: string | null;
  quantity: number;
  unit: string;
  estimatedUnitPrice: number;
  vatRate: number | null;
  totalAmount: number;
  note: string | null;
  procuredQuantity: number;
  remainingQuantity: number;
  createdAt: string;
  updatedAt: string | null;
}

export function purchaseRequestItemFromApi(raw: RawPurchaseRequestItem): PurchaseRequestItem {
  return {
    ...raw,
    estimatedUnitPrice: asKopecks(raw.estimatedUnitPrice),
    totalAmount: asKopecks(raw.totalAmount),
  };
}

interface RawPurchaseRequestApproval {
  id: number;
  purchaseRequestId: number;
  step?: number;
  status: string;
  statusLabel: string;
  decidedByUserId: number | null;
  decidedByName: string | null;
  comment: string | null;
  decidedAt: string | null;
  createdAt: string;
  updatedAt: string | null;
}

export function purchaseRequestApprovalFromApi(
  raw: RawPurchaseRequestApproval,
): PurchaseRequestApproval {
  return { ...raw, step: raw.step ?? 1, status: raw.status as PurchaseApprovalStatus };
}

export interface RawPurchaseRequestDetail extends RawPurchaseRequest {
  items?: RawPurchaseRequestItem[];
  approvals?: RawPurchaseRequestApproval[];
}

export function purchaseRequestDetailFromApi(raw: RawPurchaseRequestDetail): PurchaseRequestDetail {
  return {
    ...purchaseRequestFromApi(raw),
    items: (raw.items ?? []).map(purchaseRequestItemFromApi),
    approvals: (raw.approvals ?? []).map(purchaseRequestApprovalFromApi),
  };
}

/** Тело позиции POST /purchase-requests. Суммы — в копейках. */
export interface CreatePurchaseRequestItemPayload {
  productId: number;
  quantity: number;
  unit?: string | null;
  /** Если не передана — сервер возьмёт себестоимость товара. */
  estimatedUnitPrice?: number;
  /** Если поле не передано — сервер возьмёт ставку из карточки товара. */
  vatRate?: number | null;
  note?: string | null;
}

/** Тело POST/PATCH /purchase-requests. Склада, даты и поставщика в заявке нет. */
export interface CreatePurchaseRequestPayload {
  priority: PurchasePriority;
  justification?: string | null;
  projectId?: number | null;
  departmentId?: number | null;
  currency?: string;
  items: CreatePurchaseRequestItemPayload[];
}

export interface PurchaseRequestFilters {
  status?: PurchaseRequestStatus | null;
  mine?: boolean | null;
  search?: string;
  page?: number;
  perPage?: number;
}

/** Сумма позиции: quantity × estimatedUnitPrice (целые копейки). */
export function purchaseRequestLineTotal(
  quantity: number,
  estimatedUnitPrice: Kopecks,
): Kopecks {
  return asKopecks(quantity * estimatedUnitPrice);
}

/** Сумма всех позиций заявки. Сервер считает так же — без НДС. */
export function purchaseRequestItemsTotal(
  items: ReadonlyArray<{ quantity: number; estimatedUnitPrice: Kopecks }>,
): Kopecks {
  let total = 0;
  for (const item of items) {
    total += item.quantity * item.estimatedUnitPrice;
  }
  return asKopecks(total);
}
