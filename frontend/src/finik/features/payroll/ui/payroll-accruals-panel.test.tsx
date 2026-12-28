/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { asKopecks } from '../../../shared/lib/money';
import { PayrollAccrualsPanel } from './payroll-accruals-panel';

const mocks = vi.hoisted(() => ({
  amountDisplay: 'gross' as string,
  updateSetting: vi.fn(),
  recalculate: vi.fn(),
  notifySuccess: vi.fn(),
  notifyError: vi.fn(),
  payments: {
    data: null as unknown,
    isLoading: false,
    isFetching: false,
    isError: false,
    error: null as unknown,
    refetch: vi.fn(),
  },
}));

vi.mock('../../settings/api/settings-api', () => ({
  useSettingsQuery: () => ({
    data: [{ key: 'payroll.amount_display', value: mocks.amountDisplay }],
  }),
  useUpdateSettingMutation: () => ({
    mutate: mocks.updateSetting,
    isPending: false,
  }),
}));

vi.mock('../api/payroll-api', () => ({
  useAllEmployeesQuery: () => ({
    data: [{ id: 1, fullName: 'Иванова Анна', position: 'Менеджер' }],
  }),
  usePayrollPaymentsQuery: () => mocks.payments,
  useCancelPayrollMutation: () => ({ mutate: vi.fn(), isPending: false }),
  useDeletePayrollMutation: () => ({ mutate: vi.fn(), isPending: false }),
  useRecalculatePayrollMutation: () => ({ mutate: vi.fn(), mutateAsync: mocks.recalculate, isPending: false }),
}));

vi.mock('../../../shared/lib/permissions', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../../../shared/lib/permissions')>()),
  usePermission: () => true,
}));

vi.mock('../../../shared/lib/toasts', () => ({
  notifyError: mocks.notifyError,
  notifySuccess: mocks.notifySuccess,
}));

vi.mock('./payroll-details-modal', () => ({ PayrollDetailsModal: () => null }));
vi.mock('./payroll-pay-modal', () => ({ PayrollPayModal: () => null }));
vi.mock('./payroll-form-modal', () => ({ PayrollFormModal: () => null }));

function normalize(value: string): string {
  return value.replace(/\u00a0/g, ' ');
}

function makePayment() {
  return {
    id: 1,
    employeeId: 1,
    employeeName: 'Иванова Анна',
    periodStart: '2026-12-01',
    periodEnd: '2026-12-31',
    grossAmount: asKopecks(18_000_000),
    ndfl: asKopecks(2_340_000),
    contributions: asKopecks(5_400_000),
    netAmount: asKopecks(15_660_000),
    deductionAmount: asKopecks(0),
    payableAmount: asKopecks(15_660_000),
    paidAmount: asKopecks(0),
    remainingAmount: asKopecks(15_660_000),
    payouts: [],
    currency: 'RUB',
    status: 'calculated' as const,
    paidAt: null,
    walletId: null,
    walletName: null,
    transactionId: null,
    policyId: 1,
    breakdown: null,
    recalculatedAt: null,
    createdAt: '2026-12-01T09:00:00+00:00',
    updatedAt: null,
  };
}

describe('PayrollAccrualsPanel amounts', () => {
  beforeEach(() => {
    mocks.amountDisplay = 'gross';
    mocks.updateSetting.mockClear();
    mocks.recalculate.mockReset();
    mocks.notifySuccess.mockReset();
    mocks.notifyError.mockReset();
    mocks.payments.data = {
      items: [makePayment()],
      total: 1,
      page: 1,
      perPage: 20,
      pages: 1,
    };
  });

  it('shows gross salary in Начислено and switches К выплате between gross and net', () => {
    const { rerender } = renderWithProviders(<PayrollAccrualsPanel onCalculate={() => {}} onNavigateTab={() => {}} />);

    const table = screen.getByRole('table', { name: 'Начисления ФОТ' });
    const grossText = normalize(table.textContent ?? '');

    expect(screen.getByRole('columnheader', { name: /К выплате \(gross\)/ })).toBeInTheDocument();
    expect(grossText).toContain('НДФЛ: 23 400,00 ₽');
    expect(grossText).toContain('Взносы: 54 000,00 ₽');
    expect(grossText).toContain('Выплачено: 0,00 ₽');
    expect(grossText).toContain('Остаток: 180 000,00 ₽');
    expect(grossText).not.toContain('Остаток: 156 600,00 ₽');
    expect((grossText.match(/180 000,00 ₽/g) ?? []).length).toBe(3);

    const toggle = screen.getByRole('checkbox');
    expect(toggle).toBeChecked();
    fireEvent.click(toggle);
    expect(mocks.updateSetting).toHaveBeenCalledWith(
      expect.objectContaining({
        key: 'payroll.amount_display',
        value: 'net',
      }),
      expect.anything(),
    );

    mocks.amountDisplay = 'net';
    rerender(<PayrollAccrualsPanel onCalculate={() => {}} onNavigateTab={() => {}} />);

    expect(screen.getByRole('columnheader', { name: /К выплате \(net\)/ })).toBeInTheDocument();
    const netText = normalize(
      screen.getByRole('table', { name: 'Начисления ФОТ' }).textContent ?? '',
    );
    expect(netText).toContain('180 000,00 ₽');
    expect(netText).toContain('156 600,00 ₽');
    expect(netText).toContain('Остаток: 156 600,00 ₽');
    expect((netText.match(/180 000,00 ₽/g) ?? []).length).toBe(1);
  });

  it('recalculates paid and remaining in gross mode for partial and full payouts', () => {
    const payment = makePayment();
    mocks.payments.data = {
      items: [
        {
          ...payment,
          status: 'partially_paid' as const,
          paidAmount: asKopecks(6_000_000),
          remainingAmount: asKopecks(9_660_000),
        },
      ],
      total: 1,
      page: 1,
      perPage: 20,
      pages: 1,
    };
    const { rerender } = renderWithProviders(
      <PayrollAccrualsPanel onCalculate={() => {}} onNavigateTab={() => {}} />,
    );
    const grossText = normalize(
      screen.getByRole('table', { name: 'Начисления ФОТ' }).textContent ?? '',
    );
    expect(grossText).toContain('Выплачено: 68 965,52 ₽');
    expect(grossText).toContain('Остаток: 111 034,48 ₽');

    mocks.payments.data = {
      items: [
        {
          ...payment,
          status: 'paid' as const,
          paidAmount: asKopecks(15_660_000),
          remainingAmount: asKopecks(0),
        },
      ],
      total: 1,
      page: 1,
      perPage: 20,
      pages: 1,
    };
    rerender(<PayrollAccrualsPanel onCalculate={() => {}} onNavigateTab={() => {}} />);
    const paidText = normalize(
      screen.getByRole('table', { name: 'Начисления ФОТ' }).textContent ?? '',
    );
    expect(paidText).toContain('Выплачено: 180 000,00 ₽');
    expect(paidText).toContain('Остаток: 0,00 ₽');
  });

  it('marks calculated accruals with stale salary warning', () => {
    mocks.payments.data = {
      items: [{ ...makePayment(), salaryStale: true }],
      total: 1,
      page: 1,
      perPage: 20,
      pages: 1,
    };
    renderWithProviders(<PayrollAccrualsPanel onCalculate={() => {}} onNavigateTab={() => {}} />);

    expect(screen.getAllByText('Оклад изменён — требуется пересчёт').length).toBeGreaterThan(0);
    expect(document.querySelector('[data-qa^="payroll-stale-badge-"]')).not.toBeNull();
    expect(document.querySelector('[data-qa^="payroll-stale-badge-mobile-"]')).not.toBeNull();
  });

  it('shows payable amount in configured display mode in recalculation toast', async () => {
    mocks.recalculate.mockResolvedValue(makePayment());
    renderWithProviders(<PayrollAccrualsPanel onCalculate={() => {}} onNavigateTab={() => {}} />);

    fireEvent.click(document.querySelector<HTMLElement>('[data-qa="payroll-row-actions-1"]') as HTMLElement);
    await waitFor(() => {
      expect(screen.getByText('Пересчитать')).toBeInTheDocument();
    });
    fireEvent.click(screen.getByText('Пересчитать'));
    const confirm = await screen.findAllByRole('button', { name: 'Пересчитать' });
    fireEvent.click(confirm[confirm.length - 1]);

    await waitFor(() => {
      expect(mocks.recalculate).toHaveBeenCalledWith(1);
      expect(mocks.notifySuccess).toHaveBeenCalledTimes(1);
    });
    const message = normalize(String(mocks.notifySuccess.mock.calls[0][1] ?? ''));
    expect(message).toContain('начислено 180 000,00 ₽, к выплате (gross) 180 000,00 ₽');
  });
});
