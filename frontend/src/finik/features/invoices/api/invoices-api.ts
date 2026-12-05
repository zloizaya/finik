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
  type InvoiceListFilters,
  type InvoicePayment,
  type RegisterPaymentPayload,
  type SendInvoiceLinkPayload,
} from '../../../entities/invoice';
import type { PaymentSystem } from '../../../entities/payment-system';

/** GET /invoices?kind=&status=&counterpartyId=&contractId=&overdue=&page=&perPage= */
export function useInvoicesQuery(filters: InvoiceListFilters, options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.invoices(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof invoiceFromApi>[0]>>(
        '/invoices',
        {
          params: withPagination(
            {
              kind: filters.kind ?? null,
              status: filters.status ?? null,
              counterpartyId: filters.counterpartyId ?? null,
              contractId: filters.contractId ?? null,
              overdue: filters.overdue ? '1' : undefined,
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

/** GET /invoices/{id}/payments */
export function useInvoicePaymentsQuery(id: number | null) {
  return useQuery({
    queryKey: qk.invoicePayments(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof invoicePaymentFromApi>[0][]>(
        `/invoices/${id}/payments`,
      );
      return raw.map(invoicePaymentFromApi);
    },
    enabled: id !== null,
  });
}


/** GET /invoices/{id}/items */
export function useInvoiceItemsQuery(id: number | null) {
  return useQuery({
    queryKey: qk.invoiceItems(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Record<string, unknown>[]>(`/invoices/${id}/items`);
      return raw.map(invoiceItemFromApi);
    },
    enabled: id !== null,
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
    mutationFn: ({ id, payload }: { id: number; payload: CreateInvoicePayload }) =>
      apiRequest<Invoice>(`/invoices/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: (invoice) => {
      void queryClient.invalidateQueries({ queryKey: ['invoices'] });
      void queryClient.invalidateQueries({ queryKey: qk.invoice(invoice.id) });
      void queryClient.invalidateQueries({ queryKey: ['contract-invoices'] });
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