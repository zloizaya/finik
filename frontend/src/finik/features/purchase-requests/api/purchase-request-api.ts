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

import {
  useMutation,
  useQueries,
  useQuery,
  useQueryClient,
  type QueryClient,
} from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { MAX_PER_PAGE, withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import { qk } from '../../../shared/api/query-keys';
import { today } from '../../../shared/lib/date';
import type {
  CreatePurchaseRequestPayload,
  PurchaseRequestDetail,
  PurchaseRequestFilters,
  RawPurchaseRequestDetail,
} from '../../../entities/purchase-request';
import {
  purchaseRequestDetailFromApi,
  purchaseRequestFromApi,
} from '../../../entities/purchase-request';
import type { StockBalance } from '../../../entities/inventory';

type PurchaseRequestApi = Parameters<typeof purchaseRequestFromApi>[0];

function cleanFilters(filters: PurchaseRequestFilters): Record<string, string | number | boolean | undefined> {
  return {
    status: filters.status ?? undefined,
    mine: filters.mine === true ? true : undefined,
    search: filters.search?.trim() || undefined,
  };
}

/** GET /purchase-requests?status=&mine=&search=&page=&perPage= */
export function usePurchaseRequestsQuery(filters: PurchaseRequestFilters = {}, enabled = true) {
  return useQuery({
    queryKey: qk.purchaseRequests(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<PurchaseRequestApi>>('/purchase-requests', {
        params: withPagination(cleanFilters(filters), filters.page, filters.perPage ?? MAX_PER_PAGE),
      });
      return { ...raw, items: raw.items.map(purchaseRequestFromApi) };
    },
    placeholderData: (previous) => previous,
    enabled,
  });
}

/** GET /purchase-requests/approval-queue — заявки `new` других пользователей. */
export function usePurchaseRequestApprovalQueueQuery(
  page: number,
  perPage: number,
  enabled = true,
) {
  return useQuery({
    queryKey: qk.purchaseRequestApprovalQueue({ page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<PurchaseRequestApi>>(
        '/purchase-requests/approval-queue',
        { params: { page, perPage }, silentForbidden: true },
      );
      return { ...raw, items: raw.items.map(purchaseRequestFromApi) };
    },
    placeholderData: (previous) => previous,
    // 403 здесь — ожидаемый ответ для роли без права согласования:
    // не уводим пользователя на страницу «Доступ запрещён» и не ретраим.
    retry: false,
    enabled,
  });
}

async function fetchPurchaseRequestDetail(id: number): Promise<PurchaseRequestDetail> {
  const raw = await apiRequest<RawPurchaseRequestDetail>(`/purchase-requests/${id}`);
  return purchaseRequestDetailFromApi(raw);
}

/** GET /purchase-requests/{id} — карточка с items и approvals. */
export function usePurchaseRequestQuery(id: number | null) {
  return useQuery({
    queryKey: qk.purchaseRequest(id ?? 0),
    queryFn: () => fetchPurchaseRequestDetail(id as number),
    enabled: id !== null && id > 0,
  });
}

/** Параллельная загрузка нескольких карточек (выбор позиций для партии). */
export function usePurchaseRequestDetailsQueries(ids: readonly number[], enabled = true) {
  return useQueries({
    queries: ids.map((id) => ({
      queryKey: qk.purchaseRequest(id),
      queryFn: () => fetchPurchaseRequestDetail(id),
      enabled: enabled && id > 0,
    })),
  });
}

/** POST /purchase-requests */
export function useCreatePurchaseRequestMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreatePurchaseRequestPayload) =>
      apiRequest<RawPurchaseRequestDetail>('/purchase-requests', {
        method: 'POST',
        body: payload,
        // Роль с доступом к списку может не иметь права создавать заявки —
        // показываем ошибку на странице формы вместо глобального редиректа на 403.
        silentForbidden: true,
      }),
    onSuccess: () => invalidatePurchaseRequests(queryClient),
  });
}

/** PATCH /purchase-requests/{id} — только автор/admin, статус new без решений. */
export function useUpdatePurchaseRequestMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: CreatePurchaseRequestPayload }) =>
      apiRequest<RawPurchaseRequestDetail>(`/purchase-requests/${id}`, {
        method: 'PATCH',
        body: payload,
        silentForbidden: true,
      }),
    onSuccess: () => invalidatePurchaseRequests(queryClient),
  });
}

/** DELETE /purchase-requests/{id} — только автор/admin, статус new без решений. */
export function useDeletePurchaseRequestMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<null>(`/purchase-requests/${id}`, {
        method: 'DELETE',
        silentForbidden: true,
      }),
    onSuccess: () => invalidatePurchaseRequests(queryClient),
  });
}

/** POST /purchase-requests/{id}/approve */
export function useApprovePurchaseRequestMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, comment }: { id: number; comment?: string }) =>
      apiRequest<RawPurchaseRequestDetail>(`/purchase-requests/${id}/approve`, {
        method: 'POST',
        body: { comment: comment ?? null },
        silentForbidden: true,
      }),
    onSuccess: () => invalidatePurchaseRequests(queryClient),
  });
}

/** POST /purchase-requests/{id}/reject — комментарий обязателен. */
export function useRejectPurchaseRequestMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, comment }: { id: number; comment: string }) =>
      apiRequest<RawPurchaseRequestDetail>(`/purchase-requests/${id}/reject`, {
        method: 'POST',
        body: { comment },
        silentForbidden: true,
      }),
    onSuccess: () => invalidatePurchaseRequests(queryClient),
  });
}

/** POST /purchase-requests/{id}/cancel */
export function useCancelPurchaseRequestMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<RawPurchaseRequestDetail>(`/purchase-requests/${id}/cancel`, {
        method: 'POST',
        silentForbidden: true,
      }),
    onSuccess: () => invalidatePurchaseRequests(queryClient),
  });
}

/**
 * Остатки по всем складам для подсказки в выборе товара.
 * 403 не должен уводить со страницы: заявке остаток не обязателен.
 */
export function useProductStockLookupQuery(enabled = true) {
  const asOf = today();
  return useQuery({
    queryKey: qk.stockBalances(null, asOf),
    queryFn: () =>
      apiRequest<StockBalance[]>('/stock/balances', {
        params: { asOf },
        silentForbidden: true,
      }),
    staleTime: 60_000,
    enabled,
  });
}

/** Инвалидация списка, очереди и всех карточек заявок. */
export function invalidatePurchaseRequests(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: ['purchase-requests'] });
  void queryClient.invalidateQueries({ queryKey: ['purchase-request'] });
}
