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
import { useCounterpartiesQuery, useCounterpartyQuery } from '../api/counterparties-api';
import type { CounterpartyListFilters } from '../../../entities/counterparty';

export interface CounterpartySelectProps {
  value: number | null;
  onChange: (value: number | null, name: string | null) => void;
  /** '' = «Без поставщика», null — пустая опция не нужна. */
  emptyLabel?: string | null;
  /** Роль контрагента; null — без фильтра по роли. По умолчанию — поставщик. */
  role?: CounterpartyListFilters['role'];
  label?: string;
  placeholder?: ReactNode;
  filterPlaceholder?: string;
  emptyText?: string;
  errorPrefix?: string;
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
 * Серверный выбор контрагента-поставщика: первый экран + debounce-поиск
 * по названию/ИНН от 2 символов. Выбранное значение восстанавливается по id
 * даже вне текущей страницы поиска.
 */
export function CounterpartySelect({
  value,
  onChange,
  emptyLabel = null,
  role = 'supplier',
  label,
  placeholder = 'Выберите поставщика',
  filterPlaceholder = 'Поиск по названию или ИНН',
  emptyText = 'Поставщики не найдены',
  errorPrefix = 'Не удалось загрузить поставщиков',
  width = 'max',
  size,
  qa,
  validationState,
  errorMessage,
  disabled = false,
  enabled = true,
  id,
}: CounterpartySelectProps) {
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebouncedValue(search, 300);
  const term = debouncedSearch.trim();
  const effectiveSearch = term.length >= ASYNC_SELECT_MIN_SEARCH ? term : undefined;

  const counterpartiesQuery = useCounterpartiesQuery(
    { role: role ?? undefined, search: effectiveSearch, page: 1, perPage: ASYNC_SELECT_PAGE_SIZE },
    enabled,
  );
  const selectedQuery = useCounterpartyQuery(value, {
    enabled: enabled && value !== null,
    silentForbidden: true,
  });

  const items = (counterpartiesQuery.data?.items ?? []).map((counterparty) => ({
    id: counterparty.id,
    name: counterparty.name,
    hint: counterparty.inn,
  }));

  return (
    <AsyncEntitySelect
      id={id}
      value={value}
      onChange={onChange}
      items={items}
      selectedName={value === null ? null : (selectedQuery.data?.name ?? null)}
      search={search}
      onSearchChange={setSearch}
      emptyLabel={emptyLabel}
      label={label}
      placeholder={placeholder}
      filterPlaceholder={filterPlaceholder}
      loading={counterpartiesQuery.isLoading}
      error={
        counterpartiesQuery.isError
          ? `${errorPrefix}: ${counterpartiesQuery.error.message}`
          : null
      }
      emptyText={emptyText}
      width={width}
      size={size}
      qa={qa}
      validationState={validationState}
      errorMessage={errorMessage}
      disabled={disabled}
    />
  );
}
