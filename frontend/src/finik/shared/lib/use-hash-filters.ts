'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useEffect, useState } from 'react';
import { hashSearchParams } from '../../app/router';

export type HashFilterValue = string | number | boolean | null | undefined;
export type HashFilters = Record<string, HashFilterValue>;
export type SortOrder = 'asc' | 'desc';

/**
 * Состояние фильтров страницы, синхронизированное с query-строкой hash-адреса.
 *
 * `defaults` и `parse` должны быть стабильными (модульными константами),
 * иначе подписка на `hashchange` будет пересоздаваться на каждом рендере.
 * Параметры, не входящие в `defaults`, сохраняются при обновлении.
 */
export function useHashFilters<T extends object>(
  defaults: T,
  parse: (params: URLSearchParams) => T,
  options?: {
    shouldPersist?: (key: string, value: HashFilterValue, next: T, defaults: T) => boolean;
  },
): readonly [T, (patch: Partial<T>, mode?: 'push' | 'replace') => void] {
  const read = useCallback((): T => {
    if (typeof window === 'undefined') return defaults;
    return parse(hashSearchParams(window.location.hash));
  }, [defaults, parse]);

  const [filters, setFilters] = useState<T>(read);

  useEffect(() => {
    const onHashChange = () => setFilters(read());
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, [read]);

  const shouldPersist = options?.shouldPersist;

  const update = useCallback(
    (patch: Partial<T>, mode: 'push' | 'replace' = 'replace') => {
      if (typeof window === 'undefined') return;
      const defaultsRecord = defaults as Record<string, HashFilterValue>;
      const next = { ...read(), ...patch };
      // Сохраняем посторонние query-параметры hash-адреса (например,
      // employeeId/фильтры отчётов других вкладок), заменяя только ключи,
      // которыми управляет этот набор фильтров.
      const params = new URLSearchParams(hashSearchParams(window.location.hash).toString());
      for (const key of Object.keys(defaultsRecord)) {
        params.delete(key);
      }
      for (const [key, value] of Object.entries(next)) {
        if (value === undefined || value === null || value === '') continue;
        if (
          value === defaultsRecord[key]
          && !shouldPersist?.(key, value as HashFilterValue, next, defaults)
        ) continue;
        params.set(key, String(value));
      }
      const base = window.location.hash.split('?')[0] || '#/';
      const hash = params.toString() === '' ? base : `${base}?${params.toString()}`;
      window.history[mode === 'push' ? 'pushState' : 'replaceState'](null, '', hash);
      window.dispatchEvent(new HashChangeEvent('hashchange'));
    },
    [defaults, read, shouldPersist],
  );

  return [filters, update] as const;
}

/** Переключение направления сортировки по клику на заголовок. */
export function nextSortOrder(
  currentField: string,
  currentOrder: SortOrder,
  field: string,
  defaultOrder: SortOrder = 'asc',
): { sort: string; order: SortOrder } {
  if (currentField !== field) return { sort: field, order: defaultOrder };
  return { sort: field, order: currentOrder === 'asc' ? 'desc' : 'asc' };
}
