/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Select } from '@gravity-ui/uikit';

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
    content: option.label,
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
