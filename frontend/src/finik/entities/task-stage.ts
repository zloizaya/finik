/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** Стадия задач рабочего пространства (`GET /task-stages?workspaceId=`). */
export interface TaskStage {
  id: number;
  workspaceId: number;
  name: string;
  color: string | null;
  sortOrder: number;
  tasksCount: number;
  createdAt?: string;
  updatedAt?: string | null;
}

/** Краткая стадия внутри задачи (`task.stage` из API). */
export interface TaskStageRef {
  id: number;
  workspaceId: number;
  name: string;
  color: string | null;
  sortOrder: number;
}

export const TASK_STAGE_DEFAULT_COLOR = '#2563EB';

export function taskStageFromApi(raw: TaskStage): TaskStage {
  return {
    ...raw,
    color: raw.color ?? null,
    sortOrder: raw.sortOrder ?? 0,
    tasksCount: raw.tasksCount ?? 0,
  };
}

export function taskStageRefFromApi(raw: unknown): TaskStageRef | null {
  if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) {
    return null;
  }
  const data = raw as Record<string, unknown>;
  const id = typeof data.id === 'number' ? data.id : Number(data.id);
  if (!Number.isInteger(id) || id <= 0) {
    return null;
  }
  const workspaceId = typeof data.workspaceId === 'number' ? data.workspaceId : Number(data.workspaceId);
  const sortOrder = typeof data.sortOrder === 'number' ? data.sortOrder : Number(data.sortOrder ?? 0);

  return {
    id,
    workspaceId: Number.isInteger(workspaceId) && workspaceId > 0 ? workspaceId : 0,
    name: typeof data.name === 'string' ? data.name : '',
    color: typeof data.color === 'string' && data.color !== '' ? data.color : null,
    sortOrder: Number.isFinite(sortOrder) ? sortOrder : 0,
  };
}
