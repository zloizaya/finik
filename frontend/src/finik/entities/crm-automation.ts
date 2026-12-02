/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * CRM Automation: типы правил «когда → если → тогда», метаданных
 * конструктора, журнала срабатываний и webhook-доставок.
 *
 * Контракт намеренно слабо типизирован по кодам сущностей/событий/действий:
 * `GET /crm/automation/meta` — источник истины, новые значения должны
 * появляться в конструкторе без релиза фронтенда.
 */

export type AutomationEntityCode = string;
export type AutomationEventCode = string;

export type AutomationOperatorCode =
  | 'eq'
  | 'neq'
  | 'gt'
  | 'gte'
  | 'lt'
  | 'lte'
  | 'in'
  | 'not_in'
  | 'contains'
  | 'not_contains'
  | 'starts_with'
  | 'ends_with'
  | 'is_null'
  | 'is_not_null'
  | 'between'
  | 'changed_from'
  | 'changed_to'
  | 'field_ref';

export type AutomationFieldType =
  | 'string'
  | 'text'
  | 'integer'
  | 'money'
  | 'number'
  | 'boolean'
  | 'date'
  | 'datetime'
  | 'enum'
  | 'reference'
  | string;

/** Минимальное описание JSON Schema, которое отдаёт backend. */
export interface AutomationJsonSchema {
  type?: string | string[];
  properties?: Record<string, AutomationJsonSchema>;
  required?: string[];
  additionalProperties?: boolean | AutomationJsonSchema;
  items?: AutomationJsonSchema;
  enum?: unknown[];
  minimum?: number;
  maximum?: number;
  minLength?: number;
  maxLength?: number;
  description?: string;
  [key: string]: unknown;
}

export interface AutomationFieldMeta {
  name: string;
  label: string;
  type: AutomationFieldType;
  operators: AutomationOperatorCode[];
  nullable: boolean;
  enumValues: string[] | null;
  /** Подписи опций select/multiselect; null для системных enum без options. */
  options: Array<{ value: string; label: string }> | null;
  /** Цель reference (`user`, `counterparty`, …) для подсказок. */
  referenceTarget: string | null;
}

export interface AutomationEventMeta {
  code: AutomationEventCode;
  label: string;
}

export interface AutomationEntityMeta {
  code: AutomationEntityCode;
  label: string;
  events: AutomationEventMeta[];
}

export interface AutomationActionType {
  code: string;
  label: string;
  paramsSchema: AutomationJsonSchema;
  isEnabled: boolean;
}

export interface AutomationMeta {
  entities: AutomationEntityMeta[];
  scheduleEvents: AutomationEventMeta[];
  operators: AutomationOperatorCode[];
  operatorLabels: Partial<Record<AutomationOperatorCode, string>>;
  fieldTypes: string[];
  fields: Record<AutomationEntityCode, Record<string, AutomationFieldMeta>>;
  customFields: Record<AutomationEntityCode, string[]>;
  supportsCustomFields: boolean;
  actions: AutomationActionType[];
}

export interface AutomationConditionLeaf {
  field: string;
  operator: AutomationOperatorCode;
  value?: unknown;
}

export interface AutomationConditionGroup {
  logic: 'and' | 'or';
  conditions: AutomationConditionNode[];
}

export type AutomationConditionNode = AutomationConditionLeaf | AutomationConditionGroup;
export type AutomationConditions = AutomationConditionNode[] | AutomationConditionGroup;

export interface AutomationAction {
  type: string;
  params: Record<string, unknown>;
}

export interface AutomationRule {
  id: number;
  name: string;
  description: string | null;
  entity: AutomationEntityCode;
  event: AutomationEventCode;
  conditions: AutomationConditions;
  actions: AutomationAction[];
  isActive: boolean;
  priority: number;
  stopOnMatch: boolean;
  runOnce: boolean;
  legalEntityId: number | null;
  createdByUserId: number | null;
  version: number;
  targetFilter: AutomationConditions | null;
  createdAt: string;
  updatedAt: string | null;
  deletedAt: string | null;
}

export interface AutomationRulePayload {
  name: string;
  description?: string | null;
  entity: AutomationEntityCode;
  event: AutomationEventCode;
  conditions: AutomationConditions;
  actions: AutomationAction[];
  isActive?: boolean;
  priority?: number;
  stopOnMatch?: boolean;
  runOnce?: boolean;
  legalEntityId?: number | null;
  targetFilter?: AutomationConditions | null;
  version?: number;
}

export interface AutomationRuleFilters {
  entity?: AutomationEntityCode | null;
  event?: AutomationEventCode | null;
  isActive?: boolean | null;
  search?: string;
  legalEntityId?: number | null;
  page?: number;
  perPage?: number;
}

export interface AutomationDraft {
  id: number | null;
  payload: Record<string, unknown>;
  legalEntityId: number | null;
  updatedAt: string | null;
}

export interface AutomationTemplate {
  code: string;
  title: string;
  description: string;
  entity: AutomationEntityCode;
  event: AutomationEventCode;
  conditions: AutomationConditions;
  actions: AutomationAction[];
}

export type AutomationLogStatus = 'success' | 'partial' | 'failed' | 'skipped';
export type AutomationTriggerType = 'user' | 'system' | 'schedule';

export interface AutomationActionResult {
  type: string;
  status: 'success' | 'failed' | 'skipped' | string;
  error: string | null;
  durationMs: number;
  output: Record<string, unknown>;
  nested?: AutomationActionResult[];
}

export interface AutomationLog {
  id: number;
  ruleId: number;
  entity: AutomationEntityCode;
  entityId: number;
  event: AutomationEventCode;
  status: AutomationLogStatus;
  matchedConditions: boolean;
  actionsResult: AutomationActionResult[];
  causationChain: number[];
  triggeredByType: AutomationTriggerType;
  triggeredByUserId: number | null;
  jobId: number | null;
  createdAt: string;
}

export interface AutomationLogFilters {
  ruleId?: number | null;
  entity?: AutomationEntityCode | null;
  entityId?: number | null;
  status?: AutomationLogStatus | null;
  from?: string | null;
  to?: string | null;
  page?: number;
  perPage?: number;
}

export interface AutomationWebhookDelivery {
  id: number;
  logId: number;
  url: string;
  method: string;
  requestHeaders: Record<string, unknown>;
  requestBody: string | null;
  responseStatus: number | null;
  responseBody: string | null;
  attempt: number;
  status: 'pending' | 'success' | 'failed' | string;
  error: string | null;
  createdAt: string;
}

export interface AutomationLogDetail extends AutomationLog {
  webhookDeliveries: AutomationWebhookDelivery[];
}

export interface AutomationDryRunAction {
  index: number;
  type: string;
  params: Record<string, unknown>;
  path: string;
  valid: boolean;
  errors: Array<{ path: string; message: string }>;
}

export interface AutomationDryRunResult {
  matched: boolean;
  skippedReason: string | null;
  matchedPaths: string[];
  conditionsValid: boolean;
  conditionsErrors: Array<{ path: string; message: string }>;
  plannedActions: AutomationDryRunAction[];
}

export interface AutomationRunResult {
  jobId: number;
  status: string;
  idempotencyKey: string;
}

export interface AutomationReorderItem {
  id: number;
  priority: number;
}

const EMPTY_META: AutomationMeta = {
  entities: [],
  scheduleEvents: [],
  operators: [],
  operatorLabels: {},
  fieldTypes: [],
  fields: {},
  customFields: {},
  supportsCustomFields: false,
  actions: [],
};

function asRecord(value: unknown): Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value)
    ? (value as Record<string, unknown>)
    : {};
}

function asArray<T = unknown>(value: unknown): T[] {
  return Array.isArray(value) ? (value as T[]) : [];
}

function asString(value: unknown, fallback = ''): string {
  return typeof value === 'string' ? value : fallback;
}

function asNullableString(value: unknown): string | null {
  return typeof value === 'string' && value !== '' ? value : null;
}

function asNumber(value: unknown, fallback = 0): number {
  const parsed = typeof value === 'number' ? value : Number(value);
  return Number.isFinite(parsed) ? parsed : fallback;
}

function asNullableNumber(value: unknown): number | null {
  return value === null || value === undefined || value === '' ? null : asNumber(value);
}

function asBoolean(value: unknown, fallback = false): boolean {
  if (typeof value === 'boolean') return value;
  if (value === 1 || value === '1' || value === 'true') return true;
  if (value === 0 || value === '0' || value === 'false') return false;
  return fallback;
}

function conditionNodeFromApi(raw: unknown): AutomationConditionNode | null {
  if (raw === null || typeof raw !== 'object') return null;
  const data = raw as Record<string, unknown>;

  if (!('field' in data) && ('logic' in data || 'conditions' in data || 'items' in data)) {
    return {
      logic: asString(data.logic, 'and').toLowerCase() === 'or' ? 'or' : 'and',
      conditions: asArray(data.conditions ?? data.items)
        .map(conditionNodeFromApi)
        .filter((node): node is AutomationConditionNode => node !== null),
    };
  }

  const field = asString(data.field).trim();
  if (field === '') return null;

  return {
    field,
    operator: asString(data.operator, 'eq') as AutomationOperatorCode,
    ...(Object.prototype.hasOwnProperty.call(data, 'value') ? { value: data.value } : {}),
  };
}

/** Условия из API в массив/группу без потери вложенности. */
export function automationConditionsFromApi(raw: unknown): AutomationConditions {
  if (Array.isArray(raw)) {
    return raw
      .map(conditionNodeFromApi)
      .filter((node): node is AutomationConditionNode => node !== null);
  }

  if (raw !== null && typeof raw === 'object') {
    const record = raw as Record<string, unknown>;
    if ('field' in record) {
      const leaf = conditionNodeFromApi(record);
      return leaf === null ? [] : [leaf];
    }

    if ('logic' in record || 'conditions' in record || 'items' in record) {
      const group = conditionNodeFromApi(record);
      if (group === null) return [];
      return 'logic' in group ? group : [group];
    }

    // Плоский фильтр `{field: value}` — как в ConditionEngine::normalize.
    return Object.entries(record)
      .filter(([field]) => field !== '')
      .map(([field, value]) => ({ field, operator: 'eq' as const, value }));
  }

  return [];
}

function actionFromApi(raw: unknown): AutomationAction | null {
  if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) return null;
  const data = raw as Record<string, unknown>;
  const type = asString(data.type).trim();
  if (type === '') return null;

  return {
    type,
    params: asRecord(data.params),
  };
}

export function automationActionsFromApi(raw: unknown): AutomationAction[] {
  return asArray(raw)
    .map(actionFromApi)
    .filter((action): action is AutomationAction => action !== null);
}

export function automationMetaFromApi(raw: Record<string, unknown>): AutomationMeta {
  if (!raw || typeof raw !== 'object') return { ...EMPTY_META };

  const fields: Record<string, Record<string, AutomationFieldMeta>> = {};
  for (const [entity, entityFields] of Object.entries(asRecord(raw.fields))) {
    const mapped: Record<string, AutomationFieldMeta> = {};
    for (const [name, value] of Object.entries(asRecord(entityFields))) {
      const field = asRecord(value);
      mapped[name] = {
        name: asString(field.name, name),
        label: asString(field.label, name),
        type: asString(field.type, 'string'),
        operators: asArray<string>(field.operators) as AutomationOperatorCode[],
        nullable: asBoolean(field.nullable, true),
        enumValues: Array.isArray(field.enumValues)
          ? field.enumValues.map((item) => String(item))
          : null,
        options: Array.isArray(field.options)
          ? field.options
              .map((option) => {
                if (option === null || typeof option !== 'object') return null;
                const data = option as Record<string, unknown>;
                const value = typeof data.value === 'string' ? data.value : String(data.value ?? '');
                if (value === '') return null;
                return {
                  value,
                  label:
                    typeof data.label === 'string' && data.label !== ''
                      ? data.label
                      : value,
                };
              })
              .filter(
                (option): option is { value: string; label: string } => option !== null,
              )
          : null,
        referenceTarget:
          typeof field.referenceTarget === 'string' && field.referenceTarget !== ''
            ? field.referenceTarget
            : null,
      };
    }
    fields[entity] = mapped;
  }

  const customFields: Record<string, string[]> = {};
  for (const [entity, values] of Object.entries(asRecord(raw.customFields))) {
    customFields[entity] = asArray(values).map((value) => String(value));
  }

  const operatorLabels: Partial<Record<AutomationOperatorCode, string>> = {};
  for (const [operator, label] of Object.entries(asRecord(raw.operatorLabels))) {
    operatorLabels[operator as AutomationOperatorCode] = String(label);
  }

  return {
    entities: asArray<Record<string, unknown>>(raw.entities).map((entity) => ({
      code: asString(entity.code),
      label: asString(entity.label, asString(entity.code)),
      events: asArray<Record<string, unknown>>(entity.events).map((event) => ({
        code: asString(event.code),
        label: asString(event.label, asString(event.code)),
      })),
    })),
    scheduleEvents: asArray<Record<string, unknown>>(raw.scheduleEvents).map((event) => ({
      code: asString(event.code),
      label: asString(event.label, asString(event.code)),
    })),
    operators: asArray<string>(raw.operators) as AutomationOperatorCode[],
    operatorLabels,
    fieldTypes: asArray<string>(raw.fieldTypes),
    fields,
    customFields,
    supportsCustomFields: asBoolean(raw.supportsCustomFields),
    actions: asArray<Record<string, unknown>>(raw.actions).map((action) => ({
      code: asString(action.code),
      label: asString(action.label, asString(action.code)),
      paramsSchema: asRecord(action.paramsSchema) as AutomationJsonSchema,
      isEnabled: asBoolean(action.isEnabled, true),
    })),
  };
}

export function automationRuleFromApi(raw: Record<string, unknown>): AutomationRule {
  return {
    id: asNumber(raw.id),
    name: asString(raw.name),
    description: asNullableString(raw.description),
    entity: asString(raw.entity),
    event: asString(raw.event),
    conditions: automationConditionsFromApi(raw.conditions),
    actions: automationActionsFromApi(raw.actions),
    isActive: asBoolean(raw.isActive, true),
    priority: asNumber(raw.priority, 100),
    stopOnMatch: asBoolean(raw.stopOnMatch),
    runOnce: asBoolean(raw.runOnce),
    legalEntityId: asNullableNumber(raw.legalEntityId),
    createdByUserId: asNullableNumber(raw.createdByUserId),
    version: asNumber(raw.version, 1),
    targetFilter:
      raw.targetFilter === null || raw.targetFilter === undefined
        ? null
        : automationConditionsFromApi(raw.targetFilter),
    createdAt: asString(raw.createdAt),
    updatedAt: asNullableString(raw.updatedAt),
    deletedAt: asNullableString(raw.deletedAt),
  };
}

export function automationDraftFromApi(raw: Record<string, unknown> | null | undefined): AutomationDraft {
  const data = raw ?? {};
  return {
    id: asNullableNumber(data.id),
    payload: asRecord(data.payload),
    legalEntityId: asNullableNumber(data.legalEntityId),
    updatedAt: asNullableString(data.updatedAt),
  };
}

export function automationTemplateFromApi(raw: Record<string, unknown>): AutomationTemplate {
  return {
    code: asString(raw.code),
    title: asString(raw.title, asString(raw.code)),
    description: asString(raw.description),
    entity: asString(raw.entity),
    event: asString(raw.event),
    conditions: automationConditionsFromApi(raw.conditions),
    actions: automationActionsFromApi(raw.actions),
  };
}

function actionResultFromApi(raw: unknown): AutomationActionResult | null {
  if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) return null;
  const data = raw as Record<string, unknown>;
  const nested = Array.isArray(data.nested)
    ? data.nested
        .map(actionResultFromApi)
        .filter((item): item is AutomationActionResult => item !== null)
    : undefined;

  return {
    type: asString(data.type),
    status: asString(data.status, 'failed'),
    error: asNullableString(data.error),
    durationMs: asNumber(data.durationMs),
    output: asRecord(data.output),
    ...(nested ? { nested } : {}),
  };
}

export function automationLogFromApi(raw: Record<string, unknown>): AutomationLog {
  return {
    id: asNumber(raw.id),
    ruleId: asNumber(raw.ruleId),
    entity: asString(raw.entity),
    entityId: asNumber(raw.entityId),
    event: asString(raw.event),
    status: (asString(raw.status, 'skipped') as AutomationLogStatus),
    matchedConditions: asBoolean(raw.matchedConditions),
    actionsResult: asArray(raw.actionsResult)
      .map(actionResultFromApi)
      .filter((item): item is AutomationActionResult => item !== null),
    causationChain: asArray(raw.causationChain).map((item) => asNumber(item)),
    triggeredByType: (asString(raw.triggeredByType, 'system') as AutomationTriggerType),
    triggeredByUserId: asNullableNumber(raw.triggeredByUserId),
    jobId: asNullableNumber(raw.jobId),
    createdAt: asString(raw.createdAt),
  };
}

export function automationWebhookDeliveryFromApi(
  raw: Record<string, unknown>,
): AutomationWebhookDelivery {
  return {
    id: asNumber(raw.id),
    logId: asNumber(raw.logId),
    url: asString(raw.url),
    method: asString(raw.method, 'POST'),
    requestHeaders: asRecord(raw.requestHeaders),
    requestBody: asNullableString(raw.requestBody),
    responseStatus: asNullableNumber(raw.responseStatus),
    responseBody: asNullableString(raw.responseBody),
    attempt: asNumber(raw.attempt, 1),
    status: asString(raw.status, 'pending'),
    error: asNullableString(raw.error),
    createdAt: asString(raw.createdAt),
  };
}

export function automationLogDetailFromApi(raw: Record<string, unknown>): AutomationLogDetail {
  return {
    ...automationLogFromApi(raw),
    webhookDeliveries: asArray<Record<string, unknown>>(raw.webhookDeliveries).map(
      automationWebhookDeliveryFromApi,
    ),
  };
}

export function automationDryRunFromApi(raw: Record<string, unknown>): AutomationDryRunResult {
  return {
    matched: asBoolean(raw.matched),
    skippedReason: asNullableString(raw.skippedReason),
    matchedPaths: asArray(raw.matchedPaths).map((path) => String(path)),
    conditionsValid: asBoolean(raw.conditionsValid, true),
    conditionsErrors: asArray<Record<string, unknown>>(raw.conditionsErrors).map((error) => ({
      path: asString(error.path),
      message: asString(error.message),
    })),
    plannedActions: asArray<Record<string, unknown>>(raw.plannedActions).map((action) => ({
      index: asNumber(action.index),
      type: asString(action.type),
      params: asRecord(action.params),
      path: asString(action.path),
      valid: asBoolean(action.valid, true),
      errors: asArray<Record<string, unknown>>(action.errors).map((error) => ({
        path: asString(error.path),
        message: asString(error.message),
      })),
    })),
  };
}

/** Название сущности по коду; для неизвестных кодов — сам код. */
export function automationEntityLabel(
  meta: AutomationMeta | undefined,
  code: string | null | undefined,
): string {
  if (!code) return '—';
  return meta?.entities.find((entity) => entity.code === code)?.label ?? code;
}

/** Название события по коду (включая периодические). */
export function automationEventLabel(
  meta: AutomationMeta | undefined,
  code: string | null | undefined,
): string {
  if (!code) return '—';
  for (const entity of meta?.entities ?? []) {
    const event = entity.events.find((candidate) => candidate.code === code);
    if (event) return event.label;
  }
  return meta?.scheduleEvents.find((event) => event.code === code)?.label ?? code;
}

export function automationActionLabel(
  meta: AutomationMeta | undefined,
  code: string,
): string {
  return meta?.actions.find((action) => action.code === code)?.label ?? code;
}

/** Все события для селектора: события сущностей + периодические. */
export function automationEventsForEntity(
  meta: AutomationMeta | undefined,
  entity: string | null | undefined,
): AutomationEventMeta[] {
  if (!meta) return [];
  if (!entity) return meta.scheduleEvents;
  return meta.entities.find((item) => item.code === entity)?.events ?? [];
}

export function automationAllEvents(meta: AutomationMeta | undefined): AutomationEventMeta[] {
  if (!meta) return [];
  return [
    ...meta.entities.flatMap((entity) => entity.events),
    ...meta.scheduleEvents,
  ];
}

/** Счётчик листовых условий (группы не считаются). */
export function countAutomationConditions(conditions: AutomationConditions): number {
  const walk = (node: AutomationConditionNode): number =>
    'logic' in node ? node.conditions.reduce((sum, child) => sum + walk(child), 0) : 1;

  if (Array.isArray(conditions)) {
    return conditions.reduce((sum, node) => sum + walk(node), 0);
  }
  return conditions.conditions.reduce((sum, node) => sum + walk(node), 0);
}

export function countAutomationActions(actions: AutomationAction[]): number {
  return actions.reduce((sum, action) => {
    if (action.type !== 'branch') return sum + 1;
    const thenActions = automationActionsFromApi(action.params.then);
    const elseActions = automationActionsFromApi(action.params.else);
    return sum + 1 + countAutomationActions(thenActions) + countAutomationActions(elseActions);
  }, 0);
}

export const AUTOMATION_LOG_STATUS_LABELS: Record<AutomationLogStatus, string> = {
  success: 'Успешно',
  partial: 'Частично',
  failed: 'Ошибка',
  skipped: 'Пропущено',
};

export const AUTOMATION_LOG_STATUS_THEME: Record<
  AutomationLogStatus,
  'success' | 'warning' | 'danger' | 'utility'
> = {
  success: 'success',
  partial: 'warning',
  failed: 'danger',
  skipped: 'utility',
};

export const AUTOMATION_TRIGGER_LABELS: Record<AutomationTriggerType, string> = {
  user: 'Пользователь',
  system: 'Система',
  schedule: 'Расписание',
};

export const AUTOMATION_SKIPPED_REASON_LABELS: Record<string, string> = {
  conditions_not_matched: 'Условия не совпали',
  conditions_invalid: 'Условия содержат ошибки',
  recursion_guard: 'Сработала защита от рекурсии',
  run_once_already_fired: 'Правило уже срабатывало для этой сущности',
  rule_not_found: 'Правило не найдено',
  idempotency_key_exists: 'Повторный запуск пропущен (идемпотентность)',
};

export function automationSkippedReasonLabel(reason: string | null | undefined): string {
  if (!reason) return '—';
  return AUTOMATION_SKIPPED_REASON_LABELS[reason] ?? reason;
}

export function automationActionResultStatusTheme(
  status: string,
): 'success' | 'warning' | 'danger' | 'utility' {
  if (status === 'success') return 'success';
  if (status === 'failed') return 'danger';
  if (status === 'skipped') return 'utility';
  return 'warning';
}

/** «Сделка · Сделка создана» для таблиц и заголовков. */
export function automationTriggerLabel(
  meta: AutomationMeta | undefined,
  entity: string,
  event: string,
): string {
  return `${automationEntityLabel(meta, entity)} · ${automationEventLabel(meta, event)}`;
}

export const AUTOMATION_RULE_NAME_MAX = 255;
export const AUTOMATION_DRAFT_TTL_DAYS = 30;
