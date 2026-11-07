/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import { MAX_PER_PAGE, type PaginatedResponse } from '../../../shared/api/pagination';
import type { Department } from '../../../entities/department';

export interface DepartmentPayload {
  name: string;
  code?: string | null;
  legalEntityId?: number | null;
  parentId?: number | null;
  responsibleUserId?: number | null;
  isActive?: boolean;
  description?: string | null;
}

export function useDepartmentsQuery(filters: { search?: string; isActive?: boolean | null } = {}) {
  return useQuery({
    queryKey: qk.departmentList(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Department>>('/departments', {
        params: {
          page: 1,
          perPage: MAX_PER_PAGE,
          ...(filters.search ? { search: filters.search } : {}),
          ...(filters.isActive !== null && filters.isActive !== undefined
            ? { isActive: filters.isActive ? '1' : '0' }
            : {}),
        },
      });

      return raw.items;
    },
    placeholderData: (previous) => previous,
  });
}

export function useDepartmentTreeQuery(legalEntityId?: number | null) {
  return useQuery({
    queryKey: qk.departmentTree(legalEntityId ?? null),
    queryFn: () => apiRequest<Department[]>('/departments/tree', {
      params: legalEntityId ? { legalEntityId } : {},
    }),
  });
}

export function useCreateDepartmentMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (payload: DepartmentPayload) =>
      apiRequest<Department>('/departments', { method: 'POST', body: payload }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: qk.departments }),
  });
}

export function useUpdateDepartmentMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Partial<DepartmentPayload> }) =>
      apiRequest<Department>(`/departments/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: qk.departments }),
  });
}

export function useDeleteDepartmentMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: number) => apiRequest<{ deleted: boolean }>(`/departments/${id}`, { method: 'DELETE' }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: qk.departments }),
  });
}

export function useRestoreDepartmentMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: number) => apiRequest<Department>(`/departments/${id}/restore`, { method: 'POST', body: {} }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: qk.departments }),
  });
}
