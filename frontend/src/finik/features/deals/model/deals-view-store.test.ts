/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { DEALS_VIEW_STORAGE_KEY, useDealsViewStore } from './deals-view-store';

describe('useDealsViewStore', () => {
  beforeEach(() => {
    window.localStorage.clear();
    useDealsViewStore.setState({
      view: 'kanban',
      pipelineId: null,
      showWonColumns: false,
      showLostColumns: false,
      freshOnly: false,
      onlyMine: false,
    });
  });

  it('defaults to kanban, no pipeline and hidden closed columns', () => {
    expect(useDealsViewStore.getState().view).toBe('kanban');
    expect(useDealsViewStore.getState().pipelineId).toBeNull();
    expect(useDealsViewStore.getState().showWonColumns).toBe(false);
    expect(useDealsViewStore.getState().showLostColumns).toBe(false);
    expect(useDealsViewStore.getState().freshOnly).toBe(false);
    expect(useDealsViewStore.getState().onlyMine).toBe(false);
  });

  it('persists view and pipeline to localStorage', () => {
    useDealsViewStore.getState().setView('table');
    useDealsViewStore.getState().setPipelineId(3);

    const raw = window.localStorage.getItem(DEALS_VIEW_STORAGE_KEY);
    expect(raw).not.toBeNull();
    expect(JSON.parse(raw ?? '{}')).toEqual({
      view: 'table',
      pipelineId: 3,
      showWonColumns: false,
      showLostColumns: false,
      freshOnly: false,
      onlyMine: false,
    });
    expect(useDealsViewStore.getState().view).toBe('table');
    expect(useDealsViewStore.getState().pipelineId).toBe(3);
  });

  it('persists closed column visibility flags', () => {
    useDealsViewStore.getState().setShowWonColumns(true);
    useDealsViewStore.getState().setShowLostColumns(true);

    expect(useDealsViewStore.getState().showWonColumns).toBe(true);
    expect(useDealsViewStore.getState().showLostColumns).toBe(true);
    expect(JSON.parse(window.localStorage.getItem(DEALS_VIEW_STORAGE_KEY) ?? '{}')).toEqual({
      view: 'kanban',
      pipelineId: null,
      showWonColumns: true,
      showLostColumns: true,
      freshOnly: false,
      onlyMine: false,
    });
  });

  it('persists deal freshness and ownership filters', () => {
    useDealsViewStore.getState().setFreshOnly(true);
    useDealsViewStore.getState().setOnlyMine(true);

    expect(useDealsViewStore.getState().freshOnly).toBe(true);
    expect(useDealsViewStore.getState().onlyMine).toBe(true);
    expect(JSON.parse(window.localStorage.getItem(DEALS_VIEW_STORAGE_KEY) ?? '{}')).toEqual({
      view: 'kanban',
      pipelineId: null,
      showWonColumns: false,
      showLostColumns: false,
      freshOnly: true,
      onlyMine: true,
    });
  });

  it('reads persisted closed column visibility flags', async () => {
    window.localStorage.setItem(
      DEALS_VIEW_STORAGE_KEY,
      JSON.stringify({
        view: 'kanban',
        pipelineId: 4,
        showWonColumns: true,
        showLostColumns: false,
        freshOnly: true,
        onlyMine: true,
      }),
    );

    // Re-import a fresh module instance so readPersisted() runs again.
    vi.resetModules();
    const { useDealsViewStore: freshStore } = await import('./deals-view-store');
    expect(freshStore.getState().showWonColumns).toBe(true);
    expect(freshStore.getState().showLostColumns).toBe(false);
    expect(freshStore.getState().pipelineId).toBe(4);
    expect(freshStore.getState().freshOnly).toBe(true);
    expect(freshStore.getState().onlyMine).toBe(true);
  });

  it('resets pipeline to null and keeps the current view', () => {
    useDealsViewStore.getState().setView('table');
    useDealsViewStore.getState().setPipelineId(2);
    useDealsViewStore.getState().setPipelineId(null);
    expect(useDealsViewStore.getState().pipelineId).toBeNull();
    expect(JSON.parse(window.localStorage.getItem(DEALS_VIEW_STORAGE_KEY) ?? '{}')).toEqual({
      view: 'table',
      pipelineId: null,
      showWonColumns: false,
      showLostColumns: false,
      freshOnly: false,
      onlyMine: false,
    });
  });
});
