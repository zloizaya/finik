'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Icon, Tooltip } from '@gravity-ui/uikit';
import {
  ArrowDown,
  ArrowUp,
  ArrowUpArrowDown,
  Briefcase,
  Plus,
} from '@gravity-ui/icons';
import { formatDateRu } from '../../../../shared/lib/date';
import { isInteractiveRowClick } from '../../../../shared/lib/table';
import { ContentCard, EmptyState, ErrorState } from '../../../../shared/ui';
import { TableSkeleton } from '../../../../shared/ui/data-table';
import type { StaffingCoverageRow } from '../../api/staffing-api';
import {
  formatRate,
  type CoverageSortField,
  type CoverageTotals,
  type SortDirection,
} from '../../lib/staffing-view-model';
import { StaffingStatusBadge } from './staffing-status-badge';
import styles from './staffing.module.css';

export interface CoverageCardProps {
  rows: StaffingCoverageRow[];
  totals: CoverageTotals;
  asOf?: string;
  isLoading: boolean;
  isError: boolean;
  onRetry: () => void;
  sort: CoverageSortField;
  order: SortDirection;
  onSort: (field: CoverageSortField) => void;
  selectedPositionId: number | null;
  onSelectPosition: (row: StaffingCoverageRow) => void;
  activeFiltersCount: number;
  onResetFilters: () => void;
  hasAnyPositions: boolean;
  canCreatePosition: boolean;
  onCreatePosition: () => void;
}

const SORT_LABEL: Record<CoverageSortField, string> = {
  name: 'Должность',
  department: 'Подразделение',
  units: 'Единиц',
  occupied: 'Занято',
  vacant: 'Вакантно',
  rate: 'Ставка',
};

function ariaSort(
  field: CoverageSortField,
  sort: CoverageSortField,
  order: SortDirection,
): 'ascending' | 'descending' | 'none' {
  if (sort !== field) return 'none';
  return order === 'asc' ? 'ascending' : 'descending';
}

function CoverageSortButton({
  field,
  sort,
  order,
  onSort,
  align = 'start',
}: {
  field: CoverageSortField;
  sort: CoverageSortField;
  order: SortDirection;
  onSort: (field: CoverageSortField) => void;
  align?: 'start' | 'end';
}) {
  const active = sort === field;
  const direction = active
    ? order === 'asc'
      ? 'по возрастанию'
      : 'по убыванию'
    : 'не задана';

  return (
    <button
      type="button"
      className={`${styles.sortButton} ${align === 'end' ? styles.sortButtonEnd : ''}`}
      onClick={() => onSort(field)}
      aria-label={`${SORT_LABEL[field]}: сортировка ${direction}`}
      data-qa={`staffing-coverage-sort-${field}`}
    >
      <span>{SORT_LABEL[field]}</span>
      <Icon
        data={active ? (order === 'asc' ? ArrowUp : ArrowDown) : ArrowUpArrowDown}
        size={14}
        className={active ? undefined : styles.sortIdle}
        aria-hidden
      />
    </button>
  );
}

function RateCell({ value, occupied, vacant }: { value: string; occupied: string; vacant: string }) {
  const formatted = formatRate(value);
  const tooltip = `Занятая ставка: ${formatRate(occupied)} · вакантная: ${formatRate(vacant)}`;
  return (
    <Tooltip content={tooltip} openDelay={300}>
      <span className={styles.rateValue} tabIndex={0} title={tooltip}>
        {formatted}
      </span>
    </Tooltip>
  );
}

function CoverageEmpty({
  filtered,
  hasAnyPositions,
  canCreatePosition,
  onResetFilters,
  onCreatePosition,
}: {
  filtered: boolean;
  hasAnyPositions: boolean;
  canCreatePosition: boolean;
  onResetFilters: () => void;
  onCreatePosition: () => void;
}) {
  if (filtered) {
    return (
      <div data-qa="staffing-coverage-empty-filtered">
        <EmptyState
          title="Ничего не найдено"
          description="Измените фильтры или сбросьте их, чтобы увидеть покрытие штата"
          action={
            <Button view="outlined" onClick={onResetFilters} qa="staffing-coverage-reset">
              Сбросить фильтры
            </Button>
          }
        />
      </div>
    );
  }

  const firstRun = !hasAnyPositions;
  return (
    <div data-qa="staffing-coverage-empty">
      <EmptyState
        icon={<Briefcase width={40} height={40} aria-hidden />}
        title={firstRun ? 'Штатное расписание пока пусто' : 'Нет активных должностей'}
        description={
          firstRun
            ? 'Начните с должности, затем добавьте штатные единицы и назначьте сотрудников'
            : 'Восстановите должность из архива или добавьте новую, чтобы рассчитать покрытие'
        }
        action={
          canCreatePosition ? (
            <Button view="action" onClick={onCreatePosition} qa="staffing-coverage-create-position">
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
}

/** Карточка покрытия штата: сортируемая таблица с итогами и мобильными карточками. */
export function CoverageCard({
  rows,
  totals,
  asOf,
  isLoading,
  isError,
  onRetry,
  sort,
  order,
  onSort,
  selectedPositionId,
  onSelectPosition,
  activeFiltersCount,
  onResetFilters,
  hasAnyPositions,
  canCreatePosition,
  onCreatePosition,
}: CoverageCardProps) {
  const filtered = activeFiltersCount > 0;
  let body: React.ReactNode;

  if (isLoading) {
    body = <TableSkeleton rows={4} columns={6} label="Загрузка покрытия штата" />;
  } else if (isError) {
    body = (
      <ErrorState
        message="Не удалось загрузить покрытие штата. Проверьте соединение и повторите попытку."
        onRetry={onRetry}
      />
    );
  } else if (rows.length === 0) {
    body = (
      <CoverageEmpty
        filtered={filtered}
        hasAnyPositions={hasAnyPositions}
        canCreatePosition={canCreatePosition}
        onResetFilters={onResetFilters}
        onCreatePosition={onCreatePosition}
      />
    );
  } else {
    body = (
      <>
        <div className={styles.tableScroll}>
          <table
            className={styles.table}
            aria-label="Покрытие штатного расписания"
            data-qa="staffing-coverage-table"
          >
            <caption className={styles.srOnly}>
              Покрытие штатного расписания по должностям
            </caption>
            <thead>
              <tr>
                <th scope="col" aria-sort={ariaSort('name', sort, order)} className={styles.stickyFirstCol}>
                  <CoverageSortButton field="name" sort={sort} order={order} onSort={onSort} />
                </th>
                <th
                  scope="col"
                  aria-sort={ariaSort('department', sort, order)}
                  className={styles.colDepartment}
                >
                  <CoverageSortButton
                    field="department"
                    sort={sort}
                    order={order}
                    onSort={onSort}
                  />
                </th>
                <th
                  scope="col"
                  aria-sort={ariaSort('units', sort, order)}
                  className={styles.rightCell}
                >
                  <CoverageSortButton field="units" sort={sort} order={order} onSort={onSort} align="end" />
                </th>
                <th
                  scope="col"
                  aria-sort={ariaSort('occupied', sort, order)}
                  className={styles.rightCell}
                >
                  <CoverageSortButton
                    field="occupied"
                    sort={sort}
                    order={order}
                    onSort={onSort}
                    align="end"
                  />
                </th>
                <th
                  scope="col"
                  aria-sort={ariaSort('vacant', sort, order)}
                  className={styles.rightCell}
                >
                  <CoverageSortButton
                    field="vacant"
                    sort={sort}
                    order={order}
                    onSort={onSort}
                    align="end"
                  />
                </th>
                <th
                  scope="col"
                  aria-sort={ariaSort('rate', sort, order)}
                  className={styles.rightCell}
                >
                  <CoverageSortButton field="rate" sort={sort} order={order} onSort={onSort} align="end" />
                </th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => {
                const selected = selectedPositionId === row.positionId;
                return (
                  <tr
                    key={row.positionId}
                    className={`${styles.clickableRow} ${selected ? styles.selectedRow : ''}`}
                    data-qa={`staffing-coverage-${row.positionId}`}
                    data-selected={selected ? 'true' : undefined}
                    onClick={(event) => {
                      if (!isInteractiveRowClick(event)) onSelectPosition(row);
                    }}
                  >
                    <td className={styles.stickyFirstCol}>
                      <button
                        type="button"
                        className={styles.rowSelectButton}
                        onClick={() => onSelectPosition(row)}
                        aria-label={`Показать штатные единицы должности «${row.name}»`}
                        data-qa={`staffing-coverage-select-${row.positionId}`}
                      >
                        <span className={styles.rowTitle}>{row.name}</span>
                        <span className={styles.rowMeta}>{row.code}</span>
                      </button>
                    </td>
                    <td className={styles.colDepartment}>
                      {row.departmentName ? (
                        row.departmentName
                      ) : (
                        <span className={styles.muted}>Не указано</span>
                      )}
                    </td>
                    <td className={styles.rightCell}>{row.units}</td>
                    <td className={styles.rightCell}>{row.occupied}</td>
                    <td className={styles.rightCell}>
                      {row.vacant > 0 ? (
                        <StaffingStatusBadge
                          tone="warning"
                          qa={`staffing-coverage-vacant-${row.positionId}`}
                        >
                          {row.vacant}
                        </StaffingStatusBadge>
                      ) : (
                        <span className={styles.muted}>0</span>
                      )}
                    </td>
                    <td className={styles.rightCell}>
                      <RateCell
                        value={row.occupiedRate}
                        occupied={row.occupiedRate}
                        vacant={row.vacantRate}
                      />
                    </td>
                  </tr>
                );
              })}
            </tbody>
            <tfoot>
              <tr data-qa="staffing-coverage-totals">
                <th scope="row" colSpan={2} className={styles.totalLabel}>
                  Итого
                </th>
                <td className={styles.rightCell}>{totals.units}</td>
                <td className={styles.rightCell}>{totals.occupied}</td>
                <td className={styles.rightCell}>
                  {totals.vacant > 0 ? (
                    <StaffingStatusBadge tone="warning">{totals.vacant}</StaffingStatusBadge>
                  ) : (
                    <span className={styles.muted}>0</span>
                  )}
                </td>
                <td className={styles.rightCell}>
                  <RateCell
                    value={totals.occupiedRate}
                    occupied={totals.occupiedRate}
                    vacant={totals.vacantRate}
                  />
                </td>
              </tr>
            </tfoot>
          </table>
        </div>

        <div className={styles.mobileCards} data-qa="staffing-coverage-cards">
          <div role="list" aria-label="Покрытие штатного расписания" className={styles.mobileCardList}>
            {rows.map((row) => {
              const selected = selectedPositionId === row.positionId;
              return (
                <div key={row.positionId} role="listitem" className={styles.mobileCardItem}>
                  <article
                    role="button"
                    tabIndex={0}
                    className={`${styles.mobileCard} ${styles.mobileCardInteractive} ${
                      selected ? styles.selectedCard : ''
                    }`}
                    aria-label={`Показать штатные единицы должности «${row.name}»`}
                    data-qa={`staffing-coverage-card-${row.positionId}`}
                    onClick={() => onSelectPosition(row)}
                    onKeyDown={(event) => {
                      if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        onSelectPosition(row);
                      }
                    }}
                  >
                    <div className={styles.mobileCardHeader}>
                      <span className={styles.rowTitle}>{row.name}</span>
                      <span className={styles.rowMeta}>{row.code}</span>
                    </div>
                    <dl className={styles.mobileMeta}>
                      <div className={styles.mobileMetaRow}>
                        <dt>Подразделение</dt>
                        <dd>
                          {row.departmentName ?? <span className={styles.muted}>Не указано</span>}
                        </dd>
                      </div>
                      <div className={styles.mobileMetaRow}>
                        <dt>Единиц</dt>
                        <dd className={styles.tabular}>{row.units}</dd>
                      </div>
                      <div className={styles.mobileMetaRow}>
                        <dt>Занято</dt>
                        <dd className={styles.tabular}>{row.occupied}</dd>
                      </div>
                      <div className={styles.mobileMetaRow}>
                        <dt>Вакантно</dt>
                        <dd>
                          {row.vacant > 0 ? (
                            <StaffingStatusBadge tone="warning">{row.vacant}</StaffingStatusBadge>
                          ) : (
                            <span className={styles.muted}>0</span>
                          )}
                        </dd>
                      </div>
                      <div className={styles.mobileMetaRow}>
                        <dt>Ставка</dt>
                        <dd>
                          <RateCell
                            value={row.occupiedRate}
                            occupied={row.occupiedRate}
                            vacant={row.vacantRate}
                          />
                        </dd>
                      </div>
                    </dl>
                  </article>
                </div>
              );
            })}
          </div>
          <div className={styles.mobileTotals} data-qa="staffing-coverage-totals-mobile">
            <span className={styles.totalLabel}>Итого</span>
            <span className={styles.tabular}>
              {totals.units} ед. · {totals.occupied} зан. · {totals.vacant} вак. ·{' '}
              {formatRate(totals.occupiedRate)} ст.
            </span>
          </div>
        </div>
      </>
    );
  }

  return (
    <div data-qa="staffing-coverage-card" className={styles.cardWrap}>
      <ContentCard className={styles.card} role="region" ariaLabel="Покрытие штата">
        <div className={styles.cardHeader}>
          <div className={styles.cardTitleWrap}>
            <h2 className={styles.cardTitle}>Покрытие</h2>
            <p className={styles.cardSubtitle}>
              {asOf ? `На ${formatDateRu(asOf)}` : 'Укомплектованность штатных должностей'}
            </p>
          </div>
          {rows.length > 0 ? (
            <span className={styles.headerMeta} data-qa="staffing-coverage-count">
              Должностей: {rows.length}
            </span>
          ) : null}
        </div>
        {body}
      </ContentCard>
    </div>
  );
}
