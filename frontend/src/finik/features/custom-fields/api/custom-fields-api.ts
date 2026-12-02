/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import {
  customFieldFromApi,
  type CustomField,
  type CustomFieldEntityType,
  type CustomFieldOption,
  type CustomFieldReferenceTarget,
  type CustomFieldType,
} from '../../../entities/custom-field';

interface CustomFieldApiRaw extends Record<string, unknown> {
  id: number;
}

const BASE_PATH: Record<CustomFieldEntityType, string> = {
  deal: '/deal-custom-fields',
  contact: '/contact-custom-fields',
  counterparty: '/counterparty-custom-fields',
};

function asArray<T>(raw: unknown): T[] {
  if (Array.isArray(raw)) return raw as T[];
  if (raw && typeof raw === 'object' && Array.isArray((raw as { items?: unknown }).items)) {
    return (raw as { items: T[] }).items;
  }
  return [];
}

function entityQueryRoots(entityType: CustomFieldEntityType): readonly string[][] {
  switch (entityType) {
    case 'contact':
      return [['contacts'], ['contact']];
    case 'counterparty':
      return [['counterparties'], ['counterparty']];
    default:
      return [['deals'], ['deal']];
  }
}

export interface CustomFieldQueryOptions {
  enabled?: boolean;
  includeArchived?: boolean;
}

/** GET /{entity}-custom-fields?includeArchived=true */
export function useCustomFieldsQuery(
  entityType: CustomFieldEntityType,
  options: CustomFieldQueryOptions = {},
) {
  return useQuery({
    queryKey: [...qk.customFields(entityType), options.includeArchived === true],
    queryFn: async () => {
      const raw = await apiRequest<unknown>(BASE_PATH[entityType], {
        params: { includeArchived: options.includeArchived ? 'true' : undefined },
      });
      return asArray<CustomFieldApiRaw>(raw).map((field) =>
        customFieldFromApi(field, entityType),
      );
    },
    enabled: options.enabled ?? true,
  });
}

export interface CustomFieldPayload {
  code?: string;
  name: string;
  type: CustomFieldType;
  description?: string | null;
  options?: CustomFieldOption[] | { target: CustomFieldReferenceTarget } | null;
  defaultValue?: unknown;
  isRequired?: boolean;
  isActive?: boolean;
  showInCard?: boolean;
  showInForm?: boolean;
  sortOrder?: number;
}

export interface CustomFieldDeleteResult {
  archived: boolean;
  usageCount: number;
}

function invalidateCustomFields(
  client: ReturnType<typeof useQueryClient>,
  entityType: CustomFieldEntityType,
): void {
  void client.invalidateQueries({ queryKey: qk.customFields(entityType) });
  // Meta CRM Automation содержит динамические custom.<code> и set_field-choices
  // только для сделок.
  if (entityType === 'deal') {
    void client.invalidateQueries({ queryKey: qk.crmAutomationMeta });
  }
  for (const queryKey of entityQueryRoots(entityType)) {
    void client.invalidateQueries({ queryKey });
  }
}

/** POST /{entity}-custom-fields */
export function useCreateCustomFieldMutation(entityType: CustomFieldEntityType) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async (payload: CustomFieldPayload) =>
      customFieldFromApi(
        await apiRequest<CustomFieldApiRaw>(BASE_PATH[entityType], {
          method: 'POST',
          body: payload,
        }),
        entityType,
      ),
    onSuccess: () => invalidateCustomFields(client, entityType),
  });
}

/** PATCH /{entity}-custom-fields/{id} */
export function useUpdateCustomFieldMutation(entityType: CustomFieldEntityType) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async ({
      id,
      payload,
    }: {
      id: number;
      payload: Partial<CustomFieldPayload>;
    }) =>
      customFieldFromApi(
        await apiRequest<CustomFieldApiRaw>(`${BASE_PATH[entityType]}/${id}`, {
          method: 'PATCH',
          body: payload,
        }),
        entityType,
      ),
    onSuccess: () => invalidateCustomFields(client, entityType),
  });
}

/** DELETE /{entity}-custom-fields/{id} — свободное поле удаляется, используемое архивируется. */
export function useDeleteCustomFieldMutation(entityType: CustomFieldEntityType) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<CustomFieldDeleteResult>(`${BASE_PATH[entityType]}/${id}`, {
        method: 'DELETE',
      }),
    onSuccess: () => invalidateCustomFields(client, entityType),
  });
}

/** POST /{entity}-custom-fields/reorder */
export function useReorderCustomFieldsMutation(entityType: CustomFieldEntityType) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async (fieldIds: number[]) =>
      asArray<CustomFieldApiRaw>(
        await apiRequest<unknown>(`${BASE_PATH[entityType]}/reorder`, {
          method: 'POST',
          body: { fieldIds },
        }),
      ).map((field) => customFieldFromApi(field, entityType)),
    onSuccess: () => invalidateCustomFields(client, entityType),
  });
}

/** Def-типы для удобства UI без повторного импорта сущности. */
export type { CustomField };
