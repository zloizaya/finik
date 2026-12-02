/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { MAX_PER_PAGE, type PaginatedResponse } from '../../../shared/api/pagination';
import { taskFromApi, type Task } from '../../../entities/task';
import { invalidateTaskLists } from '../../tasks/api/tasks-api';
import type {
  ContactComment,
  ContactFeed,
  ContactListFilters,
  CreateContactPayload,
  UpdateContactPayload,
} from '../../../entities/contact';
import { contactFromApi } from '../../../entities/contact';

function contactSearchParams(filters: ContactListFilters): string {
  const params = new URLSearchParams();
  params.set('page', String(filters.page ?? 1));
  params.set('perPage', String(filters.perPage ?? MAX_PER_PAGE));
  if (filters.search && filters.search.trim() !== '') params.set('search', filters.search.trim());
  if (filters.counterpartyId != null) params.set('counterpartyId', String(filters.counterpartyId));
  if (filters.status) params.set('status', filters.status);
  if (filters.standalone) params.set('standalone', 'true');
  return params.toString();
}

export function useContactsQuery(filters: ContactListFilters = {}, enabled = true) {
  return useQuery({
    queryKey: ['contacts', filters],
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Record<string, unknown>>>(
        `/contacts?${contactSearchParams(filters)}`,
      );
      return { ...raw, items: raw.items.map(contactFromApi) };
    },
    placeholderData: (previous) => previous,
    enabled,
  });
}

export function useContactQuery(id: number | null) {
  return useQuery({
    queryKey: ['contact', id ?? 0],
    queryFn: async () => contactFromApi(await apiRequest<Record<string, unknown>>(`/contacts/${id}`)),
    enabled: id !== null,
  });
}

export function useCreateContactMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: CreateContactPayload) =>
      contactFromApi(
        await apiRequest<Record<string, unknown>>('/contacts', { method: 'POST', body: payload }),
      ),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['contacts'] });
    },
  });
}

export function useUpdateContactMutation(id: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: UpdateContactPayload) =>
      contactFromApi(
        await apiRequest<Record<string, unknown>>(`/contacts/${id}`, {
          method: 'PATCH',
          body: payload,
        }),
      ),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['contacts'] });
      void queryClient.invalidateQueries({ queryKey: ['contact', id] });
    },
  });
}

export function usePatchContactMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: UpdateContactPayload }) =>
      contactFromApi(
        await apiRequest<Record<string, unknown>>(`/contacts/${id}`, {
          method: 'PATCH',
          body: payload,
        }),
      ),
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({ queryKey: ['contacts'] });
      void queryClient.invalidateQueries({ queryKey: ['contact', variables.id] });
    },
  });
}

export function useDeleteContactMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<null>(`/contacts/${id}`, { method: 'DELETE' }),
    onSuccess: (_data, id) => {
      void queryClient.invalidateQueries({ queryKey: ['contacts'] });
      void queryClient.invalidateQueries({ queryKey: ['contact', id] });
    },
  });
}

/** Контакты контрагента (вкладка на карточке контрагента). */
export function useCounterpartyContactsQuery(counterpartyId: number | null, page = 1, perPage = MAX_PER_PAGE) {
  return useQuery({
    queryKey: ['contacts', 'counterparty', counterpartyId ?? 0, page, perPage],
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Record<string, unknown>>>(
        `/counterparties/${counterpartyId}/contacts?page=${page}&perPage=${perPage}`,
      );
      return { ...raw, items: raw.items.map(contactFromApi) };
    },
    enabled: counterpartyId !== null,
  });
}

export function useContactFeedQuery(id: number | null) {
  return useQuery({
    queryKey: ['contact-feed', id ?? 0],
    queryFn: () => apiRequest<ContactFeed>(`/contacts/${id}/feed`),
    enabled: id !== null,
  });
}

export function useContactCommentsQuery(id: number | null) {
  return useQuery({
    queryKey: ['contact-comments', id ?? 0],
    queryFn: () => apiRequest<ContactComment[]>(`/contacts/${id}/comments`),
    enabled: id !== null,
  });
}

function useInvalidateContactFeed(id: number) {
  const queryClient = useQueryClient();
  return () => {
    void queryClient.invalidateQueries({ queryKey: ['contact-feed', id] });
    void queryClient.invalidateQueries({ queryKey: ['contact-comments', id] });
  };
}

export function useAddContactCommentMutation(id: number) {
  const invalidate = useInvalidateContactFeed(id);
  return useMutation({
    mutationFn: (content: string) =>
      apiRequest<ContactComment>(`/contacts/${id}/comments`, { method: 'POST', body: { content } }),
    onSuccess: invalidate,
  });
}

export function useUpdateContactCommentMutation(id: number) {
  const invalidate = useInvalidateContactFeed(id);
  return useMutation({
    mutationFn: ({ commentId, content }: { commentId: number; content: string }) =>
      apiRequest<ContactComment>(`/contacts/${id}/comments/${commentId}`, {
        method: 'PATCH',
        body: { content },
      }),
    onSuccess: invalidate,
  });
}

export function useDeleteContactCommentMutation(id: number) {
  const invalidate = useInvalidateContactFeed(id);
  return useMutation({
    mutationFn: (commentId: number) =>
      apiRequest<null>(`/contacts/${id}/comments/${commentId}`, { method: 'DELETE' }),
    onSuccess: invalidate,
  });
}

/** Задачи, привязанные к контакту (`entityType=contact`). */
export function useContactTasksQuery(id: number | null, enabled = true) {
  return useQuery({
    queryKey: ['contact-tasks', id ?? 0],
    queryFn: async () => {
      const raw = await apiRequest<Task[]>('/tasks', {
        params: { entityType: 'contact', entityId: id ?? undefined },
      });
      return raw.map(taskFromApi);
    },
    enabled: id !== null && enabled,
  });
}

/** Создать задачу, привязанную к контакту (`entityType=contact`). */
export function useCreateContactTaskMutation(id: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: { title: string; typeId?: number | null }) =>
      apiRequest<Task>('/tasks', {
        method: 'POST',
        body: {
          title: payload.title,
          typeId: payload.typeId ?? null,
          entity_type: 'contact',
          entity_id: id,
        },
      }),
    onSuccess: () => {
      invalidateTaskLists(queryClient);
    },
  });
}
