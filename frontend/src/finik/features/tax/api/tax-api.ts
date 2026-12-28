/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import type { TaxCalendar, TaxCalendarRule, TaxObligation } from '../../../entities/tax-obligation';
import { taxProfileFromApi, type TaxProfile, type TaxProfileListFilters, type TaxProfilePayload } from '../../../entities/tax-profile';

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
    mutationFn: (year: number) =>
      apiRequest<{ year: number; created: number; skipped: number; reason?: string | null }>('/tax/calendar/generate', {
        method: 'POST',
        body: { year },
      }),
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

export interface TaxProfileListResponse {
  items: TaxProfile[];
  total: number;
  page: number;
  perPage: number;
  pages: number;
}

export function useTaxProfilesQuery(filters: TaxProfileListFilters = {}, enabled = true) {
  return useQuery({
    enabled,
    queryKey: ['tax-profiles', filters],
    queryFn: async () => {
      const raw = await apiRequest<Record<string, unknown>>('/tax/profiles', {
        params: {
          search: filters.search || undefined,
          regime: filters.regime && filters.regime !== 'all' ? filters.regime : undefined,
          status: filters.status && filters.status !== 'all' ? filters.status : undefined,
          legalEntityId: filters.legalEntityId ?? undefined,
          page: filters.page ?? 1,
          perPage: filters.perPage ?? 20,
          sort: filters.sort ?? 'name',
          order: filters.order ?? 'asc',
        },
      });
      const items = Array.isArray(raw.items)
        ? raw.items.map((item) => taxProfileFromApi(item as Record<string, unknown>))
        : [];
      return {
        items,
        total: Number(raw.total ?? items.length),
        page: Number(raw.page ?? filters.page ?? 1),
        perPage: Number(raw.perPage ?? filters.perPage ?? 20),
        pages: Number(raw.pages ?? 1),
      } satisfies TaxProfileListResponse;
    },
    placeholderData: (previous) => previous,
  });
}

export function useCreateTaxProfileMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: TaxProfilePayload) =>
      taxProfileFromApi(await apiRequest<Record<string, unknown>>('/tax/profiles', { method: 'POST', body: payload })),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['tax-profiles'] }),
  });
}

export function useUpdateTaxProfileMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: Partial<TaxProfilePayload> }) =>
      taxProfileFromApi(
        await apiRequest<Record<string, unknown>>(`/tax/profiles/${id}`, { method: 'PATCH', body: payload }),
      ),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['tax-profiles'] });
      void queryClient.invalidateQueries({ queryKey: ['tax-rules'] });
    },
  });
}

export function useArchiveTaxProfileMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<Record<string, unknown>>(`/tax/profiles/${id}/archive`, { method: 'POST', body: {} }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['tax-profiles'] }),
  });
}

export function useRestoreTaxProfileMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<Record<string, unknown>>(`/tax/profiles/${id}/restore`, { method: 'POST', body: {} }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['tax-profiles'] }),
  });
}

export function useDeleteTaxProfileMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<Record<string, unknown>>(`/tax/profiles/${id}`, { method: 'DELETE' }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['tax-profiles'] }),
  });
}

export function useGenerateTaxProfileRulesMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<{ profileId: number; regime: string; created: number; activated: number; skipped: number }>(
        `/tax/profiles/${id}/generate-rules`,
        { method: 'POST', body: {} },
      ),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['tax-rules'] });
      void queryClient.invalidateQueries({ queryKey: ['tax-profiles'] });
    },
  });
}
