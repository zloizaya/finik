/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Select } from '@gravity-ui/uikit';
import { formatTaskPersonName } from './task-assignees';

export interface TaskAssigneeOption {
  value: number;
  label: string;
}

export function TaskAssigneesSelect({
  value,
  onChange,
  options,
  placeholder = 'Не назначены',
  disabled = false,
  qa,
}: {
  value: number[];
  onChange: (next: number[]) => void;
  options: TaskAssigneeOption[];
  placeholder?: string;
  disabled?: boolean;
  qa?: string;
}) {
  const selected = new Set(value);
  const selectOptions = options.map((option) => ({
    value: String(option.value),
    content: formatTaskPersonName(option.label) || option.label,
  }));
  for (const id of value) {
    if (!options.some((option) => option.value === id)) {
      selectOptions.push({ value: String(id), content: `Пользователь #${id}` });
    }
  }

  return (
    <Select
      multiple
      filterable
      hasClear
      value={Array.from(selected, String)}
      options={selectOptions}
      onUpdate={(next) => {
        const ids: number[] = [];
        for (const raw of next) {
          const id = Number(raw);
          if (Number.isInteger(id) && id > 0 && !ids.includes(id)) ids.push(id);
        }
        onChange(ids);
      }}
      placeholder={placeholder}
      disabled={disabled}
      qa={qa}
      width="max"
    />
  );
}

export function TaskManagerSelect({
  value,
  onChange,
  options,
  placeholder = 'Не назначен',
  disabled = false,
  qa,
}: {
  value: number | null;
  onChange: (next: number | null) => void;
  options: TaskAssigneeOption[];
  placeholder?: string;
  disabled?: boolean;
  qa?: string;
}) {
  const selectOptions = options.map((option) => ({
    value: String(option.value),
    content: formatTaskPersonName(option.label) || option.label,
  }));
  if (value !== null && !options.some((option) => option.value === value)) {
    selectOptions.push({ value: String(value), content: `Пользователь #${value}` });
  }

  return (
    <Select
      filterable
      hasClear
      value={value === null ? [] : [String(value)]}
      options={selectOptions}
      onUpdate={(next) => {
        const raw = next[0];
        if (raw === undefined) {
          onChange(null);
          return;
        }
        const id = Number(raw);
        onChange(Number.isInteger(id) && id > 0 ? id : null);
      }}
      placeholder={placeholder}
      disabled={disabled}
      qa={qa}
      width="max"
    />
  );
}
