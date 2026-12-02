/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* Обратная совместимость: справочники для reference-полей сделки. */

export {
  useCustomReferenceData as useDealCustomReferenceData,
} from '../../custom-fields/lib/use-custom-reference-data';

export type {
  CustomReferenceData as DealCustomReferenceData,
  ReferenceOption,
} from '../../custom-fields/lib/use-custom-reference-data';
