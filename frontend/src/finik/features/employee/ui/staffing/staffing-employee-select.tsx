'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Select } from '@gravity-ui/uikit';
import type { SelectOption } from '@gravity-ui/uikit';
import { useDebouncedValue } from '../../../../shared/lib/use-debounced-value';
import { useEmployeesQuery } from '../../../payroll/api/payroll-api';
import styles from './staffing.module.css';

export interface StaffingEmployeeSelectProps {
  id?: string;
  value: string;
  onChange: (value: string) => void;
  label?: string;
  placeholder?: string;
  /** Добавить опцию «Все сотрудники» со значением `all`. */
  allOptionLabel?: string;
  /** Добавить опцию «Вакансия» со значением `vacancy`. */
  vacancyOptionLabel?: string;
  selectedLabel?: string | null;
  disabled?: boolean;
  error?: string | null;
  qa?: string;
}

/**
 * Поиск сотрудника через `/employees?search=` с debounce 300 мс.
 * Опции подписаны «ФИО · должность»; для фильтра доступна опция «Все»,
 * для формы — опция «Вакансия».
 */
export function StaffingEmployeeSelect({
  id,
  value,
  onChange,
  label,
  placeholder = 'Выберите сотрудника',
  allOptionLabel,
  vacancyOptionLabel,
  selectedLabel,
  disabled = false,
  error,
  qa = 'staffing-employee-select',
}: StaffingEmployeeSelectProps) {
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebouncedValue(search.trim(), 300);
  const query = useEmployeesQuery(
    debouncedSearch === '' ? {} : { search: debouncedSearch },
    1,
    50,
  );
  const employees = query.data?.items;

  const options = useMemo<SelectOption[]>(() => {
    const result: SelectOption[] = [];
    if (allOptionLabel !== undefined) {
      result.push({ value: 'all', content: allOptionLabel });
    }
    if (vacancyOptionLabel !== undefined) {
      result.push({ value: 'vacancy', content: vacancyOptionLabel });
    }
    for (const employee of employees ?? []) {
      if (employee.status === 'terminated' && String(employee.id) !== value) continue;
      const position = employee.position.trim();
      result.push({
        value: String(employee.id),
        content: position === '' ? employee.fullName : `${employee.fullName} · ${position}`,
      });
    }
    if (
      value !== '' &&
      value !== 'all' &&
      value !== 'vacancy' &&
      !result.some((option) => option.value === value)
    ) {
      result.push({
        value,
        content:
          selectedLabel && selectedLabel.trim() !== ''
            ? selectedLabel
            : `Сотрудник #${value}`,
      });
    }
    return result;
  }, [allOptionLabel, employees, selectedLabel, vacancyOptionLabel, value]);

  const isEmptyResult =
    !query.isLoading && !query.isError && (employees ?? []).length === 0 && debouncedSearch !== '';

  return (
    <div className={styles.fieldStack}>
      <Select
        id={id}
        label={label}
        aria-label={label}
        width="max"
        filterable
        filter={search}
        onFilterChange={setSearch}
        filterOption={() => true}
        filterPlaceholder="Поиск по ФИО или должности"
        placeholder={placeholder}
        loading={query.isLoading}
        value={value === '' ? [] : [value]}
        options={options}
        disabled={disabled}
        validationState={error ? 'invalid' : undefined}
        hasClear={false}
        onUpdate={(next) => {
          const nextValue = next[0];
          if (nextValue === undefined) return;
          onChange(nextValue);
          if (nextValue !== 'all' && nextValue !== 'vacancy') setSearch('');
        }}
        onOpenChange={(open) => {
          if (!open && search !== '') setSearch('');
        }}
        renderEmptyOptions={() => {
          if (query.isLoading) return <span>Загрузка…</span>;
          if (query.isError) return <span>Не удалось загрузить список</span>;
          return <span>Сотрудники не найдены</span>;
        }}
        qa={qa}
      />
      {error ? (
        <p className={styles.fieldError} role="alert" data-qa={`${qa}-error`}>
          {error}
        </p>
      ) : null}
      {query.isError ? (
        <div className={styles.inlineError} role="alert">
          <span>Не удалось загрузить сотрудников</span>
          <Button size="s" view="outlined" onClick={() => void query.refetch()}>
            Повторить
          </Button>
        </div>
      ) : null}
      {isEmptyResult ? (
        <span className={styles.fieldHint} role="status">
          Сотрудники не найдены — измените запрос
        </span>
      ) : null}
    </div>
  );
}
