/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { ApiError } from '../../../shared/api/http-client';
import type { PaginatedResponse } from '../../../shared/api/pagination';
import { formatDateRu, today } from '../../../shared/lib/date';
import { asKopecks, formatKopecks, minorUnitsToInput } from '../../../shared/lib/money';
import type { Employee } from '../../../entities/employee';
import type {
  StaffingCoverageRow,
  StaffPosition,
  StaffUnit,
} from '../api/staffing-api';

export type PositionStatusFilter = 'all' | 'active' | 'archived';
export type UnitStatusFilter = 'all' | 'occupied' | 'vacant';
export type CoverageSortField =
  | 'name'
  | 'department'
  | 'units'
  | 'occupied'
  | 'vacant'
  | 'rate';
export type SortDirection = 'asc' | 'desc';

export const COVERAGE_SORT_FIELDS: readonly CoverageSortField[] = [
  'name',
  'department',
  'units',
  'occupied',
  'vacant',
  'rate',
];

export interface StaffingSharedFilters {
  q: string;
  positionId: string;
  departmentId: string;
  positionStatus: PositionStatusFilter;
  hasVacancy: boolean;
}

export interface StaffingUnitLocalFilters {
  unitStatus: UnitStatusFilter;
  unitEmployeeId: string;
}

export interface StaffingUrlState extends StaffingSharedFilters, StaffingUnitLocalFilters {
  page: number;
  perPage: number;
  coverageSort: CoverageSortField;
  coverageOrder: SortDirection;
}

export interface StaffingFormatters {
  positionStatusLabel: (position: StaffPosition) => string;
}

export type BadgeTone = 'success' | 'warning' | 'info' | 'neutral' | 'danger';

export interface UnitStatusPresentation {
  label: string;
  tone: BadgeTone;
}

export interface EmployeeLookup {
  fullName: string;
  position: string | null;
}

export interface CoverageTotals {
  units: number;
  occupied: number;
  vacant: number;
  occupiedRate: string;
  vacantRate: string;
}

const SEARCH_WHITESPACE = /\s+/g;

export function normalizeSearch(value: string): string {
  return value.toLocaleLowerCase('ru').replace(SEARCH_WHITESPACE, ' ').trim();
}

/** Parses a localised rate input ("1,25"/"1.25") to the API format ("1.25"). */
export function parseRateValue(input: string): string | null {
  const normalized = input.trim().replace(',', '.');
  const match = /^(\d{1,2})(?:\.(\d{1,2}))?$/.exec(normalized);
  if (!match) return null;

  const whole = Number(match[1]);
  const fraction = (match[2] ?? '').padEnd(2, '0');
  const hundredths = whole * 100 + Number(fraction);
  if (hundredths < 1 || hundredths > 9999) return null;

  return `${whole}.${fraction}`;
}

/** Formats an API rate string as a Russian decimal: "1.00" -> "1,00". */
export function formatRate(value: string): string {
  const trimmed = value.trim().replace(',', '.');
  const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(trimmed);
  if (!match) return value;
  const fraction = (match[2] ?? '').padEnd(2, '0');
  return `${Number(match[1])},${fraction}`;
}

export function rateToHundredths(value: string): number {
  const trimmed = value.trim().replace(',', '.');
  const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(trimmed);
  if (!match) return 0;
  return Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));
}

export function formatHundredths(hundredths: number): string {
  const whole = Math.floor(hundredths / 100);
  const fraction = String(hundredths % 100).padStart(2, '0');
  return `${whole}.${fraction}`;
}

export function salaryInputFromKopecks(kopecks: number): string {
  return minorUnitsToInput(asKopecks(Math.max(0, Math.trunc(kopecks))), 2);
}

export function formatSalaryRange(minKopecks: number, maxKopecks: number): string {
  const min = Math.max(0, Math.trunc(minKopecks));
  const max = Math.max(0, Math.trunc(maxKopecks));
  if (min === 0 && max === 0) return 'Не указан';
  if (max > min) {
    return `${formatKopecks(asKopecks(min))} – ${formatKopecks(asKopecks(max))}`;
  }
  return formatKopecks(asKopecks(min));
}

export function formatUnitDateLabel(startDate: string, endDate: string | null): string {
  const start = `С ${formatDateRu(startDate)}`;
  return endDate ? `${start} по ${formatDateRu(endDate)}` : start;
}

export function positionStatusPresentation(position: StaffPosition): {
  label: string;
  tone: BadgeTone;
} {
  if (position.status === 'archived') {
    return { label: position.statusLabel || 'В архиве', tone: 'neutral' };
  }
  return { label: position.statusLabel || 'Активна', tone: 'success' };
}

export function unitStatusPresentation(
  unit: StaffUnit,
  todayDate: string = today(),
): UnitStatusPresentation {
  if (unit.employeeId === null) {
    return { label: 'Вакантна', tone: 'warning' };
  }
  if (!unit.isActive || (unit.endDate !== null && unit.endDate <= todayDate)) {
    return { label: 'Освобождена', tone: 'neutral' };
  }
  return { label: 'Занята', tone: 'success' };
}

export function isUnitVacant(unit: StaffUnit): boolean {
  return unit.employeeId === null;
}

export function resolveUnitEmployee(
  unit: StaffUnit,
  employeesById: ReadonlyMap<number, Employee>,
): EmployeeLookup | null {
  if (unit.employeeId === null) return null;
  const employee = employeesById.get(unit.employeeId);
  if (employee) {
    return {
      fullName: employee.fullName,
      position: employee.position.trim() === '' ? null : employee.position,
    };
  }
  return { fullName: unit.employeeName ?? `Сотрудник #${unit.employeeId}`, position: null };
}

export function filterCoverageRows(
  rows: readonly StaffingCoverageRow[],
  filters: StaffingSharedFilters,
  positionsById: ReadonlyMap<number, StaffPosition>,
): StaffingCoverageRow[] {
  const search = normalizeSearch(filters.q);
  const positionId = filters.positionId === '' ? null : Number(filters.positionId);
  const departmentId = filters.departmentId === '' ? null : Number(filters.departmentId);

  return rows.filter((row) => {
    if (positionId !== null && row.positionId !== positionId) return false;
    if (departmentId !== null && row.departmentId !== departmentId) return false;

    if (filters.positionStatus !== 'all') {
      const status = positionsById.get(row.positionId)?.status ?? 'active';
      if (status !== filters.positionStatus) return false;
    }
    if (filters.hasVacancy && row.vacant <= 0) return false;
    if (search !== '') {
      const haystack = normalizeSearch(
        `${row.name} ${row.code} ${row.departmentName ?? ''}`,
      );
      if (!haystack.includes(search)) return false;
    }
    return true;
  });
}

export function sortCoverageRows(
  rows: readonly StaffingCoverageRow[],
  sort: CoverageSortField,
  order: SortDirection,
): StaffingCoverageRow[] {
  const factor = order === 'asc' ? 1 : -1;
  const compare = (left: StaffingCoverageRow, right: StaffingCoverageRow): number => {
    switch (sort) {
      case 'department':
        return (left.departmentName ?? '').localeCompare(right.departmentName ?? '', 'ru');
      case 'units':
        return left.units - right.units;
      case 'occupied':
        return left.occupied - right.occupied;
      case 'vacant':
        return left.vacant - right.vacant;
      case 'rate':
        return rateToHundredths(left.occupiedRate) - rateToHundredths(right.occupiedRate);
      case 'name':
      default:
        return left.name.localeCompare(right.name, 'ru');
    }
  };

  return [...rows].sort((left, right) => {
    const result = compare(left, right);
    if (result !== 0) return result * factor;
    return left.positionId - right.positionId;
  });
}

export function calculateCoverageTotals(rows: readonly StaffingCoverageRow[]): CoverageTotals {
  let units = 0;
  let occupied = 0;
  let vacant = 0;
  let occupiedRateH = 0;
  let vacantRateH = 0;

  for (const row of rows) {
    units += row.units;
    occupied += row.occupied;
    vacant += row.vacant;
    occupiedRateH += rateToHundredths(row.occupiedRate);
    vacantRateH += rateToHundredths(row.vacantRate);
  }

  return {
    units,
    occupied,
    vacant,
    occupiedRate: formatHundredths(occupiedRateH),
    vacantRate: formatHundredths(vacantRateH),
  };
}

export function positionsWithActiveVacancy(units: readonly StaffUnit[]): Set<number> {
  const result = new Set<number>();
  for (const unit of units) {
    if (unit.isActive && unit.employeeId === null) {
      result.add(unit.positionId);
    }
  }
  return result;
}

export function filterPositions(
  positions: readonly StaffPosition[],
  units: readonly StaffUnit[],
  filters: StaffingSharedFilters,
): StaffPosition[] {
  const search = normalizeSearch(filters.q);
  const positionId = filters.positionId === '' ? null : Number(filters.positionId);
  const departmentId = filters.departmentId === '' ? null : Number(filters.departmentId);
  const vacancyPositions = filters.hasVacancy ? positionsWithActiveVacancy(units) : null;

  return positions.filter((position) => {
    if (positionId !== null && position.id !== positionId) return false;
    if (departmentId !== null && position.departmentId !== departmentId) return false;
    if (filters.positionStatus !== 'all' && position.status !== filters.positionStatus) {
      return false;
    }
    if (vacancyPositions !== null && !vacancyPositions.has(position.id)) return false;
    if (search !== '') {
      const haystack = normalizeSearch(
        `${position.name} ${position.code} ${position.departmentName ?? ''}`,
      );
      if (!haystack.includes(search)) return false;
    }
    return true;
  });
}

export function filterUnits(
  units: readonly StaffUnit[],
  positionsById: ReadonlyMap<number, StaffPosition>,
  employeesById: ReadonlyMap<number, Employee>,
  shared: StaffingSharedFilters,
  local: StaffingUnitLocalFilters,
): StaffUnit[] {
  const search = normalizeSearch(shared.q);
  const positionId = shared.positionId === '' ? null : Number(shared.positionId);
  const departmentId = shared.departmentId === '' ? null : Number(shared.departmentId);
  const employeeFilterId = local.unitEmployeeId === '' ? null : Number(local.unitEmployeeId);

  return units.filter((unit) => {
    const position = positionsById.get(unit.positionId);
    if (positionId !== null && unit.positionId !== positionId) return false;

    const unitDepartmentId = unit.departmentId ?? position?.departmentId ?? null;
    if (departmentId !== null && unitDepartmentId !== departmentId) return false;

    if (shared.positionStatus !== 'all') {
      if (!position || position.status !== shared.positionStatus) return false;
    }
    if (shared.hasVacancy && !(unit.isActive && unit.employeeId === null)) return false;
    if (local.unitStatus === 'occupied' && unit.employeeId === null) return false;
    if (local.unitStatus === 'vacant' && unit.employeeId !== null) return false;
    if (employeeFilterId !== null && unit.employeeId !== employeeFilterId) return false;

    if (search !== '') {
      const employee = unit.employeeId === null ? null : employeesById.get(unit.employeeId);
      const haystack = normalizeSearch(
        [
          unit.positionName ?? position?.name ?? '',
          position?.code ?? '',
          position?.departmentName ?? '',
          unit.employeeName ?? '',
          employee?.fullName ?? '',
          employee?.position ?? '',
        ].join(' '),
      );
      if (!haystack.includes(search)) return false;
    }
    return true;
  });
}

export function paginateItems<T>(
  items: readonly T[],
  page: number,
  perPage: number,
): PaginatedResponse<T> {
  const total = items.length;
  const safePerPage = Number.isFinite(perPage) && perPage > 0 ? Math.trunc(perPage) : 20;
  const pages = Math.max(1, Math.ceil(total / safePerPage));
  const requestedPage = Number.isFinite(page) && page > 0 ? Math.trunc(page) : 1;
  const current = Math.min(requestedPage, pages);
  const start = (current - 1) * safePerPage;

  return {
    items: items.slice(start, start + safePerPage),
    total,
    page: current,
    perPage: safePerPage,
    pages,
  };
}

export function countActiveSharedFilters(filters: StaffingSharedFilters): number {
  return (
    (filters.q.trim() !== '' ? 1 : 0) +
    (filters.positionId !== '' ? 1 : 0) +
    (filters.departmentId !== '' ? 1 : 0) +
    (filters.positionStatus !== 'all' ? 1 : 0) +
    (filters.hasVacancy ? 1 : 0)
  );
}

export function countActiveUnitFilters(filters: StaffingUnitLocalFilters): number {
  return (
    (filters.unitStatus !== 'all' ? 1 : 0) +
    (filters.unitEmployeeId !== '' ? 1 : 0)
  );
}

/** Extracts usageCount from a 409 response on DELETE /staff-positions/{id}. */
export function positionUsageCountFromError(error: unknown): number | null {
  if (!(error instanceof ApiError) || error.status !== 409) return null;

  const fromErrorData = (error.errorData as unknown as Record<string, unknown>)['usageCount'];
  const rawValue = Array.isArray(fromErrorData) ? fromErrorData[0] : fromErrorData;
  const detailsValue = error.details['usageCount'];
  const candidate = rawValue ?? detailsValue;

  if (typeof candidate === 'number' && Number.isFinite(candidate)) {
    return Math.max(0, Math.trunc(candidate));
  }
  if (typeof candidate === 'string' && /^\d+$/.test(candidate)) {
    return Number(candidate);
  }

  const match = /(\d+)/.exec(error.message);
  return match ? Number(match[1]) : null;
}

export function isPositionCodeConflict(error: unknown): boolean {
  return error instanceof ApiError && error.status === 409;
}

export function isEmployeeAlreadyAssignedError(error: unknown): boolean {
  if (!(error instanceof ApiError) || error.status !== 409) return false;
  const code = String(error.details['code'] ?? '');
  if (code === 'employeeAlreadyAssigned' || code === 'employee_already_assigned') {
    return true;
  }
  return (
    /already has an active staff unit/i.test(error.message) ||
    /employeeAlreadyAssigned/i.test(error.message) ||
    Object.keys(error.details).length === 0
  );
}

/** Maps server 422 field keys to form field names. */
export function mapStaffPositionServerField(field: string): string | null {
  if (field === 'name' || field === 'code' || field === 'departmentId' || field === 'rate') {
    return field;
  }
  if (field === 'salaryMinKopecks' || field === 'salaryMaxKopecks' || field === 'salary') {
    return 'salary';
  }
  return null;
}

export function mapStaffUnitServerField(field: string): string | null {
  if (
    field === 'positionId' ||
    field === 'employeeId' ||
    field === 'startDate' ||
    field === 'rate'
  ) {
    return field;
  }
  if (field === 'salaryKopecks' || field === 'salary') {
    return 'salary';
  }
  return null;
}
