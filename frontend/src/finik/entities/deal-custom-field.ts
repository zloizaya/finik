/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Обратная совместимость: пользовательские поля сделки — частный случай
 * общих пользовательских полей. Новый код использует `entities/custom-field`.
 */

import {
  customFieldFromApi,
  isCustomFieldVisible,
  CUSTOM_FIELD_REFERENCE_TARGETS,
  CUSTOM_FIELD_REFERENCE_TARGET_LABELS,
  CUSTOM_FIELD_TYPE_LABELS,
  CUSTOM_FIELD_TYPES,
  type CustomField,
  type CustomFieldOption,
  type CustomFieldReferenceTarget,
  type CustomFieldType,
  type CustomFieldValue,
} from './custom-field';

export type DealCustomFieldType = CustomFieldType;
export type DealCustomFieldReferenceTarget = CustomFieldReferenceTarget;
export type DealCustomFieldOption = CustomFieldOption;
export type DealCustomFieldValue = CustomFieldValue;
export type DealCustomField = CustomField;

export const DEAL_CUSTOM_FIELD_TYPES = CUSTOM_FIELD_TYPES;
export const DEAL_CUSTOM_FIELD_TYPE_LABELS = CUSTOM_FIELD_TYPE_LABELS;
export const DEAL_CUSTOM_FIELD_REFERENCE_TARGETS = CUSTOM_FIELD_REFERENCE_TARGETS;
export const DEAL_CUSTOM_FIELD_REFERENCE_TARGET_LABELS =
  CUSTOM_FIELD_REFERENCE_TARGET_LABELS;

/** GET /deal-custom-fields, GET /deals/{id} (customFields). */
export function dealCustomFieldFromApi(raw: Record<string, unknown>): DealCustomField {
  return customFieldFromApi(raw, 'deal');
}

/** Активное неархивное поле, которое можно показывать в форме/карточке. */
export function isDealCustomFieldVisible(
  field: DealCustomField,
  placement: 'card' | 'form',
): boolean {
  return isCustomFieldVisible(field, placement);
}
