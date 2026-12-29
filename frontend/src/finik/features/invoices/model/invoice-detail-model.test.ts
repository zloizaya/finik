/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { Invoice } from '../../../entities/invoice';
import { asKopecks } from '../../../shared/lib/money';
import {
  canCancelInvoice,
  canDeleteInvoice,
  canEditInvoice,
  canRegisterPayment,
  canSendInvoice,
  invoiceDetailHash,
  invoiceHeaderActionGate,
  invoiceOverdueDays,
  invoicePaymentPercent,
  invoicePaymentPercentForAmount,
  invoiceTabsForPermissions,
  isInvoiceOverdue,
  isLegacyInvoiceTabParam,
  parseInvoiceDetailTab,
  parseInvoiceTabFilters,
  tabTitle,
  type InvoicePermissionSet,
} from './invoice-detail-model';

function invoice(overrides: Partial<Invoice> = {}): Invoice {
  return {
    id: 1,
    number: 'СЧ-1',
    counterpartyId: 1,
    counterpartyName: 'ООО Ромашка',
    contactId: null,
    contactName: null,
    contractId: null,
    kind: 'receivable',
    status: 'sent',
    issuedAt: '2026-03-01',
    dueAt: '2026-03-10',
    amount: asKopecks(10000),
    paidAmount: asKopecks(0),
    outstanding: asKopecks(10000),
    currency: 'RUB',
    description: null,
    projectId: null,
    legalEntityId: null,
    createdAt: '2026-03-01T10:00:00+00:00',
    updatedAt: null,
    ...overrides,
  };
}

const allPermissions: InvoicePermissionSet = {
  update: true,
  delete: true,
  send: true,
  cancel: true,
  pay: true,
};

describe('invoice-detail-model', () => {
  it('parses URL tabs, maps legacy values and defaults to payments', () => {
    expect(parseInvoiceDetailTab(new URLSearchParams())).toBe('payments');
    expect(parseInvoiceDetailTab(new URLSearchParams('tab=payments'))).toBe('payments');
    expect(parseInvoiceDetailTab(new URLSearchParams('tab=documents'))).toBe('documents');
    expect(parseInvoiceDetailTab(new URLSearchParams('tab=history'))).toBe('history');
    expect(parseInvoiceDetailTab(new URLSearchParams('tab=positions'))).toBe('payments');
    expect(parseInvoiceDetailTab(new URLSearchParams('tab=items'))).toBe('payments');
    expect(parseInvoiceDetailTab(new URLSearchParams('tab=attachments'))).toBe('documents');
    expect(parseInvoiceDetailTab(new URLSearchParams('tab=unknown'))).toBe('payments');
    expect(parseInvoiceTabFilters(new URLSearchParams('tab=attachments'))).toEqual({
      tab: 'documents',
    });
    expect(parseInvoiceTabFilters(new URLSearchParams('tab=positions'))).toEqual({
      tab: 'payments',
    });
    expect(isLegacyInvoiceTabParam('positions')).toBe(true);
    expect(isLegacyInvoiceTabParam('items')).toBe(true);
    expect(isLegacyInvoiceTabParam('attachments')).toBe(true);
    expect(isLegacyInvoiceTabParam('payments')).toBe(false);
    expect(isLegacyInvoiceTabParam('documents')).toBe(false);
    expect(isLegacyInvoiceTabParam(null)).toBe(false);
    expect(invoiceDetailHash(5)).toBe('#/invoices/5');
    expect(invoiceDetailHash(5, 'payments')).toBe('#/invoices/5');
    expect(invoiceDetailHash(5, 'documents')).toBe('#/invoices/5?tab=documents');
    expect(invoiceDetailHash(5, 'history')).toBe('#/invoices/5?tab=history');
    expect(tabTitle('payments')).toBe('Платежи');
    expect(tabTitle('documents')).toBe('Документы');
    expect(tabTitle('history')).toBe('История');
  });

  it('detects semantic overdue only for open debt', () => {
    expect(isInvoiceOverdue(invoice(), '2026-03-11')).toBe(true);
    expect(invoiceOverdueDays(invoice(), '2026-03-11')).toBe(1);
    expect(invoiceOverdueDays(invoice(), '2026-03-10')).toBe(0);
    expect(isInvoiceOverdue(invoice(), '2026-03-10')).toBe(false);
    expect(isInvoiceOverdue(invoice({ outstanding: asKopecks(0) }), '2026-03-11')).toBe(false);
    expect(isInvoiceOverdue(invoice({ status: 'paid' }), '2026-03-11')).toBe(false);
    expect(isInvoiceOverdue(invoice({ status: 'cancelled' }), '2026-03-11')).toBe(false);
    expect(invoiceOverdueDays(invoice({ dueAt: null }), '2026-03-11')).toBe(0);
  });

  it('describes valid invoice transitions', () => {
    expect(canSendInvoice(invoice({ status: 'draft' }))).toBe(true);
    expect(canSendInvoice(invoice({ status: 'sent' }))).toBe(false);
    expect(canCancelInvoice(invoice({ status: 'draft' }))).toBe(true);
    expect(canCancelInvoice(invoice({ status: 'sent' }))).toBe(true);
    expect(canCancelInvoice(invoice({ status: 'overdue' }))).toBe(true);
    expect(canCancelInvoice(invoice({ status: 'partially_paid', paidAmount: asKopecks(100) }))).toBe(false);
    expect(canCancelInvoice(invoice({ status: 'paid', paidAmount: asKopecks(10000) }))).toBe(false);
    expect(canRegisterPayment(invoice({ status: 'draft' }))).toBe(false);
    expect(canRegisterPayment(invoice({ status: 'sent' }))).toBe(true);
    expect(canRegisterPayment(invoice({ status: 'partially_paid', paidAmount: asKopecks(100), outstanding: asKopecks(9900) }))).toBe(true);
    expect(canRegisterPayment(invoice({ status: 'paid', outstanding: asKopecks(0) }))).toBe(false);
    expect(canEditInvoice(invoice({ status: 'paid' }))).toBe(false);
    expect(canEditInvoice(invoice({ status: 'sent' }))).toBe(true);
    expect(canDeleteInvoice(invoice({ paidAmount: asKopecks(100) }))).toBe(false);
    expect(canDeleteInvoice(invoice())).toBe(true);
  });

  it('gates header actions by permission and state', () => {
    const draft = invoice({ status: 'draft' });
    expect(invoiceHeaderActionGate(draft, 'send', allPermissions)).toEqual({
      visible: true,
      disabled: false,
      reason: null,
    });
    expect(invoiceHeaderActionGate(draft, 'send', { ...allPermissions, send: false })).toMatchObject({
      visible: true,
      disabled: true,
    });
    expect(invoiceHeaderActionGate(draft, 'pay', allPermissions)).toMatchObject({
      visible: false,
    });

    const sent = invoice();
    expect(invoiceHeaderActionGate(sent, 'pay', allPermissions)).toMatchObject({
      visible: true,
      disabled: false,
    });
    expect(invoiceHeaderActionGate(sent, 'pay', { ...allPermissions, pay: false })).toMatchObject({
      visible: true,
      disabled: true,
    });
    expect(invoiceHeaderActionGate(sent, 'edit', { ...allPermissions, update: false })).toMatchObject({
      visible: true,
      disabled: true,
    });

    const paid = invoice({
      status: 'paid',
      paidAmount: asKopecks(10000),
      outstanding: asKopecks(0),
    });
    expect(invoiceHeaderActionGate(paid, 'pay', allPermissions).visible).toBe(false);
    expect(invoiceHeaderActionGate(paid, 'edit', allPermissions).visible).toBe(false);
    expect(invoiceHeaderActionGate(paid, 'cancel', allPermissions).visible).toBe(false);
    expect(invoiceHeaderActionGate(paid, 'delete', allPermissions)).toMatchObject({
      disabled: true,
    });

    const partial = invoice({
      status: 'partially_paid',
      paidAmount: asKopecks(5000),
      outstanding: asKopecks(5000),
    });
    expect(invoiceHeaderActionGate(partial, 'cancel', allPermissions)).toMatchObject({
      visible: true,
      disabled: true,
    });
    expect(invoiceHeaderActionGate(partial, 'delete', allPermissions)).toMatchObject({
      disabled: true,
    });
  });

  it('calculates payment progress and available tabs', () => {
    expect(invoicePaymentPercent(invoice({ paidAmount: asKopecks(0) }))).toBe(0);
    expect(invoicePaymentPercent(invoice({ paidAmount: asKopecks(5000), outstanding: asKopecks(5000) }))).toBe(50);
    expect(invoicePaymentPercent(invoice({ paidAmount: asKopecks(12000), outstanding: asKopecks(0) }))).toBe(100);
    expect(invoicePaymentPercent(invoice({ amount: asKopecks(0), paidAmount: asKopecks(0) }))).toBe(0);
    expect(invoicePaymentPercentForAmount(120000, 30000)).toBe(25);
    expect(invoicePaymentPercentForAmount(108000, 30000)).toBe(27.8);
    expect(invoicePaymentPercentForAmount(0, 100)).toBe(100);

    expect(invoiceTabsForPermissions(true)).toEqual(['payments', 'documents', 'history']);
    expect(invoiceTabsForPermissions(false)).toEqual(['payments', 'documents']);
  });
});
