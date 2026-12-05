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
import { MAX_PER_PAGE, withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import {
  bizon365OrderFromApi,
  bizon365SettingsFromApi,
  bizon365ViewerFromApi,
  bizon365WebinarFromApi,
  type Bizon365CounterpartyActivity,
  type Bizon365SyncStatus,
} from '../../../entities/bizon365';

export function useBizon365SettingsQuery() {
  return useQuery({
    queryKey: qk.bizon365Settings,
    queryFn: async () => bizon365SettingsFromApi(
      await apiRequest<Record<string, unknown>>('/bizon365/settings'),
    ),
  });
}

export function useUpdateBizon365SettingsMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: { enabled?: boolean; projectId?: string; apiToken?: string }) =>
      apiRequest<Record<string, unknown>>('/bizon365/settings', { method: 'PATCH', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.bizon365Settings });
      void queryClient.invalidateQueries({ queryKey: qk.bizon365SyncStatus });
    },
  });
}

export function useTestBizon365ConnectionMutation() {
  return useMutation({
    mutationFn: () => apiRequest<{ ok: boolean; projects: Array<{ id: string; name: string }> }>(
      '/bizon365/settings/test',
      { method: 'POST', body: {} },
    ),
  });
}

export function useBizon365SyncStatusQuery() {
  return useQuery({
    queryKey: qk.bizon365SyncStatus,
    queryFn: () => apiRequest<Bizon365SyncStatus>('/bizon365/sync/status'),
  });
}

export function useBizon365WebinarsQuery(filters: { type?: string | null; page?: number; perPage?: number }) {
  return useQuery({
    queryKey: qk.bizon365Webinars(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Record<string, unknown>>>('/bizon365/webinars', {
        params: withPagination(
          { type: filters.type ?? undefined },
          filters.page,
          filters.perPage ?? MAX_PER_PAGE,
        ),
      });
      return { ...raw, items: raw.items.map(bizon365WebinarFromApi) };
    },
    placeholderData: (previous) => previous,
  });
}

export function useBizon365ViewersQuery(
  webinarId: number | null,
  page = 1,
  perPage = 50,
) {
  return useQuery({
    queryKey: qk.bizon365Viewers(webinarId ?? 0, page, perPage),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Record<string, unknown>>>(
        `/bizon365/webinars/${webinarId}/viewers`,
        { params: withPagination({}, page, perPage) },
      );
      return { ...raw, items: raw.items.map(bizon365ViewerFromApi) };
    },
    enabled: webinarId !== null,
    placeholderData: (previous) => previous,
  });
}

export function useBizon365OrdersQuery(filters: { counterpartyId?: number | null; page?: number; perPage?: number }) {
  return useQuery({
    queryKey: qk.bizon365Orders(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Record<string, unknown>>>('/bizon365/orders', {
        params: withPagination(
          { counterpartyId: filters.counterpartyId ?? undefined },
          filters.page,
          filters.perPage ?? MAX_PER_PAGE,
        ),
      });
      return { ...raw, items: raw.items.map(bizon365OrderFromApi) };
    },
    placeholderData: (previous) => previous,
  });
}

export function useBizon365CounterpartyActivityQuery(id: number | null) {
  return useQuery({
    queryKey: qk.bizon365Counterparty(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<{
        activity: { lastWebinarAt: string | null; webinarsAttendedCount: number };
        viewers: Record<string, unknown>[];
        orders: Record<string, unknown>[];
      }>(`/bizon365/counterparty/${id}`);
      return {
        activity: raw.activity,
        viewers: raw.viewers.map(bizon365ViewerFromApi),
        orders: raw.orders.map(bizon365OrderFromApi),
      } satisfies Bizon365CounterpartyActivity;
    },
    enabled: id !== null,
  });
}

export function useSyncBizon365WebinarsMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () => apiRequest<{ result: Record<string, number> }>(
      '/bizon365/sync/webinars',
      { method: 'POST', body: {} },
    ),
    onSuccess: () => invalidateBizon365(queryClient),
  });
}

export function useSyncBizon365ViewersMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (webinarId: number) => apiRequest<{ result: Record<string, number> }>(
      `/bizon365/sync/webinars/${webinarId}/viewers`,
      { method: 'POST', body: {} },
    ),
    onSuccess: () => invalidateBizon365(queryClient),
  });
}

export function useSyncBizon365OrdersMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (filters: Record<string, string> = {}) => apiRequest<{ result: Record<string, number> }>(
      '/bizon365/sync/orders',
      { method: 'POST', body: filters },
    ),
    onSuccess: () => invalidateBizon365(queryClient),
  });
}

export function useMatchBizon365Mutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () => apiRequest<{ result: Record<string, number> }>(
      '/bizon365/sync/match',
      { method: 'POST', body: {} },
    ),
    onSuccess: () => invalidateBizon365(queryClient),
  });
}

function invalidateBizon365(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: ['bizon365'] });
}
