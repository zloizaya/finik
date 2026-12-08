/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { Button, Select } from '@gravity-ui/uikit';
import { Xmark } from '@gravity-ui/icons';
import { FilterBar } from '../../../shared/ui';
import type { AbsenceEmployee, AbsenceType } from '../../../entities/absence';
import styles from './absences.module.css';

export interface AbsenceFiltersProps {
  types: AbsenceType[];
  employees: AbsenceEmployee[];
  typeId: number | null;
  employeeId: number | null;
  onTypeChange: (typeId: number | null) => void;
  onEmployeeChange: (employeeId: number | null) => void;
  onReset: () => void;
}

/** Фильтры календаря отсутствий: тип и сотрудник. */
export function AbsenceFilters({
  types,
  employees,
  typeId,
  employeeId,
  onTypeChange,
  onEmployeeChange,
  onReset,
}: AbsenceFiltersProps) {
  const hasFilters = typeId !== null || employeeId !== null;

  return (
    <FilterBar>
      <div className={styles.filterField}>
        <Select
          size="m"
          width="max"
          value={[typeId === null ? 'all' : String(typeId)]}
          onUpdate={(values) => {
            const value = values[0];
            onTypeChange(value === undefined || value === 'all' ? null : Number(value));
          }}
          options={[
            { value: 'all', content: 'Все типы' },
            ...types.map((type) => ({ value: String(type.id), content: type.name })),
          ]}
          qa="absence-filter-type"
        />
      </div>

      <div className={styles.filterField}>
        <Select
          size="m"
          width="max"
          value={[employeeId === null ? 'all' : String(employeeId)]}
          onUpdate={(values) => {
            const value = values[0];
            onEmployeeChange(value === undefined || value === 'all' ? null : Number(value));
          }}
          options={[
            { value: 'all', content: 'Все сотрудники' },
            ...employees.map((employee) => ({
              value: String(employee.employeeId),
              content: employee.fullName,
            })),
          ]}
          qa="absence-filter-employee"
        />
      </div>

      {hasFilters ? (
        <Button view="flat" onClick={onReset} qa="absence-filter-reset">
          <Xmark width={16} height={16} />
          Сбросить
        </Button>
      ) : null}
    </FilterBar>
  );
}
