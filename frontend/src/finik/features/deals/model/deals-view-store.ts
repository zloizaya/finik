/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { create } from 'zustand';

export type DealsView = 'kanban' | 'table';

/** localStorage key of the persisted view/pipeline choice. */
export const DEALS_VIEW_STORAGE_KEY = 'finik.deals.view';

interface DealsViewState {
  view: DealsView;
  pipelineId: number | null;
  /** Closed stage groups are hidden on the board by default. */
  showWonColumns: boolean;
  showLostColumns: boolean;
  /** Only deals updated within the last 30 days. */
  freshOnly: boolean;
  /** Only deals where the current user is responsible. */
  onlyMine: boolean;
  setView: (view: DealsView) => void;
  setPipelineId: (pipelineId: number | null) => void;
  setShowWonColumns: (visible: boolean) => void;
  setShowLostColumns: (visible: boolean) => void;
  setFreshOnly: (enabled: boolean) => void;
  setOnlyMine: (enabled: boolean) => void;
}

interface PersistedDealsView {
  view: DealsView;
  pipelineId: number | null;
  showWonColumns: boolean;
  showLostColumns: boolean;
  freshOnly: boolean;
  onlyMine: boolean;
}

const DEFAULT_PERSISTED: PersistedDealsView = {
  view: 'kanban',
  pipelineId: null,
  showWonColumns: false,
  showLostColumns: false,
  freshOnly: false,
  onlyMine: false,
};

function readPersisted(): PersistedDealsView {
  if (typeof window === 'undefined') return DEFAULT_PERSISTED;
  try {
    const raw = window.localStorage.getItem(DEALS_VIEW_STORAGE_KEY);
    if (!raw) return DEFAULT_PERSISTED;
    const parsed: unknown = JSON.parse(raw);
    if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
      return DEFAULT_PERSISTED;
    }
    const data = parsed as Record<string, unknown>;
    const view: DealsView = data.view === 'table' ? 'table' : 'kanban';
    const pipelineId =
      typeof data.pipelineId === 'number' && Number.isInteger(data.pipelineId) && data.pipelineId > 0
        ? data.pipelineId
        : null;
    return {
      view,
      pipelineId,
      showWonColumns: data.showWonColumns === true,
      showLostColumns: data.showLostColumns === true,
      freshOnly: data.freshOnly === true,
      onlyMine: data.onlyMine === true,
    };
  } catch {
    return DEFAULT_PERSISTED;
  }
}

function snapshot(state: DealsViewState): PersistedDealsView {
  return {
    view: state.view,
    pipelineId: state.pipelineId,
    showWonColumns: state.showWonColumns,
    showLostColumns: state.showLostColumns,
    freshOnly: state.freshOnly,
    onlyMine: state.onlyMine,
  };
}

function persist(state: PersistedDealsView): void {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(DEALS_VIEW_STORAGE_KEY, JSON.stringify(state));
  } catch {
    // storage unavailable (private mode) — choice just won't survive reload
  }
}

export const useDealsViewStore = create<DealsViewState>((set, get) => ({
  ...readPersisted(),
  setView: (view) => {
    set({ view });
    persist(snapshot(get()));
  },
  setPipelineId: (pipelineId) => {
    set({ pipelineId });
    persist(snapshot(get()));
  },
  setShowWonColumns: (showWonColumns) => {
    set({ showWonColumns });
    persist(snapshot(get()));
  },
  setShowLostColumns: (showLostColumns) => {
    set({ showLostColumns });
    persist(snapshot(get()));
  },
  setFreshOnly: (freshOnly) => {
    set({ freshOnly });
    persist(snapshot(get()));
  },
  setOnlyMine: (onlyMine) => {
    set({ onlyMine });
    persist(snapshot(get()));
  },
}));
