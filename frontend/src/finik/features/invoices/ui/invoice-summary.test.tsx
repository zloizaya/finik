/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { asKopecks } from '../../../shared/lib/money';
import type { Invoice } from '../../../entities/invoice';
import { InvoiceSummary } from './invoice-summary';

function makeInvoice(overrides: Partial<Invoice> = {}): Invoice {
  return {
    id: 1,
    number: 'СЧ-2026-0001',
    counterpartyId: 1,
    counterpartyName: 'ООО Ромашка',
    contactId: null,
    contactName: null,
    contractId: null,
    kind: 'receivable',
    status: 'sent',
    issuedAt: '2026-03-01',
    dueAt: '2999-01-01',
    amount: asKopecks(90000),
    paidAmount: asKopecks(30000),
    outstanding: asKopecks(60000),
    currency: 'RUB',
    description: null,
    projectId: null,
    legalEntityId: null,
    createdAt: '2026-03-01T10:00:00+00:00',
    updatedAt: null,
    discountPercent: 10,
    subtotal: asKopecks(110000),
    lineDiscountAmount: asKopecks(10000),
    invoiceDiscountAmount: asKopecks(10000),
    vatAmount: asKopecks(15000),
    totalAmount: asKopecks(90000),
    ...overrides,
  };
}

describe('InvoiceSummary', () => {
  it('renders KPI cards and payment progress without duplicate payment card', () => {
    renderWithProviders(<InvoiceSummary invoice={makeInvoice()} />);

    expect(screen.getByText('Сумма')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="invoice-kpi-total"]')?.textContent).toContain('900,00');
    expect(document.querySelector('[data-qa="invoice-kpi-paid"]')?.textContent).toContain('300,00');
    expect(document.querySelector('[data-qa="invoice-kpi-outstanding"]')?.textContent).toContain('600,00');
    expect(screen.getByText(/Скидка/)).toBeInTheDocument();
    expect(screen.getByText(/НДС/)).toBeInTheDocument();
    expect(document.querySelector('[data-qa="invoice-kpi-grid"]')).not.toBeNull();
    const progress = screen.getByRole('progressbar', { name: 'Прогресс оплаты счёта' });
    expect(progress).toHaveAttribute('aria-valuenow', '33');
    expect(document.querySelector('[data-qa="invoice-overdue-badge"]')).toBeNull();
    expect(screen.queryByText('Оплата счёта')).not.toBeInTheDocument();
  });

  it('highlights overdue due date and shows overdue days', () => {
    renderWithProviders(
      <InvoiceSummary
        invoice={makeInvoice({
          status: 'overdue',
          dueAt: '2000-01-01',
          outstanding: asKopecks(60000),
        })}
      />,
    );

    const badge = document.querySelector('[data-qa="invoice-overdue-badge"]');
    expect(badge?.textContent).toMatch(/Просрочено на \d+ (день|дня|дней)/);
    expect(document.querySelector('[data-qa="invoice-due-card"]')?.className).toMatch(/overdue/i);
  });
});
