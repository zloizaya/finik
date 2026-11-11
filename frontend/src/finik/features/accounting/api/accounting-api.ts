/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import { withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import {
  accountFromApi,
  accountingEntryFromApi,
  accountingPeriodFromApi,
  accountingRuleFromApi,
  trialBalanceFromApi,
  type Account,
  type AccountingEntry,
  type AccountingEntryFilters,
  type AccountingPeriod,
  type AccountingRule,
  type CreateAccountPayload,
  type CreateEntryPayload,
  type TrialBalance,
  type UpdateAccountPayload,
  type UpdateAccountingRulePayload,
} from '../../../entities/accounting';

interface AccountingRaw extends Record<string, unknown> {
  id: number;
}

function asArray<T>(raw: unknown): T[] {
  if (Array.isArray(raw)) return raw as T[];
  if (raw && typeof raw === 'object' && Array.isArray((raw as { items?: unknown }).items)) {
    return (raw as { items: T[] }).items;
  }
  return [];
}

/** GET /accounting/accounts */
export function useAccountsQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.accountingAccountsAll,
    queryFn: async () => {
      const raw = await apiRequest<unknown>('/accounting/accounts');
      return asArray<Record<string, unknown>>(raw).map(accountFromApi);
    },
    enabled: options.enabled ?? true,
  });
}

export function useCreateAccountMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateAccountPayload) =>
      apiRequest<Account>('/accounting/accounts', { method: 'POST', body: payload }),
    onSuccess: () => void client.invalidateQueries({ queryKey: qk.accountingAccountsAll }),
  });
}

export function useUpdateAccountMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: UpdateAccountPayload }) =>
      apiRequest<Account>(`/accounting/accounts/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => void client.invalidateQueries({ queryKey: qk.accountingAccountsAll }),
  });
}

export function useDeleteAccountMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<unknown>(`/accounting/accounts/${id}`, { method: 'DELETE' }),
    onSuccess: () => void client.invalidateQueries({ queryKey: qk.accountingAccountsAll }),
  });
}

/** GET /accounting/entries?from=&to=&status=&dealId=&page=&perPage= */
export function useAccountingEntriesQuery(filters: AccountingEntryFilters) {
  return useQuery({
    queryKey: qk.accountingEntries({
      from: filters.from ?? '',
      to: filters.to ?? '',
      status: filters.status ?? '',
      dealId: filters.dealId ?? 0,
      page: filters.page ?? 1,
      perPage: filters.perPage ?? 50,
    }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<AccountingRaw>>('/accounting/entries', {
        params: withPagination(
          {
            from: filters.from ?? undefined,
            to: filters.to ?? undefined,
            status: filters.status ?? undefined,
            dealId: filters.dealId ?? undefined,
            sourceEntityType: filters.sourceEntityType ?? undefined,
          },
          filters.page ?? 1,
          filters.perPage ?? 50,
        ),
      });
      return { ...raw, items: raw.items.map(accountingEntryFromApi) };
    },
    placeholderData: (previous) => previous,
  });
}

export function useAccountingEntryQuery(id: number | null) {
  return useQuery({
    queryKey: qk.accountingEntry(id ?? 0),
    queryFn: async () =>
      accountingEntryFromApi(await apiRequest<Record<string, unknown>>(`/accounting/entries/${id}`)),
    enabled: id !== null,
  });
}

/** POST /accounting/entries — ручная проводка (draft). */
export function useCreateEntryMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateEntryPayload) =>
      apiRequest<AccountingEntry>('/accounting/entries', { method: 'POST', body: payload }),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: ['accounting', 'entries'] });
      void client.invalidateQueries({ queryKey: qk.accountingRules });
    },
  });
}

/** POST /accounting/entries/{id}/post */
export function usePostEntryMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<AccountingEntry>(`/accounting/entries/${id}/post`, { method: 'POST', body: {} }),
    onSuccess: (_entry, id) => {
      void client.invalidateQueries({ queryKey: ['accounting', 'entries'] });
      void client.invalidateQueries({ queryKey: qk.accountingEntry(id) });
      void client.invalidateQueries({ queryKey: ['accounting', 'trial-balance'] });
    },
  });
}

/** POST /accounting/entries/{id}/reverse */
export function useReverseEntryMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<AccountingEntry>(`/accounting/entries/${id}/reverse`, { method: 'POST', body: {} }),
    onSuccess: (_entry, id) => {
      void client.invalidateQueries({ queryKey: ['accounting', 'entries'] });
      void client.invalidateQueries({ queryKey: qk.accountingEntry(id) });
      void client.invalidateQueries({ queryKey: ['accounting', 'trial-balance'] });
    },
  });
}

/** GET /accounting/trial-balance?from=&to=&currency= */
export function useTrialBalanceQuery(from: string, to: string, currency: string | null, enabled = true) {
  return useQuery({
    queryKey: qk.accountingTrialBalance(from, to, currency),
    queryFn: async () =>
      trialBalanceFromApi(
        await apiRequest<Record<string, unknown>>('/accounting/trial-balance', {
          params: { from, to, currency: currency ?? undefined },
        }),
      ),
    enabled: enabled && from !== '' && to !== '',
  });
}

/** GET /accounting/periods */
export function useAccountingPeriodsQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.accountingPeriods,
    queryFn: async () => {
      const raw = await apiRequest<unknown>('/accounting/periods');
      return asArray<Record<string, unknown>>(raw).map(accountingPeriodFromApi);
    },
    enabled: options.enabled ?? true,
  });
}

export function useClosePeriodMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<AccountingPeriod>(`/accounting/periods/${id}/close`, { method: 'POST', body: {} }),
    onSuccess: () => void client.invalidateQueries({ queryKey: qk.accountingPeriods }),
  });
}

export function useReopenPeriodMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<AccountingPeriod>(`/accounting/periods/${id}/reopen`, { method: 'POST', body: {} }),
    onSuccess: () => void client.invalidateQueries({ queryKey: qk.accountingPeriods }),
  });
}

/** GET /accounting/rules */
export function useAccountingRulesQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.accountingRules,
    queryFn: async () => {
      const raw = await apiRequest<unknown>('/accounting/rules');
      return asArray<Record<string, unknown>>(raw).map(accountingRuleFromApi);
    },
    enabled: options.enabled ?? true,
  });
}

/** PATCH /accounting/rules/{id} */
export function useUpdateAccountingRuleMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: UpdateAccountingRulePayload }) =>
      apiRequest<AccountingRule>(`/accounting/rules/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => void client.invalidateQueries({ queryKey: qk.accountingRules }),
  });
}

/** Скачивание CSV оборотов делает бэкенд отдельным отчётом; здесь — CSV из trial balance. */
export function trialBalanceCsv(data: TrialBalance): string {
  const header = 'Код;Счёт;Валюта;Остаток Дт;Остаток Кт;Оборот Дт;Оборот Кт;Конечный Дт;Конечный Кт';
  const rows = data.items.map((row) =>
    [
      row.code,
      row.name,
      row.currency,
      row.openingDebit,
      row.openingCredit,
      row.turnoverDebit,
      row.turnoverCredit,
      row.closingDebit,
      row.closingCredit,
    ].join(';'),
  );
  return `\uFEFF${[header, ...rows].join('\n')}`;
}
