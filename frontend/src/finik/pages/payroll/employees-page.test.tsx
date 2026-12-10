/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '../../../test/render';
import type { Employee } from '../../entities/employee';
import { asKopecks } from '../../shared/lib/money';
import { EmployeesPage } from './employees-page';

const mocks = vi.hoisted(() => ({
  roles: ['admin'] as string[],
  useEmployeesQuery: vi.fn(),
  useAllEmployeesQuery: vi.fn(),
  navigateToEmployee: vi.fn(),
}));

vi.mock('../../app/router', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../../app/router')>();
  return { ...actual, navigateToEmployee: mocks.navigateToEmployee };
});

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
  phone: null,
  email: null,
  birthDate: null,
  managerId: null,
  managerName: null,
  employmentType: null,
  schedule: null,
  probationEndDate: null,
  address: null,
  departmentId: 3,
  departmentName: 'Продажи',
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

const EMPLOYEE_2: Employee = {
  ...EMPLOYEE,
  id: 8,
  fullName: 'Сидоров Сидор Сидорович',
  position: 'Аналитик',
  hireDate: '2025-02-02',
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
    mocks.navigateToEmployee.mockReset();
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

  it('links each row to the employee card and shows the department', () => {
    renderWithProviders(<EmployeesPage />);

    const links = screen.getAllByRole('link', {
      name: 'Открыть карточку сотрудника «Иванов Иван Иванович»',
    });

    expect(links.length).toBeGreaterThan(0);
    expect(links[0]).toHaveAttribute('href', '#/employees/7');
    expect(screen.getAllByText('Продажи').length).toBeGreaterThan(0);
    expect(screen.queryByRole('button', { name: /Действия с сотрудником/ })).toBeNull();
  });

  it('opens the employee card when a row cell is clicked', () => {
    renderWithProviders(<EmployeesPage />);

    fireEvent.click(screen.getAllByText('01.01.2025')[0]);

    expect(mocks.navigateToEmployee).toHaveBeenCalledWith(7);
  });

  it('opens the clicked row, not the last row', () => {
    mocks.useEmployeesQuery.mockReturnValue({
      ...queryResult(),
      data: {
        items: [EMPLOYEE, EMPLOYEE_2],
        total: 2,
        page: 1,
        perPage: 20,
        pages: 1,
      },
    });

    renderWithProviders(<EmployeesPage />);

    fireEvent.click(screen.getAllByText('02.02.2025')[0]);

    expect(mocks.navigateToEmployee).toHaveBeenCalledWith(8);
    expect(mocks.navigateToEmployee).not.toHaveBeenCalledWith(7);
  });
});
