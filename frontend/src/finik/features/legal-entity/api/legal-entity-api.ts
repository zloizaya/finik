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
import {
  consolidatedReportFromApi,
  legalEntityFromApi as legalEntityFromApiInner,
  type ConsolidatedReport,
  type CreateLegalEntityPayload,
  type LegalEntity,
  type LegalEntityAccess,
  type LegalEntityListFilters,
  type UpdateLegalEntityPayload,
} from '../../../entities/legal-entity';

/** GET /legal-entities?status=&page=&perPage= */
export function useLegalEntitiesQuery(filters: LegalEntityListFilters) {
  return useQuery({
    queryKey: qk.legalEntities(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof legalEntityFromApiInner>[0]>>(
        '/legal-entities',
        { params: withPagination({ status: filters.status }, filters.page, filters.perPage ?? MAX_PER_PAGE) },
      );
      return { ...raw, items: raw.items.map(legalEntityFromApiInner) };
    },
    placeholderData: (previous) => previous,
  });
}

/** GET /legal-entities/{id} */
export function useLegalEntityQuery(id: number | null) {
  return useQuery({
    queryKey: qk.legalEntity(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof legalEntityFromApiInner>[0]>(`/legal-entities/${id}`);
      return legalEntityFromApiInner(raw);
    },
    enabled: id !== null,
  });
}

/** Полный справочник юрлиц (все страницы) для селектора/карт имён. */
export function useAllLegalEntitiesQuery(enabled = true) {
  return useQuery({
    queryKey: qk.legalEntitiesAll,
    enabled,
    queryFn: async () => {
      const raw = await fetchAllPages<Parameters<typeof legalEntityFromApiInner>[0]>('/legal-entities');
      return raw.map(legalEntityFromApiInner);
    },
  });
}

/** Карта id → название юрлица для колонок «Юрлицо» в таблицах. */
export function useLegalEntityNameMap(): Map<number, string> {
  const { data } = useAllLegalEntitiesQuery();
  return useMemo(
    () => new Map((data ?? []).map((entity) => [entity.id, entity.name])),
    [data],
  );
}

/** GET /legal-entities/consolidated-report?from=&to=&legalEntityId=&baseCurrency= */
export function useLegalEntityConsolidatedQuery(
  from: string,
  to: string,
  legalEntityId: number | null,
  enabled = true,
) {
  return useQuery({
    queryKey: qk.legalEntityConsolidated(from, to, legalEntityId),
    enabled,
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof consolidatedReportFromApi>[0]>(
        '/legal-entities/consolidated-report',
        {
          params: {
            from,
            to,
            ...(legalEntityId !== null ? { legalEntityId } : {}),
          },
        },
      );
      return consolidatedReportFromApi(raw);
    },
  });
}

/** GET /legal-entities/{id}/consolidated-report — отчёт одного юрлица. */
export function useLegalEntityReportQuery(id: number | null, from: string, to: string) {
  return useQuery({
    queryKey: qk.legalEntityConsolidated(from, to, id),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof consolidatedReportFromApi>[0]>(
        `/legal-entities/${id}/consolidated-report`,
        { params: { from, to } },
      );
      return consolidatedReportFromApi(raw);
    },
    enabled: id !== null,
  });
}

/** GET /legal-entities/{id}/access */
export function useLegalEntityAccessQuery(id: number | null) {
  return useQuery({
    queryKey: qk.legalEntityAccess(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<LegalEntityAccess[]>(`/legal-entities/${id}/access`);
      return raw;
    },
    enabled: id !== null,
  });
}

/** POST /legal-entities */
export function useCreateLegalEntityMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateLegalEntityPayload) =>
      apiRequest<Parameters<typeof legalEntityFromApiInner>[0]>('/legal-entities', {
        method: 'POST',
        body: payload,
      }),
    onSuccess: (entity) => {
      void queryClient.invalidateQueries({ queryKey: qk.legalEntitiesAll });
      void queryClient.invalidateQueries({ queryKey: ['legal-entities'] });
      void queryClient.invalidateQueries({ queryKey: qk.legalEntity(entity.id) });
    },
  });
}

/** PATCH /legal-entities/{id} */
export function useUpdateLegalEntityMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: UpdateLegalEntityPayload }) =>
      apiRequest<Parameters<typeof legalEntityFromApiInner>[0]>(`/legal-entities/${id}`, {
        method: 'PATCH',
        body: payload,
      }),
    onSuccess: (entity) => {
      void queryClient.invalidateQueries({ queryKey: qk.legalEntitiesAll });
      void queryClient.invalidateQueries({ queryKey: ['legal-entities'] });
      void queryClient.invalidateQueries({ queryKey: qk.legalEntity(entity.id) });
    },
  });
}

/** DELETE /legal-entities/{id} */
export function useDeleteLegalEntityMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<unknown>(`/legal-entities/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.legalEntitiesAll });
      void queryClient.invalidateQueries({ queryKey: ['legal-entities'] });
    },
  });
}

/** POST /legal-entities/{id}/access — дать пользователю доступ к юрлицу. */
export function useGrantLegalEntityAccessMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ legalEntityId, userId }: { legalEntityId: number; userId: number }) =>
      apiRequest<LegalEntityAccess>(`/legal-entities/${legalEntityId}/access`, {
        method: 'POST',
        body: { userId },
      }),
    onSuccess: (_member, variables) => {
      void queryClient.invalidateQueries({ queryKey: qk.legalEntityAccess(variables.legalEntityId) });
    },
  });
}

/** DELETE /legal-entities/{id}/access/{userId} */
export function useRevokeLegalEntityAccessMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ legalEntityId, userId }: { legalEntityId: number; userId: string }) =>
      apiRequest<unknown>(`/legal-entities/${legalEntityId}/access/${userId}`, { method: 'DELETE' }),
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({ queryKey: qk.legalEntityAccess(variables.legalEntityId) });
    },
  });
}