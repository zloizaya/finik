/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { ApiError } from '../../../shared/api/http-client';
import { asKopecks } from '../../../shared/lib/money';
import type { Employee } from '../../../entities/employee';
import type {
  StaffingCoverageRow,
  StaffPosition,
  StaffUnit,
} from '../api/staffing-api';
import {
  calculateCoverageTotals,
  countActiveSharedFilters,
  countActiveUnitFilters,
  filterCoverageRows,
  filterPositions,
  filterUnits,
  formatRate,
  formatSalaryRange,
  formatUnitDateLabel,
  isEmployeeAlreadyAssignedError,
  isPositionCodeConflict,
  mapStaffPositionServerField,
  mapStaffUnitServerField,
  paginateItems,
  parseRateValue,
  positionUsageCountFromError,
  resolveUnitEmployee,
  sortCoverageRows,
  unitStatusPresentation,
} from './staffing-view-model';

const POSITION_A: StaffPosition = {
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

const POSITION_B: StaffPosition = {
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

const UNIT_A: StaffUnit = {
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

const UNIT_B: StaffUnit = {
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

const UNIT_C: StaffUnit = {
  id: 13,
  positionId: 2,
  positionName: 'Менеджер по продажам',
  departmentId: null,
  employeeId: 6,
  employeeName: 'Петров Пётр Петрович',
  rate: '1.00',
  salaryKopecks: 8000000,
  startDate: '2024-01-01',
  endDate: '2025-01-01',
  isActive: false,
};

const COVERAGE: StaffingCoverageRow[] = [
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
];

const EMPLOYEES = new Map<number, Employee>([
  [
    5,
    {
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
    },
  ],
]);
const POSITIONS = new Map<number, StaffPosition>([
  [POSITION_A.id, POSITION_A],
  [POSITION_B.id, POSITION_B],
]);

describe('staffing view model', () => {
  it('formats and parses rates in the 0.01–99.99 range', () => {
    expect(parseRateValue('1')).toBe('1.00');
    expect(parseRateValue('0,01')).toBe('0.01');
    expect(parseRateValue('99,99')).toBe('99.99');
    expect(parseRateValue('0')).toBeNull();
    expect(parseRateValue('100')).toBeNull();
    expect(parseRateValue('1,234')).toBeNull();
    expect(parseRateValue('abc')).toBeNull();

    expect(formatRate('1.00')).toBe('1,00');
    expect(formatRate('0.5')).toBe('0,50');
  });

  it('formats salary single or range and date labels', () => {
    expect(formatSalaryRange(0, 0)).toBe('Не указан');
    expect(formatSalaryRange(15000000, 15000000)).toContain('150');
    expect(formatSalaryRange(15000000, 15000000)).not.toContain('–');
    expect(formatSalaryRange(15000000, 20000000)).toContain('–');

    expect(formatUnitDateLabel('2025-01-15', null)).toBe('С 15.01.2025');
    expect(formatUnitDateLabel('2025-01-15', '2025-12-31')).toBe('С 15.01.2025 по 31.12.2025');
  });

  it('filters and sorts coverage rows and computes filtered totals', () => {
    const emptyFilters = {
      q: '',
      positionId: '',
      departmentId: '',
      positionStatus: 'all' as const,
      hasVacancy: false,
    };
    expect(filterCoverageRows(COVERAGE, emptyFilters, POSITIONS)).toHaveLength(2);
    expect(
      filterCoverageRows(COVERAGE, { ...emptyFilters, q: 'dev-01' }, POSITIONS),
    ).toHaveLength(1);
    expect(
      filterCoverageRows(COVERAGE, { ...emptyFilters, departmentId: '10' }, POSITIONS),
    ).toHaveLength(1);
    expect(
      filterCoverageRows(COVERAGE, { ...emptyFilters, positionStatus: 'active' }, POSITIONS),
    ).toHaveLength(1);
    expect(
      filterCoverageRows(
        COVERAGE,
        { ...emptyFilters, positionStatus: 'archived' },
        POSITIONS,
      ).map((row) => row.positionId),
    ).toEqual([2]);
    expect(
      filterCoverageRows(
        COVERAGE,
        { ...emptyFilters, positionId: '1', hasVacancy: true },
        POSITIONS,
      ),
    ).toHaveLength(1);

    const sorted = sortCoverageRows(COVERAGE, 'vacant', 'desc');
    expect(sorted[0].positionId).toBe(1);
    expect(sortCoverageRows(COVERAGE, 'name', 'asc').map((row) => row.positionId)).toEqual([1, 2]);

    const totals = calculateCoverageTotals(COVERAGE);
    expect(totals).toEqual({
      units: 3,
      occupied: 1,
      vacant: 2,
      occupiedRate: '1.00',
      vacantRate: '1.50',
    });
  });

  it('filters positions by search, status, department and active vacancy', () => {
    const filters = {
      q: '',
      positionId: '',
      departmentId: '',
      positionStatus: 'active' as const,
      hasVacancy: false,
    };
    expect(filterPositions([POSITION_A, POSITION_B], [UNIT_A, UNIT_B, UNIT_C], filters)).toEqual([
      POSITION_A,
    ]);
    expect(
      filterPositions([POSITION_A, POSITION_B], [UNIT_A, UNIT_B, UNIT_C], {
        ...filters,
        positionStatus: 'archived',
      }),
    ).toEqual([POSITION_B]);
    expect(
      filterPositions([POSITION_A, POSITION_B], [UNIT_A, UNIT_B, UNIT_C], {
        ...filters,
        positionStatus: 'all',
        hasVacancy: true,
      }).map((position) => position.id),
    ).toEqual([1]);
    expect(
      filterPositions([POSITION_A, POSITION_B], [UNIT_A, UNIT_B, UNIT_C], {
        ...filters,
        positionStatus: 'all',
        q: 'sales',
      }).map((position) => position.id),
    ).toEqual([2]);
  });

  it('filters units by shared and local filters and paginates with clamping', () => {
    const shared = {
      q: '',
      positionId: '',
      departmentId: '',
      positionStatus: 'all' as const,
      hasVacancy: false,
    };
    const local = { unitStatus: 'all' as const, unitEmployeeId: '' };
    expect(filterUnits([UNIT_A, UNIT_B, UNIT_C], POSITIONS, EMPLOYEES, shared, local)).toHaveLength(3);
    expect(
      filterUnits([UNIT_A, UNIT_B, UNIT_C], POSITIONS, EMPLOYEES, shared, {
        unitStatus: 'vacant',
        unitEmployeeId: '',
      }).map((unit) => unit.id),
    ).toEqual([12]);
    expect(
      filterUnits([UNIT_A, UNIT_B, UNIT_C], POSITIONS, EMPLOYEES, shared, {
        unitStatus: 'occupied',
        unitEmployeeId: '5',
      }).map((unit) => unit.id),
    ).toEqual([11]);
    expect(
      filterUnits([UNIT_A, UNIT_B, UNIT_C], POSITIONS, EMPLOYEES, { ...shared, q: 'ведущий' }, local)
        .map((unit) => unit.id),
    ).toEqual([11]);
    expect(
      filterUnits([UNIT_A, UNIT_B, UNIT_C], POSITIONS, EMPLOYEES, { ...shared, positionStatus: 'archived' }, local)
        .map((unit) => unit.id),
    ).toEqual([13]);
    expect(
      filterUnits([UNIT_A, UNIT_B, UNIT_C], POSITIONS, EMPLOYEES, { ...shared, hasVacancy: true }, local)
        .map((unit) => unit.id),
    ).toEqual([12]);

    expect(paginateItems([1, 2, 3, 4, 5], 2, 2)).toEqual({
      items: [3, 4],
      total: 5,
      page: 2,
      perPage: 2,
      pages: 3,
    });
    expect(paginateItems([1, 2, 3], 99, 2).page).toBe(2);
    expect(paginateItems([], 1, 20).pages).toBe(1);
  });

  it('counts active filters', () => {
    expect(
      countActiveSharedFilters({
        q: ' инженер ',
        positionId: '1',
        departmentId: '',
        positionStatus: 'archived',
        hasVacancy: true,
      }),
    ).toBe(4);
    expect(countActiveUnitFilters({ unitStatus: 'vacant', unitEmployeeId: '' })).toBe(1);
    expect(countActiveUnitFilters({ unitStatus: 'all', unitEmployeeId: '5' })).toBe(1);
  });

  it('presents unit status and resolves employee data', () => {
    expect(unitStatusPresentation(UNIT_A)).toEqual({ label: 'Занята', tone: 'success' });
    expect(unitStatusPresentation(UNIT_B)).toEqual({ label: 'Вакантна', tone: 'warning' });
    expect(unitStatusPresentation(UNIT_C, '2025-06-01')).toEqual({
      label: 'Освобождена',
      tone: 'neutral',
    });

    expect(resolveUnitEmployee(UNIT_A, EMPLOYEES)).toEqual({
      fullName: 'Иванов Иван Иванович',
      position: 'Ведущий разработчик',
    });
    expect(resolveUnitEmployee(UNIT_B, EMPLOYEES)).toBeNull();
    expect(resolveUnitEmployee({ ...UNIT_A, employeeId: 99 }, EMPLOYEES)).toEqual({
      fullName: 'Иванов Иван Иванович',
      position: null,
    });
  });

  it('extracts conflict details from 409 errors', () => {
    const inUse = new ApiError(409, 'Staff position is used by 2 unit(s).', {
      usageCount: 2 as unknown as string[],
    });
    expect(positionUsageCountFromError(inUse)).toBe(2);
    const inUseFromMessage = new ApiError(409, 'Staff position is used by 4 unit(s).');
    expect(positionUsageCountFromError(inUseFromMessage)).toBe(4);
    expect(positionUsageCountFromError(new ApiError(422, 'Validation failed'))).toBeNull();

    expect(isPositionCodeConflict(new ApiError(409, 'Staff position code DEV-01 already exists.'))).toBe(
      true,
    );
    expect(
      isEmployeeAlreadyAssignedError(
        new ApiError(409, 'Employee 5 already has an active staff unit.'),
      ),
    ).toBe(true);
    expect(
      isEmployeeAlreadyAssignedError(new ApiError(409, 'Conflict', {}, { code: 'employeeAlreadyAssigned' })),
    ).toBe(true);

    expect(mapStaffPositionServerField('salaryMinKopecks')).toBe('salary');
    expect(mapStaffUnitServerField('salaryKopecks')).toBe('salary');
    expect(mapStaffUnitServerField('unknown')).toBeNull();
  });
});
