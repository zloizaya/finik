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

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '@/finik/shared/api/http-client';
import { withPagination } from '@/finik/shared/api/pagination';
import type { PaginatedResponse } from '@/finik/shared/api/pagination';
import type { PageParams } from '@/finik/shared/api/query-keys';
import { qk } from '@/finik/shared/api/query-keys';
import type {
  AmoConnection,
  AmoConnectionPayload,
  AmoConnectionTestResult,
  AmoImportRun,
  AmoImportSummary,
  AmoOAuthAppPayload,
  CrmEvent,
  CrmEventFilters,
  CrmProviderCode,
  CrmSettings,
  CrmUserMappingItem,
  CrmUserMappingsResponse,
  CrmWebhookUrl,
  SaveCrmUserMappingPayload,
  UpdateCrmSettingsPayload,
} from '@/finik/entities/crm';
import { crmEventFromApi } from '@/finik/entities/crm';
import type { ImboxAmoOAuthStatus } from '@/finik/entities/imbox';

/** GET /crm/amocrm/connection — состояние подключения (admin). */
export function useAmoConnectionQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.crmAmoConnection,
    queryFn: () => apiRequest<AmoConnection>('/crm/amocrm/connection'),
    enabled: options.enabled ?? true,
  });
}

/** GET /imbox/amocrm/oauth/status — состояние OAuth Imbox в amoCRM (только admin). */
export function useImboxAmoOAuthStatusQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.imboxAmoOAuthStatus,
    queryFn: () => apiRequest<ImboxAmoOAuthStatus>('/imbox/amocrm/oauth/status'),
    enabled: options.enabled ?? true,
    retry: false,
  });
}

/** GET /crm/amocrm/import/runs — история extract/load-запусков. */
export function useAmoImportRunsQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.crmAmoImportRuns,
    queryFn: () => apiRequest<{ items: AmoImportRun[] }>('/crm/amocrm/import/runs'),
    enabled: options.enabled ?? true,
  });
}

/** POST /crm/amocrm/import/extract — выгрузить все поддерживаемые сущности (admin). */
export function useAmoExtractMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () =>
      apiRequest<AmoImportSummary>('/crm/amocrm/import/extract', { method: 'POST' }),
    onSettled: () => {
      void queryClient.invalidateQueries({ queryKey: qk.crmAmoImportRuns });
    },
  });
}

/** POST /crm/amocrm/import/load — загрузить сохранённые данные в Finik (admin). */
export function useAmoLoadMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () =>
      apiRequest<AmoImportSummary>('/crm/amocrm/import/load', { method: 'POST' }),
    onSettled: () => {
      void queryClient.invalidateQueries({ queryKey: qk.crmAmoImportRuns });
    },
  });
}

/** GET /crm/amocrm/user-mappings — пользователи amoCRM и сотрудники Finik (admin). */
export function useCrmUserMappingsQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.crmUserMappings,
    queryFn: () => apiRequest<CrmUserMappingsResponse>('/crm/amocrm/user-mappings'),
    enabled: options.enabled ?? true,
  });
}

/** PUT /crm/amocrm/user-mappings/{amoUserId} — сохранить или очистить маппинг. */
export function useSaveCrmUserMappingMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ amoUserId, finikUserId }: { amoUserId: number } & SaveCrmUserMappingPayload) =>
      apiRequest<CrmUserMappingItem>(`/crm/amocrm/user-mappings/${amoUserId}`, {
        method: 'PUT',
        body: { finikUserId },
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.crmUserMappings });
    },
  });
}

/** DELETE /crm/amocrm/user-mappings/{amoUserId} — удалить строку маппинга. */
export function useDeleteCrmUserMappingMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (amoUserId: number) =>
      apiRequest<{ deleted: boolean }>(`/crm/amocrm/user-mappings/${amoUserId}`, {
        method: 'DELETE',
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.crmUserMappings });
    },
  });
}

/** PUT /crm/amocrm/connection — сохранить долгоживущий токен (admin). */
export function useConnectAmoMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: AmoConnectionPayload) =>
      apiRequest<AmoConnection>('/crm/amocrm/connection', { method: 'PUT', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.crmAmoConnection });
      void queryClient.invalidateQueries({ queryKey: qk.imboxAmoOAuthStatus });
    },
  });
}

/** PUT /crm/amocrm/connection/oauth — сохранить OAuth client_id/client_secret (admin). */
export function useSaveAmoOAuthMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: AmoOAuthAppPayload) =>
      apiRequest<AmoConnection>('/crm/amocrm/connection/oauth', { method: 'PUT', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.crmAmoConnection });
      void queryClient.invalidateQueries({ queryKey: qk.imboxAmoOAuthStatus });
    },
  });
}

/** POST /crm/amocrm/connection/test — проверить токен или сохранённое подключение. */
export function useTestAmoMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: Partial<AmoConnectionPayload>) =>
      apiRequest<AmoConnectionTestResult>('/crm/amocrm/connection/test', {
        method: 'POST',
        body: payload,
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.crmAmoConnection });
    },
  });
}

/** DELETE /crm/amocrm/connection — удалить сохранённый токен (admin). */
export function useDisconnectAmoMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () => apiRequest<{ configured: boolean; status: string }>('/crm/amocrm/connection', { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.crmAmoConnection });
      void queryClient.invalidateQueries({ queryKey: qk.imboxAmoOAuthStatus });
    },
  });
}

/** GET /crm/providers — провайдеры и их настройки (admin). */
export function useCrmProvidersQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.crmProviders,
    queryFn: () => apiRequest<CrmSettings>('/crm/providers'),
    enabled: options.enabled ?? true,
  });
}

/** GET /crm/webhook-url/{provider} — базовый URL webhook'а (admin). */
export function useCrmWebhookUrlQuery(provider: CrmProviderCode | null) {
  return useQuery({
    queryKey: qk.crmWebhookUrl(provider ?? 'amocrm'),
    queryFn: () => apiRequest<CrmWebhookUrl>(`/crm/webhook-url/${provider}`),
    enabled: provider !== null,
  });
}

/** PATCH /crm/settings — изменение настроек CRM (admin). */
export function useUpdateCrmSettingsMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: UpdateCrmSettingsPayload) =>
      apiRequest<CrmSettings>('/crm/settings', { method: 'PATCH', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.crmProviders });
    },
  });
}

/** GET /crm/events — постраничный журнал событий (admin). */
export function useCrmEventsQuery(
  filters: CrmEventFilters,
  page?: PageParams,
  options: { enabled?: boolean } = {},
) {
  return useQuery({
    queryKey: qk.crmEvents({ ...filters, page: page?.page ?? 1, perPage: page?.perPage ?? 50 }),
    queryFn: async () => {
      const result = await apiRequest<PaginatedResponse<CrmEvent>>('/crm/events', {
        params: withPagination(
          {
            provider: filters.provider ?? undefined,
            eventType: filters.eventType ?? undefined,
            status: filters.status ?? undefined,
          },
          page?.page,
          page?.perPage,
        ),
      });
      return { ...result, items: result.items.map(crmEventFromApi) };
    },
    enabled: options.enabled ?? true,
  });
}

/** GET /counterparties/{id}/crm-events — события контрагента (accountant/manager). */
export function useCounterpartyCrmEventsQuery(id: number | null, options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.counterpartyCrmEvents(id ?? 0),
    queryFn: async () => {
      const result = await apiRequest<{ items: CrmEvent[]; total: number }>(
        `/counterparties/${id}/crm-events`,
      );
      return { ...result, items: result.items.map(crmEventFromApi) };
    },
    enabled: (options.enabled ?? true) && id !== null,
  });
}
