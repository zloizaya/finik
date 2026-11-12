/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useCallback, useState } from 'react';

/** Столбцы таблицы контактов, которые можно скрыть. */
export const CONTACT_COLUMN_KEYS = [
  'fullName',
  'counterparty',
  'phone',
  'email',
  'responsible',
  'status',
] as const;

export type ContactColumnKey = (typeof CONTACT_COLUMN_KEYS)[number];

export interface ContactColumnOption {
  key: ContactColumnKey;
  label: string;
  /** Обязательный столбец: скрыть нельзя. */
  required?: boolean;
}

export const CONTACT_COLUMN_OPTIONS: ContactColumnOption[] = [
  { key: 'fullName', label: 'ФИО', required: true },
  { key: 'counterparty', label: 'Контрагент' },
  { key: 'phone', label: 'Телефон' },
  { key: 'email', label: 'Email' },
  { key: 'responsible', label: 'Ответственный' },
  { key: 'status', label: 'Статус' },
];

export const DEFAULT_VISIBLE_COLUMNS: ContactColumnKey[] = [...CONTACT_COLUMN_KEYS];

export const CONTACTS_COLUMNS_STORAGE_KEY = 'finik.contacts.visibleColumns';

function isColumnKey(value: unknown): value is ContactColumnKey {
  return typeof value === 'string' && (CONTACT_COLUMN_KEYS as readonly string[]).includes(value);
}

/** Читает настройку из localStorage; «ФИО» остаётся всегда. */
function readVisibleColumns(): ContactColumnKey[] {
  if (typeof window === 'undefined') return DEFAULT_VISIBLE_COLUMNS;
  try {
    const raw = window.localStorage.getItem(CONTACTS_COLUMNS_STORAGE_KEY);
    if (raw === null) return DEFAULT_VISIBLE_COLUMNS;
    const parsed: unknown = JSON.parse(raw);
    if (!Array.isArray(parsed)) return DEFAULT_VISIBLE_COLUMNS;
    const stored = parsed.filter(isColumnKey);
    if (!stored.includes('fullName')) stored.unshift('fullName');
    return stored;
  } catch {
    return DEFAULT_VISIBLE_COLUMNS;
  }
}

function writeVisibleColumns(columns: ContactColumnKey[]): void {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(CONTACTS_COLUMNS_STORAGE_KEY, JSON.stringify(columns));
  } catch {
    // Хранилище недоступно (приватный режим) — настройка живёт до перезагрузки.
  }
}

export interface VisibleColumnsState {
  visibleColumns: ContactColumnKey[];
  toggleColumn: (key: ContactColumnKey) => void;
  resetColumns: () => void;
  isVisible: (key: ContactColumnKey) => boolean;
}

/** Настройка видимых столбцов таблицы контактов с сохранением в localStorage. */
export function useVisibleColumns(): VisibleColumnsState {
  const [visibleColumns, setVisibleColumns] = useState<ContactColumnKey[]>(readVisibleColumns);

  const toggleColumn = useCallback((key: ContactColumnKey) => {
    if (key === 'fullName') return;
    setVisibleColumns((previous) => {
      const next = previous.includes(key)
        ? previous.filter((column) => column !== key)
        : [...previous, key];
      writeVisibleColumns(next);
      return next;
    });
  }, []);

  const resetColumns = useCallback(() => {
    setVisibleColumns(DEFAULT_VISIBLE_COLUMNS);
    writeVisibleColumns(DEFAULT_VISIBLE_COLUMNS);
  }, []);

  const isVisible = useCallback(
    (key: ContactColumnKey) => visibleColumns.includes(key),
    [visibleColumns],
  );

  return { visibleColumns, toggleColumn, resetColumns, isVisible };
}
