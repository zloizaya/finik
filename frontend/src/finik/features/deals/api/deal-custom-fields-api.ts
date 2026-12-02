/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Обратная совместимость: хуки пользовательских полей сделки — обёртки
 * над общими хуками. Новый код использует `features/custom-fields/api`.
 */

import {
  useCreateCustomFieldMutation,
  useCustomFieldsQuery,
  useDeleteCustomFieldMutation,
  useReorderCustomFieldsMutation,
  useUpdateCustomFieldMutation,
  type CustomFieldDeleteResult,
  type CustomFieldPayload,
  type CustomFieldQueryOptions,
} from '../../custom-fields/api/custom-fields-api';
import type {
  DealCustomField,
  DealCustomFieldOption,
  DealCustomFieldReferenceTarget,
  DealCustomFieldType,
} from '../../../entities/deal-custom-field';

interface DealCustomFieldApiRaw extends Record<string, unknown> {
  id: number;
}

export type DealCustomFieldQueryOptions = CustomFieldQueryOptions;

/** GET /deal-custom-fields?includeArchived=true */
export function useDealCustomFieldsQuery(options: DealCustomFieldQueryOptions = {}) {
  return useCustomFieldsQuery('deal', options);
}

export type DealCustomFieldPayload = CustomFieldPayload;
export type DealCustomFieldDeleteResult = CustomFieldDeleteResult;

/** POST /deal-custom-fields */
export function useCreateDealCustomFieldMutation() {
  return useCreateCustomFieldMutation('deal');
}

/** PATCH /deal-custom-fields/{id} */
export function useUpdateDealCustomFieldMutation() {
  return useUpdateCustomFieldMutation('deal');
}

/** DELETE /deal-custom-fields/{id} */
export function useDeleteDealCustomFieldMutation() {
  return useDeleteCustomFieldMutation('deal');
}

/** POST /deal-custom-fields/reorder */
export function useReorderDealCustomFieldsMutation() {
  return useReorderCustomFieldsMutation('deal');
}

export type {
  DealCustomField,
  DealCustomFieldApiRaw,
  DealCustomFieldOption,
  DealCustomFieldReferenceTarget,
  DealCustomFieldType,
};
