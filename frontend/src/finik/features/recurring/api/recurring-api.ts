'use client';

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
  recurringRuleFromApi,
  type CreateRecurringRulePayload,
  type RecurringRule,
  type RecurringRuleFilters,
  type RunNowPayload,
} from '../../../entities/recurring';

/** GET /recurring-rules?isActive=&frequency= */
export function useRecurringRulesQuery(filters: RecurringRuleFilters = {}) {
  return useQuery({
    queryKey: qk.recurringRules(filters),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof recurringRuleFromApi>[0][]>(
        `/recurring-rules${apiFilterParams(filters)}`,
      );
      return raw.map(recurringRuleFromApi);
    },
  });
}

function apiFilterParams(filters: RecurringRuleFilters): string {
  const params = new URLSearchParams();
  if (filters.isActive !== undefined && filters.isActive !== null) {
    // the API boolean filter accepts only "1"/"0"
    params.set('isActive', filters.isActive ? '1' : '0');
  }
  if (filters.frequency) params.set('frequency', filters.frequency);
  const qs = params.toString();
  return qs ? `?${qs}` : '';
}

/** POST /recurring-rules */
export function useCreateRecurringRuleMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateRecurringRulePayload) =>
      apiRequest<RecurringRule>('/recurring-rules', { method: 'POST', body: payload }),
    onSuccess: () => invalidateRecurringData(queryClient),
  });
}

/** PATCH /recurring-rules/{id} */
export function useUpdateRecurringRuleMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Record<string, unknown> }) =>
      apiRequest<RecurringRule>(`/recurring-rules/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateRecurringData(queryClient),
  });
}

/** DELETE /recurring-rules/{id} */
export function useDeleteRecurringRuleMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/recurring-rules/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateRecurringData(queryClient),
  });
}

/** POST /recurring-rules/{id}/run-now — создаёт транзакцию по шаблону немедленно. */
export function useRunRecurringRuleNowMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload = {} }: { id: number; payload?: RunNowPayload }) =>
      apiRequest<RecurringRule>(`/recurring-rules/${id}/run-now`, { method: 'POST', body: payload }),
    onSuccess: () => {
      invalidateRecurringData(queryClient);
      // run-now creates a real transaction
      void queryClient.invalidateQueries({ queryKey: qk.transactionsAll });
      void queryClient.invalidateQueries({ queryKey: ['payment-calendar'] });
      void queryClient.invalidateQueries({ queryKey: ['scheduled-payments'] });
    },
  });
}

/** POST /recurring-rules/{id}/toggle — включает/выключает правило. */
export function useToggleRecurringRuleMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, isActive }: { id: number; isActive: boolean }) =>
      apiRequest<RecurringRule>(`/recurring-rules/${id}/toggle`, {
        method: 'POST',
        body: { isActive },
      }),
    onSuccess: () => invalidateRecurringData(queryClient),
  });
}

function invalidateRecurringData(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: ['recurring-rules'] });
}