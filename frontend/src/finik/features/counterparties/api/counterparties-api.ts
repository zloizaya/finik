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
import { API_BASE } from '../../../shared/config/env';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import { MAX_PER_PAGE, withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import { transactionFromApi } from '../../../entities/transaction';
import type {
  CounterpartyEnrichResult,
  CounterpartyListFilters,
  CreateCounterpartyPayload,
  CreateCounterpartyRequisitePayload,
  DaDataSettings,
  UpdateCounterpartyRequisitePayload,
} from '../../../entities/counterparty';
import { counterpartyFromApi, counterpartyRequisiteFromApi } from '../../../entities/counterparty';

/** GET /counterparties?search=&role=&page=&perPage= */
export function useCounterpartiesQuery(filters: CounterpartyListFilters = {}, enabled = true) {
  return useQuery({
    queryKey: qk.counterparties(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Record<string, unknown>>>('/counterparties', {
        params: withPagination(
          { search: filters.search, role: filters.role, legalEntityId: filters.legalEntityId },
          filters.page,
          filters.perPage ?? MAX_PER_PAGE,
        ),
      });
      return { ...raw, items: raw.items.map(counterpartyFromApi) };
    },
    placeholderData: (previous) => previous,
    enabled,
  });
}

/** Загружает весь справочник (все страницы) для клиентских фильтров, сортировки и поиска дублей. */
export function useCounterpartiesDirectoryQuery(legalEntityId?: number | null) {
  return useQuery({
    queryKey: ['counterparties', 'directory', legalEntityId ?? null],
    queryFn: async () => {
      const perPage = 200;
      const baseParams = {
        page: 1,
        perPage,
        ...(legalEntityId ? { legalEntityId } : {}),
      };
      const first = await apiRequest<PaginatedResponse<Record<string, unknown>>>('/counterparties', {
        params: baseParams,
      });
      const pages = Math.max(1, Number(first.pages) || 1);
      const rest =
        pages > 1
          ? await Promise.all(
              Array.from({ length: pages - 1 }, (_, index) =>
                apiRequest<PaginatedResponse<Record<string, unknown>>>('/counterparties', {
                  params: { ...baseParams, page: index + 2 },
                }),
              ),
            )
          : [];
      const rawItems = [first.items, ...rest.map((page) => page.items)].flat();
      return {
        items: rawItems.map(counterpartyFromApi),
        total: first.total,
      };
    },
  });
}

/** GET /counterparties/{id} */
export function useCounterpartyQuery(
  id: number | null,
  options: { enabled?: boolean; silentForbidden?: boolean } = {},
) {
  return useQuery({
    queryKey: qk.counterparty(id ?? 0),
    queryFn: async () =>
      counterpartyFromApi(
        await apiRequest<Record<string, unknown>>(`/counterparties/${id}`, {
          silentForbidden: options.silentForbidden,
        }),
      ),
    enabled: id !== null && (options.enabled ?? true),
  });
}

/** GET /counterparties/{id}/transactions */
export function useCounterpartyTransactionsQuery(id: number | null) {
  return useQuery({
    queryKey: qk.counterpartyTransactions(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof transactionFromApi>[0][]>(
        `/counterparties/${id}/transactions`,
      );
      return raw.map(transactionFromApi);
    },
    enabled: id !== null,
  });
}

/** GET /counterparties/{id}/requisites */
export function useCounterpartyRequisitesQuery(
  counterpartyId: number | null,
  options?: { enabled?: boolean },
) {
  return useQuery({
    queryKey: qk.counterpartyRequisites(counterpartyId),
    enabled: counterpartyId !== null && (options?.enabled ?? true),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof counterpartyRequisiteFromApi>[0][]>(
        `/counterparties/${counterpartyId}/requisites`,
      );
      const items = Array.isArray(raw) ? raw : [];
      return items.map(counterpartyRequisiteFromApi);
    },
    placeholderData: (previous) => previous,
  });
}

/** POST /counterparties/{id}/requisites */
export function useCreateCounterpartyRequisiteMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      counterpartyId,
      payload,
    }: {
      counterpartyId: number;
      payload: CreateCounterpartyRequisitePayload;
    }) =>
      counterpartyRequisiteFromApi(
        await apiRequest<Parameters<typeof counterpartyRequisiteFromApi>[0]>(
          `/counterparties/${counterpartyId}/requisites`,
          { method: 'POST', body: payload },
        ),
      ),
    onSuccess: (requisite) => {
      void queryClient.invalidateQueries({ queryKey: qk.counterpartyRequisitesRoot });
      void queryClient.invalidateQueries({ queryKey: qk.counterpartyRequisites(requisite.counterpartyId) });
      void queryClient.invalidateQueries({ queryKey: qk.counterparty(requisite.counterpartyId) });
    },
  });
}

/** PATCH /counterparties/{id}/requisites/{requisiteId} */
export function useUpdateCounterpartyRequisiteMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      counterpartyId,
      requisiteId,
      payload,
    }: {
      counterpartyId: number;
      requisiteId: number;
      payload: UpdateCounterpartyRequisitePayload;
    }) =>
      counterpartyRequisiteFromApi(
        await apiRequest<Parameters<typeof counterpartyRequisiteFromApi>[0]>(
          `/counterparties/${counterpartyId}/requisites/${requisiteId}`,
          { method: 'PATCH', body: payload },
        ),
      ),
    onSuccess: (requisite) => {
      void queryClient.invalidateQueries({ queryKey: qk.counterpartyRequisitesRoot });
      void queryClient.invalidateQueries({ queryKey: qk.counterpartyRequisites(requisite.counterpartyId) });
      void queryClient.invalidateQueries({ queryKey: qk.counterparty(requisite.counterpartyId) });
    },
  });
}

/** DELETE /counterparties/{id}/requisites/{requisiteId} */
export function useDeleteCounterpartyRequisiteMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ counterpartyId, requisiteId }: { counterpartyId: number; requisiteId: number }) =>
      apiRequest<unknown>(`/counterparties/${counterpartyId}/requisites/${requisiteId}`, {
        method: 'DELETE',
      }),
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({ queryKey: qk.counterpartyRequisitesRoot });
      void queryClient.invalidateQueries({ queryKey: qk.counterpartyRequisites(variables.counterpartyId) });
      void queryClient.invalidateQueries({ queryKey: qk.counterparty(variables.counterpartyId) });
    },
  });
}

/** POST /counterparties (новая ручная карточка). */
export function useCreateCounterpartyMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: CreateCounterpartyPayload) =>
      counterpartyFromApi(
        await apiRequest<Record<string, unknown>>('/counterparties', {
          method: 'POST',
          body: payload,
        }),
      ),
    onSuccess: (counterparty) => {
      void queryClient.invalidateQueries({ queryKey: ['counterparties'] });
      void queryClient.invalidateQueries({ queryKey: qk.counterparty(counterparty.id) });
    },
  });
}

/** PATCH /settings/dadata */
export function useDaDataSettingsQuery() {
  return useQuery({
    queryKey: ['settings', 'dadata'],
    queryFn: () => apiRequest<DaDataSettings>('/settings/dadata'),
  });
}

export function useUpdateDaDataSettingsMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: Partial<Pick<DaDataSettings, 'enabled'> & { api_key: string | null; secret: string | null; suggestions_url: string; cleaner_url: string }>) =>
      apiRequest<DaDataSettings>('/settings/dadata', { method: 'PATCH', body: payload }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['settings', 'dadata'] }),
  });
}

/** POST /counterparties/{id}/enrich */
export function useEnrichCounterpartyMutation(id: number | null) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (force: boolean) =>
      apiRequest<CounterpartyEnrichResult>(`/counterparties/${id}/enrich`, { method: 'POST', body: { force } }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.counterparty(id ?? 0) });
      void queryClient.invalidateQueries({ queryKey: ['counterparties'] });
    },
  });
}

/** POST /counterparties/deduplicate */
export function useDeduplicateCounterpartiesMutation() {
  return useMutation({
    mutationFn: () => apiRequest<{ groups: import('../../../entities/counterparty').CounterpartyDuplicateGroup[] }>('/counterparties/deduplicate', { method: 'POST', body: {} }),
  });
}

export interface CounterpartyBulkEnrichCandidate {
  id: number;
  name: string;
  inn: string | null;
  hasInn: boolean;
}

export interface CounterpartyBulkEnrichResult {
  applied: number;
  skipped: number;
  errors: Array<{ id: number; message: string }>;
  candidates: CounterpartyBulkEnrichCandidate[];
}

/** POST /counterparties/enrich */
export function useBulkEnrichCounterpartiesMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: { apply: boolean; force?: boolean; filter?: string; limit?: number; ids?: number[] }) =>
      apiRequest<CounterpartyBulkEnrichResult>('/counterparties/enrich', { method: 'POST', body: payload }),
    onSuccess: (result) => {
      if (result.applied > 0) {
        void queryClient.invalidateQueries({ queryKey: ['counterparties'] });
      }
    },
  });
}

export interface CounterpartyBulkAssignResult {
  updated: number;
  failed: Array<{ id: number; message: string }>;
}

/** Назначает ответственного выбранным карточкам через существующий PATCH /counterparties/{id}. */
export function useBulkAssignCounterpartiesMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: { ids: number[]; responsibleUserId: number | null; isAvailableForAll: boolean }) => {
      const result: CounterpartyBulkAssignResult = { updated: 0, failed: [] };
      for (const id of payload.ids) {
        try {
          await apiRequest<Record<string, unknown>>(`/counterparties/${id}`, {
            method: 'PATCH',
            body: {
              responsibleUserId: payload.responsibleUserId,
              isAvailableForAll: payload.isAvailableForAll,
            },
          });
          result.updated += 1;
        } catch (error) {
          result.failed.push({ id, message: error instanceof Error ? error.message : 'Ошибка обновления' });
        }
      }
      return result;
    },
    onSuccess: (result) => {
      if (result.updated > 0) {
        void queryClient.invalidateQueries({ queryKey: ['counterparties'] });
      }
    },
  });
}

/** POST /counterparties/{id}/enrich для быстрой синхронизации строки списка. */
export function useEnrichCounterpartyByIdMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, force = false }: { id: number; force?: boolean }) =>
      apiRequest<CounterpartyEnrichResult>(`/counterparties/${id}/enrich`, {
        method: 'POST',
        body: { force },
      }),
    onSuccess: (_result, variables) => {
      void queryClient.invalidateQueries({ queryKey: ['counterparties'] });
      void queryClient.invalidateQueries({ queryKey: qk.counterparty(variables.id) });
    },
  });
}

/** POST /counterparties/merge */
export function useMergeCounterpartiesMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: { canonical_id: number; merged_id: number }) =>
      apiRequest<{ canonicalId: number; mergedId: number }>('/counterparties/merge', { method: 'POST', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['counterparties'] });
    },
  });
}

/** URL for GET /counterparties/{id}/reconciliation-statement. */
export function reconciliationStatementUrl(id: number, from: string, to: string, format: 'json' | 'pdf'): string {
  return `${API_BASE}/counterparties/${id}/reconciliation-statement?from=${from}&to=${to}&format=${format}`;
}
