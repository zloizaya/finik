'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useId, useMemo, useState } from 'react';
import { Button, Card, Icon, Label, SegmentedRadioGroup, Text, Tooltip } from '@gravity-ui/uikit';
import { DatePicker, RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import { isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { Xmark } from '@gravity-ui/icons';
import {
  UI_DATE_FORMAT,
  fromApiDate,
  isRangeValid,
  toApiDate,
} from '../../../shared/lib/date';
import { MEDIA_MOBILE, useMediaQuery } from '../../../shared/lib/use-media-query';
import { useDepartmentsQuery } from '../../departments/api/departments-api';
import { DepartmentSelect } from '../../departments/ui/department-select';
import { useProjectNameMap } from '../../projects/api/projects-api';
import { ProjectSelect } from '../../projects/ui/project-select';
import {
  reportsBaselineFilters,
  type ReportsBaseline,
  type ReportsFilters,
} from '../model/reports-view-state';
import { buildReportFilterChips } from '../model/report-filter-chips';
import {
  detectPeriodPreset,
  periodPresetRange,
  type ReportPeriodPreset,
} from '../model/report-period-presets';
import styles from './reports-filters.module.css';

interface ReportsFiltersCardProps {
  filters: ReportsFilters;
  activeFilterCount: number;
  canResetFilters: boolean;
  isPeriodTab: boolean;
  isAsOfTab: boolean;
  projectEnabled: boolean;
  departmentDisabled: boolean;
  /** Подсказка, почему подразделение недоступно. */
  departmentHint: string;
  onUpdate: (patch: Partial<ReportsBaseline>) => void;
  onResetAll: () => void;
}

export function ReportsFiltersCard({
  filters,
  activeFilterCount,
  canResetFilters,
  isPeriodTab,
  isAsOfTab,
  projectEnabled,
  departmentDisabled,
  departmentHint,
  onUpdate,
  onResetAll,
}: ReportsFiltersCardProps) {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const [mobileOpen, setMobileOpen] = useState(false);
  const gridId = useId();
  const baseline = useMemo(() => reportsBaselineFilters(), []);

  const projectNames = useProjectNameMap(
    projectEnabled && filters.projectId !== null ? [filters.projectId] : [],
    projectEnabled && filters.projectId !== null,
  );
  const departmentsQuery = useDepartmentsQuery({ isActive: true });
  const departmentName =
    filters.departmentId === null
      ? null
      : departmentsQuery.data?.find((department) => department.id === filters.departmentId)?.name ?? null;

  const rangePickerValue = useMemo<{ start: DateTime; end: DateTime } | null>(() => {
    const start = fromApiDate(filters.from);
    const end = fromApiDate(filters.to);
    if (!start || !end) return null;
    return { start, end };
  }, [filters.from, filters.to]);
  const asOfValue = useMemo(() => fromApiDate(filters.asOf), [filters.asOf]);
  const rangeValid = isRangeValid(filters.from, filters.to);
  const activePreset: ReportPeriodPreset = isPeriodTab
    ? detectPeriodPreset(filters.from, filters.to)
    : 'custom';

  const handleRangeUpdate = (value: RangeValue<DateTime> | null) => {
    const start = value?.start && isDateTimeValid(value.start) ? toApiDate(value.start) : null;
    const end = value?.end && isDateTimeValid(value.end) ? toApiDate(value.end) : null;
    if (!start || !end || !isRangeValid(start, end)) return;
    onUpdate({ from: start, to: end });
  };

  const handleAsOfUpdate = (value: DateTime | null) => {
    if (!value || !isDateTimeValid(value)) return;
    onUpdate({ asOf: toApiDate(value) });
  };

  const chips = buildReportFilterChips(filters, baseline, {
    projectName: filters.projectId === null ? null : projectNames.get(filters.projectId),
    departmentName,
  });

  const gridHidden = isMobile && !mobileOpen;

  return (
    <Card view="raised" className={styles.filterCard} qa="reports-filters-card">
      <div className={styles.header}>
        <div className={styles.titleRow}>
          <Text as="h2" variant="subheader-2">
            Фильтры
          </Text>
          <Label
            theme={activeFilterCount > 0 ? 'info' : 'normal'}
            size="s"
            qa="reports-active-filters-count"
            aria-label={`Активно фильтров: ${activeFilterCount}`}
          >
            Активно: {activeFilterCount}
          </Label>
        </div>
        <div className={styles.headerActions}>
          {isMobile ? (
            <Button
              view="flat"
              size="s"
              onClick={() => setMobileOpen((open) => !open)}
              aria-expanded={mobileOpen}
              aria-controls={gridId}
              qa="reports-filters-toggle"
            >
              {mobileOpen ? 'Скрыть фильтры' : 'Показать фильтры'}
            </Button>
          ) : null}
          <Tooltip
            content={
              canResetFilters
                ? 'Сбросить все фильтры отчёта'
                : 'Все фильтры уже установлены по умолчанию'
            }
          >
            <span className={styles.resetAnchor} tabIndex={canResetFilters ? undefined : 0}>
              <Button
                view="flat"
                size="s"
                onClick={onResetAll}
                disabled={!canResetFilters}
                qa="reports-reset-filters"
              >
                Сбросить все
              </Button>
            </span>
          </Tooltip>
        </div>
      </div>

      {chips.length > 0 ? (
        <div className={styles.chips} data-qa="reports-active-filter-chips" aria-label="Активные фильтры">
          {chips.map((chip) => (
            <Button
              key={chip.key}
              view="flat"
              size="s"
              className={styles.chip}
              onClick={() => onUpdate(chip.patch)}
              aria-label={`Убрать фильтр: ${chip.label}`}
              qa={`reports-filter-chip-${chip.key}`}
            >
              <span className={styles.chipLabel}>{chip.label}</span>
              <Icon data={Xmark} size={12} aria-hidden />
            </Button>
          ))}
        </div>
      ) : null}

      <div
        id={gridId}
        className={gridHidden ? `${styles.filterGrid} ${styles.filterGridHidden}` : styles.filterGrid}
        data-qa="reports-filters-grid"
      >
        {isPeriodTab ? (
          <div className={styles.filterField} data-qa="report-range-picker">
            <span className={styles.filterLabel}>Период отчёта</span>
            <div className={styles.presetGroup} data-qa="report-presets">
              <SegmentedRadioGroup
                value={activePreset}
                onUpdate={(value) => {
                  if (value === 'month' || value === 'quarter' || value === 'year') {
                    onUpdate(periodPresetRange(value));
                  }
                }}
                aria-label="Пресеты периода"
              >
                <SegmentedRadioGroup.Option value="month">Месяц</SegmentedRadioGroup.Option>
                <SegmentedRadioGroup.Option value="quarter">Квартал</SegmentedRadioGroup.Option>
                <SegmentedRadioGroup.Option value="year">Год</SegmentedRadioGroup.Option>
                <SegmentedRadioGroup.Option value="custom">Произвольный</SegmentedRadioGroup.Option>
              </SegmentedRadioGroup>
            </div>
            <RangeDatePicker
              value={rangePickerValue}
              onUpdate={handleRangeUpdate}
              format={UI_DATE_FORMAT}
              validationState={rangeValid ? undefined : 'invalid'}
              errorMessage={rangeValid ? undefined : 'Дата начала позже даты окончания'}
              aria-label="Период отчёта"
            />
          </div>
        ) : null}

        {isAsOfTab ? (
          <div className={styles.filterField} data-qa="report-asof-picker">
            <span className={styles.filterLabel}>На дату</span>
            <DatePicker
              value={asOfValue}
              onUpdate={handleAsOfUpdate}
              format={UI_DATE_FORMAT}
              aria-label="На дату"
            />
          </div>
        ) : null}

        {projectEnabled ? (
          <>
            <div className={styles.filterField} data-qa="report-project-select">
              <span className={styles.filterLabel}>Проект</span>
              <ProjectSelect
                value={filters.projectId}
                onChange={(value) => onUpdate({ projectId: value })}
                emptyLabel="Все проекты"
                width="max"
              />
            </div>
            <div className={styles.filterField} data-qa="report-department-select">
              <span className={styles.filterLabel}>Подразделение</span>
              {departmentDisabled ? (
                <Tooltip content={departmentHint}>
                  <span className={styles.disabledWrap} tabIndex={0}>
                    <DepartmentSelect
                      value={filters.departmentId === null ? '' : String(filters.departmentId)}
                      onUpdate={(value) =>
                        onUpdate({ departmentId: value === '' ? null : Number(value) })
                      }
                      placeholder="Все подразделения"
                      qa="report-department-select-input"
                      hideLabel
                      disabled
                    />
                  </span>
                </Tooltip>
              ) : (
                <DepartmentSelect
                  value={filters.departmentId === null ? '' : String(filters.departmentId)}
                  onUpdate={(value) =>
                    onUpdate({ departmentId: value === '' ? null : Number(value) })
                  }
                  placeholder="Все подразделения"
                  qa="report-department-select-input"
                  hideLabel
                />
              )}
            </div>
            <div className={styles.filterField} data-qa="report-method-select">
              <Tooltip content="Кассовый метод — по факту движения денег; начисленный — по документам периода.">
                <span className={styles.filterLabel} tabIndex={0}>
                  Метод учёта
                </span>
              </Tooltip>
              <SegmentedRadioGroup
                value={filters.method}
                onUpdate={(value) => {
                  if (value === 'cash' || value === 'accrual') onUpdate({ method: value });
                }}
                aria-label="Метод учёта"
              >
                <SegmentedRadioGroup.Option value="cash">Кассовый</SegmentedRadioGroup.Option>
                <SegmentedRadioGroup.Option value="accrual">Начисления</SegmentedRadioGroup.Option>
              </SegmentedRadioGroup>
            </div>
          </>
        ) : null}
      </div>

      {!rangeValid ? (
        <Text color="danger" variant="caption-2" role="alert">
          Дата начала позже даты окончания — измените период.
        </Text>
      ) : null}
    </Card>
  );
}
