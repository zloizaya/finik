/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../test/render';
import type { PayrollEmployeeHistory } from '../../entities/payroll-history';
import { asKopecks } from '../../shared/lib/money';
import { PayrollEmployeeHistoryPage } from './payroll-employee-history-page';

const mocks = vi.hoisted(() => ({
  useEmployeePayrollHistoryQuery: vi.fn(),
}));

vi.mock('../../features/payroll/api/payroll-api', () => ({
  useEmployeePayrollHistoryQuery: mocks.useEmployeePayrollHistoryQuery,
}));

const HISTORY: PayrollEmployeeHistory = {
  employee: {
    id: 7,
    fullName: 'Иванов Иван Иванович',
    position: 'Менеджер',
    departmentId: 3,
    currency: 'RUB',
    status: 'active',
  },
  totalsByCurrency: [{ currency: 'RUB', accrued: asKopecks(1000000), paid: asKopecks(400000), remaining: asKopecks(600000), grossAccrued: asKopecks(1000000), grossPaid: asKopecks(400000), grossRemaining: asKopecks(600000) }],
  items: [
    {
      id: 'accrual-payroll-10',
      date: '2026-01-31',
      type: 'accrual',
      amount: asKopecks(1000000),
      grossAmount: asKopecks(1000000),
      grossPaidAmount: asKopecks(0),
      grossRemainingAmount: asKopecks(1000000),
      currency: 'RUB',
      status: 'partially_paid',
      sourceType: 'payroll',
      sourceLabel: 'Начисление',
      sourceId: 10,
      document: 'Начисление ФОТ за 2026-01',
      periodStart: '2026-01-01',
      periodEnd: '2026-01-31',
      walletId: null,
      transactionId: null,
    },
    {
      id: 'payment-payroll-1',
      date: '2026-01-20',
      type: 'payment',
      amount: asKopecks(400000),
      grossAmount: asKopecks(400000),
      grossPaidAmount: asKopecks(400000),
      grossRemainingAmount: asKopecks(0),
      currency: 'RUB',
      status: 'paid',
      sourceType: 'payroll',
      sourceLabel: 'Начисление',
      sourceId: 10,
      document: 'Выплата по документу: Начисление ФОТ за 2026-01',
      periodStart: '2026-01-01',
      periodEnd: '2026-01-31',
      walletId: 3,
      transactionId: 77,
    },
  ],
  total: 2,
  page: 1,
  perPage: 20,
  pages: 1,
};

describe('PayrollEmployeeHistoryPage', () => {
  beforeEach(() => {
    window.location.hash = '#/payroll/employees/7';
    mocks.useEmployeePayrollHistoryQuery.mockReset();
    mocks.useEmployeePayrollHistoryQuery.mockReturnValue({
      data: HISTORY,
      isLoading: false,
      isError: false,
      isFetching: false,
      error: null,
      refetch: vi.fn(),
    });
  });

  it('renders employee, totals and accrual/payment history', () => {
    renderWithProviders(<PayrollEmployeeHistoryPage />);

    expect(mocks.useEmployeePayrollHistoryQuery).toHaveBeenCalledWith(7, 1, 20, true);
    expect(screen.getByRole('heading', { name: 'Иванов Иван Иванович' })).toBeInTheDocument();
    expect(screen.getByText('Менеджер · active')).toBeInTheDocument();
    expect(screen.getAllByText(/Остаток к выплате/).length).toBeGreaterThan(0);
    expect(screen.getByText('Начисление ФОТ за 2026-01')).toBeInTheDocument();
    expect(screen.getByText('Выплата по документу: Начисление ФОТ за 2026-01')).toBeInTheDocument();
    expect(screen.getAllByText('31.01.2026').length).toBeGreaterThan(0);
    expect(screen.getByText('Частично выплачено')).toBeInTheDocument();
  });
});
