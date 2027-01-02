/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { MAX_PER_PAGE, type PaginatedResponse } from '../../../shared/api/pagination';
import type { CreateDocumentPayload, Document, DocumentCompleteness, DocumentKind, DocumentStatus } from '../../../entities/document';

export interface DocumentFilters {
  kind?: DocumentKind | '';
  status?: DocumentStatus | '';
  contractId?: number | null;
  invoiceId?: number | null;
  q?: string;
  page?: number;
  perPage?: number;
}

export interface DocumentsQueryOptions {
  enabled?: boolean;
  silentForbidden?: boolean;
}

/**
 * Query-строка реестра документов.
 *
 * Бэкенд требует параметр `q` даже пустым: правило `StringValue` без
 * `skipOnEmpty` отклоняет запрос без `q`. Общий `buildQuery` отбрасывает
 * пустые значения, поэтому строка собирается здесь вручную.
 */
function documentsSearchParams(filters: DocumentFilters): string {
  const params = new URLSearchParams();
  params.set('q', filters.q ?? '');
  params.set('page', String(filters.page ?? 1));
  params.set('perPage', String(filters.perPage ?? MAX_PER_PAGE));
  if (filters.kind !== undefined && filters.kind !== '') params.set('kind', filters.kind);
  if (filters.status !== undefined && filters.status !== '') params.set('status', filters.status);
  if (filters.contractId !== undefined && filters.contractId !== null) {
    params.set('contractId', String(filters.contractId));
  }
  if (filters.invoiceId !== undefined && filters.invoiceId !== null) {
    params.set('invoiceId', String(filters.invoiceId));
  }
  return params.toString();
}

export function useDocumentsQuery(
  filters: DocumentFilters = {},
  options: DocumentsQueryOptions = {},
) {
  return useQuery({
    queryKey: ['documents', filters],
    queryFn: () =>
      apiRequest<PaginatedResponse<Document>>(`/documents?${documentsSearchParams(filters)}`, {
        silentForbidden: options.silentForbidden ?? false,
      }),
    placeholderData: (previous) => previous,
    enabled: options.enabled ?? true,
  });
}

export function useDocumentQuery(id: number | null) {
  return useQuery({
    queryKey: ['document', id ?? 0],
    queryFn: () => apiRequest<Document>(`/documents/${id}`),
    enabled: id !== null,
  });
}

export function useDocumentCompletenessQuery(id: number | null) {
  return useQuery({
    queryKey: ['document-completeness', id ?? 0],
    queryFn: () => apiRequest<DocumentCompleteness>(`/documents/${id}/completeness`),
    enabled: id !== null,
  });
}

export interface DocumentControlResponse {
  items: Array<{
    id: number;
    number: string;
    kind: DocumentKind;
    missing?: string[];
    updatedAt?: string;
    days?: number;
  }>;
  total: number;
}

export function useIncompleteDocumentsQuery(enabled = true) {
  return useQuery({
    queryKey: ['document-controls', 'incomplete'],
    queryFn: () => apiRequest<DocumentControlResponse>('/documents/controls/incomplete'),
    enabled,
  });
}

export function useStaleDraftsQuery(enabled = true) {
  return useQuery({
    queryKey: ['document-controls', 'stale-drafts'],
    queryFn: () => apiRequest<DocumentControlResponse>('/documents/controls/stale-drafts'),
    enabled,
  });
}

export function useCreateDocumentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateDocumentPayload) => apiRequest<Document>('/documents', { method: 'POST', body: payload }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['documents'] }),
  });
}

export function useGenerateDocumentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: { kind: DocumentKind; sourceEntityType: 'invoice' | 'transaction'; sourceEntityId: number }) =>
      apiRequest<Document>('/documents/generate', {
        method: 'POST',
        body: {
          kind: payload.kind,
          source_entity_type: payload.sourceEntityType,
          source_entity_id: payload.sourceEntityId,
        },
      }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['documents'] }),
  });
}

export function useArchiveDocumentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, reason }: { id: number; reason: string }) =>
      apiRequest<Document>(`/documents/${id}/archive`, { method: 'POST', body: { reason } }),
    onSuccess: (_, vars) => {
      void queryClient.invalidateQueries({ queryKey: ['documents'] });
      void queryClient.invalidateQueries({ queryKey: ['document', vars.id] });
    },
  });
}

export function useUnarchiveDocumentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<Document>(`/documents/${id}/unarchive`, { method: 'POST', body: {} }),
    onSuccess: (_, id) => {
      void queryClient.invalidateQueries({ queryKey: ['documents'] });
      void queryClient.invalidateQueries({ queryKey: ['document', id] });
    },
  });
}

export function useDeleteDocumentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<{ deleted: boolean }>(`/documents/${id}`, { method: 'DELETE' }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['documents'] }),
  });
}
