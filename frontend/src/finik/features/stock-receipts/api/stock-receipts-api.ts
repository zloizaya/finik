/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { apiDownload, apiRequest } from '../../../shared/api/http-client';
import { withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import { qk } from '../../../shared/api/query-keys';
import { triggerBlobDownload } from '../../../shared/lib/download';
import {
  stockReceiptFromApi,
  type RawStockReceipt,
  type StockReceiptListFilters,
  type StockReceiptPayload,
} from '../../../entities/stock-receipt';

const RECEIPTS_KEY = ['stock-receipts'] as const;
const RECEIPT_KEY = ['stock-receipt'] as const;

function cleanFilters(
  filters: Record<string, string | number | boolean | null | undefined>,
): Record<string, string | number | boolean> {
  return Object.fromEntries(
    Object.entries(filters).filter(
      ([, value]) => value !== undefined && value !== null && value !== '',
    ),
  ) as Record<string, string | number | boolean>;
}

function exportFilters(
  filters: StockReceiptListFilters,
): Record<string, string | number | boolean | undefined> {
  return cleanFilters({
    status: filters.status ?? undefined,
    warehouseId: filters.warehouseId ?? undefined,
    dateFrom: filters.dateFrom,
    dateTo: filters.dateTo,
    q: filters.q,
    sort: filters.sort,
    order: filters.order,
  });
}

/** GET /stock/receipts?status=&warehouseId=&dateFrom=&dateTo=&q=&sort=&order=&page=&perPage= */
export function useStockReceiptsQuery(
  filters: StockReceiptListFilters = {},
  enabled = true,
) {
  const { page, perPage, ...rest } = filters;
  const params = withPagination(cleanFilters(rest), page, perPage ?? 20);
  return useQuery({
    queryKey: [...RECEIPTS_KEY, 'list', { ...filters, page: page ?? 1, perPage: perPage ?? 20 }],
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<RawStockReceipt>>('/stock/receipts', {
        params,
      });
      return {
        ...raw,
        items: raw.items.map(stockReceiptFromApi),
      };
    },
    placeholderData: (previous) => previous,
    enabled,
  });
}

/** GET /stock/receipts/{id} */
export function useStockReceiptQuery(id: number | null, enabled = true) {
  return useQuery({
    queryKey: [...RECEIPT_KEY, id ?? 0],
    queryFn: async () =>
      stockReceiptFromApi(
        await apiRequest<RawStockReceipt>(`/stock/receipts/${id}`),
      ),
    enabled: enabled && id !== null && id > 0,
  });
}

/** GET /stock/receipts/next-number?date=YYYY-MM-DD — предпросмотр номера без расхода счётчика. */
export function useStockReceiptNextNumberQuery(date: string | null, enabled = true) {
  return useQuery({
    queryKey: [...RECEIPTS_KEY, 'next-number', date ?? ''],
    queryFn: async () => {
      const response = await apiRequest<{ number: string }>('/stock/receipts/next-number', {
        params: { date: date ?? undefined },
      });
      return response.number;
    },
    enabled: enabled && date !== null && /^\d{4}-\d{2}-\d{2}$/.test(date),
  });
}

/** POST /stock/receipts */
export function useCreateStockReceiptMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: StockReceiptPayload) =>
      stockReceiptFromApi(
        await apiRequest<RawStockReceipt>('/stock/receipts', {
          method: 'POST',
          body: payload,
          headers: { 'Idempotency-Key': createIdempotencyKey() },
        }),
      ),
    onSuccess: (receipt) => invalidateStockReceipts(queryClient, receipt.id),
  });
}

/** PATCH /stock/receipts/{id} */
export function useUpdateStockReceiptMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      id,
      payload,
    }: {
      id: number;
      payload: StockReceiptPayload;
    }) =>
      stockReceiptFromApi(
        await apiRequest<RawStockReceipt>(`/stock/receipts/${id}`, {
          method: 'PATCH',
          body: payload,
        }),
      ),
    onSuccess: (receipt) => invalidateStockReceipts(queryClient, receipt.id),
  });
}

/** DELETE /stock/receipts/{id} — удаление черновика. */
export function useDeleteStockReceiptMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<{ deleted: boolean }>(`/stock/receipts/${id}`, { method: 'DELETE' }),
    onSuccess: (_result, id) => {
      void queryClient.invalidateQueries({ queryKey: RECEIPTS_KEY });
      void queryClient.removeQueries({ queryKey: [...RECEIPT_KEY, id] });
    },
  });
}

export function createIdempotencyKey(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  return `stock-receipt-post-${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

/** POST /stock/receipts/{id}/post — проведение приёмки (идемпотентно на бэкенде). */
export function usePostStockReceiptMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      id,
      idempotencyKey,
    }: {
      id: number;
      idempotencyKey?: string;
    }) =>
      stockReceiptFromApi(
        await apiRequest<RawStockReceipt>(`/stock/receipts/${id}/post`, {
          method: 'POST',
          body: {},
          headers: { 'Idempotency-Key': idempotencyKey ?? createIdempotencyKey() },
        }),
      ),
    onSuccess: (receipt) => invalidateStockReceipts(queryClient, receipt.id),
  });
}

/** GET /stock/receipts/export — CSV-выгрузка по текущим фильтрам. */
export async function downloadStockReceiptsExport(
  filters: StockReceiptListFilters,
): Promise<void> {
  const { blob, filename } = await apiDownload('/stock/receipts/export', exportFilters(filters), {
    fallbackFilename: 'stock-receipts.csv',
  });
  triggerBlobDownload(blob, filename);
}

function invalidateStockReceipts(queryClient: QueryClient, id?: number): void {
  void queryClient.invalidateQueries({ queryKey: RECEIPTS_KEY });
  if (id !== undefined) {
    void queryClient.invalidateQueries({ queryKey: [...RECEIPT_KEY, id] });
  } else {
    void queryClient.invalidateQueries({ queryKey: RECEIPT_KEY });
  }
  void queryClient.invalidateQueries({ queryKey: ['inventory-movements'] });
  void queryClient.invalidateQueries({ queryKey: qk.stockMovements });
  void queryClient.invalidateQueries({ queryKey: ['stock-movements'] });
  void queryClient.invalidateQueries({ queryKey: ['stock-balances'] });
  void queryClient.invalidateQueries({ queryKey: ['inventory-valuation'] });
  void queryClient.invalidateQueries({ queryKey: ['inventory-stock'] });
  void queryClient.invalidateQueries({ queryKey: ['inventory-turnover'] });
  void queryClient.invalidateQueries({ queryKey: ['reports'] });
}
