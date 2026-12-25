'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Checkbox, Select, TextInput } from '@gravity-ui/uikit';
import { Xmark } from '@gravity-ui/icons';
import type { Department } from '../../../../entities/department';
import type { StaffPosition } from '../../api/staffing-api';
import type {
  PositionStatusFilter,
  StaffingSharedFilters,
} from '../../lib/staffing-view-model';
import styles from './staffing.module.css';

const STATUS_OPTIONS = [
  { value: 'all', content: 'Все статусы' },
  { value: 'active', content: 'Активные' },
  { value: 'archived', content: 'В архиве' },
];

export interface StaffingFiltersProps {
  filters: StaffingSharedFilters;
  searchValue: string;
  positions: readonly StaffPosition[];
  departments: readonly Department[];
  departmentsLoading?: boolean;
  activeCount: number;
  onSearchChange: (value: string) => void;
  onChange: (patch: Partial<StaffingSharedFilters>) => void;
  onReset: () => void;
}

/** Общие фильтры над карточками покрытия, должностей и штатных единиц. */
export function StaffingFilters({
  filters,
  searchValue,
  positions,
  departments,
  departmentsLoading = false,
  activeCount,
  onSearchChange,
  onChange,
  onReset,
}: StaffingFiltersProps) {
  const positionOptions = [
    { value: 'all', content: 'Все должности' },
    ...positions.map((position) => ({
      value: String(position.id),
      content: `${position.name} (${position.code})`,
    })),
  ];
  const departmentOptions = [
    { value: 'all', content: 'Все подразделения' },
    ...departments.map((department) => ({
      value: String(department.id),
      content: department.name,
    })),
  ];

  return (
    <section
      className={styles.filtersPanel}
      role="search"
      aria-label="Фильтры штатного расписания"
      data-qa="staffing-filters"
    >
      <div className={styles.filtersGrid}>
        <div className={styles.filterField}>
          <TextInput
            label="Поиск"
            placeholder="Должность, код или подразделение"
            value={searchValue}
            onUpdate={onSearchChange}
            hasClear
            qa="staffing-filter-search"
          />
        </div>

        <div className={styles.filterField}>
          <Select
            label="Должность"
            aria-label="Должность"
            width="max"
            filterable
            value={[filters.positionId === '' ? 'all' : filters.positionId]}
            options={positionOptions}
            onUpdate={(values) =>
              onChange({
                positionId: values[0] === undefined || values[0] === 'all' ? '' : values[0],
              })
            }
            qa="staffing-filter-position"
          />
        </div>

        <div className={styles.filterField}>
          <Select
            label="Подразделение"
            aria-label="Подразделение"
            width="max"
            filterable
            loading={departmentsLoading}
            value={[filters.departmentId === '' ? 'all' : filters.departmentId]}
            options={departmentOptions}
            onUpdate={(values) =>
              onChange({
                departmentId: values[0] === undefined || values[0] === 'all' ? '' : values[0],
              })
            }
            qa="staffing-filter-department"
          />
        </div>

        <div className={styles.filterField}>
          <Select
            label="Статус должности"
            aria-label="Статус должности"
            width="max"
            value={[filters.positionStatus]}
            options={STATUS_OPTIONS}
            onUpdate={(values) =>
              onChange({
                positionStatus: (values[0] ?? 'all') as PositionStatusFilter,
              })
            }
            qa="staffing-filter-status"
          />
        </div>

        <div className={styles.filterCheckbox}>
          <Checkbox
            checked={filters.hasVacancy}
            onUpdate={(checked) => onChange({ hasVacancy: checked })}
            content="Есть вакансии"
            qa="staffing-filter-has-vacancy"
          />
        </div>
      </div>

      <div className={styles.filtersFooter}>
        <span className={styles.filtersCount} role="status" aria-live="polite" data-qa="staffing-filters-count">
          Активных фильтров: {activeCount}
        </span>
        <Button
          view="flat"
          size="s"
          onClick={onReset}
          disabled={activeCount === 0}
          qa="staffing-filters-reset"
        >
          <Button.Icon>
            <Xmark />
          </Button.Icon>
          Сбросить фильтры
        </Button>
      </div>
    </section>
  );
}
