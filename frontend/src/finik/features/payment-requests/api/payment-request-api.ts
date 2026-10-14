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
import { apiDownload, apiRequest } from '../../../shared/api/http-client';
import {
  PaginatedResponse,
  withPagination,
  MAX_PER_PAGE,
} from '../../../shared/api/pagination';
import { qk } from '../../../shared/api/query-keys';
import { triggerBlobDownload } from '../../../shared/lib/download';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  approvalRouteFromApi,
  paymentRequestFromApi,
  paymentSubmissionFromApi,
  trafficLightFromApi,
  type ApprovalRoute,
  type ApprovalRouteFilters,
  type CreateApprovalRoutePayload,
  type CreatePaymentRequestPayload,
  type PaymentRequest,
  type PaymentRequestDetail,
  type PaymentRequestFilters,
  type PayPaymentRequestPayload,
  type PaymentSubmission,
  type PaymentSubmissionChannel,
} from '../../../entities/payment-request';

type PaymentRequestApi = Parameters<typeof paymentRequestFromApi>[0];

/** GET /payment-requests?status=&projectId=&page=&perPage= */
export function usePaymentRequestsQuery(filters: PaymentRequestFilters) {
  return useQuery({
    queryKey: qk.paymentRequests(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<PaymentRequestApi>>('/payment-requests', {
        params: withPagination(
          {
            status: filters.status ?? undefined,
            projectId: filters.projectId ?? undefined,
          },
          filters.page,
          filters.perPage ?? MAX_PER_PAGE,
        ),
      });
      return { ...raw, items: raw.items.map(paymentRequestFromApi) };
    },
    placeholderData: (previous) => previous,
  });
}

/** GET /payment-requests/{id} (детальная карточка с approvals). */
export function usePaymentRequestQuery(id: number | null) {
  return useQuery({
    queryKey: qk.paymentRequest(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<PaymentRequestApi & { approvals: unknown[] }>(
        `/payment-requests/${id}`,
      );
      return { ...paymentRequestFromApi(raw), approvals: raw.approvals ?? [] } as PaymentRequestDetail;
    },
    enabled: id !== null,
  });
}

/** GET /payment-requests/traffic-light-preview (превью светофора в форме). */
export function useTrafficLightPreviewQuery(
  amount: number | null,
  budgetId: number | null,
  dueDate: string | null,
) {
  return useQuery({
    queryKey: qk.trafficLightPreview(amount ?? 0, budgetId ?? 0, dueDate ?? ''),
    enabled: amount !== null && amount > 0 && budgetId !== null && dueDate !== null,
    queryFn: async () => {
      const raw = await apiRequest<{ level: string; budgetAmount: number; spent: number; committed: number; available: number; requestedAmount: number; availableAfter: number }>(
        '/payment-requests/traffic-light-preview',
        { params: { amount, budgetId, dueDate } },
      );
      return trafficLightFromApi(raw);
    },
  });
}

/** POST /payment-requests */
export function useCreatePaymentRequestMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreatePaymentRequestPayload) =>
      apiRequest<PaymentRequestApi>('/payment-requests', { method: 'POST', body: payload }),
    onSuccess: () => invalidatePaymentRequests(queryClient),
  });
}

/** PATCH /payment-requests/{id} */
export function useUpdatePaymentRequestMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      id,
      payload,
    }: {
      id: number;
      payload: Partial<CreatePaymentRequestPayload>;
    }) =>
      apiRequest<PaymentRequestApi>(`/payment-requests/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: (_data, vars) => invalidatePaymentTasks(queryClient, vars.id),
  });
}

/** DELETE /payment-requests/{id} */
export function useDeletePaymentRequestMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/payment-requests/${id}`, { method: 'DELETE' }),
    onSuccess: (_data, id) => invalidatePaymentTasks(queryClient, id),
  });
}

/** POST /payment-requests/{id}/submit */
export function useSubmitPaymentRequestMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<PaymentRequestApi>(`/payment-requests/${id}/submit`, { method: 'POST' }),
    onSuccess: (_data, id) => invalidatePaymentTasks(queryClient, id),
  });
}

/** POST /payment-requests/{id}/approve */
export function useApprovePaymentRequestMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, comment }: { id: number; comment?: string }) =>
      apiRequest<PaymentRequestApi>(`/payment-requests/${id}/approve`, {
        method: 'POST',
        body: { comment: comment ?? null },
      }),
    onSuccess: (_data, vars) => invalidatePaymentTasks(queryClient, vars.id),
  });
}

/** POST /payment-requests/{id}/reject */
export function useRejectPaymentRequestMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, comment }: { id: number; comment?: string }) =>
      apiRequest<PaymentRequestApi>(`/payment-requests/${id}/reject`, {
        method: 'POST',
        body: { comment: comment ?? null },
      }),
    onSuccess: (_data, vars) => invalidatePaymentTasks(queryClient, vars.id),
  });
}

/** POST /payment-requests/{id}/resend-approval (перевыпуск ссылок-токенов). */
export function useResendApprovalMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id }: { id: number }) =>
      apiRequest<{ resent: number }>(`/payment-requests/${id}/resend-approval`, {
        method: 'POST',
      }),
    onSuccess: (_data, vars) => invalidatePaymentTasks(queryClient, vars.id),
  });
}

/** POST /payment-requests/{id}/pay */
export function usePayPaymentRequestMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: PayPaymentRequestPayload }) =>
      apiRequest<PaymentRequestApi>(`/payment-requests/${id}/pay`, {
        method: 'POST',
        body: payload,
      }),
    onSuccess: (_data, vars) => {
      invalidatePaymentTasks(queryClient, vars.id);
      queryClient.invalidateQueries({ queryKey: ['transactions'] });
      queryClient.invalidateQueries({ queryKey: ['scheduled-payments'] });
    },
  });
}

/** GET /payment-requests/{id}/bank/status (последняя передача в банк, null — не передавалась). */
export function useBankStatusQuery(id: number | null) {
  return useQuery({
    queryKey: qk.paymentBankStatus(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof paymentSubmissionFromApi>[0] | null>(
        `/payment-requests/${id}/bank/status`,
      );
      return raw === null ? null : paymentSubmissionFromApi(raw);
    },
    enabled: id !== null,
  });
}

/** POST /payment-requests/{id}/bank/submit (тело: {channel}). */
export function useBankSubmitMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, channel }: { id: number; channel: PaymentSubmissionChannel }) =>
      apiRequest<Parameters<typeof paymentSubmissionFromApi>[0]>(
        `/payment-requests/${id}/bank/submit`,
        { method: 'POST', body: { channel } },
      ),
    onSuccess: (_data, vars) => {
      queryClient.invalidateQueries({ queryKey: qk.paymentBankStatus(vars.id) });
      invalidatePaymentTasks(queryClient, vars.id);
    },
  });
}

/** POST /payment-requests/{id}/bank/unsubmit (отзыв передачи). */
export function useBankUnsubmitMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<Parameters<typeof paymentSubmissionFromApi>[0]>(
        `/payment-requests/${id}/bank/unsubmit`,
        { method: 'POST' },
      ),
    onSuccess: (_data, id) => {
      queryClient.invalidateQueries({ queryKey: qk.paymentBankStatus(id) });
      invalidatePaymentTasks(queryClient, id);
    },
  });
}

/** GET /payment-exports/{id} (файл выгрузки 1С) + сохранение в браузере. */
export function useDownloadPaymentExportMutation() {
  return useMutation({
    mutationFn: async (exportId: number) => {
      const { blob, filename } = await apiDownload(
        `/payment-exports/${exportId}`,
        {},
        { fallbackFilename: `payment_export_${exportId}.txt` },
      );
      return triggerBlobDownload(blob, filename);
    },
    onSuccess: () => {
      notifySuccess('Файл выгрузки скачан');
    },
    onError: (error) => {
      notifyError('Не удалось скачать файл выгрузки', error.message);
    },
  });
}

/** GET /approval-routes?isActive=&page=&perPage= */
export function useApprovalRoutesQuery(filters: ApprovalRouteFilters) {
  return useQuery({
    queryKey: qk.approvalRoutes(filters),
    queryFn: async () => {
      const raw = await apiRequest<
        PaginatedResponse<Parameters<typeof approvalRouteFromApi>[0]>
      >('/approval-routes', {
        params: withPagination(
          // null («Все») и undefined означают «без фильтра» — иначе null превращается в '0'
          { isActive: filters.isActive == null ? undefined : filters.isActive ? '1' : '0' },
          filters.page,
          filters.perPage ?? MAX_PER_PAGE,
        ),
      });
      return { ...raw, items: raw.items.map(approvalRouteFromApi) };
    },
    placeholderData: (previous) => previous,
  });
}

/** GET /approval-routes/{id} */
export function useApprovalRouteQuery(id: number | null) {
  return useQuery({
    queryKey: qk.approvalRoute(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof approvalRouteFromApi>[0]>(
        `/approval-routes/${id}`,
      );
      return approvalRouteFromApi(raw);
    },
    enabled: id !== null,
  });
}

/** POST /approval-routes */
export function useCreateApprovalRouteMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateApprovalRoutePayload) =>
      apiRequest<ApprovalRoute>('/approval-routes', { method: 'POST', body: payload }),
    onSuccess: () => invalidateApprovalRoutes(queryClient),
  });
}

/** PATCH /approval-routes/{id} */
export function useUpdateApprovalRouteMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Record<string, unknown> }) =>
      apiRequest<ApprovalRoute>(`/approval-routes/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: (_data, vars) => invalidateApprovalRoutes(queryClient, vars.id),
  });
}

/** DELETE /approval-routes/{id} */
export function useDeleteApprovalRouteMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/approval-routes/${id}`, { method: 'DELETE' }),
    onSuccess: (_data, id) => invalidateApprovalRoutes(queryClient, id),
  });
}

function invalidatePaymentTasks(queryClient: ReturnType<typeof useQueryClient>, id: number): void {
  invalidatePaymentRequests(queryClient);
  queryClient.invalidateQueries({ queryKey: qk.paymentRequest(id) });
}

function invalidatePaymentRequests(queryClient: ReturnType<typeof useQueryClient>): void {
  queryClient.invalidateQueries({ queryKey: ['payment-requests'] });
}

function invalidateApprovalRoutes(
  queryClient: ReturnType<typeof useQueryClient>,
  id?: number,
): void {
  queryClient.invalidateQueries({ queryKey: ['approval-routes'] });
  if (id !== undefined) {
    queryClient.invalidateQueries({ queryKey: qk.approvalRoute(id) });
  }
}