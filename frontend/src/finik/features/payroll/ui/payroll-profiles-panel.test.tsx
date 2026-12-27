/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.setConfig({ testTimeout: 15000 });
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { PayrollProfile } from '../../../entities/payroll';
import { asKopecks } from '../../../shared/lib/money';
import { PayrollProfilesPanel } from './payroll-profiles-panel';

const mocks = vi.hoisted(() => ({
  roles: ['admin'] as string[],
  permissions: [] as string[],
  useAllEmployeesQuery: vi.fn(),
  usePayrollProfileQuery: vi.fn(),
  usePayrollPoliciesQuery: vi.fn(),
  updateMutate: vi.fn(),
}));

vi.mock('../../auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { roles: string[]; permissions: string[] }) => unknown) =>
    selector({ roles: mocks.roles, permissions: mocks.permissions }),
}));

vi.mock('../api/payroll-api', () => ({
  useAllEmployeesQuery: mocks.useAllEmployeesQuery,
  usePayrollProfileQuery: mocks.usePayrollProfileQuery,
  usePayrollPoliciesQuery: mocks.usePayrollPoliciesQuery,
  useUpdatePayrollProfileMutation: () => ({ mutateAsync: mocks.updateMutate, isPending: false }),
}));

const EMPLOYEE = {
  id: 7,
  fullName: 'Иванов Иван Иванович',
  position: 'Менеджер по продажам',
};

const PROFILE: PayrollProfile = {
  employeeId: 7,
  employeeName: EMPLOYEE.fullName,
  isDefault: false,
  taxResidency: 'resident',
  insuranceExperienceMonths: 27,
  districtCoefficientBps: 11000,
  contributionTariffCode: 'default',
  monthlyNdflDeduction: asKopecks(140000),
  regionalMrotKopecks: null,
  dealKpiRateBps: 0,
  createdAt: '2026-01-01T00:00:00+00:00',
  updatedAt: '2026-02-01T00:00:00+00:00',
};

function queryResult<T>(data: T) {
  return {
    data,
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn(),
  };
}

describe('PayrollProfilesPanel', () => {
  beforeEach(() => {
    mocks.roles = ['admin'];
    mocks.permissions = [];
    window.localStorage.clear();
    window.history.replaceState(null, '', '#/payroll');
    mocks.useAllEmployeesQuery.mockReset();
    mocks.usePayrollProfileQuery.mockReset();
    mocks.usePayrollPoliciesQuery.mockReset();
    mocks.updateMutate.mockReset();
    mocks.useAllEmployeesQuery.mockReturnValue(queryResult([EMPLOYEE]));
    mocks.usePayrollProfileQuery.mockReturnValue(queryResult(PROFILE));
    mocks.usePayrollPoliciesQuery.mockReturnValue(
      queryResult([
        {
          id: 1,
          name: 'Политика 2026',
          effectiveFrom: '2026-01-01',
          status: 'active',
          config: {
            ndflBrackets: [{ upToKopecks: null, rateBps: 1300 }],
            contributionBaseLimitKopecks: 222500000,
            contributionTariffs: [{ code: 'default', withinLimitBps: 3000, aboveLimitBps: 1510 }],
          },
          createdAt: '',
          updatedAt: null,
        },
      ]),
    );
    mocks.updateMutate.mockResolvedValue(PROFILE);
  });

  it('shows an empty state when no employee is selected', () => {
    renderWithProviders(<PayrollProfilesPanel />);

    expect(screen.getByText('Сотрудник не выбран')).toBeInTheDocument();
    expect(mocks.usePayrollProfileQuery).toHaveBeenCalledWith(null);
  });

  it('renders grouped sections, years/months experience and coefficient 1.0 format', () => {
    window.localStorage.setItem('payroll.profiles.employeeId', '7');
    renderWithProviders(<PayrollProfilesPanel />);

    expect(screen.getAllByText('Налоговый статус').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Взносы и тарифы').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Районные коэффициенты и МРОТ').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Вычеты').length).toBeGreaterThan(0);
    expect(screen.getByLabelText('Страховой стаж: лет')).toHaveValue('2');
    expect(screen.getByLabelText('Страховой стаж: месяцев')).toHaveValue('3');
    expect(screen.getByLabelText('Районный коэффициент')).toHaveValue('1.1');
    expect(screen.getByLabelText('Ежемесячный вычет по НДФЛ')).toHaveValue('1400,00');
    expect(screen.getByRole('button', { name: /Сохранить профиль/ })).toBeDisabled();
    expect(screen.getByText(/Множитель: 1\.0 — без коэффициента, 1\.15 — \+15 %/)).toBeInTheDocument();
  });

  it('validates coefficient on blur, tracks dirty state and saves normalized bps', async () => {
    window.localStorage.setItem('payroll.profiles.employeeId', '7');
    renderWithProviders(<PayrollProfilesPanel />);

    const coefficient = screen.getByLabelText('Районный коэффициент');
    fireEvent.change(coefficient, { target: { value: 'abc' } });
    fireEvent.blur(coefficient);
    expect(screen.getByText(/Введите коэффициент, например 1\.0 или 1\.15/)).toBeInTheDocument();
    expect(screen.getByText('Есть несохранённые изменения')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Сохранить профиль/ })).toBeDisabled();

    fireEvent.change(coefficient, { target: { value: '1.15' } });
    fireEvent.blur(coefficient);
    await waitFor(() => {
      expect(screen.queryByText(/Введите коэффициент, например/)).toBeNull();
    });
    const save = screen.getByRole('button', { name: /Сохранить профиль/ });
    expect(save).toBeEnabled();
    fireEvent.click(save);

    await waitFor(() => {
      expect(mocks.updateMutate).toHaveBeenCalledTimes(1);
    });
    expect(mocks.updateMutate).toHaveBeenCalledWith({
      employeeId: 7,
      payload: expect.objectContaining({
        taxResidency: 'resident',
        insuranceExperienceMonths: 27,
        districtCoefficientBps: 11500,
        contributionTariffCode: 'default',
        monthlyNdflDeduction: 140000,
      }),
    });
    await waitFor(() => {
      expect(screen.getByText(/Сохранено в \d{2}:\d{2}/)).toBeInTheDocument();
    });
  });

  it('offers policy tariffs reference in the tariff select', async () => {
    window.localStorage.setItem('payroll.profiles.employeeId', '7');
    renderWithProviders(<PayrollProfilesPanel />);

    const tariffRoot = document.querySelector('[data-qa="payroll-profile-tariff"]');
    expect(tariffRoot).not.toBeNull();
    const tariffTrigger = tariffRoot?.querySelector('button') ?? tariffRoot;
    fireEvent.click(tariffTrigger as Element);
    await waitFor(() => {
      expect(document.querySelector('[role="listbox"]')?.textContent).toContain(
        'default · 30% в пределах базы / 15,10% сверх',
      );
    });
  });

  it('shows read-only fields with reason for users without update permission', () => {
    mocks.roles = ['accountant'];
    mocks.permissions = ['payroll/profile/view'];
    window.localStorage.setItem('payroll.profiles.employeeId', '7');
    renderWithProviders(<PayrollProfilesPanel />);

    expect(screen.getAllByText(/Режим только чтения/).length).toBeGreaterThan(0);
    expect(screen.getByLabelText('Районный коэффициент')).toBeDisabled();
    expect(screen.getByRole('button', { name: /Сохранить профиль/ })).toBeDisabled();
  });
  it('saves deal KPI percent as basis points', async () => {
    window.localStorage.setItem('payroll.profiles.employeeId', '7');
    mocks.updateMutate.mockResolvedValue({ ...PROFILE, dealKpiRateBps: 750 });
    renderWithProviders(<PayrollProfilesPanel />);

    const kpiInput = screen.getByLabelText('Процент от сделок, %');
    expect(screen.getByText('Процент от сделок, %')).toBeInTheDocument();
    fireEvent.change(kpiInput, { target: { value: '7,5' } });
    fireEvent.click(screen.getByRole('button', { name: /Сохранить профиль/i }));

    await waitFor(() => {
      expect(mocks.updateMutate).toHaveBeenCalledWith(
        expect.objectContaining({
          employeeId: 7,
          payload: expect.objectContaining({ dealKpiRateBps: 750 }),
        }),
      );
    });
  });

});
