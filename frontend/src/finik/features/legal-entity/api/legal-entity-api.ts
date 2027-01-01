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
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import {
  MAX_PER_PAGE,
  withPagination,
  type PaginatedResponse,
} from '../../../shared/api/pagination';
import {
  consolidatedReportFromApi,
  legalEntityFromApi as legalEntityFromApiInner,
  legalEntityRequisiteFromApi,
  type CreateLegalEntityPayload,
  type CreateLegalEntityRequisitePayload,
  type LegalEntityAccess,
  type LegalEntityListFilters,
  type LegalEntityRequisite,
  type UpdateLegalEntityPayload,
  type UpdateLegalEntityRequisitePayload,
} from '../../../entities/legal-entity';

/** GET /legal-entities?search=&status=&page=&perPage= */
export function useLegalEntitiesQuery(
  filters: LegalEntityListFilters,
  options?: { enabled?: boolean },
) {
  return useQuery({
    queryKey: qk.legalEntities(filters),
    enabled: options?.enabled ?? true,
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof legalEntityFromApiInner>[0]>>(
        '/legal-entities',
        { params: withPagination(
          { search: filters.search, status: filters.status },
          filters.page,
          filters.perPage ?? MAX_PER_PAGE,
        ) },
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

/** Только нужные id: без нулей/дублей, стабильный порядок для ключа кеша. */
function normalizeIds(ids: readonly number[]): number[] {
  return [...new Set(ids.filter((id) => Number.isInteger(id) && id > 0))].sort((a, b) => a - b);
}

/** Строка `id,name` из batch-эндпоинта `/legal-entities/names`. */
export interface LegalEntityName {
  id: number;
  name: string;
}

/**
 * Названия юрлиц по списку id (GET /legal-entities/names).
 *
 * Заменяет загрузку всего справочника: таблицы собирают id текущей страницы
 * и получают названия одним запросом. Бэкенд не возвращает юрлица вне
 * области доступа пользователя.
 */
export function useLegalEntityNamesQuery(ids: readonly number[], enabled = true) {
  const normalizedIds = normalizeIds(ids);
  return useQuery({
    queryKey: qk.legalEntityNames(normalizedIds),
    enabled: enabled && normalizedIds.length > 0,
    queryFn: async () => {
      const raw = await apiRequest<LegalEntityName[]>('/legal-entities/names', {
        params: { ids: normalizedIds.join(',') },
      });
      return new Map(raw.map((entity) => [entity.id, entity.name]));
    },
  });
}

/** Карта id → название юрлица для колонок «Юрлицо» в таблицах. */
export function useLegalEntityNameMap(
  ids: readonly number[],
  enabled = true,
): Map<number, string> {
  const { data } = useLegalEntityNamesQuery(ids, enabled);
  return data ?? EMPTY_LEGAL_ENTITY_NAMES;
}

const EMPTY_LEGAL_ENTITY_NAMES: Map<number, string> = new Map();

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
      void queryClient.invalidateQueries({ queryKey: qk.legalEntitiesRoot });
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
      void queryClient.invalidateQueries({ queryKey: qk.legalEntitiesRoot });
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
      void queryClient.invalidateQueries({ queryKey: qk.legalEntitiesRoot });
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

/** GET /legal-entities/requisites?legalEntityId= */
export function useLegalEntityRequisitesQuery(
  legalEntityId: number | null = null,
  options?: { enabled?: boolean },
) {
  return useQuery({
    queryKey: qk.legalEntityRequisites(legalEntityId),
    enabled: options?.enabled ?? true,
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof legalEntityRequisiteFromApi>[0][]>(
        '/legal-entities/requisites',
        { params: legalEntityId !== null ? { legalEntityId } : {} },
      );
      const items = Array.isArray(raw) ? raw : [];
      return items.map(legalEntityRequisiteFromApi);
    },
    placeholderData: (previous) => previous,
  });
}

/** POST /legal-entities/{id}/requisites */
export function useCreateLegalEntityRequisiteMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      legalEntityId,
      payload,
    }: {
      legalEntityId: number;
      payload: CreateLegalEntityRequisitePayload;
    }) =>
      apiRequest<Parameters<typeof legalEntityRequisiteFromApi>[0]>(
        `/legal-entities/${legalEntityId}/requisites`,
        { method: 'POST', body: payload },
      ),
    onSuccess: (requisite) => {
      void queryClient.invalidateQueries({ queryKey: qk.legalEntityRequisitesRoot });
      void queryClient.invalidateQueries({ queryKey: qk.legalEntityRequisites(requisite.legalEntityId) });
    },
  });
}

/** PATCH /legal-entities/{id}/requisites/{requisiteId} */
export function useUpdateLegalEntityRequisiteMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      legalEntityId,
      requisiteId,
      payload,
    }: {
      legalEntityId: number;
      requisiteId: number;
      payload: UpdateLegalEntityRequisitePayload;
    }) =>
      apiRequest<Parameters<typeof legalEntityRequisiteFromApi>[0]>(
        `/legal-entities/${legalEntityId}/requisites/${requisiteId}`,
        { method: 'PATCH', body: payload },
      ),
    onSuccess: (requisite) => {
      void queryClient.invalidateQueries({ queryKey: qk.legalEntityRequisitesRoot });
      void queryClient.invalidateQueries({ queryKey: qk.legalEntityRequisites(requisite.legalEntityId) });
      void queryClient.invalidateQueries({ queryKey: qk.legalEntityRequisite(requisite.id) });
    },
  });
}

/** DELETE /legal-entities/{id}/requisites/{requisiteId} */
export function useDeleteLegalEntityRequisiteMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ legalEntityId, requisiteId }: { legalEntityId: number; requisiteId: number }) =>
      apiRequest<unknown>(`/legal-entities/${legalEntityId}/requisites/${requisiteId}`, {
        method: 'DELETE',
      }),
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({ queryKey: qk.legalEntityRequisitesRoot });
      void queryClient.invalidateQueries({ queryKey: qk.legalEntityRequisites(variables.legalEntityId) });
    },
  });
}
