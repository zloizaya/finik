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
import { useLegalEntityNameMap, useLegalEntitiesQuery } from '../api/legal-entity-api';

export interface LegalEntitySelectProps {
  value: number | null;
  onChange: (value: number | null, name: string | null) => void;
  /** '' = «Все юрлица» / «Доступно для всех», null — пустая опция не нужна. */
  emptyLabel?: string | null;
  /** Название выбранного юрлица из внешнего стора — до загрузки batch-имён. */
  selectedName?: string | null;
  label?: string;
  ariaLabel?: string;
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
 * Серверный выбор юрлица: первый экран + поиск по названию/ИНН от 2 символов.
 * Выбранное юрлицо восстанавливается по id даже вне текущей страницы поиска.
 */
export function LegalEntitySelect({
  value,
  onChange,
  emptyLabel = null,
  selectedName = null,
  label,
  ariaLabel,
  placeholder = 'Выберите юрлицо',
  filterPlaceholder = 'Поиск по названию или ИНН',
  width = 'max',
  size,
  qa,
  validationState,
  errorMessage,
  disabled = false,
  enabled = true,
  id,
}: LegalEntitySelectProps) {
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebouncedValue(search, 300);
  const term = debouncedSearch.trim();
  const effectiveSearch = term.length >= ASYNC_SELECT_MIN_SEARCH ? term : undefined;

  const legalEntitiesQuery = useLegalEntitiesQuery(
    { search: effectiveSearch, page: 1, perPage: ASYNC_SELECT_PAGE_SIZE },
    { enabled },
  );
  const selectedNames = useLegalEntityNameMap(value === null ? [] : [value], enabled);

  const items = (legalEntitiesQuery.data?.items ?? []).map((entity) => ({
    id: entity.id,
    name: entity.name,
    hint: entity.inn,
  }));

  return (
    <AsyncEntitySelect
      id={id}
      value={value}
      onChange={onChange}
      items={items}
      selectedName={value === null ? null : (selectedNames.get(value) ?? selectedName)}
      search={search}
      onSearchChange={setSearch}
      emptyLabel={emptyLabel}
      label={label}
      ariaLabel={ariaLabel}
      placeholder={placeholder}
      filterPlaceholder={filterPlaceholder}
      loading={legalEntitiesQuery.isLoading}
      error={
        legalEntitiesQuery.isError
          ? `Не удалось загрузить юрлица: ${legalEntitiesQuery.error.message}`
          : null
      }
      emptyText="Юрлица не найдены"
      width={width}
      size={size}
      qa={qa}
      validationState={validationState}
      errorMessage={errorMessage}
      disabled={disabled}
    />
  );
}
