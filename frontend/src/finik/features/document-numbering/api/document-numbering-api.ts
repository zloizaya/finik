/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import type {
  DocumentNumberingSavePayload,
  DocumentNumberingSetting,
} from '../../../entities/document-numbering';

export const DOCUMENT_NUMBERING_QUERY_KEY = ['document-numbering'] as const;

export function useDocumentNumberingQuery(enabled = true) {
  return useQuery({
    queryKey: DOCUMENT_NUMBERING_QUERY_KEY,
    queryFn: async () => {
      const raw = await apiRequest<{ items: DocumentNumberingSetting[] }>('/document-numbering');
      return raw.items ?? [];
    },
    enabled,
  });
}

export function useSaveDocumentNumberingMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ documentType, payload }: { documentType: string; payload: DocumentNumberingSavePayload }) =>
      apiRequest<DocumentNumberingSetting>(`/document-numbering/${encodeURIComponent(documentType)}`, {
        method: 'PUT',
        body: payload,
      }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: DOCUMENT_NUMBERING_QUERY_KEY }),
  });
}

export function useResetDocumentNumberingMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (documentType: string) =>
      apiRequest<DocumentNumberingSetting>(`/document-numbering/${encodeURIComponent(documentType)}`, {
        method: 'DELETE',
      }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: DOCUMENT_NUMBERING_QUERY_KEY }),
  });
}
