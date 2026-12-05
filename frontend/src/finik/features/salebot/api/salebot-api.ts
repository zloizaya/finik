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
import { apiRequest } from '../../../shared/api/http-client';
import { withPagination } from '../../../shared/api/pagination';
import type { PaginatedResponse } from '../../../shared/api/pagination';
import { qk } from '../../../shared/api/query-keys';
import type {
  SalebotClient,
  SalebotCounterpartyState,
  SalebotMessage,
  SalebotSettings,
  SalebotStageMapping,
  SalebotSyncResult,
  UpdateSalebotSettingsPayload,
} from '../../../entities/salebot';

/** GET /salebot/settings */
export function useSalebotSettingsQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.salebotSettings,
    queryFn: () => apiRequest<SalebotSettings>('/salebot/settings'),
    enabled: options.enabled ?? true,
  });
}

/** PATCH /salebot/settings */
export function useUpdateSalebotSettingsMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: UpdateSalebotSettingsPayload) =>
      apiRequest<SalebotSettings>('/salebot/settings', { method: 'PATCH', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.salebotSettings });
    },
  });
}

/** POST /salebot/settings/test */
export function useTestSalebotConnectionMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () =>
      apiRequest<{ connected: boolean; details: Record<string, unknown> }>(
        '/salebot/settings/test',
        { method: 'POST', body: {} },
      ),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.salebotSettings });
    },
  });
}

/** POST /salebot/settings/rotate-webhook */
export function useRotateSalebotWebhookMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () =>
      apiRequest<{ webhookPath: string; webhookUrl: string | null }>(
        '/salebot/settings/rotate-webhook',
        { method: 'POST', body: {} },
      ),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.salebotSettings });
    },
  });
}

/** GET /salebot/clients */
export function useSalebotClientsQuery(
  filters: { search?: string; unmatched?: boolean | null; page?: number; perPage?: number },
  options: { enabled?: boolean } = {},
) {
  return useQuery({
    queryKey: qk.salebotClients(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<SalebotClient>>('/salebot/clients', {
        params: withPagination(
          {
            search: filters.search?.trim() || undefined,
            unmatched:
              filters.unmatched === null || filters.unmatched === undefined
                ? undefined
                : filters.unmatched
                  ? 'true'
                  : 'false',
          },
          filters.page,
          filters.perPage,
        ),
      });

      return raw;
    },
    enabled: options.enabled ?? true,
  });
}

/** GET /salebot/clients/{id}/messages */
export function useSalebotClientMessagesQuery(
  id: number | null,
  page = 1,
  perPage = 50,
  options: { enabled?: boolean } = {},
) {
  return useQuery({
    queryKey: qk.salebotClientMessages(id ?? 0, page, perPage),
    queryFn: () =>
      apiRequest<PaginatedResponse<SalebotMessage>>(`/salebot/clients/${id}/messages`, {
        params: withPagination({}, page, perPage),
      }),
    enabled: (options.enabled ?? true) && id !== null,
  });
}

/** POST /salebot/clients/{id}/send-message */
export function useSendSalebotMessageMutation(clientId: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (text: string) =>
      apiRequest<SalebotMessage>(`/salebot/clients/${clientId}/send-message`, {
        method: 'POST',
        body: { text },
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['salebot'] });
    },
  });
}

/** GET /salebot/counterparties/{id} */
export function useSalebotCounterpartyQuery(id: number | null, options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.salebotCounterparty(id ?? 0),
    queryFn: () => apiRequest<SalebotCounterpartyState>(`/salebot/counterparties/${id}`),
    enabled: (options.enabled ?? true) && id !== null,
  });
}

/** POST /salebot/sync/clients */
export function useSyncSalebotClientsMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: { afterId?: string | null; limit?: number; maxPages?: number } = {}) =>
      apiRequest<SalebotSyncResult>('/salebot/sync/clients', { method: 'POST', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['salebot'] });
    },
  });
}

/** GET /salebot/stage-mappings */
export function useSalebotStageMappingsQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.salebotStageMappings,
    queryFn: () => apiRequest<SalebotStageMapping[]>('/salebot/stage-mappings'),
    enabled: options.enabled ?? true,
  });
}

/** PATCH /salebot/stage-mappings/{id} */
export function useUpdateSalebotStageMappingMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, pipelineId, stageId }: { id: number; pipelineId: number; stageId: number }) =>
      apiRequest<SalebotStageMapping>(`/salebot/stage-mappings/${id}`, {
        method: 'PATCH',
        body: { pipelineId, stageId },
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.salebotStageMappings });
    },
  });
}

/** DELETE /salebot/stage-mappings/{id} */
export function useDeleteSalebotStageMappingMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<unknown>(`/salebot/stage-mappings/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.salebotStageMappings });
    },
  });
}
