/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export type DealCustomFieldType =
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

export type DealCustomFieldReferenceTarget =
  | 'user'
  | 'counterparty'
  | 'project'
  | 'contract'
  | 'legal_entity';

export interface DealCustomFieldOption {
  value: string;
  label: string;
}

/** Значение пользовательского поля в API-формате (`null` — значение не задано). */
export type DealCustomFieldValue = string | number | boolean | string[] | null;

export interface DealCustomField {
  id: number;
  code: string;
  name: string;
  type: DealCustomFieldType;
  description: string | null;
  options: DealCustomFieldOption[] | null;
  referenceTarget: DealCustomFieldReferenceTarget | null;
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

export const DEAL_CUSTOM_FIELD_TYPES: DealCustomFieldType[] = [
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

export const DEAL_CUSTOM_FIELD_TYPE_LABELS: Record<DealCustomFieldType, string> = {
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

export const DEAL_CUSTOM_FIELD_REFERENCE_TARGETS: DealCustomFieldReferenceTarget[] = [
  'user',
  'counterparty',
  'project',
  'contract',
  'legal_entity',
];

export const DEAL_CUSTOM_FIELD_REFERENCE_TARGET_LABELS: Record<
  DealCustomFieldReferenceTarget,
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

function isCustomFieldType(value: unknown): value is DealCustomFieldType {
  return (
    typeof value === 'string' &&
    (DEAL_CUSTOM_FIELD_TYPES as readonly string[]).includes(value)
  );
}

function isReferenceTarget(value: unknown): value is DealCustomFieldReferenceTarget {
  return (
    typeof value === 'string' &&
    (DEAL_CUSTOM_FIELD_REFERENCE_TARGETS as readonly string[]).includes(value)
  );
}

function optionsFromApi(raw: Record<string, unknown>): DealCustomFieldOption[] | null {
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
    .filter((option): option is DealCustomFieldOption => option !== null);
}

/** GET /deal-custom-fields, GET /deals/{id} (customFields). */
export function dealCustomFieldFromApi(raw: Record<string, unknown>): DealCustomField {
  const type = isCustomFieldType(raw.type) ? raw.type : 'text';
  const options = optionsFromApi(raw);
  const referenceFromOptions =
    raw.options !== null &&
    typeof raw.options === 'object' &&
    !Array.isArray(raw.options) &&
    isReferenceTarget((raw.options as Record<string, unknown>).target)
      ? ((raw.options as Record<string, unknown>).target as DealCustomFieldReferenceTarget)
      : null;

  return {
    id: asNumber(raw.id),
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

/** Активное неархивное поле, которое можно показывать в форме/карточке. */
export function isDealCustomFieldVisible(
  field: DealCustomField,
  placement: 'card' | 'form',
): boolean {
  if (!field.isActive || field.archivedAt !== null) return false;
  return placement === 'card' ? field.showInCard : field.showInForm;
}
