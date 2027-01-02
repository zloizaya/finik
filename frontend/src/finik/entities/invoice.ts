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

export type InvoiceKind = 'receivable' | 'payable';

export type InvoiceStatus = 'draft' | 'sent' | 'partially_paid' | 'paid' | 'overdue' | 'cancelled';

export type InvoicePaymentSource = 'invoice' | 'deal' | 'bank' | 'manual';
export type InvoicePaymentStatus = 'completed' | 'reversed' | 'failed';

/**
 * Счёт (GET/POST /invoices).
 *
 * Поля скидок и НДС — аддитивные: старые ответы бэкенда могут их не содержать.
 * Для UI добавлены безопасные аксессоры `invoiceTotalAmount` и др. ниже.
 */
export interface Invoice {
  id: number;
  number: string;
  counterpartyId: number | null;
  counterpartyName: string | null;
  /** Контактное лицо контрагента; при наличии обоих контрагент остаётся основным. */
  contactId: number | null;
  contactName: string | null;
  contractId: number | null;
  /** Сделка CRM, к которой привязан счёт (аддитивное поле ответа). */
  dealId?: number | null;
  kind: InvoiceKind;
  status: InvoiceStatus;
  issuedAt: string;
  dueAt: string | null;
  amount: Kopecks;
  paidAmount: Kopecks;
  outstanding: Kopecks;
  currency: string;
  description: string | null;
  projectId: number | null;
  /** Юрлицо группы компаний (N4). */
  legalEntityId: number | null;
  /** Выбранные банковские реквизиты юрлица; null — по умолчанию. */
  legalEntityRequisiteId?: number | null;
  /** Выбранные банковские реквизиты контрагента; null — по умолчанию. */
  counterpartyRequisiteId?: number | null;
  departmentId?: number | null;
  departmentName?: string | null;
  /** Скидка на счёт, % (0..100). */
  discountPercent?: number;
  /** Сумма позиций до скидок (копейки). */
  subtotal?: Kopecks;
  /** Сумма скидок по позициям (копейки). */
  lineDiscountAmount?: Kopecks;
  /** Скидка на счёт в копейках. */
  invoiceDiscountAmount?: Kopecks;
  /** НДС после всех скидок (включён в итог). */
  vatAmount?: Kopecks;
  /** Итоговая сумма к оплате с учётом скидок (копейки). */
  totalAmount?: Kopecks;
  createdAt: string;
  updatedAt: string | null;
}

export interface InvoiceApiRaw {
  id: number;
  number: string;
  counterpartyId: number | null;
  counterpartyName: string | null;
  contactId?: number | null;
  contactName?: string | null;
  contractId: number | null;
  dealId?: number | null;
  kind: InvoiceKind;
  status: InvoiceStatus;
  issuedAt: string;
  dueAt: string | null;
  amount: number;
  paidAmount: number;
  outstanding: number;
  currency: string;
  description: string | null;
  projectId: number | null;
  legalEntityId: number | null;
  legalEntityRequisiteId?: number | null;
  counterpartyRequisiteId?: number | null;
  departmentId?: number | null;
  departmentName?: string | null;
  discountPercent?: number | null;
  subtotal?: number | null;
  lineDiscountAmount?: number | null;
  invoiceDiscountAmount?: number | null;
  vatAmount?: number | null;
  totalAmount?: number | null;
  createdAt: string;
  updatedAt: string | null;
}

export interface InvoiceItem {
  id: number;
  invoiceId: number;
  productId: number | null;
  name: string;
  unit: string;
  quantity: string;
  price: Kopecks;
  /** Сумма строки до скидок (qty × price). */
  subtotal?: Kopecks;
  /** Скидка по позиции, %. */
  discountPercent?: number;
  /** Скидка по позиции в копейках. */
  discountAmount?: Kopecks;
  /** Сумма после скидки по позиции (до распределения скидки счёта). */
  netAmount?: Kopecks;
  /** Доля скидки счёта, распределённая на строку. */
  allocatedInvoiceDiscount?: Kopecks;
  /** Итоговая сумма строки после скидки позиции и распределённой скидки счёта. */
  amount: Kopecks;
  /** Алиас итоговой суммы строки (аддитивное поле ответа). */
  totalAmount?: Kopecks;
  vatRate: number | null;
  vatAmount: Kopecks;
  sortOrder: number;
  createdAt: string;
  updatedAt: string | null;
}

/** Тело позиции для POST/PATCH/PUT /invoices/{id}/items. */
export interface InvoiceItemPayload {
  name: string;
  quantity: string;
  price: number;
  unit?: string;
  productId?: number | null;
  vatRate?: number | null;
  sortOrder?: number;
  discountPercent?: number;
}

function finiteKopecks(value: unknown, fallback: number): Kopecks {
  const parsed = typeof value === 'number' ? value : Number(value);
  return asKopecks(Number.isFinite(parsed) && Number.isInteger(parsed) ? parsed : fallback);
}

function normalizePercent(value: unknown): number {
  const parsed = typeof value === 'number' ? value : Number(value);
  if (!Number.isFinite(parsed)) return 0;
  return Math.min(100, Math.max(0, Math.trunc(parsed)));
}

function isPaymentSource(value: unknown): value is InvoicePaymentSource {
  return value === 'invoice' || value === 'deal' || value === 'bank' || value === 'manual';
}

function isPaymentStatus(value: unknown): value is InvoicePaymentStatus {
  return value === 'completed' || value === 'reversed' || value === 'failed';
}

export function invoiceItemFromApi(raw: Record<string, unknown>): InvoiceItem {
  const amount = finiteKopecks(raw.amount, 0);
  const subtotal = raw.subtotal == null ? amount : finiteKopecks(raw.subtotal, amount);
  const discountPercent = normalizePercent(raw.discountPercent);
  const discountAmount =
    raw.discountAmount == null ? asKopecks(0) : finiteKopecks(raw.discountAmount, 0);
  const netFallback = Math.max(0, subtotal - discountAmount);
  const netAmount =
    raw.netAmount == null ? asKopecks(netFallback) : finiteKopecks(raw.netAmount, netFallback);
  const allocatedInvoiceDiscount =
    raw.allocatedInvoiceDiscount == null
      ? asKopecks(0)
      : finiteKopecks(raw.allocatedInvoiceDiscount, 0);
  const totalAmount =
    raw.totalAmount == null ? amount : finiteKopecks(raw.totalAmount, amount);

  return {
    id: Number(raw.id ?? 0),
    invoiceId: Number(raw.invoiceId ?? 0),
    productId: raw.productId == null ? null : Number(raw.productId),
    name: String(raw.name ?? ''),
    unit: String(raw.unit ?? 'шт'),
    quantity: String(raw.quantity ?? '0'),
    price: finiteKopecks(raw.price, 0),
    subtotal,
    discountPercent,
    discountAmount,
    netAmount,
    allocatedInvoiceDiscount,
    amount,
    totalAmount,
    vatRate: raw.vatRate == null ? null : Number(raw.vatRate),
    vatAmount: finiteKopecks(raw.vatAmount, 0),
    sortOrder: Number(raw.sortOrder ?? 0),
    createdAt: String(raw.createdAt ?? ''),
    updatedAt: raw.updatedAt == null ? null : String(raw.updatedAt),
  };
}

export interface InvoiceListFilters {
  kind?: InvoiceKind | null;
  status?: InvoiceStatus | null;
  counterpartyId?: number | null;
  contractId?: number | null;
  /** Сделка CRM: серверный фильтр `dealId=` (аддитивный параметр). */
  dealId?: number | null;
  overdue?: boolean;
  q?: string;
  from?: string;
  to?: string;
  sort?: string;
  order?: 'asc' | 'desc';
  page?: number;
  perPage?: number;
}

export interface CreateInvoicePayload {
  number?: string;
  counterpartyId?: number | null;
  contactId?: number | null;
  contractId?: number | null;
  kind: InvoiceKind;
  issuedAt: string;
  dueAt?: string | null;
  amount: Kopecks;
  /** Скидка на счёт, % (аддитивное поле). */
  discountPercent?: number;
  currency?: string;
  description?: string | null;
  projectId?: number | null;
  legalEntityId?: number | null;
  legalEntityRequisiteId?: number | null;
  counterpartyRequisiteId?: number | null;
  departmentId?: number | null;
  /** Сделка CRM, к которой привязан счёт. */
  dealId?: number | null;
}

export type UpdateInvoicePayload = Partial<CreateInvoicePayload>;

export interface RegisterPaymentPayload {
  amount: Kopecks;
  walletId: number;
  date: string;
  /** Способ проведения: ручная регистрация поступления (без эквайринга). */
  method?: 'manual';
  /** Источник платежа: счёт, сделка или банк. По умолчанию — счёт. */
  source?: 'invoice' | 'deal' | 'bank';
}

/** Получатель ссылки на оплату (POST /invoices/{id}/send). */
export interface SendInvoiceLinkPayload {
  id: number;
  recipient: string;
  channel: 'email' | 'messenger';
}

/** Платёж по счёту (POST/GET /invoices/{id}/payments). */
export interface InvoicePayment {
  id: number;
  invoiceId: number;
  transactionId: number;
  amount: Kopecks;
  source: InvoicePaymentSource;
  method: string;
  status: InvoicePaymentStatus;
  paidAt: string;
  createdAt: string;
}

export function invoiceFromApi(raw: InvoiceApiRaw): Invoice {
  const amount = finiteKopecks(raw.amount, 0);
  const totalAmount = raw.totalAmount == null ? amount : finiteKopecks(raw.totalAmount, amount);
  const subtotal = raw.subtotal == null ? totalAmount : finiteKopecks(raw.subtotal, totalAmount);
  const lineDiscountAmount =
    raw.lineDiscountAmount == null ? asKopecks(0) : finiteKopecks(raw.lineDiscountAmount, 0);
  const invoiceDiscountAmount =
    raw.invoiceDiscountAmount == null ? asKopecks(0) : finiteKopecks(raw.invoiceDiscountAmount, 0);
  const vatAmount = raw.vatAmount == null ? asKopecks(0) : finiteKopecks(raw.vatAmount, 0);

  return {
    id: raw.id,
    number: raw.number,
    counterpartyId: raw.counterpartyId,
    counterpartyName: raw.counterpartyName,
    contactId: raw.contactId ?? null,
    contactName: raw.contactName ?? null,
    contractId: raw.contractId,
    dealId: raw.dealId ?? null,
    kind: raw.kind,
    status: raw.status,
    issuedAt: raw.issuedAt,
    dueAt: raw.dueAt,
    amount,
    paidAmount: finiteKopecks(raw.paidAmount, 0),
    outstanding: finiteKopecks(raw.outstanding, 0),
    currency: raw.currency,
    description: raw.description,
    projectId: raw.projectId,
    legalEntityId: raw.legalEntityId,
    legalEntityRequisiteId: raw.legalEntityRequisiteId ?? null,
    counterpartyRequisiteId: raw.counterpartyRequisiteId ?? null,
    departmentId: raw.departmentId ?? null,
    departmentName: raw.departmentName ?? null,
    discountPercent: normalizePercent(raw.discountPercent),
    subtotal,
    lineDiscountAmount,
    invoiceDiscountAmount,
    vatAmount,
    totalAmount,
    createdAt: raw.createdAt,
    updatedAt: raw.updatedAt,
  };
}

export function invoicePaymentFromApi(raw: {
  id: number;
  invoiceId: number;
  transactionId: number;
  amount: number;
  source?: string | null;
  method?: string | null;
  status?: string | null;
  paidAt: string;
  createdAt: string;
}): InvoicePayment {
  return {
    id: raw.id,
    invoiceId: raw.invoiceId,
    transactionId: Number(raw.transactionId ?? 0),
    amount: finiteKopecks(raw.amount, 0),
    source: isPaymentSource(raw.source) ? raw.source : 'invoice',
    method: typeof raw.method === 'string' && raw.method.trim() !== '' ? raw.method : 'manual',
    status: isPaymentStatus(raw.status) ? raw.status : 'completed',
    paidAt: raw.paidAt,
    createdAt: raw.createdAt,
  };
}

/** Итоговая сумма к оплате (аддитивный `totalAmount` с откатом на `amount`). */
export function invoiceTotalAmount(invoice: Invoice): Kopecks {
  return invoice.totalAmount ?? invoice.amount;
}

/** Подытог до скидок. */
export function invoiceSubtotal(invoice: Invoice): Kopecks {
  return invoice.subtotal ?? invoiceTotalAmount(invoice);
}

export function invoiceLineDiscountAmount(invoice: Invoice): Kopecks {
  return invoice.lineDiscountAmount ?? asKopecks(0);
}

export function invoiceDiscountAmount(invoice: Invoice): Kopecks {
  return invoice.invoiceDiscountAmount ?? asKopecks(0);
}

export function invoiceVatAmount(invoice: Invoice): Kopecks {
  return invoice.vatAmount ?? asKopecks(0);
}

export function invoiceDiscountPercent(invoice: Invoice): number {
  return invoice.discountPercent ?? 0;
}

export const INVOICE_KIND_LABELS: Record<InvoiceKind, string> = {
  receivable: 'Дебиторка',
  payable: 'Кредиторка',
};

export const INVOICE_STATUS_LABELS: Record<InvoiceStatus, string> = {
  draft: 'Черновик',
  sent: 'Отправлен',
  partially_paid: 'Частично оплачен',
  paid: 'Оплачен',
  overdue: 'Просрочен',
  cancelled: 'Отменён',
};

export const INVOICE_STATUS_THEMES: Record<InvoiceStatus, 'normal' | 'info' | 'warning' | 'danger' | 'success' | 'utility'> = {
  draft: 'normal',
  sent: 'info',
  partially_paid: 'warning',
  paid: 'success',
  overdue: 'danger',
  cancelled: 'utility',
};

export const INVOICE_PAYMENT_SOURCE_LABELS: Record<InvoicePaymentSource, string> = {
  invoice: 'Счёт',
  deal: 'Сделка',
  bank: 'Банк',
  manual: 'Ручной',
};

export const INVOICE_PAYMENT_STATUS_LABELS: Record<InvoicePaymentStatus, string> = {
  completed: 'Проведён',
  reversed: 'Сторнирован',
  failed: 'Ошибка',
};

export const INVOICE_PAYMENT_STATUS_THEMES: Record<
  InvoicePaymentStatus,
  'success' | 'warning' | 'danger'
> = {
  completed: 'success',
  reversed: 'warning',
  failed: 'danger',
};

/** Человекочитаемый способ проведения платежа. */
export function invoicePaymentMethodLabel(method: string): string {
  return method === 'manual' ? 'Вручную' : method;
}
