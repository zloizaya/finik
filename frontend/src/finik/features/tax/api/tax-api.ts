/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import type { TaxCalendar, TaxCalendarRule, TaxObligation } from '../../../entities/tax-obligation';

export function useTaxCalendarQuery(year: number, status = '') {
  return useQuery({
    queryKey: ['tax-calendar', year, status],
    queryFn: () => apiRequest<TaxCalendar>('/tax/calendar', { params: { year, status } }),
  });
}

/** GET /tax/calendar?upcoming=1 — обязательства на ближайшие 30 дней. */
export function useUpcomingTaxesQuery(enabled = true) {
  return useQuery({
    queryKey: ['tax-calendar', 'upcoming'],
    queryFn: () => apiRequest<TaxCalendar>('/tax/calendar', { params: { upcoming: 1 } }),
    enabled,
  });
}

export function useGenerateTaxCalendarMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (year: number) => apiRequest<{ year: number; created: number; skipped: number }>('/tax/calendar/generate', { method: 'POST', body: { year } }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['tax-calendar'] }),
  });
}

export function useTaxRulesQuery(enabled = true) {
  return useQuery({ queryKey: ['tax-rules'], queryFn: () => apiRequest<TaxCalendarRule[]>('/tax/calendar/rules'), enabled });
}

export function useUpdateTaxRuleMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, dueDay }: { id: number; dueDay: number }) =>
      apiRequest<TaxCalendarRule>(`/tax/calendar/rules/${id}`, { method: 'PATCH', body: { due_day: dueDay } }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['tax-rules'] }),
  });
}

export function usePayTaxMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, transactionId }: { id: number; transactionId: number }) =>
      apiRequest<TaxObligation>(`/tax/obligations/${id}/pay`, { method: 'POST', body: { transaction_id: transactionId } }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['tax-calendar'] }),
  });
}

export function useCancelTaxMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<TaxObligation>(`/tax/obligations/${id}/cancel`, { method: 'POST', body: {} }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['tax-calendar'] }),
  });
}
