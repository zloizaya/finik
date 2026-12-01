/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
  type AutomationAction,
  type AutomationActionType,
  type AutomationEntityCode,
  type AutomationFieldMeta,
  type AutomationJsonSchema,
  type AutomationMeta,
} from '../../../entities/crm-automation';
import { isSchemaSupported } from './json-schema';

export type ActionFieldKind =
  | 'string'
  | 'text'
  | 'integer'
  | 'number'
  | 'money'
  | 'boolean'
  | 'enum'
  | 'date'
  | 'datetime'
  | 'reference'
  | 'json';

export interface ActionSchemaField {
  key: string;
  label: string;
  description: string | null;
  kind: ActionFieldKind;
  required: boolean;
  nullable: boolean;
  enumValues: unknown[] | null;
  schema: AutomationJsonSchema;
}

const FIELD_LABELS: Record<string, string> = {
  field: 'Поле',
  value: 'Значение',
  stageId: 'Этап',
  pipelineId: 'Воронка',
  userId: 'Пользователь',
  title: 'Название',
  description: 'Описание',
  dueAt: 'Срок',
  assigneeId: 'Исполнитель',
  priority: 'Приоритет',
  text: 'Текст',
  recipientUserId: 'Получатель',
  role: 'Роль',
  channel: 'Канал',
  templateKey: 'Шаблон',
  subject: 'Тема',
  body: 'Текст',
  template: 'Шаблон',
  to: 'Получатель',
  bodyTemplate: 'Шаблон тела',
  attachInvoicePdf: 'Приложить PDF счёта',
  kind: 'Тип',
  amountMode: 'Режим суммы',
  amount: 'Сумма',
  percent: 'Процент',
  dueDays: 'Срок оплаты, дней',
  currency: 'Валюта',
  counterpartyId: 'Контрагент',
  dueDate: 'Дата оплаты',
  projectId: 'Проект',
  budgetId: 'Бюджет',
  walletId: 'Кошелёк',
  categoryId: 'Категория',
  direction: 'Направление',
  contractId: 'Договор',
  invoiceId: 'Счёт',
  url: 'URL',
  method: 'HTTP-метод',
  headers: 'Заголовки',
  minutes: 'Минуты',
  hours: 'Часы',
  days: 'Дни',
  ruleId: 'Правило',
  fields: 'Поля контрагента',
  attachmentId: 'Вложение',
  fileName: 'Имя файла',
  preset: 'Предустановка',
  sourceEntityType: 'Тип источника',
  sourceEntityId: 'ID источника',
  templateId: 'Шаблон документа',
  issuedAt: 'Дата документа',
  if: 'Условие',
  then: 'Тогда',
  else: 'Иначе',
};

const TEXT_KEYS = new Set(['description', 'text', 'body', 'bodyTemplate', 'template', 'subject']);
const DATE_KEYS = new Set(['dueDate', 'issuedAt', 'date']);
const DATETIME_KEYS = new Set(['dueAt', 'createdAt', 'updatedAt']);
const REFERENCE_SUFFIX = /(Id|Ids)$/;

const ENUM_LABELS: Record<string, Record<string, string>> = {
  channel: {
    in_app: 'В приложении',
    email: 'Email',
    telegram: 'Telegram',
    webhook: 'Webhook',
  },
  priority: {
    low: 'Низкий',
    normal: 'Обычный',
    high: 'Высокий',
    urgent: 'Срочный',
  },
  method: {
    GET: 'GET',
    POST: 'POST',
    PUT: 'PUT',
    PATCH: 'PATCH',
    DELETE: 'DELETE',
    HEAD: 'HEAD',
  },
  kind: {
    receivable: 'Дебиторский',
    payable: 'Кредиторский',
    sale: 'На продажу',
    upd: 'УПД',
    torg12: 'ТОРГ-12',
    ttn: 'ТТН',
    act: 'Акт',
    invoice: 'Счёт',
    contract: 'Договор',
    other: 'Другое',
  },
  amountMode: {
    fixed: 'Фиксированная сумма',
    percent: 'Процент от суммы',
  },
  direction: {
    in: 'Поступление',
    out: 'Списание',
  },
};

export function humanizeParamKey(key: string): string {
  const spaced = key
    .replace(/([a-z0-9])([A-Z])/g, '$1 $2')
    .replace(/[_-]+/g, ' ')
    .toLowerCase();
  return spaced.charAt(0).toUpperCase() + spaced.slice(1);
}

export function actionParamLabel(key: string): string {
  return FIELD_LABELS[key] ?? humanizeParamKey(key);
}

export function actionEnumOptionLabel(key: string, value: unknown): string {
  const code = String(value);
  return ENUM_LABELS[key]?.[code] ?? code;
}

function fieldKind(key: string, schema: AutomationJsonSchema): ActionFieldKind {
  const types = Array.isArray(schema.type) ? schema.type : schema.type ? [schema.type] : [];
  const base = types.find((type) => type !== 'null') ?? 'string';

  if (schema.enum) return 'enum';
  if (base === 'boolean') return 'boolean';
  if (base === 'integer') return key === 'amount' ? 'money' : 'integer';
  if (base === 'number') return 'number';
  if (base === 'array' || base === 'object') return 'json';
  if (base === 'string') {
    if (DATE_KEYS.has(key)) return 'date';
    if (DATETIME_KEYS.has(key)) return 'datetime';
    if (TEXT_KEYS.has(key)) return 'text';
    if (REFERENCE_SUFFIX.test(key)) return 'reference';
    return 'string';
  }
  return 'string';
}

/**
 * Поля формы действия по `paramsSchema`. `null` — схема содержит
 * неподдерживаемые конструкции, нужен JSON-редактор целиком.
 */
export function actionSchemaFields(
  actionType: AutomationActionType | undefined,
  schema: AutomationJsonSchema | undefined = actionType?.paramsSchema,
): ActionSchemaField[] | null {
  if (!schema) return [];
  if (!isSchemaSupported(schema)) return null;
  if (schema.type !== undefined) {
    const types = Array.isArray(schema.type) ? schema.type : [schema.type];
    const base = types.find((type) => type !== 'null');
    if (base !== undefined && base !== 'object') return null;
  }

  const properties = schema.properties ?? {};
  const required = new Set(schema.required ?? []);

  return Object.entries(properties).map(([key, child]) => {
    const types = Array.isArray(child.type) ? child.type : child.type ? [child.type] : [];
    return {
      key,
      label: actionParamLabel(key),
      description: typeof child.description === 'string' ? child.description : null,
      kind: fieldKind(key, child),
      required: required.has(key),
      nullable: types.includes('null'),
      enumValues: Array.isArray(child.enum) ? child.enum : null,
      schema: child,
    };
  });
}

export function actionTypeByCode(
  meta: AutomationMeta | undefined,
  code: string,
): AutomationActionType | undefined {
  return meta?.actions.find((action) => action.code === code);
}

/** Поле сущности для `set_field`: денежное значение вводится в рублях. */
export function setFieldDefinition(
  meta: AutomationMeta | undefined,
  entity: AutomationEntityCode,
  params: Record<string, unknown>,
): AutomationFieldMeta | null {
  const field = typeof params.field === 'string' ? params.field : '';
  return meta?.fields[entity]?.[field] ?? null;
}

const READONLY_FIELDS = new Set([
  'id',
  'createdAt',
  'updatedAt',
  'paidAmount',
  'outstanding',
  'closedAt',
  'daysLeft',
  'expiring',
  'overdue',
  'kind',
]);

export function setFieldOptions(
  meta: AutomationMeta | undefined,
  entity: AutomationEntityCode,
): AutomationFieldMeta[] {
  return Object.values(meta?.fields[entity] ?? {}).filter(
    (field) => !READONLY_FIELDS.has(field.name) && !field.name.startsWith('custom.'),
  );
}

/** Действие `set_field` меняет только разрешённые поля сущности. */
export function isWritableSetField(
  meta: AutomationMeta | undefined,
  entity: AutomationEntityCode,
  field: string,
): boolean {
  if (READONLY_FIELDS.has(field)) return false;
  if (field.startsWith('custom.')) return false;
  if (entity === 'deal' && field === 'status') return false;
  return Boolean(meta?.fields[entity]?.[field]);
}

/** Инициализация params при добавлении действия. */
export function defaultActionParams(
  actionType: AutomationActionType | undefined,
  meta: AutomationMeta | undefined,
  entity: AutomationEntityCode,
): Record<string, unknown> {
  if (!actionType) return {};
  const params: Record<string, unknown> = {};

  if (actionType.code === 'set_field') {
    const first = setFieldOptions(meta, entity)[0];
    if (first) params.field = first.name;
    return params;
  }

  if (actionType.code === 'delay') {
    return { minutes: 15 };
  }

  if (actionType.code === 'branch') {
    return { if: [], then: [], else: [] };
  }

  if (actionType.code === 'run_rule') {
    return {};
  }

  const fields = actionSchemaFields(actionType);
  for (const field of fields ?? []) {
    if (field.required && field.kind === 'enum' && field.enumValues && field.enumValues.length > 0) {
      params[field.key] = field.enumValues[0];
    }
  }

  return params;
}

export function actionHasParams(action: AutomationAction): boolean {
  return Object.keys(action.params).length > 0;
}
