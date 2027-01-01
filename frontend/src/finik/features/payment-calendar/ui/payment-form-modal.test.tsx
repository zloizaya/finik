/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { PaymentFormModal } from './payment-form-modal';
import type { ScheduledPayment } from '../../../entities/payment';
import { asKopecks } from '../../../shared/lib/money';

const testState = vi.hoisted(() => ({
  counterpartyEnabled: true,
  createMutateAsync: vi.fn(),
  updateMutateAsync: vi.fn(),
}));

vi.mock('@gravity-ui/date-components', async () => {
  const dateUtils = await vi.importActual<typeof import('@gravity-ui/date-utils')>(
    '@gravity-ui/date-utils',
  );
  return {
    DatePicker: ({ onUpdate }: { onUpdate?: (value: unknown) => void }) => (
      <button
        type="button"
        data-qa="scheduled-payment-mock-date"
        onClick={() =>
          onUpdate?.(dateUtils.dateTime({ input: '2027-02-01', format: 'YYYY-MM-DD' }))
        }
      >
        Выбрать дату
      </button>
    ),
  };
});

vi.mock('../api/payment-calendar-api', () => ({
  useCreateScheduledPaymentMutation: () => ({
    mutateAsync: testState.createMutateAsync,
    isPending: false,
  }),
  useUpdateScheduledPaymentMutation: () => ({
    mutateAsync: testState.updateMutateAsync,
    isPending: false,
  }),
}));

vi.mock('../../wallets/api/wallet-api', () => ({
  useWalletsQuery: () => ({
    data: { items: [{ id: 1, name: 'Касса' }] },
    isLoading: false,
  }),
}));

vi.mock('../../modules/ui/module-gate', () => ({
  useModuleEnabled: (module: string) =>
    module === 'counterparty' && testState.counterpartyEnabled,
}));

vi.mock('../../counterparties/ui/counterparty-select', () => ({
  CounterpartySelect: ({
    value,
    onChange,
    qa,
  }: {
    value: number | null;
    onChange: (value: number | null, name: string | null) => void;
    qa?: string;
  }) => (
    <div data-qa={qa} data-value={value === null ? '' : String(value)}>
      <button type="button" onClick={() => onChange(42, 'ООО Ромашка')}>
        Выбрать контрагента
      </button>
      <button type="button" onClick={() => onChange(null, null)}>
        Очистить контрагента
      </button>
    </div>
  ),
}));

vi.mock('../../projects/ui/project-select', () => ({ ProjectSelect: () => null }));
vi.mock('../../departments/ui/department-select', () => ({ DepartmentSelect: () => null }));
vi.mock('../../../shared/lib/toasts', () => ({
  notifyError: vi.fn(),
  notifySuccess: vi.fn(),
}));

function makePayment(overrides: Partial<ScheduledPayment> = {}): ScheduledPayment {
  return {
    id: 9,
    dueDate: '2027-02-01',
    amount: asKopecks(150000),
    currency: 'RUB',
    direction: 'out',
    counterpartyId: 77,
    contractId: null,
    invoiceId: null,
    walletId: null,
    categoryId: null,
    description: 'Аренда',
    status: 'planned',
    paidAmount: asKopecks(0),
    outstanding: asKopecks(150000),
    projectId: null,
    departmentId: null,
    ...overrides,
  };
}

function fillRequiredCreateFields(): void {
  fireEvent.click(document.querySelector('[data-qa="scheduled-payment-mock-date"]') as HTMLButtonElement);
  const input =
    document.querySelector<HTMLInputElement>('[data-qa="scheduled-payment-amount-input"] input') ??
    document.querySelector<HTMLInputElement>('[data-qa="scheduled-payment-amount-input"]');
  expect(input).not.toBeNull();
  fireEvent.change(input as HTMLInputElement, { target: { value: '1500' } });
}

function clickSubmit(label: 'Создать' | 'Сохранить'): void {
  const submit = Array.from(document.querySelectorAll<HTMLButtonElement>('button')).find(
    (button) => button.textContent?.trim() === label,
  );
  expect(submit).toBeDefined();
  fireEvent.click(submit as HTMLButtonElement);
}

describe('PaymentFormModal counterparty', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    testState.counterpartyEnabled = true;
    testState.createMutateAsync.mockResolvedValue(makePayment());
    testState.updateMutateAsync.mockResolvedValue(makePayment());
  });

  it('sends selected counterpartyId on create', async () => {
    renderWithProviders(
      <PaymentFormModal open mode="create" payment={null} onClose={vi.fn()} />,
    );

    fillRequiredCreateFields();
    fireEvent.click(
      document.querySelector('[data-qa="scheduled-payment-counterparty-select"] button') as HTMLButtonElement,
    );
    clickSubmit('Создать');

    await waitFor(() => expect(testState.createMutateAsync).toHaveBeenCalledTimes(1));
    expect(testState.createMutateAsync).toHaveBeenCalledWith(
      expect.objectContaining({ counterpartyId: 42, dueDate: '2027-02-01' }),
    );
  });

  it('sends null counterpartyId on create without selection', async () => {
    renderWithProviders(
      <PaymentFormModal open mode="create" payment={null} onClose={vi.fn()} />,
    );

    fillRequiredCreateFields();
    clickSubmit('Создать');

    await waitFor(() => expect(testState.createMutateAsync).toHaveBeenCalledTimes(1));
    expect(testState.createMutateAsync).toHaveBeenCalledWith(
      expect.objectContaining({ counterpartyId: null }),
    );
  });

  it('pre-fills the existing counterpartyId on edit', async () => {
    const payment = makePayment({ id: 12, counterpartyId: 77 });
    renderWithProviders(
      <PaymentFormModal open mode="edit" payment={payment} onClose={vi.fn()} />,
    );

    await waitFor(() =>
      expect(
        document
          .querySelector('[data-qa="scheduled-payment-counterparty-select"]')
          ?.getAttribute('data-value'),
      ).toBe('77'),
    );

    clickSubmit('Сохранить');

    await waitFor(() => expect(testState.updateMutateAsync).toHaveBeenCalledTimes(1));
    expect(testState.updateMutateAsync).toHaveBeenCalledWith({
      id: 12,
      payload: expect.objectContaining({ counterpartyId: 77 }),
    });
  });

  it('hides the counterparty field and omits counterpartyId when the module is disabled', async () => {
    testState.counterpartyEnabled = false;
    renderWithProviders(
      <PaymentFormModal open mode="create" payment={null} onClose={vi.fn()} />,
    );

    expect(document.querySelector('[data-qa="scheduled-payment-counterparty-select"]')).toBeNull();
    fillRequiredCreateFields();
    clickSubmit('Создать');

    await waitFor(() => expect(testState.createMutateAsync).toHaveBeenCalledTimes(1));
    const payload = testState.createMutateAsync.mock.calls[0]?.[0] as Record<string, unknown>;
    expect(payload).not.toHaveProperty('counterpartyId');
    expect(payload).toMatchObject({ dueDate: '2027-02-01' });
  });
});
