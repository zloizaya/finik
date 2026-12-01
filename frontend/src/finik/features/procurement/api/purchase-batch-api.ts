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

import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { apiDownload, apiRequest } from '../../../shared/api/http-client';
import { MAX_PER_PAGE, withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import { qk } from '../../../shared/api/query-keys';
import { triggerBlobDownload } from '../../../shared/lib/download';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type {
  CreatePurchaseBatchPayload,
  PurchaseBatchFilters,
  RawPurchaseBatchDetail,
} from '../../../entities/purchase-batch';
import {
  purchaseBatchDetailFromApi,
  purchaseBatchFromApi,
  purchaseBatchPdfFileName,
} from '../../../entities/purchase-batch';

type PurchaseBatchApi = Parameters<typeof purchaseBatchFromApi>[0];

function cleanFilters(filters: PurchaseBatchFilters): Record<string, string | number | undefined> {
  return {
    status: filters.status ?? undefined,
    warehouseId: filters.warehouseId ?? undefined,
    supplierId: filters.supplierId ?? undefined,
    buyerId: filters.buyerId ?? undefined,
    search: filters.search?.trim() || undefined,
  };
}

/** GET /purchase-batches?status=&warehouseId=&supplierId=&buyerId=&search= */
export function usePurchaseBatchesQuery(filters: PurchaseBatchFilters = {}, enabled = true) {
  return useQuery({
    queryKey: qk.purchaseBatches(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<PurchaseBatchApi>>('/purchase-batches', {
        params: withPagination(cleanFilters(filters), filters.page, filters.perPage ?? MAX_PER_PAGE),
      });
      return { ...raw, items: raw.items.map(purchaseBatchFromApi) };
    },
    placeholderData: (previous) => previous,
    enabled,
  });
}

/** GET /purchase-batches/{id} — карточка с items и requests. */
export function usePurchaseBatchQuery(id: number | null) {
  return useQuery({
    queryKey: qk.purchaseBatch(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<RawPurchaseBatchDetail>(`/purchase-batches/${id}`);
      return purchaseBatchDetailFromApi(raw);
    },
    enabled: id !== null && id > 0,
  });
}

/** POST /purchase-batches */
export function useCreatePurchaseBatchMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreatePurchaseBatchPayload) =>
      apiRequest<RawPurchaseBatchDetail>('/purchase-batches', {
        method: 'POST',
        body: payload,
        silentForbidden: true,
      }),
    onSuccess: () => invalidatePurchaseBatches(queryClient),
  });
}

/**
 * GET /purchase-batches/{id}/pdf — скачивание через blob, чтобы работали
 * Bearer-токен и httpOnly-cookie. Генерация переводит черновик в pdf_generated.
 */
export function useDownloadPurchaseBatchPdfMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, number }: { id: number; number: string }) => {
      const { blob, filename } = await apiDownload(`/purchase-batches/${id}/pdf`, {}, {
        fallbackFilename: purchaseBatchPdfFileName(number),
      });
      triggerBlobDownload(blob, filename);
    },
    onSuccess: () => {
      invalidatePurchaseBatches(queryClient);
      notifySuccess('PDF партии сформирован');
    },
    onError: (error) => {
      notifyError(error instanceof Error ? error.message : 'Не удалось сформировать PDF партии.');
    },
  });
}

/**
 * POST /purchase-batches/{id}/email — сформировать PDF и отправить вложением.
 * `recipient` пустой — берётся e-mail поставщика (решает сервер).
 */
export function useEmailPurchaseBatchMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, recipient }: { id: number; recipient: string | null }) =>
      apiRequest<RawPurchaseBatchDetail & { emailRecipient?: string }>(
        `/purchase-batches/${id}/email`,
        {
          method: 'POST',
          body: { recipient },
          silentForbidden: true,
        },
      ),
    onSuccess: () => {
      invalidatePurchaseBatches(queryClient);
    },
  });
}

/** POST /purchase-batches/{id}/mark-sent — ручная отметка отправки. */export function useMarkPurchaseBatchSentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<RawPurchaseBatchDetail>(`/purchase-batches/${id}/mark-sent`, { method: 'POST' }),
    onSuccess: () => {
      invalidatePurchaseBatches(queryClient);
      notifySuccess('Партия отмечена отправленной');
    },
    onError: (error) => {
      notifyError(error instanceof Error ? error.message : 'Не удалось отметить партию отправленной.');
    },
  });
}

/** Партии влияют на статусы заявок и остаток к закупке. */
export function invalidatePurchaseBatches(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: ['purchase-batches'] });
  void queryClient.invalidateQueries({ queryKey: ['purchase-batch'] });
  void queryClient.invalidateQueries({ queryKey: ['purchase-requests'] });
  void queryClient.invalidateQueries({ queryKey: ['purchase-request'] });
}
