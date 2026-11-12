/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useCallback, useMemo, useState } from 'react';

export interface ColumnOption {
  key: string;
  label: string;
  /** Обязательный столбец: нельзя скрыть. */
  required?: boolean;
}

function storageAvailable(): boolean {
  return typeof window !== 'undefined' && typeof window.localStorage !== 'undefined';
}

/** Оставляет только известные ключи, обязательные добавляет принудительно. */
function normalize(
  value: unknown,
  allKeys: readonly string[],
  requiredKeys: readonly string[],
): string[] {
  const required = new Set(requiredKeys);
  const saved = Array.isArray(value)
    ? new Set(value.filter((key): key is string => typeof key === 'string'))
    : new Set<string>();

  return allKeys.filter((key) => required.has(key) || saved.has(key));
}

function readColumns(
  allKeys: readonly string[],
  requiredKeys: readonly string[],
  storageKey: string,
): string[] {
  if (!storageAvailable()) return [...allKeys];

  try {
    const raw = window.localStorage.getItem(storageKey);
    if (raw === null) return [...allKeys];
    return normalize(JSON.parse(raw) as unknown, allKeys, requiredKeys);
  } catch {
    return [...allKeys];
  }
}

function writeColumns(storageKey: string, columns: string[]): void {
  if (!storageAvailable()) return;
  try {
    window.localStorage.setItem(storageKey, JSON.stringify(columns));
  } catch {
    // localStorage может быть недоступен (приватный режим, квоты) — молча игнорируем.
  }
}

/**
 * Видимые столбцы таблицы с сохранением выбора в localStorage.
 * Чтение выполняется в инициализаторе состояния (SSR-safe guard).
 */
export function useVisibleColumns(
  allKeys: readonly string[],
  requiredKeys: readonly string[],
  storageKey: string,
) {
  const [visibleColumns, setVisibleState] = useState<string[]>(() =>
    readColumns(allKeys, requiredKeys, storageKey),
  );

  const required = useMemo(() => new Set(requiredKeys), [requiredKeys]);

  const setVisibleColumns = useCallback(
    (next: string[]) => {
      const normalized = allKeys.filter((key) => required.has(key) || next.includes(key));
      setVisibleState(normalized);
      writeColumns(storageKey, normalized);
    },
    [allKeys, required, storageKey],
  );

  const reset = useCallback(() => {
    setVisibleColumns([...allKeys]);
  }, [allKeys, setVisibleColumns]);

  const isVisible = useCallback(
    (key: string) => visibleColumns.includes(key),
    [visibleColumns],
  );

  return { visibleColumns, setVisibleColumns, reset, isVisible };
}
