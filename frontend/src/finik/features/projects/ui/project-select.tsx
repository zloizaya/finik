'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState, type ReactNode } from 'react';
import type { SelectSize } from '@gravity-ui/uikit';
import { useDebouncedValue } from '../../../shared/lib/use-debounced-value';
import {
  AsyncEntitySelect,
  ASYNC_SELECT_MIN_SEARCH,
  ASYNC_SELECT_PAGE_SIZE,
} from '../../../shared/ui/async-entity-select';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { useProjectNameMap, useProjectsQuery } from '../api/projects-api';

export interface ProjectSelectProps {
  value: number | null;
  onChange: (value: number | null, name: string | null) => void;
  /** '' = «Без проекта», null — пустая опция не нужна. */
  emptyLabel?: string | null;
  label?: string;
  placeholder?: ReactNode;
  filterPlaceholder?: string;
  width?: 'auto' | 'max' | number;
  size?: SelectSize;
  qa?: string;
  validationState?: 'invalid';
  errorMessage?: ReactNode;
  disabled?: boolean;
  /** Не запрашивать список, пока форма закрыта. */
  enabled?: boolean;
  id?: string;
}

/**
 * Серверный выбор проекта: первый экран + поиск по названию/коду от 2 символов.
 * Выбранный проект восстанавливается по id даже вне текущей страницы поиска.
 */
export function ProjectSelect({
  value,
  onChange,
  emptyLabel = null,
  label,
  placeholder = 'Без проекта',
  filterPlaceholder = 'Поиск по названию или коду',
  width = 'max',
  size,
  qa,
  validationState,
  errorMessage,
  disabled = false,
  enabled = true,
  id,
}: ProjectSelectProps) {
  const projectEnabled = useModuleEnabled('project');
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebouncedValue(search, 300);
  const term = debouncedSearch.trim();
  const effectiveSearch = term.length >= ASYNC_SELECT_MIN_SEARCH ? term : undefined;
  const selectEnabled = enabled && projectEnabled;

  const projectsQuery = useProjectsQuery(
    { search: effectiveSearch, page: 1, perPage: ASYNC_SELECT_PAGE_SIZE },
    { enabled: selectEnabled },
  );
  const selectedNames = useProjectNameMap(value === null ? [] : [value], selectEnabled);

  if (!projectEnabled) {
    return null;
  }

  const items = (projectsQuery.data?.items ?? []).map((project) => ({
    id: project.id,
    name: project.name,
    hint: project.code,
  }));

  return (
    <AsyncEntitySelect
      id={id}
      value={value}
      onChange={onChange}
      items={items}
      selectedName={value === null ? null : (selectedNames.get(value) ?? null)}
      search={search}
      onSearchChange={setSearch}
      emptyLabel={emptyLabel}
      label={label}
      placeholder={placeholder}
      filterPlaceholder={filterPlaceholder}
      loading={projectsQuery.isLoading}
      error={
        projectsQuery.isError
          ? `Не удалось загрузить проекты: ${projectsQuery.error.message}`
          : null
      }
      emptyText="Проекты не найдены"
      width={width}
      size={size}
      qa={qa}
      validationState={validationState}
      errorMessage={errorMessage}
      disabled={disabled}
    />
  );
}
