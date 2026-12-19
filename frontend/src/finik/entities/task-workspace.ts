/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export interface TaskWorkspace {
  id: number;
  name: string;
  description: string | null;
  color: string | null;
  sortOrder: number;
  isDefault: boolean;
  doneStageId: number | null;
  cancelledStageId: number | null;
  tasksCount: number;
  createdAt?: string;
  updatedAt?: string | null;
}

export function taskWorkspaceFromApi(raw: TaskWorkspace): TaskWorkspace {
  return {
    ...raw,
    description: raw.description ?? null,
    color: raw.color ?? null,
    isDefault: raw.isDefault === true,
    doneStageId: raw.doneStageId ?? null,
    cancelledStageId: raw.cancelledStageId ?? null,
    tasksCount: raw.tasksCount ?? 0,
  };
}
