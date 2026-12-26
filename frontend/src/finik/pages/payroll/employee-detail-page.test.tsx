/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../test/render';
import type { Employee } from '../../entities/employee';
import { asKopecks } from '../../shared/lib/money';
import { EmployeeDetailPage } from './employee-detail-page';

const mocks = vi.hoisted(() => ({
  roles: ['admin'] as string[],
  permissions: [] as string[],
  useEmployeeQuery: vi.fn(),
  useEmployeeContractsQuery: vi.fn(),
  useAuditLogsQuery: vi.fn(),
  useAbsencesQuery: vi.fn(),
}));

vi.mock('../../features/auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { roles: string[]; permissions: string[] }) => unknown) =>
    selector({ roles: mocks.roles, permissions: mocks.permissions }),
}));

vi.mock('../../features/payroll/api/payroll-api', () => ({
  useEmployeeQuery: mocks.useEmployeeQuery,
  useDeleteEmployeeMutation: () => ({ mutate: vi.fn(), isPending: false }),
  useTerminateEmployeeMutation: () => ({ mutate: vi.fn(), isPending: false }),
}));

vi.mock('../../features/audit/api/audit-api', () => ({
  useAuditLogsQuery: mocks.useAuditLogsQuery,
}));

vi.mock('../../features/payroll/ui/sick-leaves-panel', () => ({
  SickLeavesPanel: ({ employeeId }: { employeeId: number }) => (
    <div data-qa="employee-sick-leaves-panel">Больничные сотрудника #{employeeId}</div>
  ),
}));

vi.mock('../../features/absences/api/absences-api', () => ({
  useAbsencesQuery: mocks.useAbsencesQuery,
}));

vi.mock('../../features/employee/api/employee-hr-api', () => ({
  useEmployeeContractsQuery: mocks.useEmployeeContractsQuery,
  useEmployeeDocumentsQuery: () => ({ data: [], isLoading: false, isError: false, refetch: vi.fn() }),
  useDocumentKindsQuery: () => ({ data: [], isLoading: false, isError: false, refetch: vi.fn() }),
  useEmployeeOrdersQuery: () => ({ data: [], isLoading: false, isError: false, refetch: vi.fn() }),
  useEmployeeHistoryQuery: () => ({ data: [], isLoading: false, isError: false, refetch: vi.fn() }),
  useEmployeeProfileQuery: () => ({ data: null, isLoading: false, isError: false, refetch: vi.fn() }),
}));

vi.mock('../../features/payroll/ui/employee-form-modal', () => ({
  EmployeeFormModal: () => null,
}));

vi.mock('../../shared/lib/toasts', () => ({
  notifyError: vi.fn(),
  notifySuccess: vi.fn(),
}));

const EMPLOYEE: Employee = {
  id: 7,
  fullName: 'Иванов Иван Иванович',
  position: 'Менеджер',
  phone: '+79991234567',
  email: 'ivanov@example.com',
  birthDate: '1990-05-01',
  managerId: 9,
  managerName: 'Петров Пётр Петрович',
  employmentType: 'full-time',
  schedule: '5/2',
  probationEndDate: '2026-01-31',
  address: 'Москва, ул. Тверская, 1',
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
  userId: null,
  userName: null,
  userEmail: null,
};

function employeeQuery(data: Employee) {
  return {
    data,
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn(),
  };
}

function auditQuery(items: unknown[] = []) {
  return {
    data: { items, total: items.length, page: 1, perPage: 10, pages: 1 },
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn(),
  };
}

describe('EmployeeDetailPage', () => {
  beforeEach(() => {
    mocks.roles = ['admin'];
    mocks.permissions = [];
    window.location.hash = '#/employees/7';
    mocks.useEmployeeQuery.mockReset();
    mocks.useEmployeeContractsQuery.mockReset();
    mocks.useAuditLogsQuery.mockReset();
    mocks.useAbsencesQuery.mockReset();
    mocks.useEmployeeQuery.mockReturnValue(employeeQuery(EMPLOYEE));
    mocks.useEmployeeContractsQuery.mockReturnValue({ data: [], isLoading: false, isError: false, isFetching: false, error: null, refetch: vi.fn() });
    mocks.useAuditLogsQuery.mockReturnValue(auditQuery());
    mocks.useAbsencesQuery.mockReturnValue({
      data: [],
      isLoading: false,
      isError: false,
      isFetching: false,
      error: null,
      refetch: vi.fn(),
    });
  });

  it('shows personal, work and payroll sections and sets the page title', async () => {
    renderWithProviders(<EmployeeDetailPage />);

    expect(screen.getByRole('heading', { name: 'Иванов Иван Иванович' })).toBeInTheDocument();
    expect(screen.getByText('Менеджер · Продажи')).toBeInTheDocument();
    expect(screen.getByText('+79991234567')).toBeInTheDocument();
    expect(screen.getByText('ivanov@example.com')).toBeInTheDocument();
    expect(screen.getByText('Петров Пётр Петрович')).toBeInTheDocument();
    expect(screen.getByText('Раз в месяц')).toBeInTheDocument();
    expect(screen.getAllByText(/10.000,00/).length).toBeGreaterThan(0);
    expect(screen.getByText(/карточка сотрудника/)).toBeInTheDocument();
    expect(screen.getByText('Изменений пока нет')).toBeInTheDocument();

    await waitFor(() => {
      expect(document.title).toBe('Иванов Иван Иванович — Finik');
    });
  });

  it('shows muted dashes for missing optional fields', () => {
    mocks.useEmployeeQuery.mockReturnValue(
      employeeQuery({
        ...EMPLOYEE,
        phone: null,
        email: null,
        birthDate: null,
        managerId: null,
        managerName: null,
        employmentType: null,
        schedule: null,
        probationEndDate: null,
        address: null,
        departmentName: null,
      }),
    );

    renderWithProviders(<EmployeeDetailPage />);

    expect(screen.getAllByText('—').length).toBeGreaterThan(0);
  });

  it('shows the termination date and hides the terminate action for a terminated employee', () => {
    mocks.useEmployeeQuery.mockReturnValue(
      employeeQuery({
        ...EMPLOYEE,
        status: 'terminated',
        terminationDate: '2026-06-30',
      }),
    );

    renderWithProviders(<EmployeeDetailPage />);

    expect(screen.getAllByText(/Уволен 30.06.2026/).length).toBeGreaterThan(0);
    expect(screen.queryByRole('button', { name: 'Уволить' })).toBeNull();
  });

  it('gates audit history by admin and does not request it for other roles', () => {
    mocks.roles = ['accountant'];

    renderWithProviders(<EmployeeDetailPage />);

    expect(mocks.useAuditLogsQuery).toHaveBeenCalledWith(
      { entityType: 'employee', entityId: '7', perPage: 10 },
      false,
    );
    expect(screen.getByText('История изменений доступна только администратору.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Изменить' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Уволить' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Действия с сотрудником' })).toBeDisabled();
  });

  it('requests employee audit history for admin', () => {
    renderWithProviders(<EmployeeDetailPage />);

    expect(mocks.useAuditLogsQuery).toHaveBeenCalledWith(
      { entityType: 'employee', entityId: '7', perPage: 10 },
      true,
    );
  });

  it('links to payroll filtered by employee and shows absences tab on demand', () => {
    mocks.useAbsencesQuery.mockReturnValue({
      data: [
        {
          id: 3,
          employeeId: 7,
          employeeName: 'Иванов Иван Иванович',
          typeId: 1,
          typeName: 'Отпуск',
          color: '#4CAF50',
          startDate: '2026-12-01',
          endDate: '2026-12-05',
          comment: 'Плановый',
          createdByUserId: null,
          createdByName: null,
          createdAt: '2026-11-01 10:00:00',
          updatedAt: null,
          deletedAt: null,
        },
      ],
      isLoading: false,
      isError: false,
      isFetching: false,
      error: null,
      refetch: vi.fn(),
    });

    renderWithProviders(<EmployeeDetailPage />);

    const payrollLink = screen.getByRole('link', { name: 'Начисления сотрудника' });
    expect(payrollLink).toHaveAttribute('href', '#/payroll?employeeId=7');

    fireEvent.click(screen.getByRole('tab', { name: 'Отсутствия' }));

    expect(mocks.useAbsencesQuery).toHaveBeenCalledWith({ employeeId: 7 }, true);
    expect(screen.getByText('Отпуск')).toBeInTheDocument();
    expect(screen.getByText(/01\.12\.2026 — 05\.12\.2026/)).toBeInTheDocument();
    expect(screen.getByText('Плановый')).toBeInTheDocument();
  });

  it('shows the sick leaves tab only with payroll/sick-leave read permission', () => {
    mocks.roles = ['accountant'];
    mocks.permissions = [];

    const { unmount } = renderWithProviders(<EmployeeDetailPage />);
    expect(screen.queryByRole('tab', { name: 'Больничные' })).toBeNull();
    unmount();

    mocks.permissions = ['payroll/sick-leave/index'];
    renderWithProviders(<EmployeeDetailPage />);
    fireEvent.click(screen.getByRole('tab', { name: 'Больничные' }));
    expect(screen.getByText('Больничные сотрудника #7')).toBeInTheDocument();
  });

  it('renders audit records for admin', () => {
    mocks.useAuditLogsQuery.mockReturnValue(
      auditQuery([
        {
          id: 1,
          entityType: 'employee',
          entityId: '7',
          action: 'update',
          userId: null,
          userName: null,
          changes: { phone: { old: null, new: '+79991234567' } },
          createdAt: '2026-12-10 10:00:00',
        },
      ]),
    );

    renderWithProviders(<EmployeeDetailPage />);

    expect(screen.getByText('Изменение')).toBeInTheDocument();
    expect(screen.getByText(/Поле «Телефон»/)).toBeInTheDocument();
    expect(screen.getByText('Система')).toBeInTheDocument();
  });
});
