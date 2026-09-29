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
import type { PaginatedResponse } from '../../../shared/api/pagination';
import {
  notificationFromApi,
  notificationRuleFromApi,
  type CreateNotificationRulePayload,
  type Notification,
  type NotificationFilters,
  type NotificationRule,
  type NotificationRuleFilters,
  type UpdateNotificationRulePayload,
} from '../../../entities/notification';

/** Множественные фильтры API принимают перечислением через запятую. */
function joinList(values: readonly string[] | undefined): string | undefined {
  if (!values || values.length === 0) return undefined;
  return values.join(',');
}

/** GET /notifications */
export function useNotificationsQuery(filters: NotificationFilters = {}) {
  return useQuery({
    queryKey: qk.notifications(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof notificationFromApi>[0]>>(
        '/notifications',
        {
          params: {
            status: joinList(filters.status),
            channel: joinList(filters.channel),
            event: filters.event,
            // the API boolean filter accepts only "1"/"0"
            unread: filters.unread === true ? '1' : filters.unread === false ? '0' : undefined,
            page: filters.page,
            perPage: filters.perPage,
          },
        },
      );
      return { ...raw, items: raw.items.map(notificationFromApi) };
    },
  });
}

/** GET /notifications/unread-count — счётчик для бейджа в навбаре. */
export function useUnreadNotificationsCountQuery(enabled = true) {
  return useQuery({
    queryKey: qk.notificationUnread,
    queryFn: async () => {
      const raw = await apiRequest<{ unread: number }>('/notifications/unread-count');
      return raw.unread;
    },
    // бейдж не должен «мигать» на каждом рендере
    refetchInterval: 60_000,
    enabled,
  });
}

/** POST /notifications/{id}/read */
export function useMarkNotificationReadMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<Notification>(`/notifications/${id}/read`, { method: 'POST' }),
    onSuccess: () => invalidateNotificationData(queryClient),
  });
}

/** POST /notifications/read-all */
export function useMarkAllNotificationsReadMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () =>
      apiRequest<{ marked: number }>('/notifications/read-all', { method: 'POST' }),
    onSuccess: () => invalidateNotificationData(queryClient),
  });
}

/** POST /notifications/{id}/retry — вернуть failed-уведомление в очередь. */
export function useRetryNotificationMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<Notification>(`/notifications/${id}/retry`, { method: 'POST' }),
    onSuccess: () => invalidateNotificationData(queryClient),
  });
}

/** DELETE /notifications/{id} */
export function useDeleteNotificationMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<Notification>(`/notifications/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateNotificationData(queryClient),
  });
}

/** GET /notification-rules */
export function useNotificationRulesQuery(filters: NotificationRuleFilters = {}) {
  return useQuery({
    queryKey: qk.notificationRules(filters),
    queryFn: async () => {
      const raw = await apiRequest<
        PaginatedResponse<Parameters<typeof notificationRuleFromApi>[0]>
      >('/notification-rules', {
        params: {
          event: joinList(filters.event),
          channel: joinList(filters.channel),
          isActive:
            filters.isActive === true ? '1' : filters.isActive === false ? '0' : undefined,
          page: filters.page,
          perPage: filters.perPage,
        },
      });
      return { ...raw, items: raw.items.map(notificationRuleFromApi) };
    },
  });
}

/** POST /notification-rules */
export function useCreateNotificationRuleMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateNotificationRulePayload) =>
      apiRequest<NotificationRule>('/notification-rules', { method: 'POST', body: payload }),
    onSuccess: () => void invalidateRuleData(queryClient),
  });
}

/** PATCH /notification-rules/{id} */
export function useUpdateNotificationRuleMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: UpdateNotificationRulePayload }) =>
      apiRequest<NotificationRule>(`/notification-rules/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => void invalidateRuleData(queryClient),
  });
}

/** DELETE /notification-rules/{id} */
export function useDeleteNotificationRuleMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<NotificationRule>(`/notification-rules/${id}`, { method: 'DELETE' }),
    onSuccess: () => void invalidateRuleData(queryClient),
  });
}

function invalidateNotificationData(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: ['notifications'] });
}

function invalidateRuleData(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: ['notification-rules'] });
}
