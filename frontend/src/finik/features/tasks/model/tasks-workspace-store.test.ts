/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';

async function loadStore() {
  vi.resetModules();
  return import('./tasks-workspace-store');
}

describe('useTasksWorkspaceStore', () => {
  beforeEach(() => {
    window.localStorage.clear();
  });

  it('defaults to «Мои задачи» and persists the selected workspace', async () => {
    const { useTasksWorkspaceStore, TASKS_WORKSPACE_STORAGE_KEY } = await loadStore();
    expect(useTasksWorkspaceStore.getState().selected).toBe('mine');

    useTasksWorkspaceStore.getState().setSelected(42);
    expect(useTasksWorkspaceStore.getState().selected).toBe(42);
    expect(window.localStorage.getItem(TASKS_WORKSPACE_STORAGE_KEY)).toBe('42');
  });

  it('restores the persisted workspace and falls back on corrupted values', async () => {
    window.localStorage.setItem('finik.tasks.workspace', '"mine"');
    const first = await loadStore();
    expect(first.useTasksWorkspaceStore.getState().selected).toBe('mine');

    window.localStorage.setItem('finik.tasks.workspace', '7');
    const second = await loadStore();
    expect(second.useTasksWorkspaceStore.getState().selected).toBe(7);

    window.localStorage.setItem('finik.tasks.workspace', '{"bad":true}');
    const third = await loadStore();
    expect(third.useTasksWorkspaceStore.getState().selected).toBe('mine');
  });
});
