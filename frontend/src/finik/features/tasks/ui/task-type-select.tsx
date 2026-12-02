/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Select, type SelectOption, type SelectSize } from '@gravity-ui/uikit';
import type { TaskTypeRef } from '../../../entities/task-type';
import { useTaskTypesQuery } from '../api/tasks-api';
import { TaskTypeBadge } from './task-type-badge';

export interface TaskTypeSelectProps {
  value: number | null;
  onChange: (value: number | null) => void;
  /** null — не показывать пустую опцию. */
  emptyLabel?: string | null;
  /** Текущий тип задачи: сохраняет в списке уже назначенный неактивный тип. */
  current?: TaskTypeRef | null;
  /** Показывать все типы, включая неактивные (фильтр списка задач). */
  includeInactive?: boolean;
  enabled?: boolean;
  disabled?: boolean;
  width?: 'auto' | 'max' | number;
  size?: SelectSize;
  qa?: string;
}

/** Select типа задачи из `GET /task-types`; для форм — только активные типы. */
export function TaskTypeSelect({
  value,
  onChange,
  emptyLabel = 'Без типа',
  current = null,
  includeInactive = false,
  enabled = true,
  disabled = false,
  width = 'max',
  size,
  qa,
}: TaskTypeSelectProps) {
  const query = useTaskTypesQuery({ onlyActive: !includeInactive, enabled });
  const types = query.data ?? [];

  const options = includeInactive
    ? types
    : types.filter((type) => type.isActive || type.id === value);

  const currentMissing =
    current !== null &&
    current.id !== null &&
    !options.some((type) => type.id === current.id);

  const selectOptions: SelectOption[] = [];
  if (emptyLabel !== null) {
    selectOptions.push({ value: '', content: emptyLabel });
  }
  for (const type of options) {
    selectOptions.push({
      value: String(type.id),
      content: <TaskTypeBadge type={type} />,
      text: type.name,
    });
  }
  if (currentMissing && current !== null && current.id !== null) {
    selectOptions.push({
      value: String(current.id),
      content: <TaskTypeBadge type={current} />,
      // Gravity показывает `text` в закрытом контроле, если content — ReactNode.
      text: `${current.name}${current.isActive ? '' : ' (неактивен)'}`,
    });
  }

  return (
    <Select
      width={width}
      size={size}
      value={value === null ? (emptyLabel === null ? [] : ['']) : [String(value)]}
      onUpdate={(values) => {
        const next = values[0];
        onChange(next === undefined || next === '' ? null : Number(next));
      }}
      options={selectOptions}
      placeholder={emptyLabel ?? 'Выберите тип'}
      disabled={disabled || query.isLoading}
      qa={qa}
    />
  );
}
