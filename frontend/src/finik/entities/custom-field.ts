/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** Сущность, к которой относятся определения и значения пользовательских полей. */
export type CustomFieldEntityType = 'deal' | 'contact' | 'counterparty';

export type CustomFieldType =
  | 'text'
  | 'textarea'
  | 'integer'
  | 'money'
  | 'number'
  | 'boolean'
  | 'date'
  | 'datetime'
  | 'select'
  | 'multiselect'
  | 'reference';

export type CustomFieldReferenceTarget =
  | 'user'
  | 'counterparty'
  | 'project'
  | 'contract'
  | 'legal_entity';

export interface CustomFieldOption {
  value: string;
  label: string;
}

/** Значение пользовательского поля в API-формате (`null` — значение не задано). */
export type CustomFieldValue = string | number | boolean | string[] | null;

export interface CustomField {
  id: number;
  entityType: CustomFieldEntityType;
  code: string;
  name: string;
  type: CustomFieldType;
  description: string | null;
  options: CustomFieldOption[] | null;
  referenceTarget: CustomFieldReferenceTarget | null;
  defaultValue: unknown;
  isRequired: boolean;
  isActive: boolean;
  showInCard: boolean;
  showInForm: boolean;
  sortOrder: number;
  archivedAt: string | null;
  createdByUserId: number | null;
  usageCount: number;
  createdAt: string;
  updatedAt: string | null;
}

export const CUSTOM_FIELD_ENTITY_TYPES: CustomFieldEntityType[] = [
  'deal',
  'contact',
  'counterparty',
];

export const CUSTOM_FIELD_ENTITY_LABELS: Record<CustomFieldEntityType, string> = {
  deal: 'Сделка',
  contact: 'Контакт',
  counterparty: 'Контрагент',
};

export const CUSTOM_FIELD_TYPES: CustomFieldType[] = [
  'text',
  'textarea',
  'integer',
  'money',
  'number',
  'boolean',
  'date',
  'datetime',
  'select',
  'multiselect',
  'reference',
];

export const CUSTOM_FIELD_TYPE_LABELS: Record<CustomFieldType, string> = {
  text: 'Текст',
  textarea: 'Многострочный текст',
  integer: 'Целое число',
  money: 'Деньги (копейки)',
  number: 'Число',
  boolean: 'Да / нет',
  date: 'Дата',
  datetime: 'Дата и время',
  select: 'Список',
  multiselect: 'Множественный список',
  reference: 'Ссылка на сущность',
};

export const CUSTOM_FIELD_REFERENCE_TARGETS: CustomFieldReferenceTarget[] = [
  'user',
  'counterparty',
  'project',
  'contract',
  'legal_entity',
];

export const CUSTOM_FIELD_REFERENCE_TARGET_LABELS: Record<
  CustomFieldReferenceTarget,
  string
> = {
  user: 'Пользователь',
  counterparty: 'Контрагент',
  project: 'Проект',
  contract: 'Договор',
  legal_entity: 'Юрлицо',
};

function asNumber(value: unknown): number {
  return typeof value === 'number' ? value : Number(value);
}

function asNullableString(value: unknown): string | null {
  return typeof value === 'string' && value !== '' ? value : null;
}

export function isCustomFieldEntityType(value: unknown): value is CustomFieldEntityType {
  return (
    typeof value === 'string' &&
    (CUSTOM_FIELD_ENTITY_TYPES as readonly string[]).includes(value)
  );
}

function isCustomFieldType(value: unknown): value is CustomFieldType {
  return (
    typeof value === 'string' &&
    (CUSTOM_FIELD_TYPES as readonly string[]).includes(value)
  );
}

function isReferenceTarget(value: unknown): value is CustomFieldReferenceTarget {
  return (
    typeof value === 'string' &&
    (CUSTOM_FIELD_REFERENCE_TARGETS as readonly string[]).includes(value)
  );
}

function optionsFromApi(raw: Record<string, unknown>): CustomFieldOption[] | null {
  if (!Array.isArray(raw.options)) return null;

  return raw.options
    .map((option) => {
      if (typeof option === 'string') return { value: option, label: option };
      if (option === null || typeof option !== 'object') return null;
      const data = option as Record<string, unknown>;
      const value = typeof data.value === 'string' ? data.value : String(data.value ?? '');
      if (value === '') return null;
      return {
        value,
        label: typeof data.label === 'string' && data.label !== '' ? data.label : value,
      };
    })
    .filter((option): option is CustomFieldOption => option !== null);
}

/**
 * GET /{entity}-custom-fields, GET /{entities}/{id} (customFields definitions).
 *
 * `fallbackEntityType` нужен только для старых/упрощённых ответов без
 * `entityType`; реальный API всегда отдаёт его.
 */
export function customFieldFromApi(
  raw: Record<string, unknown>,
  fallbackEntityType: CustomFieldEntityType = 'deal',
): CustomField {
  const type = isCustomFieldType(raw.type) ? raw.type : 'text';
  const options = optionsFromApi(raw);
  const referenceFromOptions =
    raw.options !== null &&
    typeof raw.options === 'object' &&
    !Array.isArray(raw.options) &&
    isReferenceTarget((raw.options as Record<string, unknown>).target)
      ? ((raw.options as Record<string, unknown>).target as CustomFieldReferenceTarget)
      : null;

  return {
    id: asNumber(raw.id),
    entityType: isCustomFieldEntityType(raw.entityType) ? raw.entityType : fallbackEntityType,
    code: String(raw.code ?? ''),
    name: String(raw.name ?? ''),
    type,
    description: asNullableString(raw.description),
    options,
    referenceTarget: isReferenceTarget(raw.referenceTarget)
      ? raw.referenceTarget
      : referenceFromOptions,
    defaultValue: raw.defaultValue ?? null,
    isRequired: Boolean(raw.isRequired),
    isActive: raw.isActive === undefined ? true : Boolean(raw.isActive),
    showInCard: raw.showInCard === undefined ? true : Boolean(raw.showInCard),
    showInForm: raw.showInForm === undefined ? true : Boolean(raw.showInForm),
    sortOrder: asNumber(raw.sortOrder ?? 0),
    archivedAt: asNullableString(raw.archivedAt),
    createdByUserId:
      raw.createdByUserId === null || raw.createdByUserId === undefined
        ? null
        : asNumber(raw.createdByUserId),
    usageCount: asNumber(raw.usageCount ?? 0),
    createdAt: String(raw.createdAt ?? ''),
    updatedAt: asNullableString(raw.updatedAt),
  };
}

/** Карта `{code: value}` из ответа карточки; отсутствие поля — пустая карта. */
export function customFieldValuesFromApi(raw: unknown): Record<string, unknown> {
  return raw !== null && typeof raw === 'object' && !Array.isArray(raw)
    ? (raw as Record<string, unknown>)
    : {};
}

/** Активное неархивное поле, которое можно показывать в форме/карточке. */
export function isCustomFieldVisible(
  field: CustomField,
  placement: 'card' | 'form',
): boolean {
  if (!field.isActive || field.archivedAt !== null) return false;
  return placement === 'card' ? field.showInCard : field.showInForm;
}
