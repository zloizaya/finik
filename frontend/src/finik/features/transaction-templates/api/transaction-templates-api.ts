/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import { MAX_PER_PAGE, type PaginatedResponse } from '../../../shared/api/pagination';
import {
  transactionTemplateFromApi,
  type TransactionTemplateRaw,
  type TransactionTemplateType,
} from '../../../entities/transaction-template';

export type TransactionTemplateAccess = 'shared' | 'personal';

export interface TransactionTemplateFilters {
  type?: TransactionTemplateType | null;
  search?: string;
  walletId?: number | null;
  access?: TransactionTemplateAccess | null;
  sort?: 'updatedAt' | 'name' | 'amount';
  order?: 'asc' | 'desc';
  page?: number;
  perPage?: number;
}

export interface TransactionTemplatePayload {
  name: string;
  type: TransactionTemplateType;
  walletId?: number | null;
  toWalletId?: number | null;
  categoryId?: number | null;
  counterpartyId?: number | null;
  projectId?: number | null;
  amount?: number | null;
  description?: string | null;
  vatRate?: number | null;
  vatIncluded?: boolean;
  legalEntityId?: number | null;
  isShared?: boolean;
}

export function useTransactionTemplatesQuery(
  filters: TransactionTemplateFilters = {},
  options: { enabled?: boolean } = {},
) {
  return useQuery({
    queryKey: qk.transactionTemplates(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<TransactionTemplateRaw>>('/transaction-templates', {
        params: {
          page: filters.page ?? 1,
          perPage: filters.perPage ?? MAX_PER_PAGE,
          ...(filters.type ? { type: filters.type } : {}),
          ...(filters.search ? { search: filters.search } : {}),
          ...(filters.walletId ? { walletId: filters.walletId } : {}),
          ...(filters.access ? { access: filters.access } : {}),
          ...(filters.sort ? { sort: filters.sort } : {}),
          ...(filters.order ? { order: filters.order } : {}),
        },
      });

      return { ...raw, items: raw.items.map(transactionTemplateFromApi) };
    },
    enabled: options.enabled ?? true,
    placeholderData: (previous) => previous,
  });
}

export function useCreateTransactionTemplateMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (payload: TransactionTemplatePayload) =>
      apiRequest<TransactionTemplateRaw>('/transaction-templates', { method: 'POST', body: payload }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: qk.transactionTemplatesAll }),
  });
}

export function useUpdateTransactionTemplateMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: TransactionTemplatePayload }) =>
      apiRequest<TransactionTemplateRaw>(`/transaction-templates/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: qk.transactionTemplatesAll }),
  });
}

export function useDeleteTransactionTemplateMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: number) => apiRequest<{ deleted: boolean }>(`/transaction-templates/${id}`, { method: 'DELETE' }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: qk.transactionTemplatesAll }),
  });
}

export interface ApplyTransactionTemplatePayload {
  date?: string;
  amount?: number;
  walletId?: number;
  toWalletId?: number;
  categoryId?: number;
  counterpartyId?: number;
  projectId?: number;
  description?: string;
  vatRate?: number | null;
  vatIncluded?: boolean;
}

export function useApplyTransactionTemplateMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: ApplyTransactionTemplatePayload }) =>
      apiRequest<{ id: number; type: string; amount: number; date: string }>(
        `/transaction-templates/${id}/apply`,
        { method: 'POST', body: payload },
      ),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: qk.transactionsAll }),
  });
}
