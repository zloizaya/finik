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
import type { Invoice } from '../../../entities/invoice';
import { invoiceFromApi } from '../../../entities/invoice';
import {
  contractFromApi,
  type Contract,
  type ContractListFilters,
  type CreateContractPayload,
} from '../../../entities/contract';

/** GET /contracts?counterpartyId=&status=&expiringDays=&page=&perPage= */
export function useContractsQuery(filters: ContractListFilters) {
  return useQuery({
    queryKey: qk.contracts(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof contractFromApi>[0]>>(
        '/contracts',
        {
          params: withPagination(
            {
              counterpartyId: filters.counterpartyId,
              status: filters.status,
              expiringDays: filters.expiringDays,
            },
            filters.page,
            filters.perPage ?? MAX_PER_PAGE,
          ),
        },
      );
      return { ...raw, items: raw.items.map(contractFromApi) };
    },
    placeholderData: (previous) => previous,
  });
}

/** GET /contracts/{id} */
export function useContractQuery(id: number | null) {
  return useQuery({
    queryKey: qk.contract(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof contractFromApi>[0]>(`/contracts/${id}`);
      return contractFromApi(raw);
    },
    enabled: id !== null,
  });
}

/** GET /contracts/{id}/invoices */
export function useContractInvoicesQuery(id: number | null) {
  return useQuery({
    queryKey: qk.contractInvoices(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof invoiceFromApi>[0][]>(`/contracts/${id}/invoices`);
      return raw.map(invoiceFromApi);
    },
    enabled: id !== null,
  });
}

/** POST /contracts */
export function useCreateContractMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateContractPayload) =>
      apiRequest<Contract>('/contracts', { method: 'POST', body: payload }),
    onSuccess: (contract) => {
      void queryClient.invalidateQueries({ queryKey: ['contracts'] });
      void queryClient.invalidateQueries({ queryKey: qk.contract(contract.id) });
    },
  });
}

/** PATCH /contracts/{id} */
export function useUpdateContractMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: CreateContractPayload }) =>
      apiRequest<Contract>(`/contracts/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: (contract) => {
      void queryClient.invalidateQueries({ queryKey: ['contracts'] });
      void queryClient.invalidateQueries({ queryKey: qk.contract(contract.id) });
    },
  });
}

/** DELETE /contracts/{id} */
export function useDeleteContractMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<Contract>(`/contracts/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['contracts'] });
    },
  });
}

/** POST /contracts/{id}/activate */
export function useActivateContractMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<Contract>(`/contracts/${id}/activate`, { method: 'POST' }),
    onSuccess: (contract) => {
      void queryClient.invalidateQueries({ queryKey: ['contracts'] });
      void queryClient.invalidateQueries({ queryKey: qk.contract(contract.id) });
    },
  });
}

/** POST /contracts/{id}/terminate */
export function useTerminateContractMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<Contract>(`/contracts/${id}/terminate`, { method: 'POST' }),
    onSuccess: (contract) => {
      void queryClient.invalidateQueries({ queryKey: ['contracts'] });
      void queryClient.invalidateQueries({ queryKey: qk.contract(contract.id) });
    },
  });
}