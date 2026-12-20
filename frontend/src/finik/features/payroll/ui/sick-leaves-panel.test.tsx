/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { SickLeave } from '../../../entities/payroll';
import { asKopecks } from '../../../shared/lib/money';
import { SickLeaveBreakdownSummary, SickLeavesPanel } from './sick-leaves-panel';

const mocks = vi.hoisted(() => ({
  roles: ['admin'] as string[],
  permissions: [] as string[],
  usePayrollSickLeavesQuery: vi.fn(),
  useAllEmployeesQuery: vi.fn(),
  useApproveSickLeaveMutation: vi.fn(),
  useCancelSickLeaveMutation: vi.fn(),
  useDeleteSickLeaveMutation: vi.fn(),
  useCreateSickLeaveMutation: vi.fn(),
  useUpdateSickLeaveMutation: vi.fn(),
  usePreviewSickLeaveMutation: vi.fn(),
}));

vi.mock('../../auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { roles: string[]; permissions: string[] }) => unknown) =>
    selector({ roles: mocks.roles, permissions: mocks.permissions }),
}));

vi.mock('../api/payroll-api', () => ({
  usePayrollSickLeavesQuery: mocks.usePayrollSickLeavesQuery,
  useAllEmployeesQuery: mocks.useAllEmployeesQuery,
  useApproveSickLeaveMutation: mocks.useApproveSickLeaveMutation,
  useCancelSickLeaveMutation: mocks.useCancelSickLeaveMutation,
  useDeleteSickLeaveMutation: mocks.useDeleteSickLeaveMutation,
  useCreateSickLeaveMutation: mocks.useCreateSickLeaveMutation,
  useUpdateSickLeaveMutation: mocks.useUpdateSickLeaveMutation,
  usePreviewSickLeaveMutation: mocks.usePreviewSickLeaveMutation,
}));

const SICK_LEAVE: SickLeave = {
  id: 4,
  employeeId: 7,
  employeeName: 'Иванов Иван Иванович',
  certificateNumber: 'ЭЛН-000123',
  issueDate: '2026-04-01',
  startDate: '2026-04-01',
  endDate: '2026-04-10',
  cause: 'general_illness',
  causeLabel: 'Общее заболевание',
  status: 'draft',
  statusLabel: 'Черновик',
  manualEarningsYear1Kopecks: asKopecks(36500000),
  manualEarningsYear2Kopecks: asKopecks(36500000),
  insuranceExperienceMonthsOverride: 120,
  referenceYear1: 2024,
  referenceYear2: 2025,
  policyId: 1,
  breakdown: {
    days: { totalCalendarDays: 10, employerDays: 3, sfrDays: 7 },
    daily: { baseKopecks: 100000, rateBps: 10000, benefitKopecks: 100000, mrotApplied: false },
    months: [
      {
        month: '2026-04',
        startDate: '2026-04-01',
        endDate: '2026-04-10',
        calendarDays: 10,
        employerDays: 3,
        sfrDays: 7,
        employerAmount: 300000,
        sfrAmount: 700000,
        totalAmount: 1000000,
      },
    ],
    warnings: ['manual_earnings_year_2024_used'],
  },
  employerAmount: asKopecks(300000),
  sfrAmount: asKopecks(700000),
  grossAmount: asKopecks(1000000),
  ndfl: asKopecks(130000),
  ndflEmployer: asKopecks(39000),
  ndflSfr: asKopecks(91000),
  contributions: asKopecks(90000),
  netAmount: asKopecks(261000),
  netSfrAmount: asKopecks(609000),
  totalNetAmount: asKopecks(870000),
  warnings: ['manual_earnings_year_2024_used'],
  createdByUserId: 1,
  createdAt: '2026-04-01T00:00:00+00:00',
  updatedAt: null,
};

function queryResult() {
  return {
    data: { items: [SICK_LEAVE], total: 1, page: 1, perPage: 20, pages: 1 },
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn(),
  };
}

function mutation() {
  return { mutateAsync: vi.fn(), isPending: false };
}

describe('SickLeavesPanel', () => {
  beforeEach(() => {
    mocks.roles = ['admin'];
    mocks.permissions = [];
    mocks.usePayrollSickLeavesQuery.mockReset();
    mocks.useAllEmployeesQuery.mockReset();
    mocks.useApproveSickLeaveMutation.mockReset();
    mocks.useCancelSickLeaveMutation.mockReset();
    mocks.useDeleteSickLeaveMutation.mockReset();
    mocks.useCreateSickLeaveMutation.mockReset();
    mocks.useUpdateSickLeaveMutation.mockReset();
    mocks.usePreviewSickLeaveMutation.mockReset();
    mocks.usePayrollSickLeavesQuery.mockReturnValue(queryResult());
    mocks.useAllEmployeesQuery.mockReturnValue({
      ...queryResult(),
      data: [{ id: 7, fullName: 'Иванов Иван Иванович', position: 'Менеджер', status: 'active' }],
    });
    mocks.useApproveSickLeaveMutation.mockReturnValue(mutation());
    mocks.useCancelSickLeaveMutation.mockReturnValue(mutation());
    mocks.useDeleteSickLeaveMutation.mockReturnValue(mutation());
    mocks.useCreateSickLeaveMutation.mockReturnValue(mutation());
    mocks.useUpdateSickLeaveMutation.mockReturnValue(mutation());
    mocks.usePreviewSickLeaveMutation.mockReturnValue(mutation());
  });

  it('renders the sick leave list with employer and informational SFR amounts', () => {
    renderWithProviders(<SickLeavesPanel />);

    expect(screen.getByText('Иванов Иван Иванович')).toBeInTheDocument();
    expect(screen.getByText('ЭЛН-000123')).toBeInTheDocument();
    expect(screen.getByText('Общее заболевание')).toBeInTheDocument();
    expect(screen.getAllByText('Черновик').length).toBeGreaterThan(0);
    expect(screen.getByText(/3\s000,00/)).toBeInTheDocument();
    expect(screen.getByText(/7\s000,00/)).toBeInTheDocument();
    expect(screen.getByText('СФР (инфо)')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Новый больничный' })).toBeInTheDocument();
    expect(mocks.usePayrollSickLeavesQuery).toHaveBeenCalledWith(
      { employeeId: null, status: null, cause: null },
      1,
      20,
      true,
    );
  });

  it('filters sick leaves by employee in the employee card mode', () => {
    renderWithProviders(<SickLeavesPanel employeeId={7} />);

    expect(mocks.usePayrollSickLeavesQuery).toHaveBeenCalledWith(
      { employeeId: 7, status: null, cause: null },
      1,
      20,
      true,
    );
    expect(screen.queryByLabelText('Сотрудник')).toBeNull();
  });

  it('opens the create form with a preview button', () => {
    renderWithProviders(<SickLeavesPanel />);
    fireEvent.click(screen.getByRole('button', { name: 'Новый больничный' }));

    expect(screen.getByText('Рассчитать предварительно')).toBeInTheDocument();
    expect(screen.getByText('Ручные данные (необязательно)')).toBeInTheDocument();
  });
});

describe('SickLeaveBreakdownSummary', () => {
  it('shows reference years, month split, warnings and informational SFR note', () => {
    renderWithProviders(
      <SickLeaveBreakdownSummary
        breakdown={{
          days: { totalCalendarDays: 10, employerDays: 3, sfrDays: 7 },
          reference: {
            year1: {
              year: 2024,
              earningsKopecks: 36500000,
              cappedEarningsKopecks: 36500000,
              limitKopecks: 222500000,
              manual: true,
            },
            year2: {
              year: 2025,
              earningsKopecks: 36500000,
              cappedEarningsKopecks: 36500000,
              limitKopecks: 266700000,
              manual: true,
            },
            averageDailyKopecks: 100000,
          },
          mrot: { monthlyKopecks: 0, dailyKopecks: 0, source: 'policy', applied: false },
          experience: {
            months: 120,
            source: 'manual',
            overrideMonths: 120,
            rateBps: 10000,
            rateSource: 'experience',
          },
          daily: { baseKopecks: 100000, rateBps: 10000, benefitKopecks: 100000, mrotApplied: false },
          months: [
            {
              month: '2026-04',
              startDate: '2026-04-01',
              endDate: '2026-04-10',
              calendarDays: 10,
              employerDays: 3,
              sfrDays: 7,
              employerAmount: 300000,
              sfrAmount: 700000,
              totalAmount: 1000000,
            },
          ],
          warnings: ['manual_earnings_year_2024_used'],
        }}
      />,
    );

    expect(screen.getByText(/Информационно:/)).toBeInTheDocument();
    expect(screen.getByText(/2024: 365\s000,00/)).toBeInTheDocument();
    expect(screen.getByText(/2025: 365\s000,00/)).toBeInTheDocument();
    expect(screen.getByText(/Апрель 2026/)).toBeInTheDocument();
    expect(screen.getByText(/Использованы ручные данные дохода за 2024 год/)).toBeInTheDocument();
    expect(screen.getByText(/Страховой стаж/)).toBeInTheDocument();
  });
});
