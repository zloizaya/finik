/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { QueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import {
  taskFromApi,
  type ProjectTaskSortKey,
  type Task,
  type TaskBoard,
  type TaskDueFilter,
  type TaskPriority,
  type TaskSortDirection,
  type TaskStatus,
} from '../../../entities/task';
import { taskStageFromApi, type TaskStage } from '../../../entities/task-stage';
import { taskTypeFromApi, type TaskType } from '../../../entities/task-type';
import { taskWorkspaceFromApi, type TaskWorkspace } from '../../../entities/task-workspace';

/** Все списки задач, которые должны обновиться после мутации. */
export function invalidateTaskLists(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: ['task-board'] });
  void queryClient.invalidateQueries({ queryKey: ['project-tasks'] });
  void queryClient.invalidateQueries({ queryKey: ['tasks'] });
  // Карточка задачи и контрольные счётчики дашборда.
  void queryClient.invalidateQueries({ queryKey: ['task'] });
  void queryClient.invalidateQueries({ queryKey: ['task-controls'] });
  // Лента/счётчики сделок и задач контактов используют те же задачи.
  void queryClient.invalidateQueries({ queryKey: ['deal'] });
  void queryClient.invalidateQueries({ queryKey: ['deals'] });
  void queryClient.invalidateQueries({ queryKey: ['contact-tasks'] });
  void queryClient.invalidateQueries({ queryKey: ['contact-feed'] });
  // usageCount типов и tasksCount/имена пространств меняются вместе с задачами.
  void queryClient.invalidateQueries({ queryKey: ['task-types'] });
  void queryClient.invalidateQueries({ queryKey: ['task-workspaces'] });
  void queryClient.invalidateQueries({ queryKey: ['task-stages'] });
}

/** После изменения справочника типов обновляем задачи и их представления. */
function invalidateTaskTypes(queryClient: QueryClient): void {
  invalidateTaskLists(queryClient);
}

/**
 * Задачи проекта с серверной фильтрацией, сортировкой и пагинацией.
 * `mine=1` сужает выборку до задач, где пользователь исполнитель, руководитель,
 * наблюдатель, автор или участник проекта.
 */
export interface ProjectTaskFilters {
  projectId: number;
  status?: TaskStatus | null;
  priority?: TaskPriority | null;
  assigneeId?: number | null;
  due?: TaskDueFilter | null;
  q?: string;
  scope?: 'mine' | 'all';
  sort?: ProjectTaskSortKey;
  direction?: TaskSortDirection;
}

export function useProjectTasksQuery(
  filters: ProjectTaskFilters,
  paging: { page: number; perPage: number },
  enabled = true,
) {
  return useQuery({
    queryKey: ['project-tasks', filters, paging],
    enabled: enabled && filters.projectId > 0,
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Task>>('/tasks', {
        params: withPagination(
          {
            projectId: filters.projectId,
            status: filters.status,
            priority: filters.priority,
            assigneeId: filters.assigneeId,
            due: filters.due,
            q: filters.q,
            mine: filters.scope === 'mine' ? 1 : undefined,
            sort: filters.sort,
            direction: filters.direction,
          },
          paging.page,
          paging.perPage,
        ),
      });

      return { ...raw, items: raw.items.map(taskFromApi) };
    },
    placeholderData: (previous) => previous,
  });
}

export function useTaskBoardQuery(
  filters: {
    q?: string;
    priority?: string;
    typeId?: number | null;
    legalEntityId?: number | null;
    workspaceId?: number | null;
    mine?: 'assignee';
  } = {},
) {
  return useQuery({
    queryKey: ['task-board', filters],
    queryFn: () =>
      apiRequest<TaskBoard>('/tasks/board', {
        params: {
          q: filters.q,
          priority: filters.priority,
          typeId: filters.typeId ?? undefined,
          legalEntityId: filters.legalEntityId ?? undefined,
          workspaceId: filters.workspaceId ?? undefined,
          mine: filters.mine,
        },
      }),
  });
}

/** GET /task-workspaces: общие рабочие пространства задач. */
export function useTaskWorkspacesQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: ['task-workspaces'],
    queryFn: async () => {
      const raw = await apiRequest<TaskWorkspace[] | { items?: TaskWorkspace[] }>('/task-workspaces');
      const items = Array.isArray(raw) ? raw : (raw.items ?? []);
      return items.map(taskWorkspaceFromApi);
    },
    enabled: options.enabled ?? true,
  });
}

export interface TaskWorkspacePayload {
  name?: string;
  description?: string | null;
  color?: string | null;
  sortOrder?: number;
  doneStageId?: number | null;
  cancelledStageId?: number | null;
}

export function useCreateTaskWorkspaceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: TaskWorkspacePayload & { name: string }) =>
      apiRequest<TaskWorkspace>('/task-workspaces', { method: 'POST', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['task-workspaces'] });
      void queryClient.invalidateQueries({ queryKey: ['task-stages'] });
    },
  });
}

export function useUpdateTaskWorkspaceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: TaskWorkspacePayload }) =>
      apiRequest<TaskWorkspace>(`/task-workspaces/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => {
      invalidateTaskLists(queryClient);
    },
  });
}

export function useDeleteTaskWorkspaceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<unknown>(`/task-workspaces/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['task-workspaces'] });
    },
  });
}

/** GET /task-stages?workspaceId=...: стадии канбана конкретного пространства. */
export function useTaskStagesQuery(
  workspaceId: number | null,
  options: { enabled?: boolean } = {},
) {
  return useQuery({
    queryKey: ['task-stages', workspaceId ?? 0],
    queryFn: async () => {
      const raw = await apiRequest<TaskStage[] | { items?: TaskStage[] }>('/task-stages', {
        params: { workspaceId: workspaceId ?? undefined },
      });
      const items = Array.isArray(raw) ? raw : (raw.items ?? []);
      return items.map(taskStageFromApi);
    },
    enabled: (options.enabled ?? true) && workspaceId !== null && workspaceId > 0,
  });
}

export interface TaskStagePayload {
  workspaceId?: number;
  name?: string;
  color?: string | null;
  sortOrder?: number;
}

export function useCreateTaskStageMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: TaskStagePayload & { workspaceId: number; name: string }) =>
      apiRequest<TaskStage>('/task-stages', { method: 'POST', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['task-stages'] });
      void queryClient.invalidateQueries({ queryKey: ['task-workspaces'] });
    },
  });
}

export function useUpdateTaskStageMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: TaskStagePayload }) =>
      apiRequest<TaskStage>(`/task-stages/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['task-stages'] });
      invalidateTaskLists(queryClient);
    },
  });
}

export function useDeleteTaskStageMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<unknown>(`/task-stages/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['task-stages'] });
      void queryClient.invalidateQueries({ queryKey: ['task-workspaces'] });
      invalidateTaskLists(queryClient);
    },
  });
}

export function useReorderTaskStagesMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ workspaceId, stageIds }: { workspaceId: number; stageIds: number[] }) =>
      apiRequest<TaskStage[]>('/task-stages/reorder', {
        method: 'POST',
        body: { workspaceId, stageIds },
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['task-stages'] });
      void queryClient.invalidateQueries({ queryKey: ['task-board'] });
    },
  });
}

export interface TaskControlResponse {
  items: Task[];
  total: number;
}

export function useOverdueTasksQuery(enabled = true) {
  return useQuery({
    queryKey: ['task-controls', 'overdue'],
    queryFn: () => apiRequest<TaskControlResponse>('/tasks/controls/overdue'),
    enabled,
  });
}

export function useStaleTasksQuery(enabled = true) {
  return useQuery({
    queryKey: ['task-controls', 'stale'],
    queryFn: () => apiRequest<TaskControlResponse>('/tasks/controls/stale'),
    enabled,
  });
}

export function useDueSoonTasksQuery(enabled = true) {
  return useQuery({
    queryKey: ['task-controls', 'due-soon'],
    queryFn: () => apiRequest<TaskControlResponse>('/tasks/controls/due-soon'),
    enabled,
  });
}

/** GET /task-types: справочник типов задач. */
export function useTaskTypesQuery(
  options: { onlyActive?: boolean; enabled?: boolean } = {},
) {
  const onlyActive = options.onlyActive ?? false;
  return useQuery({
    queryKey: ['task-types', { onlyActive }],
    queryFn: async () => {
      const raw = await apiRequest<TaskType[] | { items?: TaskType[] }>('/task-types', {
        params: onlyActive ? { active: true } : undefined,
      });
      const items = Array.isArray(raw) ? raw : (raw.items ?? []);
      return items.map(taskTypeFromApi);
    },
    enabled: options.enabled ?? true,
  });
}

export interface TaskTypePayload {
  name?: string;
  color?: string | null;
  sortOrder?: number;
  isActive?: boolean;
}

export function useCreateTaskTypeMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: TaskTypePayload & { name: string }) =>
      apiRequest<TaskType>('/task-types', { method: 'POST', body: payload }),
    onSuccess: () => invalidateTaskTypes(queryClient),
  });
}

export function useUpdateTaskTypeMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: TaskTypePayload }) =>
      apiRequest<TaskType>(`/task-types/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateTaskTypes(queryClient),
  });
}

export function useDeleteTaskTypeMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<unknown>(`/task-types/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateTaskTypes(queryClient),
  });
}

export function useTaskQuery(id: number | null) {
  return useQuery({
    queryKey: ['task', id ?? 0],
    queryFn: () => apiRequest<Task>(`/tasks/${id}`),
    enabled: id !== null,
  });
}

/** GET /tasks/user-options: краткий справочник пользователей для ролей задачи. */
export function useTaskUserOptionsQuery(enabled = true) {
  return useQuery({
    queryKey: ['task-user-options'],
    queryFn: async () => {
      const raw = await apiRequest<Array<{ id: number; name: string }>>('/tasks/user-options');
      return raw
        .filter((item) => typeof item?.id === 'number' && item.id > 0)
        .map((item) => ({ id: item.id, name: item.name ?? `Пользователь #${item.id}` }));
    },
    enabled,
  });
}

export function useCreateTaskMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: {
      title: string;
      description?: string | null;
      priority?: string;
      due_date?: string | null;
      legal_entity_id?: number | null;
      project_id?: number | null;
      assignee_id?: number | null;
      assigneeIds?: number[];
      managerId?: number | null;
      manager_id?: number | null;
      observerIds?: number[];
      observer_ids?: number[];
      typeId?: number | null;
      workspaceId?: number | null;
      stageId?: number | null;
    }) =>
      apiRequest<Task>('/tasks', { method: 'POST', body: payload }),
    onSuccess: (task) => {
      queryClient.setQueryData(['task', task.id], task);
      invalidateTaskLists(queryClient);
    },
  });
}

/** GET /tasks?entityType=task&entityId=...: child tasks linked to the parent task. */
export function useSubtasksQuery(parentId: number | null) {
  return useQuery({
    queryKey: ['tasks', 'subtasks', parentId ?? 0],
    queryFn: () =>
      apiRequest<Task[]>('/tasks', {
        params: { entityType: 'task', entityId: parentId ?? undefined },
      }),
    enabled: parentId !== null,
  });
}

export interface CreateSubtaskPayload {
  title: string;
  priority?: TaskPriority;
  due_date?: string | null;
  assignee_id?: number | null;
  assigneeIds?: number[];
  managerId?: number | null;
  manager_id?: number | null;
  observerIds?: number[];
  observer_ids?: number[];
  typeId?: number | null;
}

/** POST /tasks with entity_type=task: links the new task to the parent task. */
export function useCreateSubtaskMutation(parentId: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateSubtaskPayload) =>
      apiRequest<Task>('/tasks', {
        method: 'POST',
        body: {
          ...payload,
          entity_type: 'task',
          entity_id: parentId,
        },
      }),
    onSuccess: () => {
      invalidateTaskLists(queryClient);
    },
  });
}

export interface UpdateTaskPayload {
  title?: string;
  description?: string | null;
  priority?: TaskPriority;
  due_date?: string | null;
  assignee_id?: number | null;
  assigneeIds?: number[];
  managerId?: number | null;
  manager_id?: number | null;
  observerIds?: number[];
  observer_ids?: number[];
  project_id?: number | null;
  typeId?: number | null;
  workspaceId?: number | null;
  stageId?: number | null;
}

/** PATCH /tasks/{id}: updates editable task fields and refreshes the task cache. */
export function useUpdateTaskMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: UpdateTaskPayload }) =>
      apiRequest<Task>(`/tasks/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: (task) => {
      queryClient.setQueryData(['task', task.id], task);
      invalidateTaskLists(queryClient);
      void queryClient.invalidateQueries({ queryKey: ['audit', 'history', 'task', String(task.id)] });
    },
  });
}

/** POST /tasks/{id}/reopen: returns the task to «К выполнению». */
export function useReopenTaskMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<Task>(`/tasks/${id}/reopen`, { method: 'POST', body: {} }),
    onSuccess: (task) => {
      queryClient.setQueryData(['task', task.id], task);
      invalidateTaskLists(queryClient);
      void queryClient.invalidateQueries({ queryKey: ['audit', 'history', 'task', String(task.id)] });
    },
  });
}

export function useMoveTaskMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      id,
      stageId,
      status,
      boardPosition,
    }: {
      id: number;
      stageId?: number;
      status?: TaskStatus;
      boardPosition?: number;
    }) =>
      apiRequest<Task>(`/tasks/${id}/move`, {
        method: 'POST',
        body: { ...(stageId !== undefined ? { stageId } : { status }), boardPosition },
      }),
    onSuccess: (task) => {
      queryClient.setQueryData(['task', task.id], task);
      invalidateTaskLists(queryClient);
      void queryClient.invalidateQueries({ queryKey: ['audit', 'history', 'task', String(task.id)] });
    },
  });
}

export function useCompleteTaskMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<Task>(`/tasks/${id}/complete`, { method: 'POST', body: {} }),
    onSuccess: (task) => {
      queryClient.setQueryData(['task', task.id], task);
      invalidateTaskLists(queryClient);
      void queryClient.invalidateQueries({ queryKey: ['audit', 'history', 'task', String(task.id)] });
    },
  });
}

export function useDeleteTaskMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<{ deleted: boolean }>(`/tasks/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateTaskLists(queryClient),
  });
}
