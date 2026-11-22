/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, type ReactNode } from 'react';
import { Select, Text, type SelectOption, type SelectSize } from '@gravity-ui/uikit';

/** Минимальная длина серверного поиска: короткие запросы не уходят в API. */
export const ASYNC_SELECT_MIN_SEARCH = 2;
/** Размер страницы выпадающего списка: достаточно для прокрутки, не перегружает API. */
export const ASYNC_SELECT_PAGE_SIZE = 30;

export interface AsyncEntityOption {
  id: number;
  name: string;
  /** Дополнительная строка в опции (код проекта, ИНН и т.п.). */
  hint?: string | null;
}

export interface AsyncEntitySelectProps {
  value: number | null;
  /** Второй аргумент — название выбранной опции (для глобального фильтра). */
  onChange: (value: number | null, name: string | null) => void;
  items: readonly AsyncEntityOption[];
  /** Название выбранного элемента, если его нет в текущей странице поиска. */
  selectedName?: string | null;
  search: string;
  onSearchChange: (search: string) => void;
  /** '' = «без проекта/юрлица», null — не показывать пустую опцию. */
  emptyLabel?: string | null;
  label?: string;
  ariaLabel?: string;
  placeholder?: ReactNode;
  filterPlaceholder?: string;
  loading?: boolean;
  error?: string | null;
  emptyText?: string;
  width?: 'auto' | 'max' | number;
  size?: SelectSize;
  qa?: string;
  validationState?: 'invalid';
  errorMessage?: ReactNode;
  disabled?: boolean;
  id?: string;
}

/**
 * Единая оболочка серверного Select для проектов и юрлиц.
 *
 * Gravity Select работает в controlled-режиме `filter`/`onFilterChange`:
 * фильтрация выполняется на сервере, поэтому `filterOption` всегда true.
 */
export function AsyncEntitySelect({
  value,
  onChange,
  items,
  selectedName = null,
  search,
  onSearchChange,
  emptyLabel = null,
  label,
  ariaLabel,
  placeholder,
  filterPlaceholder = 'Начните вводить название',
  loading = false,
  error = null,
  emptyText = 'Ничего не найдено',
  width = 'max',
  size,
  qa,
  validationState,
  errorMessage,
  disabled = false,
  id,
}: AsyncEntitySelectProps) {
  const options = useMemo<SelectOption[]>(() => {
    const result: SelectOption[] = [];
    if (emptyLabel !== null) {
      result.push({ value: '', content: emptyLabel });
    }

    for (const item of items) {
      const hint = item.hint?.trim();
      result.push({
        value: String(item.id),
        content: item.name,
        text: hint ? `${item.name} ${hint}` : item.name,
      });
    }

    // Выбранное значение не попало в текущую страницу поиска — показываем
    // его отдельной опцией, иначе Select выглядел бы пустым.
    if (value !== null && !items.some((item) => item.id === value)) {
      result.push({
        value: String(value),
        content: selectedName ?? `#${value}`,
      });
    }

    return result;
  }, [items, selectedName, value, emptyLabel]);

  const trimmedSearch = search.trim();
  const searchTooShort = trimmedSearch.length === 1;

  const renderEmptyOptions = () => {
    if (loading) return <span>Загрузка…</span>;
    if (error) return <span>Не удалось загрузить список</span>;
    if (trimmedSearch !== '' && searchTooShort) {
      return <span>Введите минимум {ASYNC_SELECT_MIN_SEARCH} символа</span>;
    }
    return <span>{emptyText}</span>;
  };

  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 4 }}>
      <Select
        id={id}
        label={label}
        aria-label={ariaLabel}
        width={width}
        size={size}
        placeholder={placeholder}
        value={value === null ? (emptyLabel !== null ? [''] : []) : [String(value)]}
        options={options}
        filterable
        filter={search}
        onFilterChange={onSearchChange}
        filterOption={() => true}
        filterPlaceholder={filterPlaceholder}
        renderEmptyOptions={renderEmptyOptions}
        loading={loading}
        disabled={disabled}
        onUpdate={(values) => {
          const next = values[0] ?? '';
          if (next === '') {
            onChange(null, null);
            return;
          }
          const selected = options.find((option) => option.value === next);
          onChange(
            Number(next),
            selected === undefined ? null : String(selected.content),
          );
        }}
        onOpenChange={(open) => {
          if (!open && search !== '') onSearchChange('');
        }}
        validationState={validationState}
        errorMessage={errorMessage}
        qa={qa}
      />
      {error ? (
        <Text variant="caption-2" color="danger">
          {error}
        </Text>
      ) : null}
    </div>
  );
}
