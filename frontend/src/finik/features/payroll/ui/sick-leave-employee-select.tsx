'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Select } from '@gravity-ui/uikit';
import { useDebouncedValue } from '../../../shared/lib/use-debounced-value';
import { useEmployeesQuery } from '../api/payroll-api';
import styles from './sick-leave-employee-select.module.css';

export interface SickLeaveEmployeeSelectProps {
  id: string;
  value: string;
  selectedLabel?: string | null;
  onChange: (value: string) => void;
  disabled?: boolean;
  error?: string | null;
  qa?: string;
  searchDelayMs?: number;
}

/**
 * Поиск сотрудника для больничного: серверный debounce-поиск по ФИО/должности,
 * восстановление выбранного сотрудника по id и состояния загрузки/пусто/ошибки.
 */
export function SickLeaveEmployeeSelect({
  id,
  value,
  selectedLabel,
  onChange,
  disabled = false,
  error,
  qa = 'sick-leave-employee',
  searchDelayMs = 300,
}: SickLeaveEmployeeSelectProps) {
  const [filter, setFilter] = useState('');
  const debouncedFilter = useDebouncedValue(filter.trim(), searchDelayMs);
  const query = useEmployeesQuery(
    debouncedFilter === '' ? {} : { search: debouncedFilter },
    1,
    50,
  );
  const employees = query.data?.items;

  const options = useMemo(() => {
    const mapped = (employees ?? [])
      .filter((employee) => employee.status !== 'terminated' || String(employee.id) === value)
      .map((employee) => ({
        value: String(employee.id),
        content: `${employee.fullName} · ${employee.position}`,
      }));
    if (
      value !== '' &&
      !mapped.some((option) => option.value === value)
    ) {
      mapped.unshift({
        value,
        content: selectedLabel && selectedLabel.trim() !== '' ? selectedLabel : `Сотрудник №${value}`,
      });
    }
    return mapped;
  }, [employees, selectedLabel, value]);

  const isEmptyResult =
    !query.isLoading &&
    !query.isError &&
    (employees ?? []).length === 0 &&
    debouncedFilter !== '';

  return (
    <div className={styles.root}>
      <Select
        id={id}
        width="max"
        filterable
        filter={filter}
        onFilterChange={setFilter}
        filterPlaceholder="Поиск по ФИО или должности"
        placeholder="Выберите сотрудника"
        loading={query.isLoading}
        value={value === '' ? [] : [value]}
        options={options}
        disabled={disabled}
        validationState={error ? 'invalid' : undefined}
        aria-describedby={error ? `${id}-error` : undefined}
        hasClear={false}
        onUpdate={(next) => onChange(next[0] ?? '')}
        qa={qa}
        aria-label="Сотрудник"
      />
      {error ? (
        <p id={`${id}-error`} className={styles.fieldError} role="alert">
          {error}
        </p>
      ) : null}
      {query.isLoading ? (
        <span className={styles.state} role="status" data-qa={`${qa}-loading`}>
          Загрузка сотрудников…
        </span>
      ) : null}
      {query.isError ? (
        <div className={styles.errorRow} role="alert" data-qa={`${qa}-error`}>
          <span>Не удалось загрузить список сотрудников.</span>
          <Button
            size="s"
            view="outlined"
            onClick={() => void query.refetch()}
            qa={`${qa}-retry`}
          >
            Повторить
          </Button>
        </div>
      ) : null}
      {isEmptyResult ? (
        <span className={styles.state} role="status" data-qa={`${qa}-empty`}>
          Сотрудники не найдены — измените запрос
        </span>
      ) : null}
    </div>
  );
}
