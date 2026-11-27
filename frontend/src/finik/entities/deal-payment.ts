/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { asKopecks, type Kopecks } from '../shared/lib/money';

export type DealPaymentSource = 'invoice' | 'deal' | 'bank';
export type DealPaymentStatus = 'completed' | 'reversed' | 'failed';

/** Платёж в ленте сделки (GET /deals/{id}/payments). */
export interface DealPayment {
  id: number;
  paidAt: string;
  amount: Kopecks;
  currency: string;
  source: DealPaymentSource;
  method: string;
  status: DealPaymentStatus;
  invoiceId: number;
  invoiceNumber: string;
  transactionId: number;
  createdByName: string | null;
  createdByType: string | null;
}

export interface DealPaymentSummary {
  currency: string;
  total: Kopecks;
  /** null — не удалось пересчитать все платежи в валюту сделки. */
  paid: Kopecks | null;
  remaining: Kopecks | null;
  overpaid: Kopecks;
  progressPercent: number | null;
  paymentsCount: number;
  missingRates: string[];
}

export interface DealPaymentsData {
  items: DealPayment[];
  summary: DealPaymentSummary;
}

export const DEAL_PAYMENT_SOURCE_LABELS: Record<DealPaymentSource, string> = {
  invoice: 'По счёту',
  deal: 'Ручной',
  bank: 'Банковский',
};

export const DEAL_PAYMENT_STATUS_LABELS: Record<DealPaymentStatus, string> = {
  completed: 'Проведён',
  reversed: 'Сторнирован',
  failed: 'Ошибка',
};

export const DEAL_PAYMENT_STATUS_THEMES: Record<
  DealPaymentStatus,
  'normal' | 'success' | 'warning' | 'danger'
> = {
  completed: 'success',
  reversed: 'warning',
  failed: 'danger',
};

/** Человекочитаемый способ проведения: ручной или код провайдера. */
export function dealPaymentMethodLabel(method: string): string {
  return method === 'manual' ? 'Вручную' : method;
}

function asString(value: unknown, fallback = ''): string {
  return typeof value === 'string' ? value : fallback;
}

function asNullableString(value: unknown): string | null {
  return typeof value === 'string' && value !== '' ? value : null;
}

function asNumber(value: unknown, fallback = 0): number {
  const parsed = typeof value === 'number' ? value : Number(value);
  return Number.isFinite(parsed) ? parsed : fallback;
}

function asNullableKopecks(value: unknown): Kopecks | null {
  if (value === null || value === undefined || value === '') return null;
  return asKopecks(asNumber(value));
}

function isSourced(value: unknown): value is DealPaymentSource {
  return value === 'invoice' || value === 'deal' || value === 'bank';
}

function isStatus(value: unknown): value is DealPaymentStatus {
  return value === 'completed' || value === 'reversed' || value === 'failed';
}

export function dealPaymentFromApi(raw: Record<string, unknown>): DealPayment {
  return {
    id: asNumber(raw.id),
    paidAt: asString(raw.paidAt),
    amount: asKopecks(asNumber(raw.amount)),
    currency: asString(raw.currency, 'RUB'),
    source: isSourced(raw.source) ? raw.source : 'invoice',
    method: asString(raw.method, 'manual'),
    status: isStatus(raw.status) ? raw.status : 'completed',
    invoiceId: asNumber(raw.invoiceId),
    invoiceNumber: asString(raw.invoiceNumber),
    transactionId: asNumber(raw.transactionId),
    createdByName: asNullableString(raw.createdByName),
    createdByType: asNullableString(raw.createdByType),
  };
}

/** Парсит ответ `GET /deals/{id}/payments`; устойчив к пустым данным. */
export function dealPaymentsFromApi(raw: Record<string, unknown>): DealPaymentsData {
  const rawItems = Array.isArray(raw.items) ? raw.items : [];
  const rawSummary =
    raw.summary && typeof raw.summary === 'object'
      ? (raw.summary as Record<string, unknown>)
      : {};
  const rawMissingRates = Array.isArray(rawSummary.missingRates)
    ? rawSummary.missingRates
    : [];

  return {
    items: rawItems.map((item) =>
      item && typeof item === 'object'
        ? dealPaymentFromApi(item as Record<string, unknown>)
        : dealPaymentFromApi({}),
    ),
    summary: {
      currency: asString(rawSummary.currency, 'RUB'),
      total: asKopecks(asNumber(rawSummary.total)),
      paid: asNullableKopecks(rawSummary.paid),
      remaining: asNullableKopecks(rawSummary.remaining),
      overpaid: asKopecks(asNumber(rawSummary.overpaid)),
      progressPercent:
        rawSummary.progressPercent === null || rawSummary.progressPercent === undefined
          ? null
          : asNumber(rawSummary.progressPercent),
      paymentsCount: asNumber(rawSummary.paymentsCount),
      missingRates: rawMissingRates.filter(
        (code): code is string => typeof code === 'string' && code !== '',
      ),
    },
  };
}
