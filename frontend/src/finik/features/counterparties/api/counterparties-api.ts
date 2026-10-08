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
import { transactionFromApi, type Transaction } from '../../../entities/transaction';
import type {
  Counterparty,
  CounterpartyListFilters,
  CreateCounterpartyPayload,
} from '../../../entities/counterparty';

/** GET /counterparties?search=&role=&page=&perPage= */
export function useCounterpartiesQuery(filters: CounterpartyListFilters = {}, enabled = true) {
  return useQuery({
    queryKey: qk.counterparties(filters),
    queryFn: () =>
      apiRequest<PaginatedResponse<Counterparty>>('/counterparties', {
        params: withPagination(
          { search: filters.search, role: filters.role },
          filters.page,
          filters.perPage ?? MAX_PER_PAGE,
        ),
      }),
    placeholderData: (previous) => previous,
    enabled,
  });
}

/** GET /counterparties/{id} */
export function useCounterpartyQuery(id: number | null) {
  return useQuery({
    queryKey: qk.counterparty(id ?? 0),
    queryFn: () => apiRequest<Counterparty>(`/counterparties/${id}`),
    enabled: id !== null,
  });
}

/** GET /counterparties/{id}/transactions */
export function useCounterpartyTransactionsQuery(id: number | null) {
  return useQuery({
    queryKey: qk.counterpartyTransactions(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof transactionFromApi>[0][]>(
        `/counterparties/${id}/transactions`,
      );
      return raw.map(transactionFromApi);
    },
    enabled: id !== null,
  });
}

/** POST /counterparties (новая ручная карточка). */
export function useCreateCounterpartyMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateCounterpartyPayload) =>
      apiRequest<Counterparty>('/counterparties', { method: 'POST', body: payload }),
    onSuccess: (counterparty) => {
      void queryClient.invalidateQueries({ queryKey: ['counterparties'] });
      void queryClient.invalidateQueries({ queryKey: qk.counterparty(counterparty.id) });
    },
  });
}