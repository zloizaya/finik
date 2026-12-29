/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { asKopecks, type Kopecks } from '../shared/lib/money';

export type VatInvoiceKind = 'sale' | 'purchase';
export type VatInvoiceStatus = 'draft' | 'issued' | 'paid' | 'cancelled';

/** Счёт-фактура (GET/POST /vat-invoices). */
export interface VatInvoice {
  id: number;
  number: string;
  kind: VatInvoiceKind;
  status: VatInvoiceStatus;
  issuedAt: string;
  counterpartyId: number | null;
  counterpartyName: string | null;
  contactId: number | null;
  contactName: string | null;
  contractId: number | null;
  invoiceId: number | null;
  netAmount: Kopecks;
  vatAmount: Kopecks;
  grossAmount: Kopecks;
  vatRate: number;
  createdAt: string;
  updatedAt: string | null;
}

export interface VatInvoiceApiRaw {
  id: number;
  number: string;
  kind: VatInvoiceKind;
  status: VatInvoiceStatus;
  issuedAt: string;
  counterpartyId?: number | null;
  counterpartyName?: string | null;
  contactId?: number | null;
  contactName?: string | null;
  contractId?: number | null;
  invoiceId?: number | null;
  netAmount: number;
  vatAmount: number;
  grossAmount: number;
  vatRate: number;
  createdAt?: string;
  updatedAt?: string | null;
}

function kopecks(value: unknown): Kopecks {
  const parsed = typeof value === 'number' ? value : Number(value);
  return asKopecks(Number.isFinite(parsed) && Number.isInteger(parsed) ? parsed : 0);
}

export function vatInvoiceFromApi(raw: VatInvoiceApiRaw): VatInvoice {
  return {
    id: raw.id,
    number: raw.number,
    kind: raw.kind,
    status: raw.status,
    issuedAt: raw.issuedAt,
    counterpartyId: raw.counterpartyId ?? null,
    counterpartyName: raw.counterpartyName ?? null,
    contactId: raw.contactId ?? null,
    contactName: raw.contactName ?? null,
    contractId: raw.contractId ?? null,
    invoiceId: raw.invoiceId ?? null,
    netAmount: kopecks(raw.netAmount),
    vatAmount: kopecks(raw.vatAmount),
    grossAmount: kopecks(raw.grossAmount),
    vatRate: Number(raw.vatRate ?? 0),
    createdAt: raw.createdAt ?? '',
    updatedAt: raw.updatedAt ?? null,
  };
}

export interface CreateVatInvoicePayload {
  number: string;
  kind: VatInvoiceKind;
  issuedAt: string;
  netAmount: Kopecks;
  vatRate: number;
  counterpartyId?: number | null;
  contactId?: number | null;
  contractId?: number | null;
  invoiceId?: number | null;
}

export const VAT_INVOICE_KIND_LABELS: Record<VatInvoiceKind, string> = {
  sale: 'Реализация',
  purchase: 'Покупка',
};

export const VAT_INVOICE_STATUS_LABELS: Record<VatInvoiceStatus, string> = {
  draft: 'Черновик',
  issued: 'Выставлен',
  paid: 'Оплачен',
  cancelled: 'Отменён',
};

export const VAT_INVOICE_STATUS_THEMES: Record<
  VatInvoiceStatus,
  'normal' | 'info' | 'success' | 'utility'
> = {
  draft: 'normal',
  issued: 'info',
  paid: 'success',
  cancelled: 'utility',
};
