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

import { useMemo } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import {
  fetchAllPages,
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

/** GET /projects?status=&page=&perPage= */
export function useProjectsQuery(filters: ProjectListFilters) {
  return useQuery({
    queryKey: qk.projects(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<ProjectApi>>('/projects', {
        params: withPagination(
          { status: filters.status },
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

/**
 * Полный справочник проектов (все страницы) для резолва имени по id
 * и выпадающих списков выбора проекта.
 */
export function useAllProjectsQuery(enabled = true) {
  return useQuery({
    queryKey: qk.projectsAll,
    enabled,
    queryFn: async () => {
      const raw = await fetchAllPages<ProjectApi>('/projects');
      return raw.map(projectFromApi);
    },
  });
}

/** Карта id → название проекта для колонок «Проект» в таблицах. */
export function useProjectNameMap(): Map<number, string> {
  const { data } = useAllProjectsQuery();
  return useMemo(() => new Map((data ?? []).map((project) => [project.id, project.name])), [data]);
}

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
export function useProjectBudgetsQuery(id: number | null) {
  return useQuery({
    queryKey: qk.projectBudgets(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof budgetFromApi>[0]>>(
        '/budgets',
        { params: withPagination({ projectId: id }, 1, MAX_PER_PAGE) },
      );
      return raw.items.map(budgetFromApi);
    },
    enabled: id !== null,
  });
}

/** POST /projects */
export function useCreateProjectMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateProjectPayload) =>
      apiRequest<ProjectApi>('/projects', { method: 'POST', body: payload }),
    onSuccess: (project) => {
      void queryClient.invalidateQueries({ queryKey: qk.projectsAll });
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
      void queryClient.invalidateQueries({ queryKey: qk.projectsAll });
      void queryClient.invalidateQueries({ queryKey: ['projects'] });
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
      void queryClient.invalidateQueries({ queryKey: qk.projectsAll });
      void queryClient.invalidateQueries({ queryKey: ['projects'] });
    },
  });
}

/** POST /projects/{id}/restore */
export function useRestoreProjectMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<unknown>(`/projects/${id}/restore`, { method: 'POST' }),
    onSuccess: (_data, id) => {
      void queryClient.invalidateQueries({ queryKey: qk.projectsAll });
      void queryClient.invalidateQueries({ queryKey: ['projects'] });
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
