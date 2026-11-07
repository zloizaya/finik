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
import { withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import {
  fundAllocationFromApi,
  fundBalancesFromApi,
  fundFreeCashFromApi,
  fundFromApi,
  type Fund,
  type FundAllocation,
  type FundBalances,
  type FundFreeCash,
} from '../../../entities/fund';

/** GET /funds — постранично. */
export function useFundsQuery(params?: PageParams) {
  return useQuery({
    queryKey: qk.fundList(params ?? { page: 1, perPage: 200 }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof fundFromApi>[0]>>(
        '/funds',
        { params: withPagination({}, params?.page, params?.perPage ?? 200) },
      );
      return { ...raw, items: raw.items.map(fundFromApi) };
    },
  });
}

/** GET /funds/balances?asOf=&baseCurrency= */
export function useFundBalancesQuery(asOf?: string, baseCurrency?: string) {
  return useQuery({
    queryKey: qk.fundBalances(asOf ?? null, baseCurrency ?? null),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof fundBalancesFromApi>[0]>(
        '/funds/balances',
        { params: { ...(asOf ? { asOf } : {}), ...(baseCurrency ? { baseCurrency } : {}) } },
      );
      return fundBalancesFromApi(raw);
    },
  });
}

/** GET /funds/free-cash?asOf=&baseCurrency= */
export function useFundFreeCashQuery(asOf?: string, baseCurrency?: string, enabled = true) {
  return useQuery({
    queryKey: qk.fundFreeCash(asOf ?? null, baseCurrency ?? null),
    enabled,
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof fundFreeCashFromApi>[0]>(
        '/funds/free-cash',
        { params: { ...(asOf ? { asOf } : {}), ...(baseCurrency ? { baseCurrency } : {}) } },
      );
      return fundFreeCashFromApi(raw);
    },
  });
}

/** GET /funds/{id}/allocations?from=&to= */
export function useFundAllocationsQuery(fundId: number | null, enabled = true) {
  return useQuery({
    queryKey: qk.fundAllocations(fundId ?? 0),
    enabled: fundId !== null && enabled,
    queryFn: async () => {
      const raw = await apiRequest<Array<Parameters<typeof fundAllocationFromApi>[0]>>(
        `/funds/${fundId}/allocations`,
      );
      return raw.map(fundAllocationFromApi);
    },
  });
}

export interface FundPayload {
  name?: string;
  description?: string | null;
  targetAmount?: number | null;
  walletId?: number | null;
  legalEntityId?: number | null;
  isActive?: boolean;
  sortOrder?: number;
}

export function useCreateFundMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: FundPayload) =>
      apiRequest<Parameters<typeof fundFromApi>[0]>('/funds', { method: 'POST', body: payload }),
    onSuccess: () => invalidateFunds(queryClient),
  });
}

export function useUpdateFundMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: FundPayload }) =>
      apiRequest<Parameters<typeof fundFromApi>[0]>(`/funds/${id}`, {
        method: 'PATCH',
        body: payload,
      }),
    onSuccess: () => invalidateFunds(queryClient),
  });
}

export function useDeleteFundMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/funds/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateFunds(queryClient),
  });
}

export interface AllocationPayload {
  amount: number;
  date: string;
  description?: string | null;
}

export function useAllocateFundMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ fundId, payload }: { fundId: number; payload: AllocationPayload }) =>
      apiRequest<FundAllocation>(`/funds/${fundId}/allocations`, {
        method: 'POST',
        body: payload,
      }),
    onSuccess: (_data, variables) => {
      invalidateFunds(queryClient);
      void queryClient.invalidateQueries({ queryKey: qk.fundAllocations(variables.fundId) });
    },
  });
}

export function useDeleteFundAllocationMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ fundId, allocationId }: { fundId: number; allocationId: number }) =>
      apiRequest<void>(`/funds/${fundId}/allocations/${allocationId}`, { method: 'DELETE' }),
    onSuccess: (_data, variables) => {
      invalidateFunds(queryClient);
      void queryClient.invalidateQueries({ queryKey: qk.fundAllocations(variables.fundId) });
    },
  });
}

function invalidateFunds(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: qk.funds });
  void queryClient.invalidateQueries({ queryKey: qk.fundBalancesAll });
  void queryClient.invalidateQueries({ queryKey: qk.fundFreeCashAll });
  void queryClient.invalidateQueries({ queryKey: ['report', 'owner-dashboard'] });
}
