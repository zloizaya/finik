/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../test/render';
import type { Employee } from '../../entities/employee';
import { asKopecks } from '../../shared/lib/money';
import { EmployeesPage } from './employees-page';

const mocks = vi.hoisted(() => ({
  roles: ['admin'] as string[],
  useEmployeesQuery: vi.fn(),
  useAllEmployeesQuery: vi.fn(),
}));

vi.mock('../../features/auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { roles: string[] }) => unknown) => selector(mocks),
}));

vi.mock('../../features/payroll/api/payroll-api', () => ({
  useEmployeesQuery: mocks.useEmployeesQuery,
  useAllEmployeesQuery: mocks.useAllEmployeesQuery,
  useDeleteEmployeeMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
  useTerminateEmployeeMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
}));

vi.mock('../../features/payroll/ui/employee-form-modal', () => ({
  EmployeeFormModal: () => null,
}));

const EMPLOYEE: Employee = {
  id: 7,
  fullName: 'Иванов Иван Иванович',
  position: 'Менеджер',
  hireDate: '2025-01-01',
  terminationDate: null,
  salary: asKopecks(1000000),
  currency: 'RUB',
  paymentDay: 10,
  status: 'active',
  createdAt: '2025-01-01T00:00:00+00:00',
  updatedAt: null,
  userId: 2,
  userName: 'Петров Пётр Петрович',
  userEmail: 'petrov@example.com',
};

function queryResult() {
  return {
    data: { items: [EMPLOYEE], total: 1, page: 1, perPage: 20, pages: 1 },
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn(),
  };
}

describe('EmployeesPage user column', () => {
  beforeEach(() => {
    mocks.roles = ['admin'];
    window.location.hash = '';
    mocks.useEmployeesQuery.mockReset();
    mocks.useAllEmployeesQuery.mockReset();
    mocks.useEmployeesQuery.mockReturnValue(queryResult());
    mocks.useAllEmployeesQuery.mockReturnValue({ ...queryResult(), data: [EMPLOYEE] });
  });

  it('shows the mapped user to admin', () => {
    renderWithProviders(<EmployeesPage />);

    expect(screen.getAllByText('Пользователь').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Петров Пётр Петрович').length).toBeGreaterThan(0);
  });

  it('hides the user column from non-admin', () => {
    mocks.roles = ['accountant'];

    renderWithProviders(<EmployeesPage />);

    expect(screen.queryByText('Пользователь')).toBeNull();
    expect(screen.queryByText('Петров Пётр Петрович')).toBeNull();
  });
});
