/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { MAX_PER_PAGE, withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import {
  vatInvoiceFromApi,
  type CreateVatInvoicePayload,
  type VatInvoice,
  type VatInvoiceApiRaw,
  type VatInvoiceKind,
  type VatInvoiceStatus,
} from '../../../entities/vat-invoice';

export interface VatInvoiceFilters {
  kind?: VatInvoiceKind | null;
  status?: VatInvoiceStatus | null;
  counterpartyId?: number | null;
  page?: number;
  perPage?: number;
}

export interface VatInvoiceQueryOptions {
  enabled?: boolean;
  silentForbidden?: boolean;
}

/** GET /vat-invoices?kind=&status=&counterpartyId=&page=&perPage= */
export function useVatInvoicesQuery(
  filters: VatInvoiceFilters = {},
  options: VatInvoiceQueryOptions = {},
) {
  return useQuery({
    queryKey: ['vat-invoices', filters] as const,
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<VatInvoiceApiRaw>>('/vat-invoices', {
        params: withPagination(
          {
            kind: filters.kind ?? null,
            status: filters.status ?? null,
            counterpartyId: filters.counterpartyId ?? null,
          },
          filters.page,
          filters.perPage ?? MAX_PER_PAGE,
        ),
        silentForbidden: options.silentForbidden ?? false,
      });
      return { ...raw, items: raw.items.map(vatInvoiceFromApi) };
    },
    enabled: options.enabled ?? true,
  });
}

/** POST /vat-invoices — создать счёт-фактуру, привязанную к счёту. */
export function useCreateVatInvoiceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateVatInvoicePayload) =>
      apiRequest<VatInvoiceApiRaw>('/vat-invoices', { method: 'POST', body: payload }).then(
        vatInvoiceFromApi,
      ),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['vat-invoices'] });
    },
  });
}

export type { VatInvoice };
