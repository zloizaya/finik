/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { Invoice, InvoiceItem } from '../../../entities/invoice';
import type { DealItem } from '../../../entities/deal';
import { asKopecks } from '../../../shared/lib/money';
import { PERMISSIONS } from '../../../shared/lib/permissions';
import { useAuthStore } from '../../auth/model/auth-store';
import { InvoicePositionsTab } from './invoice-positions-tab';

const {
  useInvoiceItemsQueryMock,
  useReplaceInvoiceItemsMutationMock,
  useUpdateInvoiceMutationMock,
  useProductsQueryMock,
  useDealItemsQueryMock,
} = vi.hoisted(() => ({
  useInvoiceItemsQueryMock: vi.fn(),
  useReplaceInvoiceItemsMutationMock: vi.fn(),
  useUpdateInvoiceMutationMock: vi.fn(),
  useProductsQueryMock: vi.fn(),
  useDealItemsQueryMock: vi.fn(),
}));

vi.mock('../api/invoices-api', () => ({
  useInvoiceItemsQuery: useInvoiceItemsQueryMock,
  useReplaceInvoiceItemsMutation: useReplaceInvoiceItemsMutationMock,
  useUpdateInvoiceMutation: useUpdateInvoiceMutationMock,
}));

vi.mock('../../inventory/api/inventory-api', () => ({
  useProductsQuery: useProductsQueryMock,
}));

vi.mock('../../deals/api/deals-api', () => ({
  useDealItemsQuery: useDealItemsQueryMock,
}));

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
    amount: asKopecks(100000),
    paidAmount: asKopecks(0),
    outstanding: asKopecks(100000),
    currency: 'RUB',
    description: null,
    projectId: null,
    legalEntityId: null,
    discountPercent: 0,
    subtotal: asKopecks(100000),
    lineDiscountAmount: asKopecks(0),
    invoiceDiscountAmount: asKopecks(0),
    vatAmount: asKopecks(0),
    totalAmount: asKopecks(100000),
    createdAt: '2026-03-01T10:00:00+00:00',
    updatedAt: null,
    ...overrides,
  };
}

function makeItem(overrides: Partial<InvoiceItem> = {}): InvoiceItem {
  return {
    id: 5,
    invoiceId: 1,
    productId: null,
    name: 'Разработка',
    unit: 'ч',
    quantity: '2',
    price: asKopecks(50000),
    subtotal: asKopecks(100000),
    discountPercent: 0,
    discountAmount: asKopecks(0),
    netAmount: asKopecks(100000),
    allocatedInvoiceDiscount: asKopecks(0),
    amount: asKopecks(100000),
    totalAmount: asKopecks(100000),
    vatRate: null,
    vatAmount: asKopecks(0),
    sortOrder: 0,
    createdAt: '',
    updatedAt: null,
    ...overrides,
  };
}

function itemsResult(items: InvoiceItem[]) {
  return {
    data: items,
    isLoading: false,
    isError: false,
    error: null,
    refetch: vi.fn(),
  };
}

function dealItemsResult(items: DealItem[]) {
  return {
    data: items,
    isLoading: false,
    isFetching: false,
    isError: false,
    error: null,
    refetch: vi.fn(),
  };
}

describe('InvoicePositionsTab', () => {
  beforeEach(() => {
    useAuthStore.setState({
      roles: [],
      permissions: [PERMISSIONS.invoiceItemIndex],
      modules: {},
    });
    useInvoiceItemsQueryMock.mockReset();
    useReplaceInvoiceItemsMutationMock.mockReset();
    useUpdateInvoiceMutationMock.mockReset();
    useProductsQueryMock.mockReset();
    useDealItemsQueryMock.mockReset();
    useInvoiceItemsQueryMock.mockReturnValue(itemsResult([makeItem()]));
    useReplaceInvoiceItemsMutationMock.mockReturnValue({
      mutateAsync: vi.fn(),
      isPending: false,
    });
    useUpdateInvoiceMutationMock.mockReturnValue({
      mutateAsync: vi.fn(),
      isPending: false,
    });
    useProductsQueryMock.mockReturnValue({
      data: { items: [] },
      isLoading: false,
      isFetching: false,
      isError: false,
    });
    useDealItemsQueryMock.mockReturnValue(dealItemsResult([]));
  });

  afterEach(() => {
    useAuthStore.setState({ roles: [], permissions: [], modules: {} });
  });

  it('shows count, hides save/cancel while clean and reveals them when dirty', async () => {
    const onDirtyChange = vi.fn();
    const onDraftPreviewChange = vi.fn();
    renderWithProviders(
      <InvoicePositionsTab
        invoice={makeInvoice()}
        canEdit
        onDirtyChange={onDirtyChange}
        onDraftPreviewChange={onDraftPreviewChange}
      />,
    );

    expect(await screen.findByText('Позиций: 1 · Единиц: 2')).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Позиции' })).toBeInTheDocument();
    expect(document.querySelector('[data-qa="invoice-items-save"]')).toBeNull();
    expect(document.querySelector('[data-qa="invoice-items-discard"]')).toBeNull();
    expect(
      document.querySelector('[data-qa="invoice-totals-total"]')?.textContent?.replace(/\u00a0/g, ' '),
    ).toContain('1 000,00');

    fireEvent.click(document.querySelector('[data-qa="invoice-item-add"]') as HTMLElement);

    expect(await screen.findByText('Позиций: 2 · Единиц: 3')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="invoice-items-save"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="invoice-items-discard"]')).not.toBeNull();
    await waitFor(() => expect(onDirtyChange).toHaveBeenLastCalledWith(true));
    await waitFor(() =>
      expect(onDraftPreviewChange).toHaveBeenLastCalledWith(
        expect.objectContaining({
          subtotal: asKopecks(100000),
          totalAmount: asKopecks(100000),
        }),
      ),
    );
  });

  it('renders a single primary empty-state CTA and read-only reason', async () => {
    useInvoiceItemsQueryMock.mockReturnValue(itemsResult([]));
    const { rerender } = renderWithProviders(
      <InvoicePositionsTab invoice={makeInvoice()} canEdit />,
    );

    expect(await screen.findByText('Позиций: 0 · Единиц: 0')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="invoice-items-empty"]')).not.toBeNull();
    expect(screen.getAllByRole('button', { name: /Добавить позицию/ })).toHaveLength(1);
    expect(document.querySelector('[data-qa="invoice-item-add"]')).toBeNull();

    rerender(
      <InvoicePositionsTab
        invoice={makeInvoice()}
        canEdit={false}
        readOnlyReason="Оплаченный или отменённый счёт нельзя редактировать."
      />,
    );
    expect(
      screen.getByText('Оплаченный или отменённый счёт нельзя редактировать.'),
    ).toBeInTheDocument();
    expect(document.querySelector('[data-qa="invoice-items-empty-add"]')).toBeNull();
  });

  it('loads positions from a linked deal into the draft and requires save', async () => {
    const dealItem: DealItem = {
      id: 11,
      dealId: 9,
      productId: 3,
      name: 'Из сделки',
      unit: 'шт',
      quantity: '3',
      price: asKopecks(20000),
      vatRate: 20,
      vatAmount: asKopecks(10000),
      discountPercent: 5,
      amount: asKopecks(57000),
      sortOrder: 0,
      source: 'manual',
      externalId: null,
      createdAt: '',
      updatedAt: null,
    };
    const onDirtyChange = vi.fn();
    useDealItemsQueryMock.mockReturnValue(dealItemsResult([dealItem]));
    renderWithProviders(
      <InvoicePositionsTab
        invoice={makeInvoice({ dealId: 9 })}
        canEdit
        onDirtyChange={onDirtyChange}
      />,
    );

    expect(await screen.findByText('Позиций: 1 · Единиц: 2')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Загрузить из сделки' }));

    expect(await screen.findByRole('dialog')).toBeInTheDocument();
    expect(screen.getByText(/Текущие позиции счёта будут заменены позициями сделки/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Загрузить' }));

    expect(await screen.findByText('Позиций: 1 · Единиц: 3')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="invoice-item-name-0"] input')).toHaveValue('Из сделки');
    expect(document.querySelector('[data-qa="invoice-items-save"]')).not.toBeNull();
    await waitFor(() => expect(onDirtyChange).toHaveBeenLastCalledWith(true));
  });
});
