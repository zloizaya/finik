/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import {
  dealCustomFieldFromApi,
  type DealCustomField,
  type DealCustomFieldOption,
  type DealCustomFieldReferenceTarget,
  type DealCustomFieldType,
} from '../../../entities/deal-custom-field';

interface DealCustomFieldApiRaw extends Record<string, unknown> {
  id: number;
}

function asArray<T>(raw: unknown): T[] {
  if (Array.isArray(raw)) return raw as T[];
  if (raw && typeof raw === 'object' && Array.isArray((raw as { items?: unknown }).items)) {
    return (raw as { items: T[] }).items;
  }
  return [];
}

export interface DealCustomFieldQueryOptions {
  enabled?: boolean;
  includeArchived?: boolean;
}

/** GET /deal-custom-fields?includeArchived=true */
export function useDealCustomFieldsQuery(options: DealCustomFieldQueryOptions = {}) {
  return useQuery({
    queryKey: [...qk.dealCustomFields, options.includeArchived === true],
    queryFn: async () => {
      const raw = await apiRequest<unknown>('/deal-custom-fields', {
        params: { includeArchived: options.includeArchived ? 'true' : undefined },
      });
      return asArray<DealCustomFieldApiRaw>(raw).map((field) => dealCustomFieldFromApi(field));
    },
    enabled: options.enabled ?? true,
  });
}

export interface DealCustomFieldPayload {
  code?: string;
  name: string;
  type: DealCustomFieldType;
  description?: string | null;
  options?: DealCustomFieldOption[] | { target: DealCustomFieldReferenceTarget } | null;
  defaultValue?: unknown;
  isRequired?: boolean;
  isActive?: boolean;
  showInCard?: boolean;
  showInForm?: boolean;
  sortOrder?: number;
}

export interface DealCustomFieldDeleteResult {
  archived: boolean;
  usageCount: number;
}

function invalidateDealCustomFields(client: ReturnType<typeof useQueryClient>): void {
  void client.invalidateQueries({ queryKey: qk.dealCustomFields });
  // Meta CRM Automation содержит динамические custom.<code> и set_field-choices.
  void client.invalidateQueries({ queryKey: qk.crmAutomationMeta });
}

/** POST /deal-custom-fields */
export function useCreateDealCustomFieldMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async (payload: DealCustomFieldPayload) =>
      dealCustomFieldFromApi(
        await apiRequest<DealCustomFieldApiRaw>('/deal-custom-fields', {
          method: 'POST',
          body: payload,
        }),
      ),
    onSuccess: () => invalidateDealCustomFields(client),
  });
}

/** PATCH /deal-custom-fields/{id} */
export function useUpdateDealCustomFieldMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: Partial<DealCustomFieldPayload> }) =>
      dealCustomFieldFromApi(
        await apiRequest<DealCustomFieldApiRaw>(`/deal-custom-fields/${id}`, {
          method: 'PATCH',
          body: payload,
        }),
      ),
    onSuccess: () => invalidateDealCustomFields(client),
  });
}

/** DELETE /deal-custom-fields/{id} — свободное поле удаляется, используемое архивируется. */
export function useDeleteDealCustomFieldMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<DealCustomFieldDeleteResult>(`/deal-custom-fields/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateDealCustomFields(client),
  });
}

/** POST /deal-custom-fields/reorder */
export function useReorderDealCustomFieldsMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async (fieldIds: number[]) =>
      asArray<DealCustomFieldApiRaw>(
        await apiRequest<unknown>('/deal-custom-fields/reorder', {
          method: 'POST',
          body: { fieldIds },
        }),
      ).map((field) => dealCustomFieldFromApi(field)),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: qk.dealCustomFields });
    },
  });
}

/** Def-типы для удобства UI без повторного импорта сущности. */
export type { DealCustomField };
