/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
  DEAL_CUSTOM_FIELD_REFERENCE_TARGET_LABELS,
  type DealCustomField,
  type DealCustomFieldReferenceTarget,
  type DealCustomFieldType,
  type DealCustomFieldValue,
} from '../../../entities/deal-custom-field';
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
export function dealCustomFieldCodeFromName(name: string): string {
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

export function isDealCustomFieldCodeValid(code: string): boolean {
  return /^[a-z][a-z0-9_]*$/.test(code) && code.length <= 64;
}

export function dealCustomFieldTypeUsesOptions(type: DealCustomFieldType): boolean {
  return type === 'select' || type === 'multiselect';
}

export function dealCustomFieldTypeIsNumeric(type: DealCustomFieldType): boolean {
  return type === 'integer' || type === 'money' || type === 'number';
}

export function dealCustomFieldOptions(field: DealCustomField) {
  return field.options ?? [];
}

/** Значение из API в редактируемое значение формы. */
export function dealCustomFieldFormValue(
  field: DealCustomField,
  value: unknown,
): unknown {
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

/** Начальные значения формы: значения сделки либо defaults при создании. */
export function initialDealCustomFieldFormValues(
  fields: DealCustomField[],
  values: Record<string, unknown> | null | undefined,
  applyDefaults: boolean,
): Record<string, unknown> {
  const result: Record<string, unknown> = {};
  for (const field of fields) {
    const hasValue = values !== null && values !== undefined && field.code in values;
    const raw = hasValue ? values[field.code] : applyDefaults ? field.defaultValue : undefined;
    result[field.code] = dealCustomFieldFormValue(field, raw);
  }
  return result;
}

/** Пустое ли значение в API-формате. `false` и `0` — не пустые. */
export function isDealCustomFieldApiValueEmpty(
  field: DealCustomField,
  value: unknown,
): boolean {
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
 * пустое необязательное поле, которого не было в сделке.
 */
export function dealCustomFieldFormValueToApi(
  field: DealCustomField,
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
      const allowed = dealCustomFieldOptions(field).map((option) => option.value);
      return allowed.includes(raw)
        ? { ok: true, value: raw }
        : { ok: false, error: 'Выберите значение из списка' };
    }
    case 'multiselect': {
      const values = Array.isArray(value) ? value.map((item) => String(item)) : [];
      if (values.length === 0) return { ok: true, value: undefined };
      const allowed = new Set(dealCustomFieldOptions(field).map((option) => option.value));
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
 * Собирает `customFields` для POST/PATCH /deals.
 *
 * При создании отсутствующее обязательное поле — ошибка. При редактировании
 * проверяются только изменённые/заполненные поля: новое обязательное поле,
 * которого в сделке не было, не блокирует несвязанное сохранение (как backend).
 */
export function buildDealCustomFieldPayload(
  fields: DealCustomField[],
  formValues: Record<string, unknown>,
  initialValues: Record<string, unknown> | null | undefined,
  mode: 'create' | 'edit',
): CustomFieldPayloadResult {
  const payload: Record<string, unknown> = {};
  const errors: Record<string, string> = {};

  for (const field of fields) {
    const conversion = dealCustomFieldFormValueToApi(field, formValues[field.code]);
    if (!conversion.ok) {
      errors[field.code] = conversion.error;
      continue;
    }

    const initialValue = initialValues?.[field.code];
    const initialEmpty = isDealCustomFieldApiValueEmpty(field, initialValue);

    if (conversion.value === undefined) {
      if (field.isRequired && (mode === 'create' || !initialEmpty)) {
        errors[field.code] = REQUIRED_MESSAGE;
        continue;
      }
      if (mode === 'edit' && !initialEmpty) {
        payload[field.code] = null;
      } else if (
        mode === 'create' &&
        !isDealCustomFieldApiValueEmpty(field, field.defaultValue)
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

/** `error_data` без customFields-путей — для остальных полей формы сделки. */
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

export interface DealCustomFieldFormatContext {
  currency?: string;
  resolveReference?: (
    target: DealCustomFieldReferenceTarget,
    id: number,
  ) => string | null;
}

/** Человекочитаемое значение для карточки/сайдбара; `null` — пусто. */
export function formatDealCustomFieldValue(
  field: DealCustomField,
  value: DealCustomFieldValue | unknown,
  context: DealCustomFieldFormatContext = {},
): string | null {
  if (isDealCustomFieldApiValueEmpty(field, value)) return null;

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
      return dealCustomFieldOptions(field).find((option) => option.value === raw)?.label ?? raw;
    }
    case 'multiselect': {
      if (!Array.isArray(value)) return String(value);
      return value
        .map((item) => {
          const raw = String(item);
          return dealCustomFieldOptions(field).find((option) => option.value === raw)?.label ?? raw;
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
export function dealCustomFieldReferenceTargetLabel(
  target: DealCustomFieldReferenceTarget | null,
): string {
  return target ? DEAL_CUSTOM_FIELD_REFERENCE_TARGET_LABELS[target] : 'Не выбрана';
}
