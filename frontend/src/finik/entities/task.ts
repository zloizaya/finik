/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { taskStageRefFromApi, type TaskStageRef } from './task-stage';
import type { TaskTypeRef } from './task-type';

export type TaskStatus = 'todo' | 'in_progress' | 'review' | 'done' | 'cancelled';
export type TaskPriority = 'low' | 'normal' | 'high' | 'urgent';

export interface TaskAssignee {
  id: number;
  name: string | null;
}

export interface Task {
  id: number;
  title: string;
  description: string | null;
  status: TaskStatus;
  /** Стадия пространства (аддитивное поле API). */
  stageId?: number | null;
  stage?: TaskStageRef | null;
  priority: TaskPriority;
  dueDate: string | null;
  completedAt: string | null;
  assigneeId: number | null;
  /** Полный список исполнителей (аддитивное поле API). */
  assignees?: TaskAssignee[];
  /** Руководитель задачи (аддитивное поле API). */
  managerId?: number | null;
  managerName?: string | null;
  /** Наблюдатели задачи (аддитивное поле API). */
  observers?: TaskAssignee[];
  authorId: number | null;
  projectId: number | null;
  counterpartyId: number | null;
  documentId: number | null;
  legalEntityId: number | null;
  /** Полиморфная привязка к CRM-сущности (возвращается API, опционально). */
  entityType?: string | null;
  entityId?: number | null;
  /** Аддитивные поля API: имя исполнителя без admin-only `/users`. */
  assigneeName?: string | null;
  authorName?: string | null;
  /** Тип задачи: `typeId` — актуальное имя, `taskTypeId`/`taskType` — аддитивные поля API. */
  typeId?: number | null;
  taskTypeId?: number | null;
  taskType?: TaskTypeRef | null;
  /** Рабочее пространство задачи (аддитивные поля API). */
  workspaceId?: number | null;
  workspaceName?: string | null;
  boardPosition: number;
  createdAt: string;
  updatedAt: string | null;
  deletedAt: string | null;
}

export interface TaskBoard {
  columns: Record<string, Task[]>;
  total: number;
}

/** Сортировка таблицы задач проекта (бэкенд: GET /tasks?sort=&direction=). */
export type ProjectTaskSortKey = 'dueDate' | 'priority' | 'createdAt';
export type TaskSortDirection = 'asc' | 'desc';

/** Фильтр срока в карточке проекта. */
export type TaskDueFilter = 'overdue' | 'today' | 'week';

/**
 * Приводит задачу из API к доменному виду. Маппер аддитивный: поля
 * исполнителя/автора появились позже и могут отсутствовать в старом ответе.
 */
export function taskFromApi(raw: Task): Task {
  const typeId = raw.typeId ?? raw.taskTypeId ?? null;

  return {
    ...raw,
    dueDate: raw.dueDate === null ? null : raw.dueDate.slice(0, 10),
    assigneeName: raw.assigneeName ?? null,
    assignees: normalizeTaskAssignees(raw),
    managerId: raw.managerId ?? null,
    managerName: raw.managerName ?? null,
    observers: normalizeTaskObservers(raw),
    authorName: raw.authorName ?? null,
    entityType: raw.entityType ?? null,
    entityId: raw.entityId ?? null,
    stageId: raw.stageId ?? null,
    stage: taskStageRefFromApi(raw.stage),
    typeId,
    taskTypeId: raw.taskTypeId ?? typeId,
    taskType: raw.taskType ?? null,
    workspaceId: raw.workspaceId ?? null,
    workspaceName: raw.workspaceName ?? null,
  };
}

function normalizeTaskAssignees(raw: {
  assignees?: TaskAssignee[];
  assigneeId?: number | null;
  assigneeName?: string | null;
}): TaskAssignee[] {
  if (Array.isArray(raw.assignees)) {
    return raw.assignees
      .filter((item): item is TaskAssignee => typeof item?.id === 'number' && item.id > 0)
      .map((item) => ({ id: item.id, name: item.name ?? null }));
  }
  if (raw.assigneeId !== null && raw.assigneeId !== undefined) {
    return [{ id: raw.assigneeId, name: raw.assigneeName ?? null }];
  }
  return [];
}

function normalizeTaskObservers(raw: { observers?: TaskAssignee[] }): TaskAssignee[] {
  if (!Array.isArray(raw.observers)) return [];
  return raw.observers
    .filter((item): item is TaskAssignee => typeof item?.id === 'number' && item.id > 0)
    .map((item) => ({ id: item.id, name: item.name ?? null }));
}

/** Руководитель задачи с fallback на карту имён. */
export function taskManagerOf(
  task: Pick<Task, 'managerId' | 'managerName'>,
  names?: ReadonlyMap<number, string>,
): TaskAssignee | null {
  if (task.managerId === null || task.managerId === undefined) return null;
  return {
    id: task.managerId,
    name: task.managerName ?? names?.get(task.managerId) ?? null,
  };
}

/** Наблюдатели с fallback на карту имён. */
export function taskObserversOf(
  task: Pick<Task, 'observers'>,
  names?: ReadonlyMap<number, string>,
): TaskAssignee[] {
  const list = task.observers ?? [];
  return list.map((observer) => ({
    id: observer.id,
    name: observer.name ?? names?.get(observer.id) ?? null,
  }));
}

/** Список исполнителей с fallback на legacy assigneeId/assigneeName и карту имён. */
export function taskAssigneesOf(
  task: Pick<Task, 'assignees' | 'assigneeId' | 'assigneeName'>,
  assigneeNames?: ReadonlyMap<number, string>,
): TaskAssignee[] {
  const list =
    task.assignees && task.assignees.length > 0
      ? task.assignees
      : normalizeTaskAssignees(task);
  return list.map((assignee) => ({
    id: assignee.id,
    name:
      assignee.name ??
      assigneeNames?.get(assignee.id) ??
      (task.assigneeId === assignee.id ? task.assigneeName ?? null : null),
  }));
}

/** Идентификатор типа задачи независимо от имени поля в старом ответе. */
export function taskTypeIdOf(task: Pick<Task, 'typeId' | 'taskTypeId'> | null | undefined): number | null {
  return task?.typeId ?? task?.taskTypeId ?? null;
}

export const TASK_SORT_LABELS: Record<ProjectTaskSortKey, string> = {
  dueDate: 'По сроку',
  priority: 'По приоритету',
  createdAt: 'По дате создания',
};

export const TASK_DUE_LABELS: Record<TaskDueFilter, string> = {
  overdue: 'Просроченные',
  today: 'На сегодня',
  week: 'На этой неделе',
};

export const TASK_STATUS_LABELS: Record<TaskStatus, string> = {
  todo: 'К выполнению',
  in_progress: 'В работе',
  review: 'На проверке',
  done: 'Готово',
  cancelled: 'Отменено',
};

export const TASK_STATUSES: TaskStatus[] = [
  'todo',
  'in_progress',
  'review',
  'done',
  'cancelled',
];

export const TASK_PRIORITY_LABELS: Record<TaskPriority, string> = {
  low: 'Низкий',
  normal: 'Обычный',
  high: 'Высокий',
  urgent: 'Срочный',
};

export const TASK_PRIORITIES: TaskPriority[] = ['low', 'normal', 'high', 'urgent'];
