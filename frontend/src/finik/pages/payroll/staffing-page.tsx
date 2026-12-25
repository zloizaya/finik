'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Button } from '@gravity-ui/uikit';
import { Plus } from '@gravity-ui/icons';
import { useAllEmployeesQuery } from '../../features/payroll/api/payroll-api';
import { useDepartmentsQuery } from '../../features/departments/api/departments-api';
import {
  useStaffPositionsQuery,
  useStaffUnitsQuery,
  useStaffingCoverageQuery,
  type StaffingCoverageRow,
  type StaffPosition,
  type StaffUnit,
} from '../../features/employee/api/staffing-api';
import {
  COVERAGE_SORT_FIELDS,
  calculateCoverageTotals,
  countActiveSharedFilters,
  countActiveUnitFilters,
  filterCoverageRows,
  filterPositions,
  filterUnits,
  paginateItems,
  sortCoverageRows,
  type CoverageSortField,
  type PositionStatusFilter,
  type SortDirection,
  type StaffingSharedFilters,
  type StaffingUnitLocalFilters,
  type StaffingUrlState,
  type UnitStatusFilter,
} from '../../features/employee/lib/staffing-view-model';
import { CoverageCard } from '../../features/employee/ui/staffing/coverage-card';
import { PositionsCard } from '../../features/employee/ui/staffing/positions-card';
import { UnitFormDrawer } from '../../features/employee/ui/staffing/unit-form-drawer';
import { UnitsCard } from '../../features/employee/ui/staffing/units-card';
import { PositionFormDrawer } from '../../features/employee/ui/staffing/position-form-drawer';
import { StaffingFilters } from '../../features/employee/ui/staffing/staffing-filters';
import { nextSortOrder, useHashFilters } from '../../shared/lib/use-hash-filters';
import { PageHeader } from '../../shared/ui';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import styles from './staffing-page.module.css';

const PER_PAGE_OPTIONS = [20, 50, 100, 200];

const DEFAULT_STATE: StaffingUrlState = {
  q: '',
  positionId: '',
  departmentId: '',
  positionStatus: 'all',
  hasVacancy: false,
  unitStatus: 'all',
  unitEmployeeId: '',
  page: 1,
  perPage: 20,
  coverageSort: 'name',
  coverageOrder: 'asc',
};

const COVERAGE_DEFAULT_ORDER: Record<CoverageSortField, SortDirection> = {
  name: 'asc',
  department: 'asc',
  units: 'desc',
  occupied: 'desc',
  vacant: 'desc',
  rate: 'desc',
};

function parseNumericId(raw: string | null): string {
  return raw !== null && /^\d+$/.test(raw) && Number(raw) > 0 ? raw : '';
}

function parseStaffingState(params: URLSearchParams): StaffingUrlState {
  const positionStatusRaw = params.get('positionStatus');
  const positionStatus: PositionStatusFilter =
    positionStatusRaw === 'active' || positionStatusRaw === 'archived'
      ? positionStatusRaw
      : 'all';
  const unitStatusRaw = params.get('unitStatus');
  const unitStatus: UnitStatusFilter =
    unitStatusRaw === 'occupied' || unitStatusRaw === 'vacant' ? unitStatusRaw : 'all';
  const pageRaw = Number(params.get('page'));
  const perPageRaw = Number(params.get('perPage'));
  const sortRaw = params.get('coverageSort') ?? DEFAULT_STATE.coverageSort;
  const coverageSort = COVERAGE_SORT_FIELDS.includes(sortRaw as CoverageSortField)
    ? (sortRaw as CoverageSortField)
    : DEFAULT_STATE.coverageSort;
  const hasVacancyRaw = params.get('hasVacancy');

  return {
    q: (params.get('q') ?? '').slice(0, 255),
    positionId: parseNumericId(params.get('positionId')),
    departmentId: parseNumericId(params.get('departmentId')),
    positionStatus,
    hasVacancy: hasVacancyRaw === '1' || hasVacancyRaw === 'true',
    unitStatus,
    unitEmployeeId: parseNumericId(params.get('unitEmployeeId')),
    page: Number.isFinite(pageRaw) && pageRaw > 0 ? Math.floor(pageRaw) : 1,
    perPage: PER_PAGE_OPTIONS.includes(perPageRaw) ? perPageRaw : DEFAULT_STATE.perPage,
    coverageSort,
    coverageOrder: params.get('coverageOrder') === 'desc' ? 'desc' : 'asc',
  };
}

/** Штатное расписание: покрытие, должности и штатные единицы. */
export function StaffingPage() {
  const [state, update] = useHashFilters(DEFAULT_STATE, parseStaffingState);
  const [searchDraft, setSearchDraft] = useState<string | null>(null);
  const [highlightUnits, setHighlightUnits] = useState(false);
  const [positionFormOpen, setPositionFormOpen] = useState(false);
  const [editingPosition, setEditingPosition] = useState<StaffPosition | null>(null);
  const [unitFormOpen, setUnitFormOpen] = useState(false);
  const [editingUnit, setEditingUnit] = useState<StaffUnit | null>(null);
  const unitsSlotRef = useRef<HTMLDivElement>(null);
  const highlightTimer = useRef<number | null>(null);

  const canReadPositions = usePermission(PERMISSIONS.staffPositionRead);
  const canReadUnits = usePermission(PERMISSIONS.staffUnitRead);
  const canReadCoverage = usePermission(PERMISSIONS.staffingRead);
  const canCreatePosition = usePermission(PERMISSIONS.staffPositionCreate);
  const canUpdatePosition = usePermission(PERMISSIONS.staffPositionUpdate);
  const canDeletePosition = usePermission(PERMISSIONS.staffPositionDelete);
  const canCreateUnit = usePermission(PERMISSIONS.staffUnitCreate);
  const canUpdateUnit = usePermission(PERMISSIONS.staffUnitUpdate);
  const canDeleteUnit = usePermission(PERMISSIONS.staffUnitDelete);
  const canReleaseUnit = usePermission(PERMISSIONS.staffUnitRelease);

  const sharedFilters = useMemo<StaffingSharedFilters>(
    () => ({
      q: state.q,
      positionId: state.positionId,
      departmentId: state.departmentId,
      positionStatus: state.positionStatus,
      hasVacancy: state.hasVacancy,
    }),
    [state.q, state.positionId, state.departmentId, state.positionStatus, state.hasVacancy],
  );
  const localFilters = useMemo<StaffingUnitLocalFilters>(
    () => ({ unitStatus: state.unitStatus, unitEmployeeId: state.unitEmployeeId }),
    [state.unitStatus, state.unitEmployeeId],
  );
  const departmentId = state.departmentId === '' ? null : Number(state.departmentId);

  const positionsQuery = useStaffPositionsQuery(canReadPositions);
  const unitsQuery = useStaffUnitsQuery({}, canReadUnits);
  const coverageQuery = useStaffingCoverageQuery(departmentId, canReadCoverage);
  const departmentsQuery = useDepartmentsQuery({ isActive: true });
  const employeesQuery = useAllEmployeesQuery(canReadUnits);

  const positionsData = useMemo(() => positionsQuery.data ?? [], [positionsQuery.data]);
  const unitsData = useMemo(() => unitsQuery.data ?? [], [unitsQuery.data]);
  const coverageData = useMemo(
    () => coverageQuery.data?.positions ?? [],
    [coverageQuery.data],
  );
  const departmentsData = useMemo(() => departmentsQuery.data ?? [], [departmentsQuery.data]);
  const employeesData = useMemo(() => employeesQuery.data ?? [], [employeesQuery.data]);

  const positionsById = useMemo(() => {
    const map = new Map<number, StaffPosition>();
    for (const position of positionsData) map.set(position.id, position);
    return map;
  }, [positionsData]);
  const employeesById = useMemo(() => {
    const map = new Map<number, (typeof employeesData)[number]>();
    for (const employee of employeesData) map.set(employee.id, employee);
    return map;
  }, [employeesData]);

  const searchValue = searchDraft ?? state.q;
  useEffect(() => {
    const trimmed = searchValue.trim();
    if (trimmed === state.q) return;
    const timer = window.setTimeout(() => {
      update({ q: trimmed, page: 1 });
    }, 300);
    return () => window.clearTimeout(timer);
  }, [searchValue, state.q, update]);

  useEffect(() => {
    return () => {
      if (highlightTimer.current !== null) window.clearTimeout(highlightTimer.current);
    };
  }, []);

  const resetSearchDraft = useCallback(() => setSearchDraft(null), []);

  const changeSharedFilters = useCallback(
    (patch: Partial<StaffingSharedFilters>) => {
      update({ ...patch, page: 1 });
    },
    [update],
  );

  const resetSharedFilters = useCallback(() => {
    resetSearchDraft();
    update({
      q: '',
      positionId: '',
      departmentId: '',
      positionStatus: 'all',
      hasVacancy: false,
      page: 1,
    });
  }, [resetSearchDraft, update]);

  const changeLocalFilters = useCallback(
    (patch: Partial<StaffingUnitLocalFilters>) => {
      update({ ...patch, page: 1 });
    },
    [update],
  );

  const resetLocalFilters = useCallback(() => {
    update({ unitStatus: 'all', unitEmployeeId: '', page: 1 });
  }, [update]);

  const resetAllFilters = useCallback(() => {
    resetSearchDraft();
    update({
      q: '',
      positionId: '',
      departmentId: '',
      positionStatus: 'all',
      hasVacancy: false,
      unitStatus: 'all',
      unitEmployeeId: '',
      page: 1,
    });
  }, [resetSearchDraft, update]);

  const filteredCoverageRows = useMemo(() => {
    const rows = filterCoverageRows(coverageData, sharedFilters, positionsById);
    return sortCoverageRows(rows, state.coverageSort, state.coverageOrder);
  }, [
    coverageData,
    positionsById,
    sharedFilters,
    state.coverageSort,
    state.coverageOrder,
  ]);
  const coverageTotals = useMemo(
    () => calculateCoverageTotals(filteredCoverageRows),
    [filteredCoverageRows],
  );
  const filteredPositions = useMemo(
    () => filterPositions(positionsData, unitsData, sharedFilters),
    [positionsData, unitsData, sharedFilters],
  );
  const filteredUnits = useMemo(
    () => filterUnits(unitsData, positionsById, employeesById, sharedFilters, localFilters),
    [unitsData, positionsById, employeesById, sharedFilters, localFilters],
  );
  const unitsPage = useMemo(
    () => paginateItems(filteredUnits, state.page, state.perPage),
    [filteredUnits, state.page, state.perPage],
  );

  const activeSharedCount = countActiveSharedFilters(sharedFilters);
  const activeLocalCount = countActiveUnitFilters(localFilters);
  const hasPositions = positionsData.length > 0;
  const hasActivePositions = positionsData.some((position) => position.status === 'active');
  const selectedPositionId =
    state.positionId === '' ? null : Number(state.positionId);

  const changeCoverageSort = (field: CoverageSortField): void => {
    const next = nextSortOrder(
      state.coverageSort,
      state.coverageOrder,
      field,
      COVERAGE_DEFAULT_ORDER[field],
    );
    update({
      coverageSort: next.sort as CoverageSortField,
      coverageOrder: next.order,
    });
  };

  const handleCoverageSelect = (row: StaffingCoverageRow): void => {
    update({ positionId: String(row.positionId), page: 1 });
    setHighlightUnits(true);
    if (highlightTimer.current !== null) window.clearTimeout(highlightTimer.current);
    highlightTimer.current = window.setTimeout(() => setHighlightUnits(false), 1600);
    const reducedMotion =
      typeof window !== 'undefined' &&
      typeof window.matchMedia === 'function' &&
      window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    unitsSlotRef.current?.scrollIntoView({
      behavior: reducedMotion ? 'auto' : 'smooth',
      block: 'start',
    });
  };

  const handlePageChange = (page: number, perPage: number): void => {
    if (perPage !== state.perPage) {
      update({ page: 1, perPage });
      return;
    }
    update({ page });
  };

  const openCreatePosition = (): void => {
    setEditingPosition(null);
    setPositionFormOpen(true);
  };
  const openEditPosition = (position: StaffPosition): void => {
    setEditingPosition(position);
    setPositionFormOpen(true);
  };
  const openCreateUnit = (): void => {
    setEditingUnit(null);
    setUnitFormOpen(true);
  };
  const openEditUnit = (unit: StaffUnit): void => {
    setEditingUnit(unit);
    setUnitFormOpen(true);
  };

  const editingUnitEmployeeLabel = useMemo(() => {
    if (!editingUnit || editingUnit.employeeId === null) return null;
    const employee = employeesById.get(editingUnit.employeeId);
    if (!employee) return editingUnit.employeeName;
    return employee.position.trim() === ''
      ? employee.fullName
      : `${employee.fullName} · ${employee.position}`;
  }, [editingUnit, employeesById]);

  const primaryAction = hasPositions
    ? canCreateUnit && (
        <Button
          view="action"
          size="l"
          onClick={openCreateUnit}
          qa="staffing-primary-add-unit"
        >
          <Button.Icon>
            <Plus />
          </Button.Icon>
          Добавить единицу
        </Button>
      )
    : canCreatePosition && (
        <Button
          view="action"
          size="l"
          onClick={openCreatePosition}
          qa="staffing-primary-add-position"
        >
          <Button.Icon>
            <Plus />
          </Button.Icon>
          Добавить должность
        </Button>
      );

  const secondaryAction =
    hasPositions && canCreatePosition ? (
      <Button
        view="outlined"
        size="l"
        onClick={openCreatePosition}
        qa="staffing-secondary-add-position"
      >
        <Button.Icon>
          <Plus />
        </Button.Icon>
        Добавить должность
      </Button>
    ) : null;

  return (
    <div className={styles.page} data-qa="staffing-page">
      <div data-qa="staffing-page-header">
        <PageHeader
          title="Штатное расписание"
          subtitle="Должности, штатные единицы и покрытие вакансиями"
          actions={
            primaryAction || secondaryAction ? (
              <>
                {secondaryAction}
                {primaryAction}
              </>
            ) : undefined
          }
        />
      </div>

      <StaffingFilters
        filters={sharedFilters}
        searchValue={searchValue}
        positions={positionsData}
        departments={departmentsData}
        departmentsLoading={departmentsQuery.isLoading}
        activeCount={activeSharedCount}
        onSearchChange={setSearchDraft}
        onChange={changeSharedFilters}
        onReset={resetSharedFilters}
      />

      <div className={styles.topRow} data-qa="staffing-top-row">
        <div className={styles.column} data-qa="staffing-coverage-slot">
          <CoverageCard
            rows={filteredCoverageRows}
            totals={coverageTotals}
            asOf={coverageQuery.data?.asOf}
            isLoading={coverageQuery.isLoading}
            isError={coverageQuery.isError}
            onRetry={() => void coverageQuery.refetch()}
            sort={state.coverageSort}
            order={state.coverageOrder}
            onSort={changeCoverageSort}
            selectedPositionId={selectedPositionId}
            onSelectPosition={handleCoverageSelect}
            activeFiltersCount={activeSharedCount}
            onResetFilters={resetSharedFilters}
            hasAnyPositions={hasPositions}
            canCreatePosition={canCreatePosition}
            onCreatePosition={openCreatePosition}
          />
        </div>

        <div className={styles.column} data-qa="staffing-positions-slot">
          <PositionsCard
            positions={filteredPositions}
            totalCount={positionsData.length}
            isLoading={positionsQuery.isLoading}
            isError={positionsQuery.isError}
            onRetry={() => void positionsQuery.refetch()}
            activeFiltersCount={activeSharedCount}
            onResetFilters={resetSharedFilters}
            canCreate={canCreatePosition}
            canUpdate={canUpdatePosition}
            canDelete={canDeletePosition}
            onAdd={openCreatePosition}
            onEdit={openEditPosition}
          />
        </div>
      </div>

      <div ref={unitsSlotRef} className={styles.unitsSlot} data-qa="staffing-units-slot">
        <UnitsCard
          units={unitsPage}
          totalUnitsCount={unitsData.length}
          positions={positionsData}
          employeesById={employeesById}
          isLoading={unitsQuery.isLoading}
          isError={unitsQuery.isError}
          onRetry={() => void unitsQuery.refetch()}
          localFilters={localFilters}
          activeLocalCount={activeLocalCount}
          activeSharedCount={activeSharedCount}
          highlighted={highlightUnits}
          onLocalChange={changeLocalFilters}
          onResetLocal={resetLocalFilters}
          onResetAllFilters={resetAllFilters}
          onPageChange={handlePageChange}
          canCreate={canCreateUnit}
          canUpdate={canUpdateUnit}
          canDelete={canDeleteUnit}
          canRelease={canReleaseUnit}
          canCreatePosition={canCreatePosition}
          hasActivePositions={hasActivePositions}
          onAdd={openCreateUnit}
          onEdit={openEditUnit}
          onCreatePosition={openCreatePosition}
        />
      </div>

      <PositionFormDrawer
        open={positionFormOpen}
        position={editingPosition}
        onClose={() => {
          setPositionFormOpen(false);
        }}
      />

      <UnitFormDrawer
        open={unitFormOpen}
        unit={editingUnit}
        positions={positionsData}
        defaultPositionId={
          state.positionId === '' ? null : Number(state.positionId)
        }
        employeeLabel={editingUnitEmployeeLabel}
        onClose={() => {
          setUnitFormOpen(false);
          setEditingUnit(null);
        }}
      />
    </div>
  );
}
