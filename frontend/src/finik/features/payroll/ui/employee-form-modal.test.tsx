/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { Employee } from '../../../entities/employee';
import { asKopecks } from '../../../shared/lib/money';
import type { User } from '../../../entities/user';
import { EmployeeFormModal } from './employee-form-modal';

const mocks = vi.hoisted(() => ({
  roles: ['admin'] as string[],
  useUsersQuery: vi.fn(),
  useAllEmployeesQuery: vi.fn(),
  useEmployeeContractsQuery: vi.fn(),
  updateUser: vi.fn(),
  createEmployee: vi.fn(),
  updateEmployee: vi.fn(),
  useSettingsQuery: vi.fn(),
  notifySuccess: vi.fn(),
  notifyError: vi.fn(),
}));

vi.mock('../../auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { roles: string[] }) => unknown) => selector(mocks),
}));

vi.mock('../../auth/api/auth-api', () => ({
  useUsersQuery: mocks.useUsersQuery,
}));

vi.mock('../api/payroll-api', () => ({
  useCreateEmployeeMutation: () => ({ mutateAsync: mocks.createEmployee, isPending: false }),
  useUpdateEmployeeMutation: () => ({ mutateAsync: mocks.updateEmployee, isPending: false }),
  useRecalculatePayrollMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
  useUpdateEmployeeUserMutation: () => ({
    mutateAsync: mocks.updateUser,
    isPending: false,
  }),
  useAllEmployeesQuery: mocks.useAllEmployeesQuery,
}));

vi.mock('../../employee/api/employee-hr-api', () => ({
  useEmployeeContractsQuery: mocks.useEmployeeContractsQuery,
}));

vi.mock('../../settings/api/settings-api', () => ({
  useSettingsQuery: mocks.useSettingsQuery,
}));

vi.mock('../../../shared/lib/toasts', () => ({
  notifySuccess: mocks.notifySuccess,
  notifyError: mocks.notifyError,
}));

vi.mock('../../users/ui/user-view-modal', () => ({
  UserViewModal: ({ open, user }: { open: boolean; user: User | null }) =>
    open ? <div data-qa="user-view-modal-mock">{user?.email}</div> : null,
}));

const USERS: User[] = [
  {
    userId: '1',
    email: 'free@example.com',
    firstName: 'Иван',
    lastName: 'Свободный',
    middleName: null,
    phone: null,
    roles: [],
  },
  {
    userId: '2',
    email: 'mapped@example.com',
    firstName: 'Пётр',
    lastName: 'Занятый',
    middleName: null,
    phone: null,
    roles: [],
  },
];

function employee(overrides: Partial<Employee> = {}): Employee {
  return {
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
    departmentId: null,
    departmentName: null,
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
    ...overrides,
  };
}

function queryResult<T>(data: T) {
  return { data, isLoading: false, isError: false, isFetching: false, error: null };
}

async function chooseSelectOption(qa: string, optionName: string): Promise<void> {
  const root = document.querySelector<HTMLElement>(`[data-qa="${qa}"]`);
  expect(root).not.toBeNull();
  fireEvent.click(root?.querySelector('button') ?? (root as HTMLElement));

  let option: HTMLElement | undefined;
  await waitFor(() => {
    const listboxes = Array.from(document.querySelectorAll<HTMLElement>('[role="listbox"]'));
    const listbox = listboxes[listboxes.length - 1];
    option = Array.from(listbox?.querySelectorAll<HTMLElement>('[role="option"]') ?? []).find(
      (node) => node.textContent?.includes(optionName),
    );
    expect(option).toBeDefined();
  });

  fireEvent.click(option as HTMLElement);
}

describe('EmployeeFormModal user mapping', () => {
  beforeEach(() => {
    mocks.roles = ['admin'];
    mocks.useUsersQuery.mockReset();
    mocks.useAllEmployeesQuery.mockReset();
    mocks.useEmployeeContractsQuery.mockReset();
    mocks.updateUser.mockReset();
    mocks.createEmployee.mockReset();
    mocks.updateEmployee.mockReset();
    mocks.useSettingsQuery.mockReset();
    mocks.notifySuccess.mockReset();
    mocks.notifyError.mockReset();
    mocks.useSettingsQuery.mockReturnValue(queryResult([]));
    mocks.useUsersQuery.mockReturnValue(queryResult(USERS));
    mocks.useAllEmployeesQuery.mockReturnValue(
      queryResult([employee({ id: 8, userId: 2, userName: 'Занятый Пётр' })]),
    );
    mocks.useEmployeeContractsQuery.mockReturnValue(queryResult([]));
  });

  it('warns when the active main contract salary differs from the employee card', () => {
    mocks.useEmployeeContractsQuery.mockReturnValue(
      queryResult([
        {
          id: 1,
          employeeId: 7,
          number: 'ТД-001',
          type: 'main',
          typeLabel: 'Основной',
          signedAt: null,
          startDate: '2025-01-01',
          endDate: null,
          position: 'Менеджер',
          salaryKopecks: 1200000,
          probationMonths: 0,
          status: 'active',
          statusLabel: 'Действует',
          terminationDate: null,
          terminationReason: null,
          orderId: null,
        },
      ]),
    );

    renderWithProviders(
      <EmployeeFormModal open employee={employee()} onClose={vi.fn()} />,
    );

    expect(screen.getByText('Оклад в карточке отличается от основного договора')).toBeInTheDocument();
    expect(screen.getByText(/Сейчас для расчёта ФОТ используется оклад основного договора/)).toBeInTheDocument();
  });

  it('renders employee form as right-side offcanvas', () => {
    renderWithProviders(
      <EmployeeFormModal open employee={employee()} onClose={vi.fn()} />,
    );

    const dialog = screen.getByRole('dialog', { name: 'Иванов Иван Иванович' });
    expect(dialog).toHaveAttribute('data-variant', 'offcanvas');
    expect(dialog).toHaveAttribute('data-placement', 'right');
    expect(dialog).toHaveAttribute('data-qa', 'employee-form-dialog');
    expect(dialog).toHaveAttribute('aria-modal', 'true');
    expect(screen.getByRole('button', { name: 'Сохранить' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Отмена' })).toBeInTheDocument();
  });

  it('assigns a user from the admin-only select', async () => {
    mocks.updateUser.mockResolvedValue(employee({ userId: 1, userName: 'Свободный Иван' }));

    renderWithProviders(
      <EmployeeFormModal open employee={employee()} onClose={vi.fn()} />,
    );

    fireEvent.click(screen.getByRole('button', { name: 'Привязать сотрудника' }));
    await chooseSelectOption('employee-user-select', 'Свободный Иван');

    await waitFor(() => {
      expect(mocks.updateUser).toHaveBeenCalledWith({ id: 7, userId: 1 });
    });
    expect(mocks.notifySuccess).toHaveBeenCalledWith('Пользователь привязан', 'Иванов Иван Иванович');
  });

  it('shows the mapped user, opens the profile and unassigns', async () => {
    mocks.updateUser.mockResolvedValue(employee({ userId: null }));

    renderWithProviders(
      <EmployeeFormModal
        open
        employee={employee({ userId: 2, userName: 'Занятый Пётр', userEmail: 'mapped@example.com' })}
        onClose={vi.fn()}
      />,
    );

    expect(screen.getByText('Занятый Пётр')).toBeInTheDocument();
    expect(screen.getByText('mapped@example.com')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Открыть профиль' }));
    expect(document.querySelector('[data-qa="user-view-modal-mock"]')?.textContent).toBe(
      'mapped@example.com',
    );

    fireEvent.click(screen.getByRole('button', { name: 'Отвязать' }));
    await waitFor(() => {
      expect(mocks.updateUser).toHaveBeenCalledWith({ id: 7, userId: null });
    });
  });

  it('rejects assignment for a terminated employee but allows unassigning', () => {
    renderWithProviders(
      <EmployeeFormModal
        open
        employee={employee({
          status: 'terminated',
          terminationDate: '2026-06-30',
          userId: 2,
          userName: 'Занятый Пётр',
          userEmail: 'mapped@example.com',
        })}
        onClose={vi.fn()}
      />,
    );

    expect(screen.queryByRole('button', { name: 'Привязать сотрудника' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Изменить привязку' })).toBeNull();
    expect(screen.getByRole('button', { name: 'Отвязать' })).toBeInTheDocument();
    expect(screen.getByText(/Сотрудник уволен/)).toBeInTheDocument();
  });

  it('shows validation errors under optional fields', async () => {
    renderWithProviders(
      <EmployeeFormModal open employee={employee()} onClose={vi.fn()} />,
    );

    const phone = document.querySelector<HTMLInputElement>('[data-qa="employee-phone-input"] input');
    const email = document.querySelector<HTMLInputElement>('[data-qa="employee-email-input"] input');
    expect(phone).not.toBeNull();
    expect(email).not.toBeNull();

    fireEvent.change(phone as HTMLInputElement, { target: { value: '8 999 123-45-67' } });
    fireEvent.change(email as HTMLInputElement, { target: { value: 'not-an-email' } });
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));

    await waitFor(() => {
      expect(screen.getByText('Телефон в формате +7XXXXXXXXXX')).toBeInTheDocument();
      expect(screen.getByText('Некорректный email')).toBeInTheDocument();
    });
  });

  it('hides the mapping and does not query users for non-admin or create mode', () => {
    mocks.roles = ['manager'];

    const { rerender } = renderWithProviders(
      <EmployeeFormModal open employee={employee()} onClose={vi.fn()} />,
    );

    expect(screen.queryByText('Доступ в систему')).toBeNull();
    expect(mocks.useUsersQuery).toHaveBeenLastCalledWith(false);

    mocks.roles = ['admin'];
    rerender(<EmployeeFormModal open employee={null} onClose={vi.fn()} />);

    expect(screen.queryByText('Доступ в систему')).toBeNull();
    expect(mocks.useUsersQuery).toHaveBeenLastCalledWith(false);
  });
  it('prefills new employee payroll defaults from settings and submits them', async () => {
    mocks.useSettingsQuery.mockReturnValue(
      queryResult([
        { key: 'payroll.default_ndfl_payer', value: 'employee', label: '', type: 'string', default: 'company' },
        { key: 'payroll.default_payout_frequency', value: 'twice_monthly', label: '', type: 'string', default: 'monthly' },
        { key: 'payroll.default_payment_day', value: 12, label: '', type: 'int', default: 10 },
        { key: 'payroll.default_payment_day_2', value: 26, label: '', type: 'int', default: 25 },
      ]),
    );
    mocks.createEmployee.mockResolvedValue(employee({ id: 99 }));

    renderWithProviders(<EmployeeFormModal open employee={null} onClose={vi.fn()} />);

    await waitFor(() => {
      const day = document.querySelector<HTMLInputElement>('[data-qa="employee-payment-day-input"] input');
      const day2 = document.querySelector<HTMLInputElement>('[data-qa="employee-payment-day2-input"] input');
      expect(day?.value).toBe('12');
      expect(day2?.value).toBe('26');
    });

    const name = document.querySelector<HTMLInputElement>('[data-qa="employee-name-input"] input');
    const position = document.querySelector<HTMLInputElement>('[data-qa="employee-position-input"] input');
    const salary = document.querySelector<HTMLInputElement>('[data-qa="employee-salary-input"] input');
    fireEvent.change(name as HTMLInputElement, { target: { value: 'Новый Сотрудник' } });
    fireEvent.change(position as HTMLInputElement, { target: { value: 'Специалист' } });
    fireEvent.change(salary as HTMLInputElement, { target: { value: '150 000' } });
    fireEvent.click(screen.getByRole('button', { name: 'Добавить' }));

    await waitFor(() => {
      expect(mocks.createEmployee).toHaveBeenCalledTimes(1);
    });
    expect(mocks.createEmployee.mock.calls[0][0]).toMatchObject({
      ndflPayer: 'employee',
      payoutFrequency: 'twice_monthly',
      paymentDay: 12,
      paymentDay2: 26,
      paymentWeekday: null,
    });
  });

  it('keeps employee payroll settings when editing despite different global defaults', async () => {
    mocks.useSettingsQuery.mockReturnValue(
      queryResult([
        { key: 'payroll.default_ndfl_payer', value: 'employee', label: '', type: 'string', default: 'company' },
        { key: 'payroll.default_payout_frequency', value: 'twice_monthly', label: '', type: 'string', default: 'monthly' },
        { key: 'payroll.default_payment_day', value: 12, label: '', type: 'int', default: 10 },
      ]),
    );
    mocks.updateEmployee.mockResolvedValue(employee({ id: 7 }));
    const current = employee({
      ndflPayer: 'company',
      payoutFrequency: 'monthly',
      paymentDay: 10,
    });

    renderWithProviders(<EmployeeFormModal open employee={current} onClose={vi.fn()} />);

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));
    await waitFor(() => {
      expect(mocks.updateEmployee).toHaveBeenCalledTimes(1);
    });
    expect(mocks.updateEmployee.mock.calls[0][0]).toMatchObject({
      id: 7,
      payload: {
        ndflPayer: 'company',
        payoutFrequency: 'monthly',
        paymentDay: 10,
      },
    });
  });
});
