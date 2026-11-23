/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
  TASK_PRIORITIES,
  TASK_STATUSES,
  type ProjectTaskSortKey,
  type TaskDueFilter,
  type TaskPriority,
  type TaskSortDirection,
  type TaskStatus,
} from '../../../entities/task';

const SORT_KEYS: ProjectTaskSortKey[] = ['dueDate', 'priority', 'createdAt'];
const DIRECTIONS: TaskSortDirection[] = ['asc', 'desc'];
const DUE_FILTERS: TaskDueFilter[] = ['overdue', 'today', 'week'];
const SCOPES = ['all', 'mine'] as const;

export type ProjectTaskScope = (typeof SCOPES)[number];

export interface ProjectTaskViewState {
  status: TaskStatus | null;
  priority: TaskPriority | null;
  assigneeId: number | null;
  due: TaskDueFilter | null;
  search: string;
  sort: ProjectTaskSortKey;
  direction: TaskSortDirection;
  /** null — пользователь ещё не переключал; по умолчанию all для view-all. */
  scope: ProjectTaskScope | null;
}

export const DEFAULT_PROJECT_TASK_VIEW: ProjectTaskViewState = {
  status: null,
  priority: null,
  assigneeId: null,
  due: null,
  search: '',
  sort: 'dueDate',
  direction: 'asc',
  scope: null,
};

function oneOf<T extends string>(value: string | null, values: readonly T[]): T | null {
  if (value === null) return null;
  return (values as readonly string[]).includes(value) ? (value as T) : null;
}

/** Читает фильтры/сортировку задач из query-строки hash-роута. */
export function readProjectTaskViewState(params: URLSearchParams): ProjectTaskViewState {
  const rawAssignee = params.get('assignee');
  const assignee =
    rawAssignee !== null && /^\d+$/.test(rawAssignee) && Number(rawAssignee) > 0
      ? Number(rawAssignee)
      : null;

  return {
    status: oneOf(params.get('status'), TASK_STATUSES),
    priority: oneOf(params.get('priority'), TASK_PRIORITIES),
    assigneeId: assignee,
    due: oneOf(params.get('due'), DUE_FILTERS),
    search: (params.get('q') ?? '').trim(),
    sort: oneOf(params.get('sort'), SORT_KEYS) ?? 'dueDate',
    direction: oneOf(params.get('dir'), DIRECTIONS) ?? 'asc',
    scope: oneOf(params.get('scope'), SCOPES),
  };
}

/**
 * Записывает состояние в переданные query-параметры, не трогая `tab`
 * и посторонние параметры. Пустые фильтры удаляются.
 */
export function applyProjectTaskViewState(
  params: URLSearchParams,
  state: ProjectTaskViewState,
): URLSearchParams {
  const next = new URLSearchParams(params);
  const setOrDelete = (key: string, value: string | null) => {
    if (value === null || value === '') next.delete(key);
    else next.set(key, value);
  };

  setOrDelete('status', state.status);
  setOrDelete('priority', state.priority);
  setOrDelete('assignee', state.assigneeId === null ? null : String(state.assigneeId));
  setOrDelete('due', state.due);
  setOrDelete('q', state.search);
  setOrDelete('sort', state.sort === 'dueDate' ? null : state.sort);
  setOrDelete('dir', state.direction === 'asc' ? null : state.direction);
  setOrDelete('scope', state.scope);

  return next;
}

/** Обновляет hash без добавления записи в историю и без hashchange-события. */
export function writeProjectTaskViewState(state: ProjectTaskViewState): void {
  if (typeof window === 'undefined') return;

  const hash = window.location.hash;
  const [path, query = ''] = hash.replace(/^#/, '').split('?');
  const params = applyProjectTaskViewState(new URLSearchParams(query), state);
  params.set('tab', 'tasks');
  const search = params.toString();
  const nextHash = `#${path}${search === '' ? '' : `?${search}`}`;

  if (nextHash !== hash) {
    window.history.replaceState(null, '', nextHash);
  }
}

/** Значения по умолчанию для селектов «Все …». */
export const PROJECT_TASK_ALL = 'all';
