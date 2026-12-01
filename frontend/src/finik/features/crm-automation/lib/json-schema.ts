/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AutomationJsonSchema } from '../../../entities/crm-automation';

/**
 * Минимальный JSON Schema-валидатор для `paramsSchema` действий.
 *
 * AJV не используется намеренно: он компилирует схемы через `new Function`,
 * а production-CSP проекта запрещает `unsafe-eval`. Поддерживается ровно тот
 * набор ключей, который отдаёт backend (`type`, `properties`, `required`,
 * `additionalProperties`, `items`, `enum`, `minimum/maximum`,
 * `minLength/maxLength`). Пути ошибок — в стиле AJV (`instancePath`), но с
 * точками: `actions.0.params.url`.
 */

export interface JsonSchemaError {
  path: string;
  message: string;
}

const UNSUPPORTED_KEYS = ['$ref', 'oneOf', 'anyOf', 'allOf', 'not', 'if', 'then', 'else', 'pattern', 'format'];

export function schemaHasUnsupported(schema: AutomationJsonSchema | undefined): boolean {
  if (!schema) return false;
  if (UNSUPPORTED_KEYS.some((key) => schema[key] !== undefined)) return true;
  for (const child of Object.values(schema.properties ?? {})) {
    if (schemaHasUnsupported(child)) return true;
  }
  if (schema.items && schemaHasUnsupported(schema.items)) return true;
  if (schema.additionalProperties && typeof schema.additionalProperties === 'object') {
    return schemaHasUnsupported(schema.additionalProperties);
  }
  return false;
}

function joinPath(path: string, key: string | number): string {
  return path === '' ? String(key) : `${path}.${key}`;
}

function typeMatches(type: string, value: unknown): boolean {
  switch (type) {
    case 'null':
      return value === null;
    case 'string':
      return typeof value === 'string';
    case 'number':
      return typeof value === 'number' && Number.isFinite(value);
    case 'integer':
      return typeof value === 'number' && Number.isInteger(value);
    case 'boolean':
      return typeof value === 'boolean';
    case 'array':
      return Array.isArray(value);
    case 'object':
      return value !== null && typeof value === 'object' && !Array.isArray(value);
    default:
      return true;
  }
}

function expectedTypes(schema: AutomationJsonSchema): string[] {
  if (Array.isArray(schema.type)) return schema.type;
  if (typeof schema.type === 'string') return [schema.type];
  return [];
}

function typeMessage(types: string[]): string {
  const labels: Record<string, string> = {
    string: 'строкой',
    number: 'числом',
    integer: 'целым числом',
    boolean: 'логическим значением',
    array: 'массивом',
    object: 'объектом',
    null: 'null',
  };
  return `Значение должно быть ${types.map((type) => labels[type] ?? type).join(' или ')}.`;
}

function sameValue(left: unknown, right: unknown): boolean {
  if (Object.is(left, right)) return true;
  if (typeof left === 'object' && typeof right === 'object') {
    try {
      return JSON.stringify(left) === JSON.stringify(right);
    } catch {
      return false;
    }
  }
  return false;
}

export function validateJsonSchema(
  schema: AutomationJsonSchema | undefined,
  value: unknown,
  path = '',
): JsonSchemaError[] {
  if (!schema) return [];
  const errors: JsonSchemaError[] = [];
  const types = expectedTypes(schema);

  if (types.length > 0 && !types.some((type) => typeMatches(type, value))) {
    errors.push({ path, message: typeMessage(types) });
    return errors;
  }

  if (value === null || value === undefined) return errors;

  if (Array.isArray(schema.enum) && !schema.enum.some((item) => sameValue(item, value))) {
    errors.push({
      path,
      message: `Допустимые значения: ${schema.enum.map((item) => String(item)).join(', ')}.`,
    });
  }

  if (typeof value === 'string') {
    if (schema.minLength !== undefined && value.length < schema.minLength) {
      errors.push({ path, message: `Минимальная длина — ${schema.minLength}.` });
    }
    if (schema.maxLength !== undefined && value.length > schema.maxLength) {
      errors.push({ path, message: `Максимальная длина — ${schema.maxLength}.` });
    }
  }

  if (typeof value === 'number') {
    if (schema.minimum !== undefined && value < schema.minimum) {
      errors.push({ path, message: `Минимальное значение — ${schema.minimum}.` });
    }
    if (schema.maximum !== undefined && value > schema.maximum) {
      errors.push({ path, message: `Максимальное значение — ${schema.maximum}.` });
    }
  }

  if (Array.isArray(value)) {
    if (schema.items) {
      value.forEach((item, index) => {
        errors.push(...validateJsonSchema(schema.items, item, joinPath(path, index)));
      });
    }
    return errors;
  }

  if (value !== null && typeof value === 'object') {
    const record = value as Record<string, unknown>;
    for (const required of schema.required ?? []) {
      if (!Object.prototype.hasOwnProperty.call(record, required)) {
        errors.push({ path: joinPath(path, required), message: 'Обязательное поле.' });
      }
    }

    const properties = schema.properties ?? {};
    for (const [key, childSchema] of Object.entries(properties)) {
      if (!Object.prototype.hasOwnProperty.call(record, key)) continue;
      errors.push(...validateJsonSchema(childSchema, record[key], joinPath(path, key)));
    }

    if (schema.additionalProperties === false) {
      for (const key of Object.keys(record)) {
        if (!Object.prototype.hasOwnProperty.call(properties, key)) {
          errors.push({ path: joinPath(path, key), message: 'Лишнее поле.' });
        }
      }
    } else if (schema.additionalProperties && typeof schema.additionalProperties === 'object') {
      for (const key of Object.keys(record)) {
        if (Object.prototype.hasOwnProperty.call(properties, key)) continue;
        errors.push(
          ...validateJsonSchema(schema.additionalProperties, record[key], joinPath(path, key)),
        );
      }
    }
  }

  return errors;
}

/** Схема поддерживается визуальным редактором (а не JSON-фолбэком). */
export function isSchemaSupported(schema: AutomationJsonSchema | undefined): boolean {
  if (!schema) return true;
  if (schemaHasUnsupported(schema)) return false;
  if (schema.type === undefined) return true;
  const types = Array.isArray(schema.type) ? schema.type : [schema.type];
  return types.every((type) =>
    ['string', 'number', 'integer', 'boolean', 'array', 'object', 'null'].includes(type),
  );
}
