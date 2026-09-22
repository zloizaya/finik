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
import type {
  BankConnection,
  BankCorrespondentsSyncResult,
  BankProvider,
  BankStatementSyncResult,
  BankTestResult,
  CreateBankConnectionPayload,
  UpdateBankConnectionPayload,
} from '../../../entities/bank';

/** GET /bank/providers */
export function useBankProvidersQuery() {
  return useQuery({
    queryKey: qk.bankProviders,
    queryFn: () => apiRequest<BankProvider[]>('/bank/providers'),
  });
}

/** GET /bank/connections */
export function useBankConnectionsQuery() {
  return useQuery({
    queryKey: qk.bankConnections,
    queryFn: () => apiRequest<BankConnection[]>('/bank/connections'),
  });
}

/** GET /bank/connections/{id} */
export function useBankConnectionQuery(id: number | null) {
  return useQuery({
    queryKey: qk.bankConnection(id ?? 0),
    queryFn: () => apiRequest<BankConnection>(`/bank/connections/${id}`),
    enabled: id !== null,
  });
}

/** POST /bank/connections */
export function useCreateBankConnectionMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateBankConnectionPayload) =>
      apiRequest<BankConnection>('/bank/connections', { method: 'POST', body: payload }),
    onSuccess: (connection) => {
      void queryClient.invalidateQueries({ queryKey: ['bank'] });
      void queryClient.invalidateQueries({ queryKey: qk.bankConnection(connection.id) });
    },
  });
}

/** PATCH /bank/connections/{id} */
export function useUpdateBankConnectionMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: UpdateBankConnectionPayload }) =>
      apiRequest<BankConnection>(`/bank/connections/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: (connection) => {
      void queryClient.invalidateQueries({ queryKey: ['bank'] });
      void queryClient.invalidateQueries({ queryKey: qk.bankConnection(connection.id) });
    },
  });
}

/** DELETE /bank/connections/{id} */
export function useDeleteBankConnectionMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<undefined>(`/bank/connections/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['bank'] });
    },
  });
}

/** POST /bank/connections/{id}/test */
export function useTestBankConnectionMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<BankTestResult>(`/bank/connections/${id}/test`, { method: 'POST' }),
    onSuccess: (result, id) => {
      void queryClient.invalidateQueries({ queryKey: qk.bankConnection(id) });
      return result;
    },
  });
}

/** POST /bank/statements/sync (выписка за период). */
export function useSyncBankStatementMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      connectionId,
      from,
      to,
    }: {
      connectionId: number;
      from: string;
      to: string;
    }) =>
      apiRequest<BankStatementSyncResult>('/bank/statements/sync', {
        method: 'POST',
        body: { connectionId, from, to },
      }),
    onSuccess: (result, args) => {
      void queryClient.invalidateQueries({ queryKey: qk.bankConnection(args.connectionId) });
      void queryClient.invalidateQueries({ queryKey: qk.transactionsAll });
      void queryClient.invalidateQueries({ queryKey: ['counterparties'] });
      return result;
    },
  });
}

/** POST /bank/correspondents/sync (справочник контрагентов). */
export function useSyncBankCorrespondentsMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (connectionId: number) =>
      apiRequest<BankCorrespondentsSyncResult>('/bank/correspondents/sync', {
        method: 'POST',
        body: { connectionId },
      }),
    onSuccess: (result, connectionId) => {
      void queryClient.invalidateQueries({ queryKey: qk.bankConnection(connectionId) });
      void queryClient.invalidateQueries({ queryKey: ['counterparties'] });
      return result;
    },
  });
}