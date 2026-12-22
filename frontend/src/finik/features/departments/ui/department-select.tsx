/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo } from 'react';
import { Select } from '@gravity-ui/uikit';
import { useDepartmentsQuery } from '../api/departments-api';

export function DepartmentSelect({
  value,
  onUpdate,
  label = 'Подразделение',
  placeholder = 'Без подразделения',
  qa = 'department-select',
  disabled = false,
  hideLabel = false,
}: {
  value: string;
  onUpdate: (value: string) => void;
  label?: string;
  placeholder?: string;
  qa?: string;
  disabled?: boolean;
  /** Скрыть встроенную подпись, когда поле подписано снаружи (карточка фильтров). */
  hideLabel?: boolean;
}) {
  const query = useDepartmentsQuery({ isActive: true });
  const options = useMemo(
    () => [
      { value: '', content: placeholder },
      ...(query.data ?? []).map((department) => ({
        value: String(department.id),
        content: department.name,
      })),
    ],
    [query.data, placeholder],
  );

  return (
    <Select
      label={hideLabel ? undefined : label}
      placeholder={placeholder}
      value={value === '' ? [] : [value]}
      options={options}
      loading={query.isLoading}
      filterable
      disabled={disabled}
      onUpdate={(next) => onUpdate(next[0] ?? '')}
      width="max"
      qa={qa}
    />
  );
}
