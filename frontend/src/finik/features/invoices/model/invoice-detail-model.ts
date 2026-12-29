/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { invoiceTotalAmount, type Invoice } from '../../../entities/invoice';
import type { Kopecks } from '../../../shared/lib/money';
import { today } from '../../../shared/lib/date';

export const INVOICE_DETAIL_TABS = ['payments', 'documents', 'history'] as const;

export type InvoiceDetailTab = (typeof INVOICE_DETAIL_TABS)[number];

export const DEFAULT_INVOICE_DETAIL_TAB: InvoiceDetailTab = 'payments';

/** Черновик позиций/скидок для живого предпросмотра сводки счёта. */
export interface InvoiceDraftPreview {
  subtotal: Kopecks;
  lineDiscountAmount: Kopecks;
  invoiceDiscountAmount: Kopecks;
  vatAmount: Kopecks;
  totalAmount: Kopecks;
}

export interface InvoiceTabFilters {
  tab: InvoiceDetailTab;
}

export const INVOICE_TAB_DEFAULTS: InvoiceTabFilters = {
  tab: DEFAULT_INVOICE_DETAIL_TAB,
};

/**
 * Парсит `?tab=` из hash-адреса.
 * Легаси-вкладки: `positions`/`items` → «Платежи» (вкладка по умолчанию),
 * `attachments` → «Документы».
 */
export function parseInvoiceDetailTab(params: URLSearchParams): InvoiceDetailTab {
  const raw = (params.get('tab') ?? '').trim();
  if (raw === 'positions' || raw === 'items') return DEFAULT_INVOICE_DETAIL_TAB;
  if (raw === 'attachments') return 'documents';
  if ((INVOICE_DETAIL_TABS as readonly string[]).includes(raw)) {
    return raw as InvoiceDetailTab;
  }
  return DEFAULT_INVOICE_DETAIL_TAB;
}

/** Есть ли в hash легаси-параметр вкладки, который нужно нормализовать. */
export function isLegacyInvoiceTabParam(raw: string | null | undefined): boolean {
  const normalized = (raw ?? '').trim();
  return normalized === 'positions' || normalized === 'items' || normalized === 'attachments';
}

export function parseInvoiceTabFilters(params: URLSearchParams): InvoiceTabFilters {
  return { tab: parseInvoiceDetailTab(params) };
}

/** Hash карточки счёта с выбранной вкладкой. */
export function invoiceDetailHash(invoiceId: number, tab: InvoiceDetailTab = DEFAULT_INVOICE_DETAIL_TAB): string {
  return tab === DEFAULT_INVOICE_DETAIL_TAB
    ? `#/invoices/${invoiceId}`
    : `#/invoices/${invoiceId}?tab=${tab}`;
}

export function tabTitle(tab: InvoiceDetailTab): string {
  switch (tab) {
    case 'payments':
      return 'Платежи';
    case 'documents':
      return 'Документы';
    case 'history':
      return 'История';
  }
}

/** Дней просрочки: today > dueAt, иначе 0. */
export function invoiceOverdueDays(invoice: Invoice, referenceDate: string = today()): number {
  if (!invoice.dueAt) return 0;
  if (referenceDate <= invoice.dueAt) return 0;
  const due = Date.parse(`${invoice.dueAt}T00:00:00Z`);
  const now = Date.parse(`${referenceDate}T00:00:00Z`);
  if (!Number.isFinite(due) || !Number.isFinite(now) || now <= due) return 0;
  return Math.round((now - due) / 86_400_000);
}

/** Семантическая просрочка не зависит от статуса overdue (счёт мог ещё не обновиться). */
export function isInvoiceOverdue(invoice: Invoice, referenceDate: string = today()): boolean {
  if (invoice.outstanding <= 0) return false;
  if (invoice.status === 'cancelled' || invoice.status === 'paid') return false;
  return invoiceOverdueDays(invoice, referenceDate) > 0;
}

export function canSendInvoice(invoice: Invoice): boolean {
  return invoice.status === 'draft';
}

/** Отмена доступна, пока нет оплат и счёт не закрыт. */
export function canCancelInvoice(invoice: Invoice): boolean {
  return (
    invoice.paidAmount === 0 &&
    invoice.status !== 'paid' &&
    invoice.status !== 'cancelled' &&
    invoice.status !== 'partially_paid'
  );
}

/** Приём оплаты: открытый счёт с остатком (draft сначала нужно отправить). */
export function canRegisterPayment(invoice: Invoice): boolean {
  if (invoice.outstanding <= 0) return false;
  return (
    invoice.status === 'sent' ||
    invoice.status === 'partially_paid' ||
    invoice.status === 'overdue'
  );
}

export function canEditInvoice(invoice: Invoice): boolean {
  return invoice.status !== 'paid' && invoice.status !== 'cancelled';
}

export function canDeleteInvoice(invoice: Invoice): boolean {
  return invoice.status !== 'paid' && invoice.paidAmount === 0;
}

/** Процент оплаты 0..100 (с одним знаком) для прогресс-бара. */
export function invoicePaymentPercentForAmount(total: number, paid: number): number {
  if (total <= 0) return paid > 0 ? 100 : 0;
  const percent = (paid / total) * 100;
  if (!Number.isFinite(percent)) return 0;
  return Math.min(100, Math.max(0, Math.round(percent * 10) / 10));
}

export function invoicePaymentPercent(invoice: Invoice): number {
  return invoicePaymentPercentForAmount(invoiceTotalAmount(invoice), invoice.paidAmount);
}

export interface InvoicePermissionSet {
  update: boolean;
  delete: boolean;
  send: boolean;
  cancel: boolean;
  pay: boolean;
}

export type InvoiceHeaderAction = 'send' | 'cancel' | 'pay' | 'edit' | 'delete';

export interface InvoiceHeaderActionGate {
  visible: boolean;
  disabled: boolean;
  reason: string | null;
}

/**
 * Доступность действий шапки: причина блокировки различает отсутствие права
 * и ограничение статуса/оплаты.
 */
export function invoiceHeaderActionGate(
  invoice: Invoice,
  action: InvoiceHeaderAction,
  permissions: InvoicePermissionSet,
): InvoiceHeaderActionGate {
  const deny = (reason: string, visible = true): InvoiceHeaderActionGate => ({
    visible,
    disabled: true,
    reason,
  });
  const allow = (visible = true): InvoiceHeaderActionGate => ({
    visible,
    disabled: false,
    reason: null,
  });

  switch (action) {
    case 'send':
      if (!canSendInvoice(invoice)) return deny('Отправить можно только черновик', false);
      if (!permissions.send) return deny('Недостаточно прав для отправки счёта');
      return allow();
    case 'cancel': {
      if (invoice.status === 'paid' || invoice.status === 'cancelled') {
        return deny('Счёт уже закрыт', false);
      }
      if (!canCancelInvoice(invoice)) {
        return deny('Нельзя отменить счёт с оплатой или в статусе «Частично оплачен»');
      }
      if (!permissions.cancel) return deny('Недостаточно прав для отмены счёта');
      return allow();
    }
    case 'pay':
      if (!canRegisterPayment(invoice)) return deny('Оплата недоступна для этого статуса', false);
      if (invoice.status === 'draft' && invoice.outstanding > 0) {
        return deny('Сначала отправьте счёт', false);
      }
      if (!permissions.pay) return deny('Недостаточно прав для приёма оплаты');
      return allow();
    case 'edit':
      if (!canEditInvoice(invoice)) return deny('Оплаченный или отменённый счёт нельзя изменить', false);
      if (!permissions.update) return deny('Недостаточно прав для редактирования счёта');
      return allow();
    case 'delete':
      if (invoice.paidAmount > 0 || invoice.status === 'paid') {
        return deny('Нельзя удалить счёт с оплатами');
      }
      if (!permissions.delete) return deny('Недостаточно прав для удаления счёта');
      return allow();
  }
}

export function invoiceTabsForPermissions(canViewHistory: boolean): InvoiceDetailTab[] {
  return canViewHistory
    ? [...INVOICE_DETAIL_TABS]
    : INVOICE_DETAIL_TABS.filter((tab) => tab !== 'history');
}

export function isInvoiceDetailTab(value: string): value is InvoiceDetailTab {
  return (INVOICE_DETAIL_TABS as readonly string[]).includes(value);
}
