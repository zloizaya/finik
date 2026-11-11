/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import type {
  CreateCurrencyPayload,
  Currency,
  CurrencyCode,
  UpdateCurrencyPayload,
} from '../../../entities/currency';

function asArray<T>(raw: unknown): T[] {
  if (Array.isArray(raw)) return raw as T[];
  if (raw && typeof raw === 'object' && Array.isArray((raw as { items?: unknown }).items)) {
    return (raw as { items: T[] }).items;
  }
  return [];
}

/** GET /currencies — все валюты с usageCount. */
export function useCurrenciesQuery(options: { onlyActive?: boolean; enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.currencies(options.onlyActive),
    queryFn: async () =>
      asArray<Currency>(await apiRequest<unknown>('/currencies', {
        params: options.onlyActive ? { active: 'true' } : undefined,
      })),
    enabled: options.enabled ?? true,
  });
}

/** GET /currency/codes — только активные валюты с minorUnits и isDefault. */
export function useCurrencyCodesQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.currencyCodes,
    queryFn: async () => asArray<CurrencyCode>(await apiRequest<unknown>('/currency/codes')),
    staleTime: 5 * 60_000,
    enabled: options.enabled ?? true,
  });
}

/** Настройки валют: minorUnits и признак базовой валюты. */
export function currencyByCode(codes: CurrencyCode[] | undefined, code: string | null | undefined): CurrencyCode | null {
  if (!code) return null;
  return codes?.find((item) => item.code === code) ?? null;
}

/** Валюта по умолчанию: crm.default_currency, иначе currency.default, иначе RUB. */
export function defaultCurrencyCode(codes: CurrencyCode[] | undefined): string {
  return codes?.find((item) => item.isDefault)?.code ?? codes?.[0]?.code ?? 'RUB';
}

/** GET /currencies/{code}? — справочник отдаёт только список; используем локальную выборку. */
export function useCreateCurrencyMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateCurrencyPayload) =>
      apiRequest<Currency>('/currencies', { method: 'POST', body: payload }),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: ['currencies'] });
      void client.invalidateQueries({ queryKey: qk.currencyCodes });
    },
  });
}

/** PATCH /currencies/{code} — смена кода запрещена. */
export function useUpdateCurrencyMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ code, payload }: { code: string; payload: UpdateCurrencyPayload }) =>
      apiRequest<Currency>(`/currencies/${code}`, { method: 'PATCH', body: payload }),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: ['currencies'] });
      void client.invalidateQueries({ queryKey: qk.currencyCodes });
    },
  });
}

/** DELETE /currencies/{code} — 409 для используемой валюты. */
export function useDeleteCurrencyMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (code: string) => apiRequest<unknown>(`/currencies/${code}`, { method: 'DELETE' }),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: ['currencies'] });
      void client.invalidateQueries({ queryKey: qk.currencyCodes });
    },
  });
}
