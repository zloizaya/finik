/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import type { Task, TaskBoard, TaskStatus } from '../../../entities/task';

export function useTaskBoardQuery(filters: { q?: string; priority?: string } = {}) {
  return useQuery({
    queryKey: ['task-board', filters],
    queryFn: () => apiRequest<TaskBoard>('/tasks/board', { params: filters }),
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

export function useTaskQuery(id: number | null) {
  return useQuery({
    queryKey: ['task', id ?? 0],
    queryFn: () => apiRequest<Task>(`/tasks/${id}`),
    enabled: id !== null,
  });
}

export function useCreateTaskMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: { title: string; description?: string | null; priority?: string; due_date?: string | null }) =>
      apiRequest<Task>('/tasks', { method: 'POST', body: payload }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['task-board'] }),
  });
}

export function useMoveTaskMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, status, boardPosition }: { id: number; status: TaskStatus; boardPosition?: number }) =>
      apiRequest<Task>(`/tasks/${id}/move`, { method: 'POST', body: { status, boardPosition } }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['task-board'] }),
  });
}

export function useCompleteTaskMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<Task>(`/tasks/${id}/complete`, { method: 'POST', body: {} }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['task-board'] }),
  });
}

export function useDeleteTaskMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<{ deleted: boolean }>(`/tasks/${id}`, { method: 'DELETE' }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['task-board'] }),
  });
}
