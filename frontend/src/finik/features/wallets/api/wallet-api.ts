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
import { walletBalanceFromApi, type Wallet } from '../../../entities/wallet';

/** GET /wallets */
export function useWalletsQuery() {
  return useQuery({
    queryKey: qk.wallets,
    queryFn: () => apiRequest<Wallet[]>('/wallets'),
  });
}

/** GET /wallets/{id} */
export function useWalletQuery(id: number | null) {
  return useQuery({
    queryKey: qk.wallet(id ?? 0),
    queryFn: () => apiRequest<Wallet>(`/wallets/${id}`),
    enabled: id !== null,
  });
}

/** GET /wallets/{id}/balance */
export function useWalletBalanceQuery(id: number | null) {
  return useQuery({
    queryKey: qk.walletBalance(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<{ balance: number }>(`/wallets/${id}/balance`);
      return walletBalanceFromApi(raw);
    },
    enabled: id !== null,
  });
}

export interface CreateWalletPayload {
  name: string;
  currency: string;
  isActive?: boolean;
}

/** POST /wallets */
export function useCreateWalletMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateWalletPayload) =>
      apiRequest<Wallet>('/wallets', { method: 'POST', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.wallets });
    },
  });
}

/** PATCH /wallets/{id} (rename) */
export function useUpdateWalletMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, name }: { id: number; name: string }) =>
      apiRequest<Wallet>(`/wallets/${id}`, { method: 'PATCH', body: { name } }),
    onSuccess: (wallet) => {
      void queryClient.invalidateQueries({ queryKey: qk.wallets });
      if (wallet) void queryClient.invalidateQueries({ queryKey: qk.wallet(wallet.id) });
    },
  });
}

function useWalletFlagMutation(path: 'activate' | 'deactivate') {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<Wallet>(`/wallets/${id}/${path}`, { method: 'POST' }),
    onSuccess: (wallet) => {
      void queryClient.invalidateQueries({ queryKey: qk.wallets });
      if (wallet) void queryClient.invalidateQueries({ queryKey: qk.wallet(wallet.id) });
    },
  });
}

/** POST /wallets/{id}/activate */
export function useActivateWalletMutation() {
  return useWalletFlagMutation('activate');
}

/** POST /wallets/{id}/deactivate */
export function useDeactivateWalletMutation() {
  return useWalletFlagMutation('deactivate');
}

/** DELETE /wallets/{id} (409 when the wallet has transactions) */
export function useDeleteWalletMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/wallets/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.wallets });
      void queryClient.invalidateQueries({ queryKey: ['wallet-balance'] });
    },
  });
}
