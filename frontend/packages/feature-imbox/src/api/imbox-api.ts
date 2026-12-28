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
import { apiDownload, apiRequest } from '@/finik/shared/api/http-client';
import { withPagination } from '@/finik/shared/api/pagination';
import type { QueryParams } from '@/finik/shared/api/pagination';
import type { PaginatedResponse } from '@/finik/shared/api/pagination';
import { qk } from '@/finik/shared/api/query-keys';
import type {
  ImboxAttachment,
  ImboxConversation,
  ImboxConversationFilters,
  ImboxConversationStatus,
  ImboxLinkEntityType,
  ImboxMessage,
  ImboxParticipant,
  ImboxSyncResult,
} from '@/finik/entities/imbox';
import {
  imboxConversationFromApi,
  imboxMessageFromApi,
  imboxParticipantFromApi,
} from '@/finik/entities/imbox';

function conversationParams(filters: ImboxConversationFilters): QueryParams {
  return {
    provider: filters.provider ?? undefined,
    channel: filters.channel ?? undefined,
    status: filters.status ?? undefined,
    counterpartyId: filters.counterpartyId ?? undefined,
    contactId: filters.contactId ?? undefined,
    dealId: filters.dealId ?? undefined,
    responsibleUserId: filters.responsibleUserId ?? undefined,
    isFavorite: filters.isFavorite == null ? undefined : filters.isFavorite ? '1' : '0',
    search: filters.search?.trim() || undefined,
    dateFrom: filters.dateFrom ?? undefined,
    dateTo: filters.dateTo ?? undefined,
    sort: filters.sort ?? undefined,
  };
}

/** GET /imbox/conversations */
export function useImboxConversationsQuery(
  filters: ImboxConversationFilters = {},
  options: { enabled?: boolean; refetchInterval?: number | false } = {},
) {
  return useQuery({
    queryKey: qk.imboxConversations(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Record<string, unknown>>>('/imbox/conversations', {
        params: withPagination(conversationParams(filters), filters.page, filters.perPage),
      });
      return { ...raw, items: raw.items.map(imboxConversationFromApi) };
    },
    placeholderData: (previous) => previous,
    enabled: options.enabled ?? true,
    refetchInterval: options.refetchInterval ?? false,
  });
}

/** GET /imbox/conversations/{id} */
export function useImboxConversationQuery(id: number | null) {
  return useQuery({
    queryKey: qk.imboxConversation(id ?? 0),
    queryFn: async () =>
      imboxConversationFromApi(
        await apiRequest<Record<string, unknown>>(`/imbox/conversations/${id}`),
      ),
    enabled: id !== null,
  });
}

/** GET /imbox/conversations/{id}/messages */
export async function fetchImboxMessages(
  id: number,
  params: { beforeId?: number; limit?: number } = {},
): Promise<ImboxMessage[]> {
  const raw = await apiRequest<Record<string, unknown>[]>(`/imbox/conversations/${id}/messages`, {
    params: {
      beforeId: params.beforeId,
      limit: params.limit,
    },
  });
  return raw.map(imboxMessageFromApi);
}

/** GET /imbox/conversations/{id}/messages (последние сообщения, автообновление). */
export function useImboxMessagesQuery(
  id: number | null,
  options: { enabled?: boolean; refetchInterval?: number | false; limit?: number } = {},
) {
  return useQuery({
    queryKey: qk.imboxMessages(id ?? 0),
    queryFn: async () => {
      if (id === null) return [];
      return fetchImboxMessages(id, { limit: options.limit });
    },
    enabled: (options.enabled ?? true) && id !== null,
    refetchInterval: options.refetchInterval ?? false,
  });
}

/** GET /imbox/conversations/{id}/participants */
export function useImboxParticipantsQuery(id: number | null) {
  return useQuery({
    queryKey: qk.imboxParticipants(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Record<string, unknown>[]>(
        `/imbox/conversations/${id}/participants`,
      );
      return raw.map(imboxParticipantFromApi);
    },
    enabled: id !== null,
  });
}

/** GET /imbox/conversations/recent */
export function useImboxRecentConversationsQuery(
  params: { counterpartyId?: number | null; contactId?: number | null; dealId?: number | null; limit?: number },
  options: { enabled?: boolean; refetchInterval?: number | false } = {},
) {
  return useQuery({
    queryKey: qk.imboxRecent(params),
    queryFn: async () => {
      const raw = await apiRequest<Record<string, unknown>[]>('/imbox/conversations/recent', {
        params: {
          counterpartyId: params.counterpartyId ?? undefined,
          contactId: params.contactId ?? undefined,
          dealId: params.dealId ?? undefined,
          limit: params.limit ?? 5,
        },
      });
      return raw.map(imboxConversationFromApi);
    },
    enabled: options.enabled ?? true,
    refetchInterval: options.refetchInterval ?? false,
  });
}

function invalidateImbox(queryClient: ReturnType<typeof useQueryClient>): void {
  void queryClient.invalidateQueries({ queryKey: ['imbox'] });
}

/** PATCH /imbox/conversations/{id}/status */
export function useImboxStatusMutation(id: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (status: ImboxConversationStatus) =>
      apiRequest<Record<string, unknown>>(`/imbox/conversations/${id}/status`, {
        method: 'PATCH',
        body: { status },
      }),
    onSuccess: () => invalidateImbox(queryClient),
  });
}

/** POST /imbox/conversations/bulk-status */
export function useImboxBulkStatusMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: { ids: number[]; status: ImboxConversationStatus }) =>
      apiRequest<{ updated: number }>('/imbox/conversations/bulk-status', {
        method: 'POST',
        body: payload,
      }),
    onSuccess: () => invalidateImbox(queryClient),
  });
}

/** PATCH /imbox/conversations/{id}/responsible */
export function useImboxResponsibleMutation(id: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (responsibleUserId: number | null) =>
      apiRequest<Record<string, unknown>>(`/imbox/conversations/${id}/responsible`, {
        method: 'PATCH',
        body: { responsibleUserId },
      }),
    onSuccess: () => invalidateImbox(queryClient),
  });
}

/** PATCH /imbox/conversations/{id}/favorite */
export function useImboxFavoriteMutation(id: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (isFavorite: boolean) =>
      apiRequest<Record<string, unknown>>(`/imbox/conversations/${id}/favorite`, {
        method: 'PATCH',
        body: { isFavorite },
      }),
    onSuccess: () => invalidateImbox(queryClient),
  });
}

/** POST /imbox/conversations/{id}/read */
export function useImboxReadMutation(id: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () =>
      apiRequest<Record<string, unknown>>(`/imbox/conversations/${id}/read`, {
        method: 'POST',
        body: {},
      }),
    onSuccess: () => invalidateImbox(queryClient),
  });
}

/** POST /imbox/conversations/{id}/link */
export function useImboxLinkMutation(id: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: { entityType: ImboxLinkEntityType; entityId: number }) =>
      apiRequest<Record<string, unknown>>(`/imbox/conversations/${id}/link`, {
        method: 'POST',
        body: payload,
      }),
    onSuccess: () => invalidateImbox(queryClient),
  });
}

/** DELETE /imbox/conversations/{id}/link/{entityType} */
export function useImboxUnlinkMutation(id: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (entityType: ImboxLinkEntityType) =>
      apiRequest<Record<string, unknown>>(`/imbox/conversations/${id}/link/${entityType}`, {
        method: 'DELETE',
      }),
    onSuccess: () => invalidateImbox(queryClient),
  });
}

/** POST /imbox/sync — только admin. */
export function useImboxSyncMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: { full?: boolean; since?: string | null } = {}) =>
      apiRequest<ImboxSyncResult>('/imbox/sync', { method: 'POST', body: payload }),
    onSuccess: () => invalidateImbox(queryClient),
  });
}

/** GET /imbox/attachments/{id}/download */
export function downloadImboxAttachment(
  attachment: ImboxAttachment,
): Promise<{ blob: Blob; filename: string }> {
  return apiDownload(
    attachment.downloadUrl ?? `/imbox/attachments/${attachment.id}/download`,
    {},
    { fallbackFilename: attachment.fileName ?? undefined },
  );
}

export type { ImboxAttachment, ImboxConversation, ImboxMessage, ImboxParticipant };

/** POST /wazzup/message — отправка ответа в канал Wazzup. */
export function useImboxSendWazzupMessageMutation(conversationId: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: { text: string; crmMessageId: string }) =>
      apiRequest<Record<string, unknown>>('/wazzup/message', {
        method: 'POST',
        body: {
          conversationId,
          text: payload.text,
          crmMessageId: payload.crmMessageId,
        },
      }),
    onSuccess: () => invalidateImbox(queryClient),
  });
}
