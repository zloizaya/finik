/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { create } from 'zustand';

/** `'mine'` — статичная вкладка «Мои задачи», число — id пространства. */
export type TasksWorkspaceSelection = 'mine' | number;

/** localStorage key of the persisted active task workspace. */
export const TASKS_WORKSPACE_STORAGE_KEY = 'finik.tasks.workspace';

interface TasksWorkspaceState {
  selected: TasksWorkspaceSelection;
  setSelected: (selected: TasksWorkspaceSelection) => void;
}

function readPersisted(): TasksWorkspaceSelection {
  if (typeof window === 'undefined') return 'mine';
  try {
    const raw = window.localStorage.getItem(TASKS_WORKSPACE_STORAGE_KEY);
    if (!raw) return 'mine';
    const parsed: unknown = JSON.parse(raw);
    if (parsed === 'mine') return 'mine';
    if (typeof parsed === 'number' && Number.isInteger(parsed) && parsed > 0) return parsed;
    return 'mine';
  } catch {
    return 'mine';
  }
}

function persist(selected: TasksWorkspaceSelection): void {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(TASKS_WORKSPACE_STORAGE_KEY, JSON.stringify(selected));
  } catch {
    // storage unavailable (private mode) — choice just won't survive reload
  }
}

export const useTasksWorkspaceStore = create<TasksWorkspaceState>((set) => ({
  selected: readPersisted(),
  setSelected: (selected) => {
    set({ selected });
    persist(selected);
  },
}));
