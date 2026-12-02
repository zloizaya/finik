/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Обратная совместимость для сделок. Общая логика — в
 * `features/custom-fields/lib/custom-fields.ts`.
 */

export {
  buildCustomFieldPayload as buildDealCustomFieldPayload,
  customFieldCodeFromName as dealCustomFieldCodeFromName,
  customFieldFormValue as dealCustomFieldFormValue,
  customFieldFormValueToApi as dealCustomFieldFormValueToApi,
  customFieldOptions as dealCustomFieldOptions,
  customFieldReferenceTargetLabel as dealCustomFieldReferenceTargetLabel,
  customFieldServerErrors,
  customFieldTypeIsNumeric as dealCustomFieldTypeIsNumeric,
  customFieldTypeUsesOptions as dealCustomFieldTypeUsesOptions,
  formatCustomFieldValue as formatDealCustomFieldValue,
  initialCustomFieldFormValues as initialDealCustomFieldFormValues,
  isCustomFieldApiValueEmpty as isDealCustomFieldApiValueEmpty,
  isCustomFieldCodeValid as isDealCustomFieldCodeValid,
  withoutCustomFieldErrors,
} from '../../custom-fields/lib/custom-fields';

export type {
  CustomFieldFormatContext as DealCustomFieldFormatContext,
  CustomFieldPayloadResult,
  CustomFieldServerErrors,
  CustomFieldValueConversion,
} from '../../custom-fields/lib/custom-fields';
