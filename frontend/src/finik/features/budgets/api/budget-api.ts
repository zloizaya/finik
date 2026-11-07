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
import { MAX_PER_PAGE, withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import {
  budgetFromApi,
  budgetPlanInfoFromApi,
  budgetUsageFromApi,
  planVsFactFromApi,
  type Budget,
  type BudgetPlanInfo,
  type BudgetUsage,
  type PlanVsFact,
} from '../../../entities/budget';

/** GET /budgets — постранично; без параметров справочник запрашивает максимум записей. */
export function useBudgetsQuery(params?: PageParams, enabled = true) {
  return useQuery({
    queryKey: qk.budgetList(params ?? { page: 1, perPage: MAX_PER_PAGE }),
    enabled,
    queryFn: async () => {
      const raw = await apiRequest<
        PaginatedResponse<Parameters<typeof budgetFromApi>[0]>
      >('/budgets', {
        params: withPagination({}, params?.page, params?.perPage ?? MAX_PER_PAGE),
      });
      return { ...raw, items: raw.items.map(budgetFromApi) };
    },
  });
}

/** GET /budgets/{id} */
export function useBudgetQuery(id: number | null) {
  return useQuery({
    queryKey: qk.budget(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof budgetFromApi>[0]>(`/budgets/${id}`);
      return budgetFromApi(raw);
    },
    enabled: id !== null,
  });
}

/** GET /budgets/{id}/usage */
export function useBudgetUsageQuery(id: number | null) {
  return useQuery({
    queryKey: qk.budgetUsage(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof budgetUsageFromApi>[0]>(`/budgets/${id}/usage`);
      return budgetUsageFromApi(raw);
    },
    enabled: id !== null,
  });
}

export interface CreateBudgetPayload {
  /** Kopecks. */
  limit: number;
  periodStart: string;
  periodEnd: string;
  thresholdPercent?: number;
  categoryId?: number | null;
  projectId?: number | null;
  departmentId?: number | null;
}

/** POST /budgets */
export function useCreateBudgetMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateBudgetPayload) =>
      apiRequest<Budget>('/budgets', { method: 'POST', body: payload }),
    onSuccess: () => invalidateBudgetData(queryClient),
  });
}

export interface UpdateBudgetPayload {
  limit?: number;
  /** periodStart and periodEnd are only accepted together (422 otherwise). */
  periodStart?: string;
  periodEnd?: string;
  thresholdPercent?: number;
  categoryId?: number | null;
  projectId?: number | null;
  departmentId?: number | null;
}

/** PATCH /budgets/{id} */
export function useUpdateBudgetMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: UpdateBudgetPayload }) =>
      apiRequest<Budget>(`/budgets/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateBudgetData(queryClient),
  });
}

/** DELETE /budgets/{id} */
export function useDeleteBudgetMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/budgets/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateBudgetData(queryClient),
  });
}

/** GET /budgets/{id}/plan */
export function useBudgetPlanQuery(id: number | null) {
  return useQuery({
    queryKey: qk.budgetPlan(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof budgetPlanInfoFromApi>[0]>(`/budgets/${id}/plan`);
      return budgetPlanInfoFromApi(raw);
    },
    enabled: id !== null,
  });
}

/** POST /budgets/{id}/plan — задать/очистить дефолтный месячный план. */
export function useSetBudgetPlanMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, planAmount }: { id: number; planAmount: number | null }) =>
      apiRequest<void>(`/budgets/${id}/plan`, { method: 'POST', body: { planAmount } }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['budget-plan'] });
      void queryClient.invalidateQueries({ queryKey: qk.budgets });
    },
  });
}

/** GET /budgets/{id}/plan-vs-fact?from=&to= */
export function usePlanVsFactQuery(id: number | null, from: string, to: string) {
  return useQuery({
    queryKey: qk.budgetPlanVsFact(id ?? 0, from, to),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof planVsFactFromApi>[0]>(
        `/budgets/${id}/plan-vs-fact?from=${from}&to=${to}`,
      );
      return planVsFactFromApi(raw);
    },
    enabled: id !== null,
  });
}

function invalidateBudgetData(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: qk.budgets });
  void queryClient.invalidateQueries({ queryKey: ['budget-usage'] });
}
