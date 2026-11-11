/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useState, type Dispatch, type SetStateAction } from 'react';

function readValue<T>(key: string, fallback: T): T {
  if (typeof window === 'undefined') return fallback;
  try {
    const raw = window.localStorage.getItem(key);
    if (raw === null) return fallback;
    return JSON.parse(raw) as T;
  } catch {
    return fallback;
  }
}

function writeValue<T>(key: string, value: T): void {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(key, JSON.stringify(value));
  } catch {
    // storage unavailable (private mode) — data stays in memory for this session
  }
}

/**
 * State persisted to localStorage. The setter writes synchronously, so the
 * value survives a reload without an extra effect. Callers must remount the
 * component (key={taskId}) when the storage key changes.
 */
export function useLocalStorageState<T>(
  key: string,
  initial: T,
): [T, Dispatch<SetStateAction<T>>] {
  const [value, setValue] = useState<T>(() => readValue(key, initial));

  const setStoredValue: Dispatch<SetStateAction<T>> = useCallback(
    (next) => {
      setValue((previous) => {
        const resolved =
          typeof next === 'function' ? (next as (current: T) => T)(previous) : next;
        writeValue(key, resolved);
        return resolved;
      });
    },
    [key],
  );

  return [value, setStoredValue];
}
