/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { renderWithProviders } from '../../../test/render';
import type { Employee } from '../../entities/employee';
import type { StaffPosition, StaffUnit } from '../../features/employee/api/staffing-api';
import { asKopecks } from '../../shared/lib/money';
import { StaffingPage } from './staffing-page';

const mocks = vi.hoisted(() => {
  const makeQuery = <T,>(data: T) => ({
    data,
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn(),
  });
  return {
    roles: ['admin'] as string[],
    permissions: [] as string[],
    positionsQuery: makeQuery([] as StaffPosition[]),
    unitsQuery: makeQuery([] as StaffUnit[]),
    coverageQuery: makeQuery(null as {
      asOf: string;
      departmentId: number | null;
      positions: Array<Record<string, unknown>>;
      totals: Record<string, unknown>;
    } | null),
    employeesQuery: makeQuery([] as Employee[]),
    departmentsQuery: makeQuery([] as Array<Record<string, unknown>>),
    createPosition: { mutateAsync: vi.fn(), isPending: false },
    updatePosition: { mutateAsync: vi.fn(), isPending: false },
    deletePosition: { mutateAsync: vi.fn(), isPending: false },
    createUnit: { mutateAsync: vi.fn(), isPending: false },
    updateUnit: { mutateAsync: vi.fn(), isPending: false },
    deleteUnit: { mutateAsync: vi.fn(), isPending: false },
    releaseUnit: { mutateAsync: vi.fn(), isPending: false },
    notifySuccess: vi.fn(),
    notifyError: vi.fn(),
  };
});

vi.mock('../../features/auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { roles: string[]; permissions: string[] }) => unknown) =>
    selector({ roles: mocks.roles, permissions: mocks.permissions }),
}));

vi.mock('../../features/employee/api/staffing-api', () => ({
  useStaffPositionsQuery: () => mocks.positionsQuery,
  useStaffUnitsQuery: () => mocks.unitsQuery,
  useStaffingCoverageQuery: () => mocks.coverageQuery,
  useCreateStaffPositionMutation: () => mocks.createPosition,
  useUpdateStaffPositionMutation: () => mocks.updatePosition,
  useDeleteStaffPositionMutation: () => mocks.deletePosition,
  useCreateStaffUnitMutation: () => mocks.createUnit,
  useUpdateStaffUnitMutation: () => mocks.updateUnit,
  useDeleteStaffUnitMutation: () => mocks.deleteUnit,
  useReleaseStaffUnitMutation: () => mocks.releaseUnit,
}));

vi.mock('../../features/payroll/api/payroll-api', () => ({
  useAllEmployeesQuery: () => mocks.employeesQuery,
  useEmployeesQuery: () => ({
    ...mocks.employeesQuery,
    data: {
      items: mocks.employeesQuery.data,
      total: mocks.employeesQuery.data.length,
      page: 1,
      perPage: 50,
      pages: 1,
    },
  }),
  useEmployeeQuery: () => ({
    ...mocks.employeesQuery,
    data: null,
  }),
  useUpdateEmployeeMutation: () => ({
    mutateAsync: vi.fn(),
    isPending: false,
  }),
}));

vi.mock('../../features/departments/api/departments-api', () => ({
  useDepartmentsQuery: () => mocks.departmentsQuery,
}));

vi.mock('../../shared/lib/toasts', () => ({
  notifySuccess: mocks.notifySuccess,
  notifyError: mocks.notifyError,
  notifyConflict: vi.fn(),
  notifyTemplateRequired: vi.fn(),
}));

const POSITION: StaffPosition = {
  id: 1,
  name: 'Инженер-программист',
  code: 'DEV-01',
  departmentId: 10,
  departmentName: 'Разработка',
  salaryMinKopecks: 15000000,
  salaryMaxKopecks: 20000000,
  rate: '1.00',
  status: 'active',
  statusLabel: 'Активна',
  sortOrder: 10,
};

const SECOND_POSITION: StaffPosition = {
  id: 2,
  name: 'Менеджер по продажам',
  code: 'SALES-01',
  departmentId: null,
  departmentName: null,
  salaryMinKopecks: 8000000,
  salaryMaxKopecks: 8000000,
  rate: '0.50',
  status: 'archived',
  statusLabel: 'В архиве',
  sortOrder: 20,
};

const UNIT: StaffUnit = {
  id: 11,
  positionId: 1,
  positionName: 'Инженер-программист',
  departmentId: 10,
  employeeId: 5,
  employeeName: 'Иванов Иван Иванович',
  rate: '1.00',
  salaryKopecks: 18000000,
  startDate: '2025-01-15',
  endDate: null,
  isActive: true,
};

const VACANT_UNIT: StaffUnit = {
  id: 12,
  positionId: 1,
  positionName: 'Инженер-программист',
  departmentId: 10,
  employeeId: null,
  employeeName: null,
  rate: '0.50',
  salaryKopecks: 9000000,
  startDate: '2025-02-01',
  endDate: null,
  isActive: true,
};

const SECOND_UNIT: StaffUnit = {
  id: 13,
  positionId: 2,
  positionName: 'Менеджер по продажам',
  departmentId: null,
  employeeId: null,
  employeeName: null,
  rate: '1.00',
  salaryKopecks: 8000000,
  startDate: '2024-01-01',
  endDate: null,
  isActive: true,
};

const EMPLOYEE: Employee = {
  id: 5,
  fullName: 'Иванов Иван Иванович',
  position: 'Ведущий разработчик',
  phone: null,
  email: null,
  birthDate: null,
  managerId: null,
  hireDate: '2025-01-15',
  terminationDate: null,
  salary: asKopecks(18000000),
  currency: 'RUB',
  paymentDay: 10,
  status: 'active',
  createdAt: '2025-01-15T00:00:00+00:00',
  updatedAt: null,
  userId: null,
  employmentType: null,
  schedule: null,
  probationEndDate: null,
  address: null,
};

const COVERAGE = {
  asOf: '2026-12-20',
  departmentId: null,
  positions: [
    {
      positionId: 1,
      name: 'Инженер-программист',
      code: 'DEV-01',
      departmentId: 10,
      departmentName: 'Разработка',
      units: 2,
      occupied: 1,
      vacant: 1,
      occupiedRate: '1.00',
      vacantRate: '0.50',
    },
    {
      positionId: 2,
      name: 'Менеджер по продажам',
      code: 'SALES-01',
      departmentId: null,
      departmentName: null,
      units: 1,
      occupied: 0,
      vacant: 1,
      occupiedRate: '0.00',
      vacantRate: '1.00',
    },
  ],
  totals: {
    units: 3,
    occupied: 1,
    vacant: 2,
    occupiedRate: '1.00',
    vacantRate: '1.50',
  },
};

function qaElement(qaName: string): HTMLElement {
  const element = document.querySelector<HTMLElement>(`[data-qa="${qaName}"]`);
  if (!element) throw new Error(`element not found: ${qaName}`);
  return element;
}

function inputFor(qaName: string): HTMLInputElement {
  const root = document.querySelector<HTMLElement>(`[data-qa="${qaName}"]`);
  if (!root) throw new Error(`input root not found: ${qaName}`);
  const input =
    root instanceof HTMLInputElement
      ? root
      : root.querySelector<HTMLInputElement>('input');
  if (!input) throw new Error(`input not found: ${qaName}`);
  return input;
}

describe('StaffingPage', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    window.location.hash = '#/staffing';
    mocks.roles = ['admin'];
    mocks.permissions = [];
    mocks.positionsQuery.data = [POSITION, SECOND_POSITION];
    mocks.unitsQuery.data = [UNIT, VACANT_UNIT, SECOND_UNIT];
    mocks.coverageQuery.data = COVERAGE;
    mocks.employeesQuery.data = [EMPLOYEE];
    mocks.departmentsQuery.data = [
      {
        id: 10,
        name: 'Разработка',
        code: null,
        legalEntityId: null,
        legalEntityName: null,
        parentId: null,
        parentName: null,
        responsibleUserId: null,
        responsibleUserName: null,
        isActive: true,
        description: null,
        createdAt: '2026-01-01T00:00:00+00:00',
        updatedAt: null,
      },
    ];
    mocks.createPosition.mutateAsync.mockResolvedValue(POSITION);
    mocks.updatePosition.mutateAsync.mockResolvedValue(POSITION);
    mocks.deletePosition.mutateAsync.mockResolvedValue({ deleted: true });
    mocks.createUnit.mutateAsync.mockResolvedValue(UNIT);
    mocks.updateUnit.mutateAsync.mockResolvedValue(UNIT);
    mocks.deleteUnit.mutateAsync.mockResolvedValue({ deleted: true });
    mocks.releaseUnit.mutateAsync.mockResolvedValue(UNIT);
  });

  it('renders header CTA, coverage, positions and units cards', () => {
    renderWithProviders(<StaffingPage />);

    expect(screen.getByRole('heading', { name: 'Штатное расписание' })).toBeInTheDocument();
    expect(document.querySelector('[data-qa="staffing-primary-add-unit"]')).toBeTruthy();
    expect(document.querySelector('[data-qa="staffing-secondary-add-position"]')).toBeTruthy();

    expect(screen.getByText('Покрытие')).toBeInTheDocument();
    expect(screen.getByText('Должности')).toBeInTheDocument();
    expect(screen.getByText('Штатные единицы')).toBeInTheDocument();

    expect(document.querySelector('[data-qa="staffing-coverage-table"]')).toBeTruthy();
    expect(document.querySelector('[data-qa="staffing-coverage-totals"]')).toHaveTextContent('Итого');
    expect(screen.getAllByText('Не указано').length).toBeGreaterThan(0);
    expect(document.querySelector('[data-qa="staffing-coverage-vacant-1"]')).toHaveTextContent('1');

    expect(document.querySelector('[data-qa="staffing-positions-table"]')).toBeTruthy();
    expect(document.querySelector('[data-qa="staffing-units-table"]')).toBeTruthy();
    expect(screen.getAllByText('Инженер-программист').length).toBeGreaterThan(0);
    expect(screen.getAllByText('1,00').length).toBeGreaterThan(0);
    expect(screen.getAllByText('С 15.01.2025').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Вакансия').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Иванов Иван Иванович').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Ведущий разработчик').length).toBeGreaterThan(0);
  });

  it('sorts coverage and marks the sorted column with aria-sort', () => {
    renderWithProviders(<StaffingPage />);

    const table = document.querySelector('[data-qa="staffing-coverage-table"]') as HTMLElement;
    const coverage = within(table);
    const unitsHeader = coverage.getByRole('columnheader', { name: /Единиц/ });
    expect(unitsHeader).toHaveAttribute('aria-sort', 'none');
    expect(coverage.getByRole('columnheader', { name: /Должность/ })).toHaveAttribute(
      'aria-sort',
      'ascending',
    );

    fireEvent.click(coverage.getByRole('button', { name: /Единиц: сортировка/ }));
    expect(unitsHeader).toHaveAttribute('aria-sort', 'descending');
  });

  it('filters units by selected coverage row, highlights it and preserves unrelated URL params', async () => {
    window.location.hash = '#/staffing?foo=bar';
    renderWithProviders(<StaffingPage />);

    fireEvent.click(qaElement('staffing-coverage-select-1'));

    await waitFor(() => {
      expect(window.location.hash).toContain('positionId=1');
      expect(window.location.hash).toContain('foo=bar');
      expect(document.querySelector('[data-qa="staffing-coverage-1"]')).toHaveAttribute(
        'data-selected',
        'true',
      );
    });
    expect(screen.queryByText('Менеджер по продажам')).not.toBeInTheDocument();
    expect(document.querySelector('[data-qa="staffing-units-count"]')).toHaveTextContent('2');
  });

  it('resets page to 1 and counts active shared filters', async () => {
    window.location.hash = '#/staffing?page=2&positionStatus=active';
    renderWithProviders(<StaffingPage />);

    expect(document.querySelector('[data-qa="staffing-filters-count"]')).toHaveTextContent(
      'Активных фильтров: 1',
    );
    fireEvent.click(screen.getByRole('button', { name: /Сбросить фильтры/ }));

    await waitFor(() => {
      expect(window.location.hash).not.toContain('page=2');
      expect(window.location.hash).not.toContain('positionStatus=active');
    });
    expect(document.querySelector('[data-qa="staffing-filters-count"]')).toHaveTextContent(
      'Активных фильтров: 0',
    );
    expect(document.querySelector('[data-qa="staffing-filters-reset"]')).toBeDisabled();
  });

  it('debounces search by 300ms', async () => {
    renderWithProviders(<StaffingPage />);
    fireEvent.change(inputFor('staffing-filter-search'), { target: { value: 'sales' } });

    await waitFor(
      () => {
        expect(window.location.hash).toContain('q=sales');
      },
      { timeout: 1500 },
    );
    expect(document.querySelector('[data-qa="staffing-filters-count"]')).toHaveTextContent(
      'Активных фильтров: 1',
    );
  });

  it('is read-only for accountant without mutation permissions', () => {
    mocks.roles = ['accountant'];
    renderWithProviders(<StaffingPage />);

    expect(document.querySelector('[data-qa="staffing-primary-add-unit"]')).toBeNull();
    expect(document.querySelector('[data-qa="staffing-secondary-add-position"]')).toBeNull();
    expect(document.querySelector('[data-qa="staffing-position-add"]')).toBeNull();
    expect(document.querySelector('[data-qa="staffing-unit-add"]')).toBeNull();
    expect(document.querySelector('[data-qa="staff-position-edit-1"]')).toBeNull();
    expect(document.querySelector('[data-qa="staff-unit-release-11"]')).toBeNull();
    expect(document.querySelector('[data-qa="staff-unit-delete-12"]')).toBeNull();
  });

  it('validates and creates a position from the drawer, mapping rubles to kopecks', async () => {
    renderWithProviders(<StaffingPage />);

    fireEvent.click(qaElement('staffing-secondary-add-position'));
    await screen.findByText('Новая должность');

    fireEvent.click(qaElement('staffing-position-submit'));
    await waitFor(() => {
      expect(screen.getByText('Введите название должности')).toBeInTheDocument();
      expect(screen.getByText('Введите код должности')).toBeInTheDocument();
      expect(screen.getByText('Укажите оклад в рублях, например 150 000')).toBeInTheDocument();
    });

    fireEvent.change(inputFor('staffing-position-name'), { target: { value: 'Аналитик' } });
    fireEvent.change(inputFor('staffing-position-code'), { target: { value: 'AN-01' } });
    fireEvent.change(inputFor('staffing-position-salary'), {
      target: { value: '120 000' },
    });
    fireEvent.click(qaElement('staffing-position-submit'));

    await waitFor(() => {
      expect(mocks.createPosition.mutateAsync).toHaveBeenCalledWith({
        name: 'Аналитик',
        code: 'AN-01',
        departmentId: null,
        rate: '1.00',
        salaryMinKopecks: 12000000,
        salaryMaxKopecks: 12000000,
      });
    });
    expect(mocks.notifySuccess).toHaveBeenCalledWith('Должность создана', 'Аналитик');
  });

  it('opens release confirmation with today date by default and passes endDate', async () => {
    renderWithProviders(<StaffingPage />);

    fireEvent.click(qaElement('staff-unit-release-11'));
    await screen.findByText('Освободить штатную единицу?');
    fireEvent.click(qaElement('staffing-unit-release-dialog-confirm'));

    await waitFor(() => {
      expect(mocks.releaseUnit.mutateAsync).toHaveBeenCalledWith({
        id: 11,
        endDate: expect.stringMatching(/^\d{4}-\d{2}-\d{2}$/),
      });
    });
  });
});
