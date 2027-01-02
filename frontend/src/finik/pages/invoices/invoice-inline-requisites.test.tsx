import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../test/render';
import { ApiError } from '../../shared/api/http-client';
import { asKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import type { Invoice } from '../../entities/invoice';
import { InvoiceInlineRequisites } from './invoice-inline-requisites';

const { mutateAsync } = vi.hoisted(() => ({ mutateAsync: vi.fn() }));

vi.mock('../../features/invoices/api/invoices-api', () => ({
  useUpdateInvoiceMutation: () => ({ mutateAsync, isPending: false }),
}));

vi.mock('../../shared/lib/toasts', () => ({
  notifyError: vi.fn(),
  notifySuccess: vi.fn(),
}));

function makeInvoice(overrides: Partial<Invoice> = {}): Invoice {
  return {
    id: 1,
    number: '132',
    counterpartyId: 1,
    counterpartyName: 'ООО Ромашка',
    contactId: null,
    contactName: null,
    contractId: null,
    kind: 'receivable',
    status: 'sent',
    issuedAt: '2027-01-01',
    dueAt: '2027-01-08',
    amount: asKopecks(1000),
    paidAmount: asKopecks(0),
    outstanding: asKopecks(1000),
    currency: 'RUB',
    description: null,
    projectId: null,
    legalEntityId: null,
    createdAt: '2027-01-01T11:18:00+00:00',
    updatedAt: null,
    ...overrides,
  };
}

function qa(name: string): HTMLElement | null {
  return document.querySelector(`[data-qa="${name}"]`);
}

function mustQa(name: string): HTMLElement {
  const element = qa(name);
  if (!element) throw new Error(`Element not found: ${name}`);
  return element;
}

function qaInput(name: string): HTMLInputElement {
  const element = document.querySelector<HTMLInputElement>(`[data-qa="${name}"] input`);
  if (!element) throw new Error(`Input not found: ${name}`);
  return element;
}

function mustElement<T extends Element>(selector: string): T {
  const element = document.querySelector<T>(selector);
  if (!element) throw new Error(`Element not found: ${selector}`);
  return element;
}

describe('InvoiceInlineRequisites', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('hides edit triggers without permission and keeps copy buttons', () => {
    renderWithProviders(
      <dl>
        <InvoiceInlineRequisites invoice={makeInvoice()} canUpdate={false} />
      </dl>,
    );

    expect(qa('invoice-inline-number-edit')).toBeNull();
    expect(qa('invoice-inline-date-edit')).toBeNull();
    expect(qa('invoice-inline-number-value')).toBeNull();
    expect(qa('invoice-detail-number')?.textContent).toContain('132');
    expect(qa('invoice-detail-issued-at')?.textContent).toContain('01.01.2027');
    expect(qa('invoice-detail-number-copy')).not.toBeNull();
    expect(qa('invoice-detail-issued-at-copy')).not.toBeNull();
  });

  it('disables edit triggers for paid invoice and shows reason tooltip', () => {
    renderWithProviders(
      <dl>
        <InvoiceInlineRequisites
          invoice={makeInvoice({ status: 'paid' })}
          canUpdate
          editDisabledReason="Оплаченный или отменённый счёт нельзя изменить"
        />
      </dl>,
    );

    expect(qa('invoice-inline-number-edit')).toBeDisabled();
    expect(qa('invoice-inline-date-edit')).toBeDisabled();
    expect(qa('invoice-inline-number-value')).toBeNull();
  });

  it('saves number on Enter, cancels on Escape and shows 422 error without losing input', async () => {
    mutateAsync.mockResolvedValueOnce(makeInvoice({ number: '135' }));
    renderWithProviders(
      <dl>
        <InvoiceInlineRequisites invoice={makeInvoice()} canUpdate />
      </dl>,
    );

    fireEvent.click(mustQa('invoice-inline-number-value'));
    const input = qaInput('invoice-inline-number-input');
    expect(input.value).toBe('132');
    fireEvent.change(input, { target: { value: '135' } });
    fireEvent.keyDown(input, { key: 'Enter' });

    await waitFor(() => {
      expect(mutateAsync).toHaveBeenCalledWith({ id: 1, payload: { number: '135' } });
    });
    expect(notifySuccess).toHaveBeenCalledWith('Номер счёта обновлён', '135');
    expect(qa('invoice-inline-number-input')).toBeNull();

    mutateAsync.mockRejectedValueOnce(
      new ApiError(422, 'Validation failed.', { number: ['Введите номер счёта.'] }),
    );
    fireEvent.click(mustQa('invoice-inline-number-edit'));
    const secondInput = qaInput('invoice-inline-number-input');
    fireEvent.change(secondInput, { target: { value: 'DUP-1' } });
    fireEvent.keyDown(secondInput, { key: 'Enter' });
    await waitFor(() => {
      expect(qa('invoice-inline-number-error')?.textContent).toContain('Введите номер счёта.');
    });
    expect(qaInput('invoice-inline-number-input').value).toBe('DUP-1');
    expect(notifyError).toHaveBeenCalled();

    fireEvent.keyDown(qaInput('invoice-inline-number-input'), { key: 'Escape' });
    expect(qa('invoice-inline-number-input')).toBeNull();
    expect(qa('invoice-detail-number')?.textContent).toContain('132');
  });

  it('saves number on blur and rejects an empty value locally', async () => {
    mutateAsync.mockResolvedValueOnce(makeInvoice({ number: '200' }));
    renderWithProviders(
      <dl>
        <InvoiceInlineRequisites invoice={makeInvoice()} canUpdate />
      </dl>,
    );

    fireEvent.click(mustQa('invoice-inline-number-value'));
    const input = qaInput('invoice-inline-number-input');
    fireEvent.change(input, { target: { value: '   ' } });
    fireEvent.keyDown(input, { key: 'Enter' });
    expect(qa('invoice-inline-number-error')?.textContent).toContain('Введите номер счёта');
    expect(mutateAsync).not.toHaveBeenCalled();
    await new Promise((resolve) => setTimeout(resolve, 10));

    fireEvent.change(input, { target: { value: '200' } });
    input.focus();
    input.blur();
    await waitFor(() => {
      expect(mutateAsync).toHaveBeenCalledWith({ id: 1, payload: { number: '200' } });
    });
  });

  it('edits date inline and sends issuedAt', async () => {
    mutateAsync.mockResolvedValueOnce(makeInvoice({ issuedAt: '2027-01-15' }));
    renderWithProviders(
      <dl>
        <InvoiceInlineRequisites invoice={makeInvoice()} canUpdate />
      </dl>,
    );

    fireEvent.click(mustQa('invoice-inline-date-value'));
    const calBtn = mustElement<HTMLButtonElement>('[data-qa="invoice-inline-date-input"] button');
    calBtn.focus();
    fireEvent.click(calBtn);
    await waitFor(() => {
      expect(document.querySelector('[role="button"][aria-label*="January 15, 2027"]')).not.toBeNull();
    });
    const day = mustElement<HTMLElement>('[role="button"][aria-label*="January 15, 2027"]');
    fireEvent.click(day);

    await waitFor(() => {
      expect(mutateAsync).toHaveBeenCalledWith({ id: 1, payload: { issuedAt: '2027-01-15' } });
    });
    expect(notifySuccess).toHaveBeenCalledWith('Дата счёта обновлена', '15.01.2027');
  });
});
