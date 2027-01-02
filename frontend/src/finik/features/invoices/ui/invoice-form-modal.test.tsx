/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { InvoiceFormModal } from './invoice-form-modal';
import { useDocumentNumberingQuery } from '../../document-numbering/api/document-numbering-api';
import { useCreateInvoiceMutation } from '../api/invoices-api';

vi.mock('../api/invoices-api', () => ({
  useCreateInvoiceMutation: vi.fn(),
  useUpdateInvoiceMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
}));

vi.mock('../../document-numbering/api/document-numbering-api', () => ({
  useDocumentNumberingQuery: vi.fn(),
}));

vi.mock('../../modules/ui/module-gate', () => ({
  useModuleEnabled: (module: string) => module === 'counterparty',
}));

vi.mock('../../counterparties/api/counterparties-api', () => ({
  useCounterpartiesQuery: () => ({
    data: { items: [{ id: 1, name: 'ООО Ромашка' }] },
    isLoading: false,
    isError: false,
    refetch: vi.fn(),
  }),
  useCounterpartyQuery: () => ({
    data: { id: 1, name: 'ООО Ромашка' },
    isLoading: false,
    isFetching: false,
    isSuccess: true,
    isError: false,
    error: null,
    refetch: vi.fn(),
  }),
  useCounterpartyRequisitesQuery: () => ({
    data: [],
    isLoading: false,
    isError: false,
    refetch: vi.fn(),
  }),
}));

vi.mock('../../contacts/api/contacts-api', () => ({
  useContactsQuery: () => ({
    data: { items: [] },
    isLoading: false,
    isSuccess: true,
    isError: false,
    refetch: vi.fn(),
  }),
}));

vi.mock('../../contracts/api/contracts-api', () => ({
  useContractsQuery: () => ({
    data: { items: [] },
    isLoading: false,
    isSuccess: true,
    isError: false,
    refetch: vi.fn(),
  }),
}));

vi.mock('../../projects/api/projects-api', () => ({
  useProjectNamesQuery: () => ({
    data: new Map(),
    isLoading: false,
    isSuccess: true,
  }),
}));

vi.mock('../../projects/ui/project-select', () => ({ ProjectSelect: () => null }));
vi.mock('../../departments/ui/department-select', () => ({ DepartmentSelect: () => null }));
vi.mock('../../../shared/lib/toasts', () => ({
  notifyError: vi.fn(),
  notifySuccess: vi.fn(),
}));

const mockNumbering = vi.mocked(useDocumentNumberingQuery);
const mockCreateInvoice = vi.mocked(useCreateInvoiceMutation);

const NUMBERING_DEFAULTS = {
  template: '{prefix}{separator}{year}{separator}{number}',
  prefix: 'INV',
  padding: 4,
  startNumber: 1,
  resetPeriod: 'yearly',
  separator: '-',
};

function numbering(overrides: Record<string, unknown> = {}) {
  return {
    documentType: 'invoice',
    label: 'Счёт на оплату',
    enabled: true,
    template: NUMBERING_DEFAULTS.template,
    prefix: NUMBERING_DEFAULTS.prefix,
    padding: NUMBERING_DEFAULTS.padding,
    startNumber: NUMBERING_DEFAULTS.startNumber,
    resetPeriod: NUMBERING_DEFAULTS.resetPeriod,
    separator: NUMBERING_DEFAULTS.separator,
    customized: true,
    defaults: NUMBERING_DEFAULTS,
    example: 'СЧ-2601-0001',
    ...overrides,
  };
}

function setupNumbering(returnValue: Record<string, unknown>) {
  mockNumbering.mockReturnValue({
    data: [numbering()],
    isPending: false,
    isFetching: false,
    isError: false,
    error: null,
    refetch: vi.fn(),
    ...returnValue,
  } as unknown as ReturnType<typeof useDocumentNumberingQuery>);
}

function setupCreate() {
  const mutateAsync = vi.fn().mockResolvedValue({ id: 5, number: 'СЧ-2601-0001' });
  mockCreateInvoice.mockReturnValue({
    mutateAsync,
    isPending: false,
  } as unknown as ReturnType<typeof useCreateInvoiceMutation>);
  return mutateAsync;
}

function renderModal() {
  renderWithProviders(
    <InvoiceFormModal
      open
      invoice={null}
      dealId={1}
      dealPrefill={{ counterpartyId: 1, contactId: null, projectId: null, contractId: null }}
      onClose={vi.fn()}
    />,
  );
}

function fillAmount(value = '1000') {
  const input =
    document.querySelector<HTMLInputElement>('[data-qa="invoice-amount-input"] input') ??
    document.querySelector<HTMLInputElement>('[data-qa="invoice-amount-input"]');
  expect(input).not.toBeNull();
  fireEvent.change(input as HTMLInputElement, { target: { value } });
}

describe('InvoiceFormModal numbering', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('pre-fills the auto-number from document numbering settings and omits number in payload', async () => {
    setupNumbering({});
    const mutateAsync = setupCreate();
    renderModal();

    await waitFor(() => expect(document.querySelector('[data-qa="invoice-auto-number"]')).not.toBeNull());
    await waitFor(() => {
      const input = document.querySelector<HTMLInputElement>(
        '[data-qa="invoice-auto-number"] input',
      );
      expect(input?.value).toBe('СЧ-2601-0001');
    });
    await waitFor(() =>
      expect(document.querySelector('[data-qa="invoice-counterparty-select"]')?.textContent).toContain(
        'ООО Ромашка',
      ),
    );
    fillAmount();
    const submit = Array.from(document.querySelectorAll<HTMLButtonElement>('button')).find(
      (button) => button.textContent?.trim() === 'Создать',
    );
    await waitFor(() => expect(submit?.disabled).toBe(false));
    fireEvent.click(submit as HTMLButtonElement);

    await waitFor(() => expect(mutateAsync).toHaveBeenCalledTimes(1));
    const payload = mutateAsync.mock.calls[0]?.[0] as Record<string, unknown>;
    expect(payload.number).toBeUndefined();
    expect(payload.amount).toBe(100000);
    expect(payload.dealId).toBe(1);
  });

  it('pre-fills the editable number with the custom example when automatic numbering is disabled', async () => {
    setupNumbering({ data: [numbering({ enabled: false, example: 'СЧ-РУЧ-0007' })] });
    const mutateAsync = setupCreate();
    renderModal();

    await waitFor(() => {
      const input = document.querySelector<HTMLInputElement>('[data-qa="invoice-number-input"] input');
      expect(input?.value).toBe('СЧ-РУЧ-0007');
    });
    await waitFor(() =>
      expect(document.querySelector('[data-qa="invoice-counterparty-select"]')?.textContent).toContain(
        'ООО Ромашка',
      ),
    );
    fillAmount();
    const submit = Array.from(document.querySelectorAll<HTMLButtonElement>('button')).find(
      (button) => button.textContent?.trim() === 'Создать',
    );
    await waitFor(() => expect(submit?.disabled).toBe(false));
    fireEvent.click(submit as HTMLButtonElement);

    await waitFor(() => expect(mutateAsync).toHaveBeenCalledTimes(1));
    expect(mutateAsync.mock.calls[0]?.[0]).toMatchObject({ number: 'СЧ-РУЧ-0007' });
  });

  it('shows loading while numbering settings are fetched and falls back to manual number on error', async () => {
    setupNumbering({ data: undefined, isPending: true, isFetching: true });
    setupCreate();
    const first = renderWithProviders(
      <InvoiceFormModal
        open
        invoice={null}
        dealId={1}
        dealPrefill={{ counterpartyId: 1, contactId: null, projectId: null, contractId: null }}
        onClose={vi.fn()}
      />,
    );
    expect(document.querySelector('[data-qa="invoice-number-loading"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="invoice-number-input"]')).toBeNull();
    expect(document.querySelector('[data-qa="invoice-auto-number"]')).toBeNull();
    first.unmount();

    setupNumbering({ data: undefined, isPending: false, isFetching: false, isError: true, error: new Error('boom') });
    renderModal();
    await waitFor(() =>
      expect(document.querySelector('[data-qa="invoice-number-input"]')).not.toBeNull(),
    );
    expect(document.body.textContent).toContain('Не удалось загрузить настройки нумерации');
  });
});
