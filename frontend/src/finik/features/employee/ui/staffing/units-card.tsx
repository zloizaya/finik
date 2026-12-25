'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Select, Tooltip } from '@gravity-ui/uikit';
import {
  PersonPlus,
  PersonXmark,
  Pencil,
  Plus,
  TrashBin,
} from '@gravity-ui/icons';
import { DatePicker } from '@gravity-ui/date-components';
import type { PaginatedResponse } from '../../../../shared/api/pagination';
import { UI_DATE_FORMAT, fromApiDate, toApiDate, today } from '../../../../shared/lib/date';
import { errorToMessage } from '../../../../shared/lib/form';
import { asKopecks, formatKopecks } from '../../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../../shared/lib/toasts';
import { ContentCard, DataPagination, EmptyState, ErrorState } from '../../../../shared/ui';
import { TableSkeleton } from '../../../../shared/ui/data-table';
import type { Employee } from '../../../../entities/employee';
import type { StaffPosition, StaffUnit } from '../../api/staffing-api';
import {
  useDeleteStaffUnitMutation,
  useReleaseStaffUnitMutation,
} from '../../api/staffing-api';
import { validateReleaseDate } from '../../lib/staffing-form-schemas';
import {
  formatRate,
  formatUnitDateLabel,
  resolveUnitEmployee,
  type StaffingUnitLocalFilters,
  type UnitStatusFilter,
} from '../../lib/staffing-view-model';
import { StaffingConfirmDialog } from './staffing-confirm-dialog';
import { StaffingEmployeeSelect } from './staffing-employee-select';
import { StaffingIconButton } from './staffing-icon-button';
import { StaffingStatusBadge, UnitStatusBadge } from './staffing-status-badge';
import styles from './staffing.module.css';

const STATUS_OPTIONS = [
  { value: 'all', content: 'Все статусы' },
  { value: 'occupied', content: 'Занятые' },
  { value: 'vacant', content: 'Вакантные' },
];

export interface UnitsCardProps {
  units: PaginatedResponse<StaffUnit>;
  totalUnitsCount: number;
  positions: readonly StaffPosition[];
  employeesById: ReadonlyMap<number, Employee>;
  isLoading: boolean;
  isError: boolean;
  onRetry: () => void;
  localFilters: StaffingUnitLocalFilters;
  activeLocalCount: number;
  activeSharedCount: number;
  highlighted: boolean;
  onLocalChange: (patch: Partial<StaffingUnitLocalFilters>) => void;
  onResetLocal: () => void;
  onResetAllFilters: () => void;
  onPageChange: (page: number, perPage: number) => void;
  canCreate: boolean;
  canUpdate: boolean;
  canDelete: boolean;
  canRelease: boolean;
  canCreatePosition: boolean;
  hasActivePositions: boolean;
  onAdd: () => void;
  onEdit: (unit: StaffUnit) => void;
  onCreatePosition: () => void;
}

function RateCell({ value }: { value: string }) {
  const formatted = formatRate(value);
  const tooltip = `Штатная ставка: ${formatted}. Полная ставка — 1,00`;
  return (
    <Tooltip content={tooltip} openDelay={300}>
      <span className={styles.rateValue} tabIndex={0} title={tooltip}>
        {formatted}
      </span>
    </Tooltip>
  );
}

function UnitRowActions({
  unit,
  positionName,
  canUpdate,
  canDelete,
  canRelease,
  onEdit,
  onRelease,
  onDelete,
  variant,
}: {
  unit: StaffUnit;
  positionName: string;
  canUpdate: boolean;
  canDelete: boolean;
  canRelease: boolean;
  onEdit: (unit: StaffUnit) => void;
  onRelease: (unit: StaffUnit) => void;
  onDelete: (unit: StaffUnit) => void;
  variant: 'table' | 'card';
}) {
  if (!canUpdate && !canDelete && !canRelease) return null;
  const vacant = unit.employeeId === null;
  const canReleaseNow =
    !vacant && canRelease && unit.isActive && unit.endDate === null;

  return (
    <div
      className={`${styles.rowActions} ${variant === 'card' ? styles.rowActionsCard : ''}`}
      data-qa={`staff-unit-actions-${unit.id}`}
    >
      {vacant && canUpdate ? (
        <StaffingIconButton
          label={`Закрыть вакансию «${positionName}»`}
          tooltip="Закрыть вакансию"
          icon={PersonPlus}
          view="outlined"
          showLabel
          buttonLabel="Закрыть вакансию"
          onClick={() => onEdit(unit)}
          qa={`staff-unit-close-vacancy-${unit.id}`}
        />
      ) : null}

      {!vacant && canUpdate ? (
        <StaffingIconButton
          label={`Редактировать штатную единицу «${positionName}»`}
          tooltip="Редактировать"
          icon={Pencil}
          onClick={() => onEdit(unit)}
          qa={`staff-unit-edit-${unit.id}`}
        />
      ) : null}

      {canReleaseNow ? (
        <StaffingIconButton
          label={`Освободить штатную единицу «${positionName}»`}
          tooltip="Освободить"
          icon={PersonXmark}
          view="outlined"
          showLabel
          buttonLabel="Освободить"
          onClick={() => onRelease(unit)}
          qa={`staff-unit-release-${unit.id}`}
        />
      ) : null}

      {canDelete ? (
        <StaffingIconButton
          label={
            vacant
              ? `Удалить вакантную единицу «${positionName}»`
              : `Удалить занятую единицу «${positionName}»`
          }
          tooltip={vacant ? 'Удалить' : undefined}
          icon={TrashBin}
          onClick={() => onDelete(unit)}
          disabled={!vacant}
          disabledReason={
            vacant
              ? undefined
              : 'Нельзя удалить занятую единицу — сначала освободите сотрудника'
          }
          qa={`staff-unit-delete-${unit.id}`}
        />
      ) : null}
    </div>
  );
}

/** Карточка штатных единиц: локальные фильтры, таблица/карточки, действия и подтверждения. */
export function UnitsCard({
  units,
  totalUnitsCount,
  positions,
  employeesById,
  isLoading,
  isError,
  onRetry,
  localFilters,
  activeLocalCount,
  activeSharedCount,
  highlighted,
  onLocalChange,
  onResetLocal,
  onResetAllFilters,
  onPageChange,
  canCreate,
  canUpdate,
  canDelete,
  canRelease,
  canCreatePosition,
  hasActivePositions,
  onAdd,
  onEdit,
  onCreatePosition,
}: UnitsCardProps) {
  const deleteMutation = useDeleteStaffUnitMutation();
  const releaseMutation = useReleaseStaffUnitMutation();
  const [deleting, setDeleting] = useState<StaffUnit | null>(null);
  const [releasing, setReleasing] = useState<StaffUnit | null>(null);
  const [releaseDate, setReleaseDate] = useState('');
  const [releaseError, setReleaseError] = useState<string | null>(null);

  const positionsById = new Map(positions.map((position) => [position.id, position]));
  const filterEmployee =
    localFilters.unitEmployeeId === ''
      ? undefined
      : employeesById.get(Number(localFilters.unitEmployeeId));
  const filterEmployeeLabel = filterEmployee
    ? filterEmployee.position.trim() === ''
      ? filterEmployee.fullName
      : `${filterEmployee.fullName} · ${filterEmployee.position}`
    : null;
  const filtered = activeLocalCount + activeSharedCount > 0;
  const page = units;

  const openRelease = (unit: StaffUnit): void => {
    setReleasing(unit);
    setReleaseDate(today());
    setReleaseError(null);
  };

  const release = (): void => {
    if (!releasing) return;
    const error = validateReleaseDate(releaseDate, releasing.startDate);
    if (error) {
      setReleaseError(error);
      return;
    }
    releaseMutation
      .mutateAsync({
        id: releasing.id,
        endDate: releaseDate === '' ? undefined : releaseDate,
      })
      .then(() => {
        notifySuccess('Штатная единица освобождена', releasing.employeeName ?? undefined);
        setReleasing(null);
        setReleaseError(null);
      })
      .catch((err: unknown) => {
        notifyError('Не удалось освободить штатную единицу', errorToMessage(err));
      });
  };

  const remove = (): void => {
    if (!deleting) return;
    deleteMutation
      .mutateAsync(deleting.id)
      .then(() => {
        notifySuccess('Штатная единица удалена');
        setDeleting(null);
      })
      .catch((err: unknown) => {
        notifyError('Не удалось удалить штатную единицу', errorToMessage(err));
      });
  };

  const positionName = (unit: StaffUnit): string =>
    unit.positionName ?? positionsById.get(unit.positionId)?.name ?? `Должность #${unit.positionId}`;

  const employeeCell = (unit: StaffUnit): React.ReactNode => {
    if (unit.employeeId === null) {
      return (
        <span className={styles.vacancyCell} data-qa={`staff-unit-vacancy-${unit.id}`}>
          <StaffingStatusBadge tone="warning">Вакансия</StaffingStatusBadge>
        </span>
      );
    }
    const employee = resolveUnitEmployee(unit, employeesById);
    if (!employee) return null;
    return (
      <span className={styles.nameCell}>
        <span className={styles.rowTitle}>{employee.fullName}</span>
        {employee.position ? (
          <span className={styles.rowMeta}>{employee.position}</span>
        ) : null}
      </span>
    );
  };

  let body: React.ReactNode;
  if (isLoading) {
    body = <TableSkeleton rows={5} columns={7} label="Загрузка штатных единиц" />;
  } else if (isError) {
    body = (
      <ErrorState
        message="Не удалось загрузить штатные единицы. Проверьте соединение и повторите попытку."
        onRetry={onRetry}
      />
    );
  } else if (page.total === 0) {
    body = filtered ? (
      <div data-qa="staffing-units-empty-filtered">
        <EmptyState
          title="Ничего не найдено"
          description="Измените фильтры штатных единиц или сбросьте все фильтры"
          action={
            <Button view="outlined" onClick={onResetAllFilters} qa="staffing-units-reset">
              Сбросить фильтры
            </Button>
          }
        />
      </div>
    ) : (
      <div data-qa="staffing-units-empty">
        <EmptyState
          title="Штатных единиц пока нет"
          description={
            hasActivePositions || !canCreatePosition
              ? 'Добавьте штатную единицу, назначьте сотрудника или оставьте её вакантной'
              : 'Сначала добавьте активную должность, чтобы создать штатную единицу'
          }
          action={
            canCreate && hasActivePositions ? (
              <Button view="action" onClick={onAdd} qa="staffing-units-empty-add">
                <Button.Icon>
                  <Plus />
                </Button.Icon>
                Добавить единицу
              </Button>
            ) : canCreatePosition && !hasActivePositions ? (
              <Button
                view="action"
                onClick={onCreatePosition}
                qa="staffing-units-empty-create-position"
              >
                <Button.Icon>
                  <Plus />
                </Button.Icon>
                Добавить должность
              </Button>
            ) : undefined
          }
        />
      </div>
    );
  } else {
    const rowActions = (unit: StaffUnit, variant: 'table' | 'card') => (
      <UnitRowActions
        unit={unit}
        positionName={positionName(unit)}
        canUpdate={canUpdate}
        canDelete={canDelete}
        canRelease={canRelease}
        onEdit={onEdit}
        onRelease={openRelease}
        onDelete={setDeleting}
        variant={variant}
      />
    );

    body = (
      <>
        <div className={styles.tableScroll}>
          <table
            className={styles.table}
            aria-label="Штатные единицы"
            data-qa="staffing-units-table"
          >
            <caption className={styles.srOnly}>Список штатных единиц</caption>
            <thead>
              <tr>
                <th scope="col" className={styles.stickyFirstCol}>
                  Должность
                </th>
                <th scope="col">Сотрудник или вакансия</th>
                <th scope="col" className={styles.rightCell}>
                  Ставка
                </th>
                <th scope="col" className={styles.rightCell}>
                  Оклад
                </th>
                <th scope="col">Дата</th>
                <th scope="col">Статус</th>
                <th scope="col" className={styles.actionsHeader}>
                  Действия
                </th>
              </tr>
            </thead>
            <tbody>
              {page.items.map((unit) => (
                <tr key={unit.id} data-qa={`staff-unit-${unit.id}`}>
                  <td className={styles.stickyFirstCol}>
                    <div className={styles.nameCell}>
                      <span className={styles.rowTitle}>{positionName(unit)}</span>
                      {positionsById.get(unit.positionId)?.departmentName ? (
                        <span className={styles.rowMeta}>
                          {positionsById.get(unit.positionId)?.departmentName}
                        </span>
                      ) : null}
                    </div>
                  </td>
                  <td>{employeeCell(unit)}</td>
                  <td className={styles.rightCell}>
                    <RateCell value={unit.rate} />
                  </td>
                  <td className={`${styles.rightCell} ${styles.salaryCell}`}>
                    {formatKopecks(asKopecks(unit.salaryKopecks))}
                  </td>
                  <td className={styles.dateCell}>
                    {formatUnitDateLabel(unit.startDate, unit.endDate)}
                  </td>
                  <td>
                    <UnitStatusBadge unit={unit} qa={`staff-unit-status-${unit.id}`} />
                  </td>
                  <td className={styles.actionsCell}>{rowActions(unit, 'table')}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        <div className={styles.mobileCards} data-qa="staffing-units-cards">
          <div role="list" aria-label="Штатные единицы" className={styles.mobileCardList}>
            {page.items.map((unit) => (
              <article
                key={unit.id}
                role="listitem"
                className={styles.mobileCard}
                aria-label={positionName(unit)}
                data-qa={`staff-unit-card-${unit.id}`}
              >
                <div className={styles.mobileCardHeader}>
                  <div className={styles.nameCell}>
                    <span className={styles.rowTitle}>{positionName(unit)}</span>
                    <span className={styles.rowMeta}>
                      {formatUnitDateLabel(unit.startDate, unit.endDate)}
                    </span>
                  </div>
                  <UnitStatusBadge unit={unit} />
                </div>
                <dl className={styles.mobileMeta}>
                  <div className={styles.mobileMetaRow}>
                    <dt>Сотрудник</dt>
                    <dd>{employeeCell(unit)}</dd>
                  </div>
                  <div className={styles.mobileMetaRow}>
                    <dt>Ставка</dt>
                    <dd>
                      <RateCell value={unit.rate} />
                    </dd>
                  </div>
                  <div className={styles.mobileMetaRow}>
                    <dt>Оклад</dt>
                    <dd className={styles.tabular}>
                      {formatKopecks(asKopecks(unit.salaryKopecks))}
                    </dd>
                  </div>
                  <div className={styles.mobileMetaRow}>
                    <dt>Дата</dt>
                    <dd>{formatUnitDateLabel(unit.startDate, unit.endDate)}</dd>
                  </div>
                </dl>
                <div className={styles.mobileCardActions}>{rowActions(unit, 'card')}</div>
              </article>
            ))}
          </div>
        </div>
        <div className={styles.paginationWrap}>
          <DataPagination page={page} onPageChange={onPageChange} />
        </div>
      </>
    );
  }

  return (
    <>
      <div
        data-qa="staffing-units-card"
        className={`${styles.cardWrap} ${highlighted ? styles.cardHighlighted : ''}`}
      >
        <ContentCard className={styles.card} role="region" ariaLabel="Штатные единицы">
          <div className={styles.cardHeader}>
            <div className={styles.cardTitleWrap}>
              <div className={styles.cardTitleLine}>
                <h2 className={styles.cardTitle}>Штатные единицы</h2>
                <span className={styles.countBadge} data-qa="staffing-units-count">
                  {page.total}
                  {totalUnitsCount !== page.total ? ` из ${totalUnitsCount}` : ''}
                </span>
              </div>
              <p className={styles.cardSubtitle}>Занятые и вакантные единицы штатного расписания</p>
            </div>
            {canCreate ? (
              <Tooltip
                content={
                  hasActivePositions ? 'Добавить штатную единицу' : 'Сначала добавьте активную должность'
                }
                openDelay={300}
              >
                <span className={styles.tooltipAnchor}>
                  <Button
                    view="outlined"
                    size="m"
                    onClick={onAdd}
                    disabled={!hasActivePositions}
                    qa="staffing-unit-add"
                  >
                    <Button.Icon>
                      <Plus />
                    </Button.Icon>
                    Добавить
                  </Button>
                </span>
              </Tooltip>
            ) : null}
          </div>

          <div className={styles.localFilters} data-qa="staffing-units-filters">
            <div className={styles.localFiltersGrid}>
              <div className={styles.filterField}>
                <Select
                  label="Статус единицы"
                  aria-label="Статус единицы"
                  width="max"
                  value={[localFilters.unitStatus]}
                  options={STATUS_OPTIONS}
                  onUpdate={(values) =>
                    onLocalChange({
                      unitStatus: (values[0] ?? 'all') as UnitStatusFilter,
                    })
                  }
                  qa="staffing-units-filter-status"
                />
              </div>
              <div className={styles.filterField}>
                <StaffingEmployeeSelect
                  value={localFilters.unitEmployeeId === '' ? 'all' : localFilters.unitEmployeeId}
                  onChange={(value) =>
                    onLocalChange({ unitEmployeeId: value === 'all' ? '' : value })
                  }
                  label="Сотрудник"
                  allOptionLabel="Все сотрудники"
                  placeholder="Все сотрудники"
                  selectedLabel={filterEmployeeLabel}
                  qa="staffing-units-filter-employee"
                />
              </div>
            </div>
            <div className={styles.localFiltersFooter}>
              <span
                className={styles.filtersCount}
                role="status"
                aria-live="polite"
                data-qa="staffing-units-filters-count"
              >
                Активных фильтров: {activeLocalCount}
              </span>
              <Button
                view="flat"
                size="s"
                onClick={onResetLocal}
                disabled={activeLocalCount === 0}
                qa="staffing-units-filters-reset"
              >
                Сбросить
              </Button>
            </div>
          </div>

          {body}
        </ContentCard>
      </div>

      <StaffingConfirmDialog
        open={releasing !== null}
        title="Освободить штатную единицу?"
        message={
          releasing
            ? `Сотрудник «${releasing.employeeName ?? 'Сотрудник'}» будет освобождён от должности «${positionName(releasing)}». После даты освобождения единица станет вакантной.`
            : ''
        }
        confirmLabel="Освободить"
        cancelLabel="Отмена"
        loading={releaseMutation.isPending}
        confirmDisabled={Boolean(releaseError)}
        onConfirm={release}
        onClose={() => {
          if (!releaseMutation.isPending) {
            setReleasing(null);
            setReleaseError(null);
          }
        }}
        qa="staffing-unit-release-dialog"
      >
        <div className={styles.dialogField}>
          <DatePicker
            label="Дата освобождения"
            format={UI_DATE_FORMAT}
            value={fromApiDate(releaseDate)}
            onUpdate={(value) => {
              const next = value ? toApiDate(value) : '';
              setReleaseDate(next);
              if (releasing) setReleaseError(validateReleaseDate(next, releasing.startDate));
            }}
            hasClear
            validationState={releaseError ? 'invalid' : undefined}
            errorMessage={releaseError ?? undefined}
            className={styles.dateControl}
          />
          <span className={styles.fieldHint}>
            Необязательно. По умолчанию — сегодня; после этой даты единица станет вакантной.
          </span>
        </div>
      </StaffingConfirmDialog>

      <StaffingConfirmDialog
        open={deleting !== null}
        title="Удалить штатную единицу?"
        message={
          deleting
            ? `Вакантная единица должности «${positionName(deleting)}» будет удалена. Действие нельзя отменить.`
            : ''
        }
        confirmLabel="Удалить"
        cancelLabel="Отмена"
        danger
        loading={deleteMutation.isPending}
        onConfirm={remove}
        onClose={() => {
          if (!deleteMutation.isPending) setDeleting(null);
        }}
        qa="staffing-unit-delete-dialog"
      />
    </>
  );
}
