/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import {
  MAX_PER_PAGE,
  withPagination,
  type PaginatedResponse,
} from '../../../shared/api/pagination';
import { budgetFromApi } from '../../../entities/budget';
import {
  projectFromApi,
  projectPlanVsFactFromApi,
  type CreateProjectPayload,
  type ProjectListFilters,
  type ProjectMember,
  type ProjectMemberRole,
  type UpdateProjectPayload,
} from '../../../entities/project';

type ProjectApi = Parameters<typeof projectFromApi>[0];

/** GET /projects?search=&status=&page=&perPage= */
export function useProjectsQuery(filters: ProjectListFilters, options?: { enabled?: boolean }) {
  return useQuery({
    queryKey: qk.projects(filters),
    enabled: options?.enabled ?? true,
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<ProjectApi>>('/projects', {
        params: withPagination(
          { search: filters.search, status: filters.status },
          filters.page,
          filters.perPage ?? MAX_PER_PAGE,
        ),
      });
      return { ...raw, items: raw.items.map(projectFromApi) };
    },
    placeholderData: (previous) => previous,
  });
}

/** GET /projects/{id} */
export function useProjectQuery(id: number | null) {
  return useQuery({
    queryKey: qk.project(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<ProjectApi>(`/projects/${id}`);
      return projectFromApi(raw);
    },
    enabled: id !== null,
  });
}

/** Только нужные id: без нулей/дублей, стабильный порядок для ключа кеша. */
function normalizeIds(ids: readonly number[]): number[] {
  return [...new Set(ids.filter((id) => Number.isInteger(id) && id > 0))].sort((a, b) => a - b);
}

/** Строка `id,name` из batch-эндпоинта `/projects/names`. */
export interface ProjectName {
  id: number;
  name: string;
  code: string | null;
}

/**
 * Названия проектов по списку id (GET /projects/names).
 *
 * Заменяет загрузку всего справочника: таблицы собирают id текущей страницы
 * и получают названия одним запросом. Мягко удалённые и недоступные
 * пользователю проекты бэкенд не возвращает.
 */
export function useProjectNamesQuery(ids: readonly number[], enabled = true) {
  const normalizedIds = normalizeIds(ids);
  return useQuery({
    queryKey: qk.projectNames(normalizedIds),
    enabled: enabled && normalizedIds.length > 0,
    queryFn: async () => {
      const raw = await apiRequest<ProjectName[]>('/projects/names', {
        params: { ids: normalizedIds.join(',') },
      });
      return new Map(raw.map((project) => [project.id, project.name]));
    },
  });
}

/** Карта id → название проекта для колонок «Проект» в таблицах. */
export function useProjectNameMap(
  ids: readonly number[],
  enabled = true,
): Map<number, string> {
  const { data } = useProjectNamesQuery(ids, enabled);
  return data ?? EMPTY_PROJECT_NAMES;
}

const EMPTY_PROJECT_NAMES: Map<number, string> = new Map();

/** GET /projects/{id}/plan-vs-fact?from=&to= */
export function useProjectPlanVsFactQuery(id: number | null, from: string, to: string) {
  return useQuery({
    queryKey: qk.projectPlanVsFact(id ?? 0, from, to),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof projectPlanVsFactFromApi>[0]>(
        `/projects/${id}/plan-vs-fact`,
        { params: { from, to } },
      );
      return projectPlanVsFactFromApi(raw);
    },
    enabled: id !== null,
  });
}

/** GET /projects/{id}/members */
export function useProjectMembersQuery(id: number | null) {
  return useQuery({
    queryKey: qk.projectMembers(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<ProjectMember[]>(`/projects/${id}/members`);
      return raw;
    },
    enabled: id !== null,
  });
}

/** GET /budgets?projectId= — бюджеты проекта (вкладка карточки). */
export function useProjectBudgetsQuery(id: number | null, enabled = true) {
  return useQuery({
    queryKey: qk.projectBudgets(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof budgetFromApi>[0]>>(
        '/budgets',
        { params: withPagination({ projectId: id }, 1, MAX_PER_PAGE) },
      );
      return raw.items.map(budgetFromApi);
    },
    enabled: id !== null && enabled,
  });
}

/** POST /projects */
export function useCreateProjectMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateProjectPayload) =>
      apiRequest<ProjectApi>('/projects', { method: 'POST', body: payload }),
    onSuccess: (project) => {
      void queryClient.invalidateQueries({ queryKey: qk.projectsRoot });
      void queryClient.invalidateQueries({ queryKey: qk.project(project.id) });
    },
  });
}

/** PATCH /projects/{id} */
export function useUpdateProjectMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: UpdateProjectPayload }) =>
      apiRequest<ProjectApi>(`/projects/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: (project) => {
      void queryClient.invalidateQueries({ queryKey: qk.projectsRoot });
      void queryClient.invalidateQueries({ queryKey: qk.project(project.id) });
    },
  });
}

/**
 * DELETE /projects/{id} — мягкое удаление.
 * Возвращает `success()` без данных.
 */
export function useDeleteProjectMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<unknown>(`/projects/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.projectsRoot });
    },
  });
}

/** POST /projects/{id}/restore */
export function useRestoreProjectMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<unknown>(`/projects/${id}/restore`, { method: 'POST' }),
    onSuccess: (_data, id) => {
      void queryClient.invalidateQueries({ queryKey: qk.projectsRoot });
      void queryClient.invalidateQueries({ queryKey: qk.project(id) });
    },
  });
}

/** POST /projects/{id}/members */
export function useAddProjectMemberMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      projectId,
      userId,
      role,
    }: {
      projectId: number;
      userId: number;
      role: ProjectMemberRole;
    }) =>
      apiRequest<ProjectMember>(`/projects/${projectId}/members`, {
        method: 'POST',
        body: { userId, role },
      }),
    onSuccess: (_member, variables) => {
      void queryClient.invalidateQueries({ queryKey: qk.projectMembers(variables.projectId) });
    },
  });
}

/** DELETE /projects/{id}/members/{userId} */
export function useRemoveProjectMemberMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ projectId, userId }: { projectId: number; userId: string }) =>
      apiRequest<unknown>(`/projects/${projectId}/members/${userId}`, { method: 'DELETE' }),
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({ queryKey: qk.projectMembers(variables.projectId) });
    },
  });
}
