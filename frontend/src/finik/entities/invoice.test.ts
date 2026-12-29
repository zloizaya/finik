/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  invoiceDiscountAmount,
  invoiceDiscountPercent,
  invoiceFromApi,
  invoiceItemFromApi,
  invoiceLineDiscountAmount,
  invoicePaymentFromApi,
  invoiceSubtotal,
  invoiceTotalAmount,
  invoiceVatAmount,
  type InvoiceApiRaw,
} from './invoice';

const baseInvoice: InvoiceApiRaw = {
  id: 1,
  number: 'СЧ-1',
  counterpartyId: 2,
  counterpartyName: 'ООО Ромашка',
  contractId: null,
  kind: 'receivable',
  status: 'sent',
  issuedAt: '2026-03-01',
  dueAt: '2026-03-10',
  amount: 100000,
  paidAmount: 0,
  outstanding: 100000,
  currency: 'RUB',
  description: null,
  projectId: null,
  legalEntityId: null,
  createdAt: '2026-03-01T10:00:00+00:00',
  updatedAt: null,
};

describe('invoice entity converters', () => {
  it('falls back to legacy invoice fields when discount fields are absent', () => {
    const invoice = invoiceFromApi(baseInvoice);
    expect(invoice.discountPercent).toBe(0);
    expect(invoice.outstanding).toBe(100000);
    expect(invoiceTotalAmount(invoice)).toBe(100000);
    expect(invoiceSubtotal(invoice)).toBe(100000);
    expect(invoiceLineDiscountAmount(invoice)).toBe(0);
    expect(invoiceDiscountAmount(invoice)).toBe(0);
    expect(invoiceVatAmount(invoice)).toBe(0);
    expect(invoiceDiscountPercent(invoice)).toBe(0);
    expect(invoice.dealId).toBeNull();
    expect(invoice.departmentId).toBeNull();
  });

  it('maps additive discount and total fields', () => {
    const invoice = invoiceFromApi({
      ...baseInvoice,
      dealId: 7,
      departmentId: 3,
      departmentName: 'Отдел продаж',
      discountPercent: 10,
      subtotal: 120000,
      lineDiscountAmount: 5000,
      invoiceDiscountAmount: 11500,
      vatAmount: 17000,
      totalAmount: 103500,
      amount: 103500,
    });
    expect(invoice).toMatchObject({
      dealId: 7,
      departmentId: 3,
      departmentName: 'Отдел продаж',
      discountPercent: 10,
      subtotal: 120000,
      lineDiscountAmount: 5000,
      invoiceDiscountAmount: 11500,
      vatAmount: 17000,
      totalAmount: 103500,
    });
    expect(invoiceTotalAmount(invoice)).toBe(103500);
  });

  it('maps invoice items with additive fields and legacy fallback', () => {
    const legacy = invoiceItemFromApi({
      id: 1,
      invoiceId: 2,
      name: 'Товар',
      quantity: '2',
      price: 5000,
      amount: 10000,
      vatRate: 20,
      vatAmount: 1667,
      sortOrder: 0,
    });
    expect(legacy).toMatchObject({
      subtotal: 10000,
      discountPercent: 0,
      discountAmount: 0,
      netAmount: 10000,
      amount: 10000,
      vatAmount: 1667,
    });

    const discounted = invoiceItemFromApi({
      id: 2,
      invoiceId: 2,
      name: 'Товар со скидкой',
      quantity: '2',
      price: 5000,
      subtotal: 10000,
      discountPercent: 10,
      discountAmount: 1000,
      netAmount: 9000,
      allocatedInvoiceDiscount: 900,
      amount: 8100,
      totalAmount: 8100,
      vatRate: 20,
      vatAmount: 1350,
      sortOrder: 10,
    });
    expect(discounted).toMatchObject({
      discountPercent: 10,
      discountAmount: 1000,
      netAmount: 9000,
      allocatedInvoiceDiscount: 900,
      amount: 8100,
      totalAmount: 8100,
      vatAmount: 1350,
    });
  });

  it('maps payment source/method/status with fallback for old responses', () => {
    const legacy = invoicePaymentFromApi({
      id: 1,
      invoiceId: 2,
      transactionId: 77,
      amount: 5000,
      paidAt: '2026-03-05',
      createdAt: '2026-03-05T10:00:00+00:00',
    });
    expect(legacy).toMatchObject({
      source: 'invoice',
      method: 'manual',
      status: 'completed',
      transactionId: 77,
    });

    const bank = invoicePaymentFromApi({
      id: 2,
      invoiceId: 2,
      transactionId: 78,
      amount: 5000,
      source: 'bank',
      method: 'modulbank',
      status: 'completed',
      paidAt: '2026-03-06',
      createdAt: '2026-03-06T10:00:00+00:00',
    });
    expect(bank).toMatchObject({ source: 'bank', method: 'modulbank', status: 'completed' });

    const unknown = invoicePaymentFromApi({
      id: 3,
      invoiceId: 2,
      transactionId: 79,
      amount: 5000,
      source: 'weird',
      method: '',
      status: 'unknown',
      paidAt: '2026-03-07',
      createdAt: '2026-03-07T10:00:00+00:00',
    });
    expect(unknown).toMatchObject({ source: 'invoice', method: 'manual', status: 'completed' });
  });
});
