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

import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk, type PageParams } from '../../../shared/api/query-keys';
import {
  fetchAllPages,
  MAX_PER_PAGE,
  withPagination,
  type PaginatedResponse,
} from '../../../shared/api/pagination';
import type { Category, CategoryType } from '../../../entities/category';

/** GET /categories?type= — постранично; без параметров справочник запрашивает максимум записей. */
export function useCategoriesQuery(type?: CategoryType, params?: PageParams) {
  return useQuery({
    queryKey: [...qk.categories, type ?? 'all', params ?? 'all'],
    queryFn: () =>
      apiRequest<PaginatedResponse<Category>>('/categories', {
        params: withPagination({ type }, params?.page, params?.perPage ?? MAX_PER_PAGE),
      }),
  });
}

/** GET /categories — все страницы сразу (дерево категорий требует полного набора). */
export function useAllCategoriesQuery(type?: CategoryType, enabled = true) {
  return useQuery({
    queryKey: [...qk.categories, type ?? 'all', 'all-pages'],
    queryFn: () => fetchAllPages<Category>('/categories', { type }),
    enabled,
  });
}

/** GET /categories/root */
export function useRootCategoriesQuery(type?: CategoryType) {
  return useQuery({
    queryKey: [...qk.categories, 'root', type ?? 'all'],
    queryFn: () =>
      apiRequest<Category[]>('/categories/root', {
        params: type ? { type } : undefined,
      }),
  });
}

/** GET /categories/{id} */
export function useCategoryQuery(id: number | null) {
  return useQuery({
    queryKey: qk.category(id ?? 0),
    queryFn: () => apiRequest<Category>(`/categories/${id}`),
    enabled: id !== null,
  });
}

/** GET /categories/{id}/children */
export function useCategoryChildrenQuery(id: number | null) {
  return useQuery({
    queryKey: [...qk.category(id ?? 0), 'children'],
    queryFn: () => apiRequest<Category[]>(`/categories/${id}/children`),
    enabled: id !== null,
  });
}

export interface CreateCategoryPayload {
  name: string;
  type: CategoryType;
  parentId?: number | null;
}

/** POST /categories */
export function useCreateCategoryMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateCategoryPayload) =>
      apiRequest<Category>('/categories', { method: 'POST', body: payload }),
    onSuccess: () => invalidateCategoryData(queryClient),
  });
}

/** PATCH /categories/{id} (rename) */
export function useUpdateCategoryMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, name }: { id: number; name: string }) =>
      apiRequest<Category>(`/categories/${id}`, { method: 'PATCH', body: { name } }),
    onSuccess: () => invalidateCategoryData(queryClient),
  });
}

/** POST /categories/{id}/move (422 when the move creates a cycle) */
export function useMoveCategoryMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, parentId }: { id: number; parentId: number | null }) =>
      apiRequest<Category>(`/categories/${id}/move`, { method: 'POST', body: { parentId } }),
    onSuccess: () => invalidateCategoryData(queryClient),
  });
}

/** DELETE /categories/{id} (409 when there are children or transactions) */
export function useDeleteCategoryMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/categories/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateCategoryData(queryClient),
  });
}

function invalidateCategoryData(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: qk.categories });
  // category names are denormalized into transactions and budgets
  void queryClient.invalidateQueries({ queryKey: qk.transactionsAll });
  void queryClient.invalidateQueries({ queryKey: qk.budgets });
  void queryClient.invalidateQueries({ queryKey: qk.reports });
}
