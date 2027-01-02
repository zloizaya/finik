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
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import { MAX_PER_PAGE, withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import {
  invoiceFromApi,
  invoiceItemFromApi,
  invoicePaymentFromApi,
  type CreateInvoicePayload,
  type Invoice,
  type InvoiceItemPayload,
  type InvoiceListFilters,
  type InvoicePayment,
  type RegisterPaymentPayload,
  type SendInvoiceLinkPayload,
  type UpdateInvoicePayload,
} from '../../../entities/invoice';
import type { PaymentSystem } from '../../../entities/payment-system';
import { API_BASE } from '../../../shared/config/env';
import { triggerBlobDownload } from '../../../shared/lib/download';

/** GET /invoices?kind=&status=&counterpartyId=&contractId=&dealId=&overdue=&page=&perPage= */
export function useInvoicesQuery(
  filters: InvoiceListFilters,
  options: { enabled?: boolean; silentForbidden?: boolean } = {},
) {
  return useQuery({
    queryKey: qk.invoices(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof invoiceFromApi>[0]>>(
        '/invoices',
        {
          silentForbidden: options.silentForbidden ?? false,
          params: withPagination(
            {
              kind: filters.kind ?? null,
              status: filters.status ?? null,
              counterpartyId: filters.counterpartyId ?? null,
              contractId: filters.contractId ?? null,
              dealId: filters.dealId ?? undefined,
              overdue: filters.overdue ? '1' : undefined,
              q: filters.q?.trim() || undefined,
              from: filters.from || undefined,
              to: filters.to || undefined,
              sort: filters.sort || undefined,
              order: filters.order || undefined,
            },
            filters.page,
            filters.perPage ?? MAX_PER_PAGE,
          ),
        },
      );
      return { ...raw, items: raw.items.map(invoiceFromApi) };
    },
    placeholderData: (previous) => previous,
    enabled: options.enabled ?? true,
  });
}

/** GET /invoices/payment-systems — подключённые системы приёма оплаты. */
export function usePaymentSystemsQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.invoicePaymentSystems,
    queryFn: () => apiRequest<PaymentSystem[]>('/invoices/payment-systems'),
    enabled: options.enabled ?? true,
  });
}

/** GET /invoices/{id} */
export function useInvoiceQuery(id: number | null) {
  return useQuery({
    queryKey: qk.invoice(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof invoiceFromApi>[0]>(`/invoices/${id}`);
      return invoiceFromApi(raw);
    },
    enabled: id !== null,
  });
}

export interface InvoiceQueryOptions {
  enabled?: boolean;
  /** Не поднимать глобальный редирект 403 (вкладка/секция сама покажет ошибку). */
  silentForbidden?: boolean;
}

/** GET /invoices/{id}/payments */
export function useInvoicePaymentsQuery(id: number | null, options: InvoiceQueryOptions = {}) {
  return useQuery({
    queryKey: qk.invoicePayments(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof invoicePaymentFromApi>[0][]>(
        `/invoices/${id}/payments`,
        { silentForbidden: options.silentForbidden ?? false },
      );
      return raw.map(invoicePaymentFromApi);
    },
    enabled: id !== null && (options.enabled ?? true),
  });
}

/** GET /invoices/{id}/items */
export function useInvoiceItemsQuery(id: number | null, options: InvoiceQueryOptions = {}) {
  return useQuery({
    queryKey: qk.invoiceItems(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Record<string, unknown>[]>(`/invoices/${id}/items`, {
        silentForbidden: options.silentForbidden ?? false,
      });
      return raw.map(invoiceItemFromApi);
    },
    enabled: id !== null && (options.enabled ?? true),
  });
}

/** POST /invoices */
export function useCreateInvoiceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateInvoicePayload) =>
      apiRequest<Invoice>('/invoices', { method: 'POST', body: payload }),
    onSuccess: (invoice) => {
      void queryClient.invalidateQueries({ queryKey: ['invoices'] });
      void queryClient.invalidateQueries({ queryKey: qk.invoice(invoice.id) });
      void queryClient.invalidateQueries({ queryKey: ['contract-invoices'] });
    },
  });
}



/** POST /invoices/{id}/items */
export function useCreateInvoiceItemMutation(id: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: Record<string, unknown>) =>
      apiRequest<Record<string, unknown>>(`/invoices/${id}/items`, { method: 'POST', body: payload }),
    onSuccess: () => invalidateInvoiceItems(queryClient, id),
  });
}

/** PATCH /invoices/{id}/items/{itemId} */
export function useUpdateInvoiceItemMutation(id: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ itemId, payload }: { itemId: number; payload: Record<string, unknown> }) =>
      apiRequest<Record<string, unknown>>(`/invoices/${id}/items/${itemId}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateInvoiceItems(queryClient, id),
  });
}

/** DELETE /invoices/{id}/items/{itemId} */
export function useDeleteInvoiceItemMutation(id: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (itemId: number) => apiRequest<unknown>(`/invoices/${id}/items/${itemId}`, { method: 'DELETE' }),
    onSuccess: () => invalidateInvoiceItems(queryClient, id),
  });
}

/** PUT /invoices/{id}/items — заменить весь список позиций (со скидками). */
export function useReplaceInvoiceItemsMutation(id: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ items }: { items: InvoiceItemPayload[] }) =>
      apiRequest<Record<string, unknown>[]>(`/invoices/${id}/items`, {
        method: 'PUT',
        body: { items },
      }),
    onSuccess: () => invalidateInvoiceItems(queryClient, id),
  });
}

function invalidateInvoiceItems(client: ReturnType<typeof useQueryClient>, id: number): void {
  void client.invalidateQueries({ queryKey: qk.invoiceItems(id) });
  void client.invalidateQueries({ queryKey: qk.invoice(id) });
  void client.invalidateQueries({ queryKey: ['invoices'] });
}

/** POST /invoices/from-deal/{dealId} — счёт с копированием строк сделки. */
export function useCreateInvoiceFromDealMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (dealId: number) =>
      apiRequest<Invoice>(`/invoices/from-deal/${dealId}`, { method: 'POST', body: {} }),
    onSuccess: (invoice) => {
      void queryClient.invalidateQueries({ queryKey: ['invoices'] });
      void queryClient.invalidateQueries({ queryKey: qk.invoice(invoice.id) });
      void queryClient.invalidateQueries({ queryKey: ['contract-invoices'] });
      void queryClient.invalidateQueries({ queryKey: qk.deals });
    },
  });
}

/** PATCH /invoices/{id} */
export function useUpdateInvoiceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: UpdateInvoicePayload }) =>
      apiRequest<Invoice>(`/invoices/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: (invoice) => {
      queryClient.setQueryData(qk.invoice(invoice.id), invoice);
      void queryClient.invalidateQueries({ queryKey: ['invoices'] });
      void queryClient.invalidateQueries({ queryKey: qk.invoice(invoice.id) });
      void queryClient.invalidateQueries({ queryKey: qk.invoiceItems(invoice.id) });
      void queryClient.invalidateQueries({ queryKey: ['contract-invoices'] });
      void queryClient.invalidateQueries({ queryKey: ['documents'] });
      void queryClient.invalidateQueries({ queryKey: ['document'] });
    },
  });
}

/** DELETE /invoices/{id} */
export function useDeleteInvoiceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<Invoice>(`/invoices/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['invoices'] });
    },
  });
}

/**
 * POST /invoices/{id}/send — выставить счёт. Для отправки ссылки получателю
 * передаются `recipient`/`channel`; старые вызовы с числом id сохранены.
 */
export function useSendInvoiceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (input: number | SendInvoiceLinkPayload) => {
      const id = typeof input === 'number' ? input : input.id;
      const body =
        typeof input === 'number'
          ? undefined
          : { recipient: input.recipient, channel: input.channel };

      return apiRequest<Invoice>(`/invoices/${id}/send`, { method: 'POST', body });
    },
    onSuccess: (invoice) => {
      void queryClient.invalidateQueries({ queryKey: ['invoices'] });
      void queryClient.invalidateQueries({ queryKey: qk.invoice(invoice.id) });
    },
  });
}

/** POST /invoices/{id}/cancel */
export function useCancelInvoiceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<Invoice>(`/invoices/${id}/cancel`, { method: 'POST' }),
    onSuccess: (invoice) => {
      void queryClient.invalidateQueries({ queryKey: ['invoices'] });
      void queryClient.invalidateQueries({ queryKey: qk.invoice(invoice.id) });
    },
  });
}

/** POST /invoices/{id}/payments — регистрация платежа (создаёт транзакцию). */
export function useRegisterPaymentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: RegisterPaymentPayload }) =>
      apiRequest<InvoicePayment>(`/invoices/${id}/payments`, { method: 'POST', body: payload }),
    onSuccess: (payment) => {
      void queryClient.invalidateQueries({ queryKey: ['invoices'] });
      void queryClient.invalidateQueries({ queryKey: ['contract-invoices'] });
      void queryClient.invalidateQueries({ queryKey: qk.invoice(payment.invoiceId) });
      void queryClient.invalidateQueries({ queryKey: qk.invoicePayments(payment.invoiceId) });
      void queryClient.invalidateQueries({ queryKey: ['transactions'] });
      void queryClient.invalidateQueries({ queryKey: ['wallets'] });
      // Платёж мог быть по счёту сделки — обновляем ленту/итоги сделки.
      void queryClient.invalidateQueries({ queryKey: ['deal'] });
    },
  });
}

function exportQuery(filters: InvoiceListFilters, ids?: number[]): string {
  const params = new URLSearchParams();
  if (filters.kind) params.set('kind', filters.kind);
  if (filters.status) params.set('status', filters.status);
  if (filters.counterpartyId != null) params.set('counterpartyId', String(filters.counterpartyId));
  if (filters.contractId != null) params.set('contractId', String(filters.contractId));
  if (filters.q?.trim()) params.set('q', filters.q.trim());
  if (filters.from) params.set('from', filters.from);
  if (filters.to) params.set('to', filters.to);
  if (filters.sort) params.set('sort', filters.sort);
  if (filters.order) params.set('order', filters.order);
  if (ids && ids.length > 0) params.set('ids', ids.join(','));
  const query = params.toString();
  return query === '' ? '' : `?${query}`;
}

/** Скачивает CSV с сервера (те же фильтры/выбранные id). */
export async function exportInvoicesCsv(filters: InvoiceListFilters, ids?: number[]): Promise<void> {
  const response = await fetch(`${API_BASE}/invoices/export${exportQuery(filters, ids)}`, {
    credentials: 'same-origin',
    headers: { Accept: 'text/csv' },
  });
  if (!response.ok) {
    throw new Error(response.status === 403 ? 'Доступ запрещён: нет права на экспорт счетов.' : `Ошибка экспорта (${response.status}).`);
  }
  const blob = await response.blob();
  triggerBlobDownload(blob, `invoices-${new Date().toISOString().slice(0, 10)}.csv`);
}

export function useBulkInvoiceStatusMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ ids, status }: { ids: number[]; status: 'sent' | 'cancelled' }) =>
      apiRequest<{ applied: number; skipped: number; errors: Array<{ id: number; message: string }> }>(
        '/invoices/bulk-status',
        { method: 'POST', body: { ids, status } },
      ),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['invoices'] }),
  });
}

export function useBulkDeleteInvoicesMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (ids: number[]) =>
      apiRequest<{ deleted: number; skipped: number; errors: Array<{ id: number; message: string }> }>(
        '/invoices/bulk-delete',
        { method: 'POST', body: { ids } },
      ),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['invoices'] }),
  });
}
