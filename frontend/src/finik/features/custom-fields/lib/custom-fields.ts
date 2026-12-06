/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
  CUSTOM_FIELD_REFERENCE_TARGET_LABELS,
  type CustomField,
  type CustomFieldReferenceTarget,
  type CustomFieldType,
  type CustomFieldValue,
} from '../../../entities/custom-field';
import { formatDateRu } from '../../../shared/lib/date';
import {
  asKopecks,
  formatKopecks,
  minorUnitsToInput,
  parseRublesInput,
} from '../../../shared/lib/money';

const CODE_TRANSLIT: Record<string, string> = {
  а: 'a', б: 'b', в: 'v', г: 'g', д: 'd', е: 'e', ё: 'e', ж: 'zh', з: 'z',
  и: 'i', й: 'y', к: 'k', л: 'l', м: 'm', н: 'n', о: 'o', п: 'p', р: 'r',
  с: 's', т: 't', у: 'u', ф: 'f', х: 'h', ц: 'c', ч: 'ch', ш: 'sh', щ: 'sch',
  ъ: '', ы: 'y', ь: '', э: 'e', ю: 'yu', я: 'ya',
};

const REQUIRED_MESSAGE = 'Заполните обязательное поле';

/** Слаг `code` из названия: латиница/цифры/подчёркивания, до 64 символов. */
export function customFieldCodeFromName(name: string): string {
  const transliterated = [...name.toLowerCase()]
    .map((char) => CODE_TRANSLIT[char] ?? char)
    .join('');

  return transliterated
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^[^a-z]+/, '')
    .replace(/_+/g, '_')
    .replace(/_+$/, '')
    .slice(0, 64);
}

export function isCustomFieldCodeValid(code: string): boolean {
  return /^[a-z][a-z0-9_]*$/.test(code) && code.length <= 64;
}

export function customFieldTypeUsesOptions(type: CustomFieldType): boolean {
  return type === 'select' || type === 'multiselect';
}

export function customFieldTypeIsNumeric(type: CustomFieldType): boolean {
  return type === 'integer' || type === 'money' || type === 'number';
}

export function customFieldOptions(field: CustomField) {
  return field.options ?? [];
}

/** Значение из API в редактируемое значение формы. */
export function customFieldFormValue(field: CustomField, value: unknown): unknown {
  if (value === null || value === undefined) {
    if (field.type === 'multiselect') return [];
    if (field.type === 'boolean') return null;
    return '';
  }

  switch (field.type) {
    case 'money':
      return typeof value === 'number' && Number.isInteger(value)
        ? minorUnitsToInput(asKopecks(value), 2)
        : String(value);
    case 'integer':
    case 'number':
      return String(value);
    case 'boolean':
      return typeof value === 'boolean'
        ? value
        : value === 1 || value === '1' || value === 'true';
    case 'multiselect':
      return Array.isArray(value) ? value.map((item) => String(item)) : [];
    case 'reference': {
      const id = Number(value);
      return Number.isInteger(id) && id > 0 ? id : null;
    }
    default:
      return String(value);
  }
}

/** Начальные значения формы: значения сущности либо defaults при создании. */
export function initialCustomFieldFormValues(
  fields: CustomField[],
  values: Record<string, unknown> | null | undefined,
  applyDefaults: boolean,
): Record<string, unknown> {
  const result: Record<string, unknown> = {};
  for (const field of fields) {
    const hasValue = values !== null && values !== undefined && field.code in values;
    const raw = hasValue ? values[field.code] : applyDefaults ? field.defaultValue : undefined;
    result[field.code] = customFieldFormValue(field, raw);
  }
  return result;
}

/** Пустое ли значение в API-формате. `false` и `0` — не пустые. */
export function isCustomFieldApiValueEmpty(field: CustomField, value: unknown): boolean {
  if (value === null || value === undefined) return true;
  if (field.type === 'multiselect') return !Array.isArray(value) || value.length === 0;
  if (typeof value === 'string') return value.trim() === '';
  return false;
}

export type CustomFieldValueConversion =
  | { ok: true; value: unknown | undefined }
  | { ok: false; error: string };

/**
 * Значение формы -> API. `undefined` означает «не отправлять»:
 * пустое необязательное поле, которого не было в сущности.
 */
export function customFieldFormValueToApi(
  field: CustomField,
  value: unknown,
): CustomFieldValueConversion {
  if (value === null || value === undefined) return { ok: true, value: undefined };

  switch (field.type) {
    case 'text':
    case 'textarea': {
      const text = String(value).trim();
      return { ok: true, value: text === '' ? undefined : text };
    }
    case 'integer': {
      const raw = String(value).trim();
      if (raw === '') return { ok: true, value: undefined };
      if (!/^-?\d{1,14}$/.test(raw)) {
        return { ok: false, error: 'Введите целое число' };
      }
      const parsed = Number(raw);
      if (!Number.isSafeInteger(parsed)) {
        return { ok: false, error: 'Слишком большое число' };
      }
      return { ok: true, value: parsed };
    }
    case 'money': {
      if (typeof value === 'number' && Number.isInteger(value)) {
        return { ok: true, value };
      }
      const raw = String(value).trim();
      if (raw === '') return { ok: true, value: undefined };
      const parsed = parseRublesInput(raw);
      if (parsed === null) {
        return { ok: false, error: 'Введите сумму в рублях, например 1500,50' };
      }
      return { ok: true, value: parsed };
    }
    case 'number': {
      const raw = String(value).trim().replace(/\s/g, '').replace(',', '.');
      if (raw === '') return { ok: true, value: undefined };
      if (!/^-?\d{1,14}(\.\d{1,6})?$/.test(raw)) {
        return { ok: false, error: 'Введите число (до 6 знаков после запятой)' };
      }
      return { ok: true, value: raw };
    }
    case 'boolean': {
      if (typeof value === 'boolean') return { ok: true, value };
      if (value === 'true') return { ok: true, value: true };
      if (value === 'false') return { ok: true, value: false };
      return { ok: true, value: undefined };
    }
    case 'date': {
      const raw = String(value).trim();
      if (raw === '') return { ok: true, value: undefined };
      return /^\d{4}-\d{2}-\d{2}$/.test(raw) && !Number.isNaN(Date.parse(`${raw}T00:00:00Z`))
        ? { ok: true, value: raw }
        : { ok: false, error: 'Введите дату в формате ГГГГ-ММ-ДД' };
    }
    case 'datetime': {
      const raw = String(value).trim();
      if (raw === '') return { ok: true, value: undefined };
      return Number.isNaN(Date.parse(raw))
        ? { ok: false, error: 'Введите дату и время' }
        : { ok: true, value: raw };
    }
    case 'select': {
      const raw = String(value);
      if (raw === '') return { ok: true, value: undefined };
      const allowed = customFieldOptions(field).map((option) => option.value);
      return allowed.includes(raw)
        ? { ok: true, value: raw }
        : { ok: false, error: 'Выберите значение из списка' };
    }
    case 'multiselect': {
      const values = Array.isArray(value) ? value.map((item) => String(item)) : [];
      if (values.length === 0) return { ok: true, value: undefined };
      const allowed = new Set(customFieldOptions(field).map((option) => option.value));
      return values.every((item) => allowed.has(item))
        ? { ok: true, value: values }
        : { ok: false, error: 'Выберите значения из списка' };
    }
    case 'reference': {
      if (value === '') return { ok: true, value: undefined };
      const id = Number(value);
      return Number.isInteger(id) && id > 0
        ? { ok: true, value: id }
        : { ok: false, error: 'Выберите значение из справочника' };
    }
    default:
      return { ok: true, value: undefined };
  }
}

export interface CustomFieldPayloadResult {
  payload: Record<string, unknown>;
  errors: Record<string, string>;
}

/**
 * Собирает `customFields` для POST/PATCH сущности.
 *
 * При создании отсутствующее обязательное поле — ошибка. При редактировании
 * проверяются только изменённые/заполненные поля: новое обязательное поле,
 * которого в сущности не было, не блокирует несвязанное сохранение (как backend).
 */
export function buildCustomFieldPayload(
  fields: CustomField[],
  formValues: Record<string, unknown>,
  initialValues: Record<string, unknown> | null | undefined,
  mode: 'create' | 'edit',
): CustomFieldPayloadResult {
  const payload: Record<string, unknown> = {};
  const errors: Record<string, string> = {};

  for (const field of fields) {
    const conversion = customFieldFormValueToApi(field, formValues[field.code]);
    if (!conversion.ok) {
      errors[field.code] = conversion.error;
      continue;
    }

    const initialValue = initialValues?.[field.code];
    const initialEmpty = isCustomFieldApiValueEmpty(field, initialValue);

    if (conversion.value === undefined) {
      if (field.isRequired && (mode === 'create' || !initialEmpty)) {
        errors[field.code] = REQUIRED_MESSAGE;
        continue;
      }
      if (mode === 'edit' && !initialEmpty) {
        payload[field.code] = null;
      } else if (
        mode === 'create' &&
        !isCustomFieldApiValueEmpty(field, field.defaultValue)
      ) {
        // Пользователь очистил поле с default — явно перекрываем default,
        // иначе backend применит его повторно.
        payload[field.code] = null;
      }
      continue;
    }

    payload[field.code] = conversion.value;
  }

  return { payload, errors };
}

export interface CustomFieldServerErrors {
  /** code -> первое сообщение сервера. */
  fields: Record<string, string>;
  /** Общая ошибка customFields, если путь не содержит кода. */
  root: string | null;
}

/** `customFields.<code>` из 422 `error_data` → ошибки полей формы. */
export function customFieldServerErrors(
  errorData: Record<string, string[] | undefined> | null | undefined,
): CustomFieldServerErrors {
  const fields: Record<string, string> = {};
  let root: string | null = null;

  for (const [path, messages] of Object.entries(errorData ?? {})) {
    if (!path.startsWith('customFields')) continue;
    const message = messages?.find((item) => typeof item === 'string' && item !== '') ?? null;
    if (message === null) continue;

    const match = /^customFields\.([a-z][a-z0-9_]*)(?:$|\.)/.exec(path);
    if (match) {
      fields[match[1]] ??= message;
    } else {
      root ??= message;
    }
  }

  return { fields, root };
}

/** `error_data` без customFields-путей — для остальных полей формы. */
export function withoutCustomFieldErrors(
  errorData: Record<string, string[]>,
): Record<string, string[]> {
  return Object.fromEntries(
    Object.entries(errorData).filter(([path]) => !path.startsWith('customFields')),
  );
}

function formatNumber(value: number): string {
  return new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 6 }).format(value);
}

function formatDateTime(value: string): string {
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat('ru-RU', {
    dateStyle: 'short',
    timeStyle: 'short',
  }).format(date);
}

export interface CustomFieldFormatContext {
  currency?: string;
  resolveReference?: (
    target: CustomFieldReferenceTarget,
    id: number,
  ) => string | null;
}

/** Человекочитаемое значение для карточки/сайдбара; `null` — пусто. */
export function formatCustomFieldValue(
  field: CustomField,
  value: CustomFieldValue | unknown,
  context: CustomFieldFormatContext = {},
): string | null {
  if (isCustomFieldApiValueEmpty(field, value)) return null;

  switch (field.type) {
    case 'text':
    case 'textarea':
      return String(value);
    case 'integer': {
      const parsed = Number(value);
      return Number.isFinite(parsed) ? formatNumber(parsed) : String(value);
    }
    case 'number': {
      const parsed = Number(value);
      return Number.isFinite(parsed) ? formatNumber(parsed) : String(value);
    }
    case 'money': {
      const parsed = Number(value);
      return Number.isInteger(parsed)
        ? formatKopecks(asKopecks(parsed), context.currency ?? 'RUB')
        : String(value);
    }
    case 'boolean':
      return value === true ? 'Да' : 'Нет';
    case 'date':
      return formatDateRu(String(value));
    case 'datetime':
      return formatDateTime(String(value));
    case 'select': {
      const raw = String(value);
      return customFieldOptions(field).find((option) => option.value === raw)?.label ?? raw;
    }
    case 'multiselect': {
      if (!Array.isArray(value)) return String(value);
      return value
        .map((item) => {
          const raw = String(item);
          return customFieldOptions(field).find((option) => option.value === raw)?.label ?? raw;
        })
        .join(', ');
    }
    case 'reference': {
      const id = Number(value);
      if (!Number.isInteger(id) || id <= 0) return String(value);
      const target = field.referenceTarget;
      return (target ? context.resolveReference?.(target, id) : null) ?? `#${id}`;
    }
    default:
      return String(value);
  }
}

/** Подпись цели reference для подсказок. */
export function customFieldReferenceTargetLabel(
  target: CustomFieldReferenceTarget | null,
): string {
  return target ? CUSTOM_FIELD_REFERENCE_TARGET_LABELS[target] : 'Не выбрана';
}

/**
 * Подпись для значения, у которого нет доступного определения (например,
 * поле импортировано из amoCRM, а определение архивировано или недоступно).
 * Код `client_segment` → «Client segment», `amo_field_42` → «Поле amoCRM #42».
 */
export function customFieldFallbackLabel(code: string): string {
  const normalized = code.trim();
  if (normalized === '') return 'Дополнительное поле';

  const amoField = /^amo_field_(\d+)$/i.exec(normalized);
  if (amoField !== null) return `Поле amoCRM #${amoField[1]}`;

  const field = /^field_(\d+)$/i.exec(normalized);
  if (field !== null) return `Поле #${field[1]}`;

  if (/^\d+$/.test(normalized)) return `Поле #${normalized}`;

  const words = normalized
    .replace(/[._-]+/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
    .toLocaleLowerCase('ru-RU');

  if (words === '') return 'Дополнительное поле';
  return words.charAt(0).toLocaleUpperCase('ru-RU') + words.slice(1);
}

/**
 * Человекочитаемое значение без известного типа поля: строки, числа, массивы,
 * boolean. Не угадываем деньги/даты — показываем данные как есть.
 */
export function formatCustomFieldValueWithoutDefinition(value: unknown): string | null {
  if (value === null || value === undefined) return null;
  if (typeof value === 'string') {
    const text = value.trim();
    return text === '' ? null : text;
  }
  if (typeof value === 'number') {
    return Number.isFinite(value) ? String(value) : null;
  }
  if (typeof value === 'boolean') {
    return value ? 'Да' : 'Нет';
  }
  if (Array.isArray(value)) {
    const items = value
      .map((item) => formatCustomFieldValueWithoutDefinition(item))
      .filter((item): item is string => item !== null);
    return items.length === 0 ? null : items.join(', ');
  }
  if (typeof value === 'object') {
    if (Object.keys(value).length === 0) return null;
    try {
      return JSON.stringify(value) ?? null;
    } catch {
      return null;
    }
  }

  return null;
}
