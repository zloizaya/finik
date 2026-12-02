/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
  type AutomationAction,
  type AutomationEntityCode,
  type AutomationMeta,
} from '../../../entities/crm-automation';
import { actionSchemaFields, actionTypeByCode, isWritableSetField, setFieldDefinition } from './action-schema';
import {
  type ConditionValidationContext,
  type ConditionValidationError,
  conditionsToEditor,
  validateConditions,
} from './conditions';
import { validateJsonSchema } from './json-schema';

export const MAX_BRANCH_DEPTH = 5;

export interface ActionValidationContext extends ConditionValidationContext {
  meta: AutomationMeta | undefined;
  entity: AutomationEntityCode;
  /** id редактируемого правила — нельзя запускать само себя. */
  currentRuleId?: number | null;
}

function dateParamError(
  params: Record<string, unknown>,
  key: string,
  path: string,
): ConditionValidationError | null {
  const value = params[key];
  if (value === undefined || value === null || value === '') return null;
  if (typeof value !== 'string' || Number.isNaN(Date.parse(value))) {
    return { path: `${path}.${key}`, message: 'Укажите корректную дату/время.' };
  }
  return null;
}

function isPrivateHost(hostname: string): boolean {
  const host = hostname.toLowerCase();
  if (host === 'localhost' || host.endsWith('.localhost')) return true;
  if (host === '::1' || host === '[::1]') return true;
  if (/^127\./.test(host) || /^10\./.test(host) || /^169\.254\./.test(host)) return true;
  if (/^192\.168\./.test(host)) return true;
  const match = /^172\.(\d{1,3})\./.exec(host);
  if (match) {
    const second = Number(match[1]);
    if (second >= 16 && second <= 31) return true;
  }
  return false;
}

function validateHttpUrl(
  params: Record<string, unknown>,
  type: string,
  path: string,
): ConditionValidationError[] {
  const url = params.url;
  if (type === 'call_webhook' && (url === undefined || url === null || url === '') && !params.preset) {
    return [{ path: `${path}.url`, message: 'Укажите URL или предустановку.' }];
  }
  if (typeof url !== 'string' || url === '' || url.includes('{')) return [];

  let parsed: URL;
  try {
    parsed = new URL(url);
  } catch {
    return [{ path: `${path}.url`, message: 'Некорректный URL.' }];
  }
  if (parsed.protocol !== 'https:') {
    return [{ path: `${path}.url`, message: 'Разрешены только HTTPS-адреса.' }];
  }
  if (isPrivateHost(parsed.hostname)) {
    return [{ path: `${path}.url`, message: 'Приватные и локальные адреса запрещены.' }];
  }
  return [];
}

function validateSetField(
  context: ActionValidationContext,
  params: Record<string, unknown>,
  path: string,
): ConditionValidationError[] {
  const field = typeof params.field === 'string' ? params.field : '';
  if (field === '') return [{ path: `${path}.field`, message: 'Выберите поле.' }];
  if (!isWritableSetField(context.meta, context.entity, field)) {
    return [{ path: `${path}.field`, message: 'Поле недоступно для изменения.' }];
  }

  const definition = setFieldDefinition(context.meta, context.entity, params);
  if (!definition || !Object.prototype.hasOwnProperty.call(params, 'value')) return [];

  const value = params.value;
  if (value === null) return [];

  const errors: ConditionValidationError[] = [];
  if (definition.type === 'money' || definition.type === 'integer') {
    if (typeof value !== 'number' || !Number.isInteger(value)) {
      errors.push({ path: `${path}.value`, message: 'Значение должно быть целым числом копеек.' });
    }
  } else if (definition.type === 'number' && typeof value !== 'number') {
    errors.push({ path: `${path}.value`, message: 'Значение должно быть числом.' });
  } else if (definition.type === 'boolean' && typeof value !== 'boolean') {
    errors.push({ path: `${path}.value`, message: 'Значение должно быть логическим.' });
  } else if (definition.type === 'reference') {
    if (typeof value !== 'number' || !Number.isInteger(value) || value <= 0) {
      errors.push({ path: `${path}.value`, message: 'Значение должно быть положительным ID.' });
    }
  } else if (definition.type === 'array') {
    if (!Array.isArray(value) || value.some((item) => typeof item !== 'string')) {
      errors.push({ path: `${path}.value`, message: 'Значение должно быть массивом строк.' });
    } else {
      const allowed =
        definition.options?.map((option) => option.value) ?? definition.enumValues;
      if (allowed !== null && allowed !== undefined) {
        const invalid = value.find((item) => !allowed.includes(item));
        if (invalid !== undefined) {
          errors.push({
            path: `${path}.value`,
            message: `Допустимые значения: ${allowed.join(', ')}.`,
          });
        }
      }
    }
  } else if (definition.type === 'enum' && definition.enumValues !== null) {
    if (!definition.enumValues.includes(String(value))) {
      errors.push({
        path: `${path}.value`,
        message: `Допустимые значения: ${definition.enumValues.join(', ')}.`,
      });
    }
  }

  if (context.entity === 'invoice' && field === 'status' && !['sent', 'cancelled'].includes(String(value))) {
    errors.push({ path: `${path}.value`, message: 'Статус счёта: только sent или cancelled.' });
  }
  if (
    context.entity === 'scheduled_payment' &&
    field === 'status' &&
    value !== 'cancelled'
  ) {
    errors.push({ path: `${path}.value`, message: 'Статус платежа: только cancelled.' });
  }

  return errors;
}

function rewriteConditionPath(path: string, prefix: string): string {
  if (path.startsWith('conditions')) {
    return `${prefix}${path.slice('conditions'.length)}`;
  }
  return `${prefix}.${path}`;
}

function validateBranch(
  context: ActionValidationContext,
  params: Record<string, unknown>,
  path: string,
  branchDepth: number,
): ConditionValidationError[] {
  if (branchDepth >= MAX_BRANCH_DEPTH) {
    return [{ path, message: `Глубина ветвлений не должна превышать ${MAX_BRANCH_DEPTH}.` }];
  }

  const errors: ConditionValidationError[] = [];
  const rawCondition = params.if;
  if (rawCondition !== undefined && rawCondition !== null && typeof rawCondition !== 'object') {
    errors.push({ path: `${path}.if`, message: 'Условия должны быть массивом или группой.' });
  } else {
    const conditionGroup = conditionsToEditor(
      rawCondition === undefined || rawCondition === null
        ? []
        : (rawCondition as Parameters<typeof conditionsToEditor>[0]),
    );
    errors.push(
      ...validateConditions(conditionGroup, context).map((error) => ({
        path: rewriteConditionPath(error.path, `${path}.if`),
        message: error.message,
      })),
    );
  }

  let hasActions = false;
  for (const key of ['then', 'else'] as const) {
    const nested = params[key];
    if (nested === undefined || nested === null) continue;
    if (!Array.isArray(nested)) {
      errors.push({ path: `${path}.${key}`, message: 'Список действий должен быть массивом.' });
      continue;
    }
    if (nested.length > 0) hasActions = true;
    errors.push(
      ...validateActionList(
        context,
        nested as AutomationAction[],
        `${path}.${key}`,
        branchDepth + 1,
      ),
    );
  }

  if (!hasActions) {
    errors.push({ path: `${path}.then`, message: 'Добавьте действие хотя бы в одну ветку.' });
  }

  return errors;
}

function validateActionParams(
  context: ActionValidationContext,
  action: AutomationAction,
  path: string,
  branchDepth: number,
): ConditionValidationError[] {
  const actionType = actionTypeByCode(context.meta, action.type);
  if (!actionType) {
    return [{ path: `${path}.type`, message: `Неизвестный тип действия «${action.type}».` }];
  }

  const params = action.params ?? {};
  const errors: ConditionValidationError[] = validateJsonSchema(
    actionType.paramsSchema,
    params,
    `${path}.params`,
  );

  switch (action.type) {
    case 'delay': {
      const total =
        Number(params.minutes ?? 0) + Number(params.hours ?? 0) + Number(params.days ?? 0);
      if (!Number.isFinite(total) || total <= 0) {
        errors.push({
          path: `${path}.params`,
          message: 'Задержка должна быть положительной (минуты, часы или дни).',
        });
      }
      break;
    }
    case 'branch':
      errors.push(...validateBranch(context, params, `${path}.params`, branchDepth));
      break;
    case 'run_rule': {
      const ruleId = Number(params.ruleId);
      if (!Number.isInteger(ruleId) || ruleId < 1) {
        errors.push({ path: `${path}.params.ruleId`, message: 'Выберите правило.' });
      } else if (context.currentRuleId != null && ruleId === context.currentRuleId) {
        errors.push({
          path: `${path}.params.ruleId`,
          message: 'Правило не может запускать само себя.',
        });
      }
      break;
    }
    case 'set_field':
      errors.push(...validateSetField(context, params, `${path}.params`));
      break;
    case 'http_request':
    case 'call_webhook':
      errors.push(...validateHttpUrl(params, action.type, `${path}.params`));
      break;
    case 'attach_file': {
      const url = params.url;
      const attachmentId = params.attachmentId;
      if ((url === undefined || url === null || url === '') && !attachmentId) {
        errors.push({ path: `${path}.params`, message: 'Укажите URL или вложение.' });
      } else if (typeof url === 'string' && url !== '' && !url.startsWith('{')) {
        errors.push(...validateHttpUrl(params, action.type, `${path}.params`));
      }
      break;
    }
    case 'create_invoice': {
      const mode = params.amountMode ?? (params.percent !== undefined ? 'percent' : 'fixed');
      if (mode === 'percent' && params.percent === undefined) {
        errors.push({ path: `${path}.params.percent`, message: 'Укажите процент.' });
      }
      break;
    }
    case 'create_payment_request':
    case 'create_scheduled_payment':
    case 'create_document': {
      const key = action.type === 'create_document' ? 'issuedAt' : 'dueDate';
      const error = dateParamError(params, key, `${path}.params`);
      if (error) errors.push(error);
      break;
    }
    default:
      break;
  }

  // Схема может не содержать required для полей, которые backend проверяет
  // отдельно (URL/дата/процент) — дубликаты схлопываем по пути и тексту.
  const unique = new Map<string, ConditionValidationError>();
  for (const error of errors) {
    unique.set(`${error.path}\u0000${error.message}`, error);
  }
  return [...unique.values()];
}

function validateActionList(
  context: ActionValidationContext,
  actions: AutomationAction[],
  path: string,
  branchDepth: number,
): ConditionValidationError[] {
  const errors: ConditionValidationError[] = [];
  if (!Array.isArray(actions)) {
    return [{ path, message: 'Действия должны быть массивом.' }];
  }

  actions.forEach((action, index) => {
    const actionPath = `${path}.${index}`;
    if (!action || typeof action !== 'object' || Array.isArray(action)) {
      errors.push({ path: actionPath, message: 'Действие должно быть объектом.' });
      return;
    }
    if (typeof action.type !== 'string' || action.type.trim() === '') {
      errors.push({ path: `${actionPath}.type`, message: 'Выберите тип действия.' });
      return;
    }
    if (!action.params || typeof action.params !== 'object' || Array.isArray(action.params)) {
      errors.push({ path: `${actionPath}.params`, message: 'Параметры должны быть объектом.' });
      return;
    }
    errors.push(...validateActionParams(context, action, actionPath, branchDepth));
  });

  return errors;
}

/** Валидация действий правила (включая вложенные branch). */
export function validateActions(
  actions: AutomationAction[],
  context: ActionValidationContext,
): ConditionValidationError[] {
  return validateActionList(context, actions, 'actions', 0);
}

/** Карта path → сообщение для подсветки полей. */
export function validationErrorMap(
  errors: readonly ConditionValidationError[],
): Map<string, string> {
  const map = new Map<string, string>();
  for (const error of errors) {
    if (!map.has(error.path)) map.set(error.path, error.message);
  }
  return map;
}

/** Первое сообщение для точного пути или его префикса. */
export function errorAt(
  errors: ReadonlyMap<string, string>,
  path: string,
): string | undefined {
  const exact = errors.get(path);
  if (exact) return exact;
  for (const [key, message] of errors) {
    if (key.startsWith(`${path}.`)) return message;
  }
  return undefined;
}

/** Проверка схемы действия: поля с неподдерживаемым типом уходят в JSON. */
export function actionNeedsJsonFallback(
  meta: AutomationMeta | undefined,
  type: string,
): boolean {
  const actionType = actionTypeByCode(meta, type);
  return actionType !== undefined && actionSchemaFields(actionType) === null;
}
