'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useEffect, useRef, useState } from 'react';
import {
  AUTOMATION_PER_PAGE_STORAGE_KEY,
  AUTOMATION_TAB_STORAGE_KEY,
  buildAutomationHash,
  countActiveFilters,
  parseAutomationUrlState,
  type AutomationListFilters,
  type AutomationStatusFilter,
  type AutomationTab,
  type AutomationUrlState,
} from './rules-list-view';

type WritableStorage = Pick<Storage, 'getItem' | 'setItem'>;

function getStorage(): WritableStorage | null {
  if (typeof window === 'undefined') return null;
  try {
    return window.localStorage;
  } catch {
    return null;
  }
}

function currentHashSearch(): string {
  if (typeof window === 'undefined') return '';
  const hash = window.location.hash;
  const queryIndex = hash.indexOf('?');
  return queryIndex >= 0 ? hash.slice(queryIndex + 1) : '';
}

export interface AutomationListState {
  state: AutomationUrlState;
  searchInput: string;
  activeFilterCount: number;
  setTab: (tab: AutomationTab) => void;
  setFilter: (patch: Partial<Pick<AutomationListFilters, 'entity' | 'event' | 'status'>>) => void;
  setStatus: (status: AutomationStatusFilter) => void;
  setSearchInput: (value: string) => void;
  resetFilters: () => void;
  onPageChange: (page: number, perPage: number) => void;
}

const SEARCH_DEBOUNCE_MS = 300;

/**
 * Состояние вкладки/фильтров/пагинации списка правил.
 * URL — первичный источник (replaceState с сохранением посторонних
 * параметров); localStorage хранит только вкладку и perPage как fallback.
 */
export function useAutomationListState(): AutomationListState {
  const [initial] = useState<AutomationUrlState>(() => {
    const parsed = parseAutomationUrlState(currentHashSearch(), getStorage());
    return { ...parsed, search: parsed.search.trim() };
  });
  const [state, setState] = useState<AutomationUrlState>(initial);
  const [searchInput, setSearchInputState] = useState(initial.search);
  const stateRef = useRef(state);

  const applyState = useCallback((patch: Partial<AutomationUrlState>) => {
    const next: AutomationUrlState = { ...stateRef.current, ...patch };
    stateRef.current = next;
    setState(next);
    if (typeof window !== 'undefined') {
      const nextHash = buildAutomationHash(window.location.hash, next);
      if (nextHash !== window.location.hash) {
        window.history.replaceState(null, '', nextHash);
      }
    }
  }, []);

  // Persist tab/perPage for fallback when URL has no corresponding params.
  useEffect(() => {
    const storage = getStorage();
    if (!storage) return;
    try {
      storage.setItem(AUTOMATION_TAB_STORAGE_KEY, state.tab);
      storage.setItem(AUTOMATION_PER_PAGE_STORAGE_KEY, String(state.perPage));
    } catch {
      // storage unavailable (private mode) — fallback simply won't survive reload
    }
  }, [state.tab, state.perPage]);

  // React to external hash navigation (back/forward, direct links).
  useEffect(() => {
    if (typeof window === 'undefined') return;
    const onHashChange = () => {
      const parsed = parseAutomationUrlState(currentHashSearch(), getStorage());
      const next: AutomationUrlState = { ...parsed, search: parsed.search.trim() };
      stateRef.current = next;
      setState(next);
      setSearchInputState(next.search);
    };
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  // Debounced search (300ms) also resets pagination when it actually changes.
  useEffect(() => {
    const trimmed = searchInput.trim();
    if (trimmed === stateRef.current.search) return;
    const timer = window.setTimeout(() => {
      applyState({ search: trimmed, page: 1 });
    }, SEARCH_DEBOUNCE_MS);
    return () => window.clearTimeout(timer);
  }, [searchInput, applyState]);

  const setTab = useCallback((tab: AutomationTab) => {
    applyState({ tab });
  }, [applyState]);

  const setFilter = useCallback(
    (patch: Partial<Pick<AutomationListFilters, 'entity' | 'event' | 'status'>>) => {
      applyState({ ...patch, page: 1 });
    },
    [applyState],
  );

  const setStatus = useCallback((status: AutomationStatusFilter) => {
    applyState({ status, page: 1 });
  }, [applyState]);

  const setSearchInput = useCallback((value: string) => {
    setSearchInputState(value);
  }, []);

  const resetFilters = useCallback(() => {
    setSearchInputState('');
    applyState({ entity: '', event: '', status: '', search: '', page: 1 });
  }, [applyState]);

  const onPageChange = useCallback(
    (nextPage: number, nextPerPage: number) => {
      const current = stateRef.current;
      if (nextPerPage !== current.perPage) {
        applyState({ page: 1, perPage: nextPerPage });
        return;
      }
      applyState({ page: Math.max(1, Math.floor(nextPage)) });
    },
    [applyState],
  );

  const activeFilterCount = countActiveFilters({ ...state, search: searchInput });

  return {
    state,
    searchInput,
    activeFilterCount,
    setTab,
    setFilter,
    setStatus,
    setSearchInput,
    resetFilters,
    onPageChange,
  };
}
