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
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import {
  paymentCalendarFromApi,
  scheduledPaymentFromApi,
  type ScheduledPayment,
} from '../../../entities/payment';

export interface ScheduledPaymentFilters {
  walletId?: number | null;
  direction?: 'in' | 'out' | null;
  status?: string | null;
  from?: string | null;
  to?: string | null;
}

export interface CreateScheduledPaymentPayload {
  /** Y-m-d */
  dueDate: string;
  /** Kopecks. */
  amount: number;
  direction: 'in' | 'out';
  walletId?: number | null;
  categoryId?: number | null;
  counterpartyId?: number | null;
  description?: string | null;
  projectId?: number | null;
  departmentId?: number | null;
}

export interface MarkPaidPayload {
  transactionId: number;
  /** Kopecks. */
  amount: number;
}

/** GET /scheduled-payments */
export function useScheduledPaymentsQuery(
  filters: ScheduledPaymentFilters = {},
  options: { enabled?: boolean } = {},
) {
  return useQuery({
    queryKey: qk.scheduledPayments(filters),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof scheduledPaymentFromApi>[0][]>(`/scheduled-payments?${apiFilterParams(filters)}`);
      return raw.map(scheduledPaymentFromApi);
    },
    enabled: options.enabled ?? true,
  });
}

function apiFilterParams(filters: ScheduledPaymentFilters): string {
  const params = new URLSearchParams();
  if (filters.walletId) params.set('walletId', String(filters.walletId));
  if (filters.direction) params.set('direction', filters.direction);
  if (filters.status) params.set('status', filters.status);
  if (filters.from) params.set('from', filters.from);
  if (filters.to) params.set('to', filters.to);
  return params.toString();
}

/** GET /reports/payment-calendar?from=&to=&walletId=&currency= */
export function usePaymentCalendarQuery(
  from: string,
  to: string,
  walletId: number | null,
  currency: string | null = null,
) {
  return useQuery({
    queryKey: qk.paymentCalendar(from, to, walletId, currency),
    queryFn: async () => {
      const params = new URLSearchParams({ from, to });
      if (walletId) params.set('walletId', String(walletId));
      if (currency) params.set('currency', currency);
      const raw = await apiRequest<Parameters<typeof paymentCalendarFromApi>[0]>(`/reports/payment-calendar?${params.toString()}`);
      return paymentCalendarFromApi(raw);
    },
  });
}

/** POST /scheduled-payments */
export function useCreateScheduledPaymentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateScheduledPaymentPayload) =>
      apiRequest<ScheduledPayment>('/scheduled-payments', { method: 'POST', body: payload }),
    onSuccess: () => invalidatePaymentData(queryClient),
  });
}

/** PATCH /scheduled-payments/{id} */
export function useUpdateScheduledPaymentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Record<string, unknown> }) =>
      apiRequest<ScheduledPayment>(`/scheduled-payments/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidatePaymentData(queryClient),
  });
}

/** DELETE /scheduled-payments/{id} */
export function useDeleteScheduledPaymentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/scheduled-payments/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidatePaymentData(queryClient),
  });
}

/** POST /scheduled-payments/{id}/mark-paid */
export function useMarkScheduledPaymentPaidMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: MarkPaidPayload }) =>
      apiRequest<ScheduledPayment>(`/scheduled-payments/${id}/mark-paid`, { method: 'POST', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['scheduled-payments'] });
      void queryClient.invalidateQueries({ queryKey: ['payment-calendar'] });
      void queryClient.invalidateQueries({ queryKey: qk.transactionsAll });
    },
  });
}

function invalidatePaymentData(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: ['scheduled-payments'] });
  void queryClient.invalidateQueries({ queryKey: ['payment-calendar'] });
  void queryClient.invalidateQueries({ queryKey: qk.transactionsAll });
}