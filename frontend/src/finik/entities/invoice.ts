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

/** Счёт (GET/POST /invoices). */
export interface Invoice {
  id: number;
  number: string;
  counterpartyId: number | null;
  counterpartyName: string | null;
  /** Контактное лицо контрагента; при наличии обоих контрагент остаётся основным. */
  contactId: number | null;
  contactName: string | null;
  contractId: number | null;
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
  createdAt: string;
  updatedAt: string | null;
  departmentId?: number | null;
}


export interface InvoiceItem {
  id: number;
  invoiceId: number;
  productId: number | null;
  name: string;
  unit: string;
  quantity: string;
  price: Kopecks;
  amount: Kopecks;
  vatRate: number | null;
  vatAmount: Kopecks;
  sortOrder: number;
  createdAt: string;
  updatedAt: string | null;
}

export function invoiceItemFromApi(raw: Record<string, unknown>): InvoiceItem {
  return {
    id: Number(raw.id ?? 0),
    invoiceId: Number(raw.invoiceId ?? 0),
    productId: raw.productId == null ? null : Number(raw.productId),
    name: String(raw.name ?? ''),
    unit: String(raw.unit ?? 'шт'),
    quantity: String(raw.quantity ?? '0'),
    price: asKopecks(Number(raw.price ?? 0)),
    amount: asKopecks(Number(raw.amount ?? 0)),
    vatRate: raw.vatRate == null ? null : Number(raw.vatRate),
    vatAmount: asKopecks(Number(raw.vatAmount ?? 0)),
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
  currency?: string;
  description?: string | null;
  projectId?: number | null;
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

/** Платёж по счёту (POST /invoices/{id}/payments). */
export interface InvoicePayment {
  id: number;
  invoiceId: number;
  transactionId: number;
  amount: Kopecks;
  paidAt: string;
  createdAt: string;
}

export function invoiceFromApi(raw: {
  id: number;
  number: string;
  counterpartyId: number | null;
  counterpartyName: string | null;
  contactId?: number | null;
  contactName?: string | null;
  contractId: number | null;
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
  createdAt: string;
  updatedAt: string | null;
}): Invoice {
  return {
    id: raw.id,
    number: raw.number,
    counterpartyId: raw.counterpartyId,
    counterpartyName: raw.counterpartyName,
    contactId: raw.contactId ?? null,
    contactName: raw.contactName ?? null,
    contractId: raw.contractId,
    kind: raw.kind,
    status: raw.status,
    issuedAt: raw.issuedAt,
    dueAt: raw.dueAt,
    amount: asKopecks(raw.amount),
    paidAmount: asKopecks(raw.paidAmount),
    outstanding: asKopecks(raw.outstanding),
    currency: raw.currency,
    description: raw.description,
    projectId: raw.projectId,
    legalEntityId: raw.legalEntityId,
    createdAt: raw.createdAt,
    updatedAt: raw.updatedAt,
  };
}

export function invoicePaymentFromApi(raw: {
  id: number;
  invoiceId: number;
  transactionId: number;
  amount: number;
  paidAt: string;
  createdAt: string;
}): InvoicePayment {
  return {
    id: raw.id,
    invoiceId: raw.invoiceId,
    transactionId: raw.transactionId,
    amount: asKopecks(raw.amount),
    paidAt: raw.paidAt,
    createdAt: raw.createdAt,
  };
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