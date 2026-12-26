/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { asKopecks } from '../../../shared/lib/money';
import { PayrollAccrualsPanel } from './payroll-accruals-panel';

const mocks = vi.hoisted(() => ({
  amountDisplay: 'gross' as string,
  updateSetting: vi.fn(),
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
  useRecalculatePayrollMutation: () => ({ mutate: vi.fn(), mutateAsync: vi.fn(), isPending: false }),
}));

vi.mock('../../../shared/lib/permissions', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../../../shared/lib/permissions')>()),
  usePermission: () => true,
}));

vi.mock('../../../shared/lib/toasts', () => ({
  notifyError: vi.fn(),
  notifySuccess: vi.fn(),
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
    expect(grossText).toContain('Остаток: 156 600,00 ₽');
    expect((grossText.match(/180 000,00 ₽/g) ?? []).length).toBe(2);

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
    expect((netText.match(/180 000,00 ₽/g) ?? []).length).toBe(1);
  });
});
