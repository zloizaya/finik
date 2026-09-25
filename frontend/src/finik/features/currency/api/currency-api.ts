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
import { withPagination } from '../../../shared/api/pagination';
import type { PageParams } from '../../../shared/api/query-keys';
import { qk } from '../../../shared/api/query-keys';
import type {
  CreateCurrencyRatePayload,
  CurrencyImportResult,
  CurrencyRate,
  CurrencyRateFilters,
  CurrencyRatesResult,
  UpdateCurrencyRatePayload,
} from '../../../entities/currency-rate';

/** GET /currency/rates — список курсов с фильтрами и пагинацией. */
export function useCurrencyRatesQuery(filters: CurrencyRateFilters, page?: PageParams) {
  return useQuery({
    queryKey: qk.currencyRates({ ...filters, ...(page ?? {}) }),
    queryFn: () =>
      apiRequest<CurrencyRatesResult>('/currency/rates', {
        params: withPagination(
          { from: filters.from ?? undefined, to: filters.to ?? undefined, date: filters.date ?? undefined, source: filters.source ?? undefined },
          page?.page,
          page?.perPage,
        ),
      }),
  });
}

/**
 * Курс пары на дату для предпросмотра в формах: берёт первую запись
 * (последний курс на указанную дату) и возвращает поле `conversion` ответа.
 */
export function useCurrencyConversionQuery(from: string | null, to: string | null, date: string | null) {
  return useQuery({
    queryKey: qk.currencyConversion(from, to, date),
    queryFn: () =>
      apiRequest<CurrencyRatesResult>('/currency/rates', {
        params: withPagination({ from: from ?? undefined, to: to ?? undefined, date: date ?? undefined }, 1, 1),
      }),
    enabled: Boolean(from && to),
    staleTime: 60_000,
  });
}

/** POST /currency/rates — создать или обновить курс за дату. */
export function useCreateCurrencyRateMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateCurrencyRatePayload) =>
      apiRequest<CurrencyRate>('/currency/rates', { method: 'POST', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.currencyRatesAll });
    },
  });
}

/** PATCH /currency/rates/{id}. */
export function useUpdateCurrencyRateMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: UpdateCurrencyRatePayload }) =>
      apiRequest<CurrencyRate>(`/currency/rates/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.currencyRatesAll });
    },
  });
}

/** DELETE /currency/rates/{id}. */
export function useDeleteCurrencyRateMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<CurrencyRate>(`/currency/rates/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.currencyRatesAll });
    },
  });
}

/** POST /currency/rates/import — загрузка курсов ЦБ РФ за дату. */
export function useImportCbrRatesMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (date?: string) =>
      apiRequest<CurrencyImportResult>('/currency/rates/import', {
        method: 'POST',
        body: date ? { date } : {},
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.currencyRatesAll });
    },
  });
}
