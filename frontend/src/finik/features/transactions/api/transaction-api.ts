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
import { fetchAllPages, MAX_PER_PAGE, type PaginatedResponse } from '../../../shared/api/pagination';
import { transactionFromApi, type Transaction, type TransactionType } from '../../../entities/transaction';
import { toApiParams, type TransactionFilters } from '../../../entities/transaction-filters';

export type TransactionPageQuery = TransactionFilters & { page?: number; perPage?: number };

/** GET /transactions with from/to filters (from/to only when both present) + page/perPage. */
export function useTransactionsQuery(filters: TransactionPageQuery, enabled = true) {
  return useQuery({
    queryKey: qk.transactions(filters),
    enabled,
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof transactionFromApi>[0]>>(
        '/transactions',
        {
          params: {
            ...toApiParams(filters),
            page: filters.page ?? 1,
            perPage: filters.perPage ?? MAX_PER_PAGE,
          },
        },
      );
      return { ...raw, items: raw.items.map(transactionFromApi) };
    },
    placeholderData: (previous) => previous,
  });
}

/** GET /transactions — все страницы сразу (агрегации дашборда считают по полному набору). */
export function useAllTransactionsQuery(filters: TransactionFilters, enabled = true) {
  return useQuery({
    queryKey: [...qk.transactionsAll, 'all-pages', filters],
    enabled,
    queryFn: async () => {
      const raw = await fetchAllPages<Parameters<typeof transactionFromApi>[0]>(
        '/transactions',
        toApiParams(filters),
      );
      return raw.map(transactionFromApi);
    },
  });
}

/** GET /transactions/{id} */
export function useTransactionQuery(id: number | null) {
  return useQuery({
    queryKey: ['transaction', id],
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof transactionFromApi>[0]>(`/transactions/${id}`);
      return transactionFromApi(raw);
    },
    enabled: id !== null,
  });
}

export interface CreateTransactionPayload {
  type: Exclude<TransactionType, 'transfer'>;
  walletId: number;
  /** Kopecks. */
  amount: number;
  /** Y-m-d */
  date: string;
  categoryId?: number | null;
  description?: string | null;
  counterpartyId?: number | null;
  vatRate?: number | null;
  projectId?: number | null;
  departmentId?: number | null;
  articleId?: number | null;
  productId?: number | null;
  employeeId?: number | null;
}

/** POST /transactions */
export function useCreateTransactionMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateTransactionPayload) =>
      apiRequest<Transaction>('/transactions', { method: 'POST', body: payload }),
    onSuccess: () => invalidateTransactionData(queryClient),
  });
}

export interface CreateTransferPayload {
  fromWalletId: number;
  toWalletId: number;
  /** Kopecks. */
  amount: number;
  /**
   * Сумма в валюте кошелька зачисления, минорные единицы.
   * Обязательна вместе с `rate`, если валюты кошельков различаются.
   */
  toAmount?: number;
  /** Курс пары в минорных единицах базовой валюты на 1 major-единицу исходной. */
  rate?: number;
  /** Y-m-d */
  date: string;
  description?: string | null;
}

/** POST /transactions/transfer — creates a transfer group (two rows). */
export function useCreateTransferMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateTransferPayload) =>
      apiRequest<Transaction[]>('/transactions/transfer', { method: 'POST', body: payload }),
    onSuccess: () => invalidateTransactionData(queryClient),
  });
}

export interface UpdateTransactionPayload {
  amount?: number;
  date?: string;
  description?: string | null;
  vatRate?: number | null;
  projectId?: number | null;
  departmentId?: number | null;
  articleId?: number | null;
  productId?: number | null;
  employeeId?: number | null;
}

/**
 * PATCH /transactions/{id} — incomes/expenses only (409 for transfers).
 * Контрагент задаётся при создании и в PATCH не редактируется (как кошелёк/категория).
 */
export function useUpdateTransactionMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: UpdateTransactionPayload }) =>
      apiRequest<Transaction>(`/transactions/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateTransactionData(queryClient),
  });
}

/** PATCH /transactions/{id}/category */
export function useUpdateTransactionCategoryMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, categoryId }: { id: number; categoryId: number | null }) =>
      apiRequest<Transaction>(`/transactions/${id}/category`, {
        method: 'PATCH',
        body: { categoryId },
      }),
    onSuccess: () => invalidateTransactionData(queryClient),
  });
}

/** DELETE /transactions/{id} — deleting a transfer removes the whole group. */
export function useDeleteTransactionMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/transactions/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateTransactionData(queryClient),
  });
}

/** Transactions move money: refresh lists, wallet balances, budget usage and reports. */
export function invalidateTransactionData(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: qk.transactionsAll });
  void queryClient.invalidateQueries({ queryKey: ['transaction'] });
  void queryClient.invalidateQueries({ queryKey: ['wallet-balance'] });
  void queryClient.invalidateQueries({ queryKey: ['budget-usage'] });
  void queryClient.invalidateQueries({ queryKey: qk.reports });
  void queryClient.invalidateQueries({ queryKey: ['counterparty-transactions'] });
  void queryClient.invalidateQueries({ queryKey: ['counterparty'] });
}
