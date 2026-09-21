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
import { qk } from '../../../shared/api/query-keys';
import {
  budgetFromApi,
  budgetUsageFromApi,
  type Budget,
  type BudgetUsage,
} from '../../../entities/budget';

/** GET /budgets */
export function useBudgetsQuery() {
  return useQuery({
    queryKey: qk.budgets,
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof budgetFromApi>[0][]>('/budgets');
      return raw.map(budgetFromApi);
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

function invalidateBudgetData(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: qk.budgets });
  void queryClient.invalidateQueries({ queryKey: ['budget-usage'] });
}
