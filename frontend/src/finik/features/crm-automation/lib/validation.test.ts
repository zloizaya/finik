/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { AutomationAction, AutomationMeta } from '../../../entities/crm-automation';
import { actionSchemaFields, actionTypeByCode, defaultActionParams, isWritableSetField, setFieldOptions } from './action-schema';
import { validateJsonSchema, schemaHasUnsupported } from './json-schema';
import { validateActions } from './validation';

const meta: AutomationMeta = {
  entities: [
    {
      code: 'deal',
      label: 'Сделка',
      events: [{ code: 'deal.created', label: 'Сделка создана' }],
    },
  ],
  scheduleEvents: [],
  operators: ['eq', 'gt', 'field_ref'],
  operatorLabels: {},
  fieldTypes: [],
  fields: {
    deal: {
      amount: {
        name: 'amount',
        label: 'Сумма',
        type: 'money',
        operators: ['eq', 'gt'],
        nullable: false,
        enumValues: null,
        options: null,
        referenceTarget: null,
      },
      title: {
        name: 'title',
        label: 'Название',
        type: 'string',
        operators: ['eq'],
        nullable: false,
        enumValues: null,
        options: null,
        referenceTarget: null,
      },
      status: {
        name: 'status',
        label: 'Статус',
        type: 'enum',
        operators: ['eq'],
        nullable: false,
        enumValues: ['open', 'won'],
        options: null,
        referenceTarget: null,
      },
      'custom.priority': {
        name: 'custom.priority',
        label: 'Приоритет',
        type: 'enum',
        operators: ['eq', 'in'],
        nullable: true,
        enumValues: ['low', 'normal', 'high'],
        options: [
          { value: 'low', label: 'Низкий' },
          { value: 'normal', label: 'Обычный' },
          { value: 'high', label: 'Высокий' },
        ],
        referenceTarget: null,
      },
      'custom.tags': {
        name: 'custom.tags',
        label: 'Метки',
        type: 'array',
        operators: ['eq', 'in', 'contains'],
        nullable: true,
        enumValues: ['a', 'b'],
        options: [
          { value: 'a', label: 'A' },
          { value: 'b', label: 'B' },
        ],
        referenceTarget: null,
      },
      'custom.owner': {
        name: 'custom.owner',
        label: 'Владелец',
        type: 'reference',
        operators: ['eq', 'is_null'],
        nullable: true,
        enumValues: null,
        options: null,
        referenceTarget: 'user',
      },
    },
  },
  customFields: {
    deal: ['custom.priority', 'custom.tags', 'custom.owner'],
    invoice: [],
    contract: [],
    counterparty: [],
    scheduled_payment: [],
  },
  supportsCustomFields: true,
  actions: [
    {
      code: 'set_field',
      label: 'Установить поле',
      paramsSchema: {
        type: 'object',
        required: ['field', 'value'],
        properties: { field: { type: 'string' }, value: {} },
        additionalProperties: false,
      },
      isEnabled: true,
    },
    {
      code: 'create_task',
      label: 'Создать задачу',
      paramsSchema: {
        type: 'object',
        required: ['title'],
        properties: {
          title: { type: 'string', minLength: 1, maxLength: 255 },
          priority: { type: 'string', enum: ['low', 'normal', 'high'] },
        },
        additionalProperties: false,
      },
      isEnabled: true,
    },
    {
      code: 'delay',
      label: 'Задержка',
      paramsSchema: {
        type: 'object',
        properties: {
          minutes: { type: 'integer', minimum: 0 },
          hours: { type: 'integer', minimum: 0 },
          days: { type: 'integer', minimum: 0 },
        },
        additionalProperties: false,
      },
      isEnabled: true,
    },
    {
      code: 'branch',
      label: 'Ветвление',
      paramsSchema: {
        type: 'object',
        required: ['if'],
        properties: {
          if: { type: ['array', 'object'] },
          then: { type: 'array' },
          else: { type: 'array' },
        },
        additionalProperties: false,
      },
      isEnabled: true,
    },
    {
      code: 'run_rule',
      label: 'Запустить правило',
      paramsSchema: {
        type: 'object',
        required: ['ruleId'],
        properties: { ruleId: { type: 'integer', minimum: 1 } },
        additionalProperties: false,
      },
      isEnabled: true,
    },
    {
      code: 'http_request',
      label: 'HTTP-запрос',
      paramsSchema: {
        type: 'object',
        required: ['url'],
        properties: {
          url: { type: 'string', minLength: 8 },
          headers: { type: 'object', additionalProperties: { type: 'string' } },
        },
        additionalProperties: false,
      },
      isEnabled: true,
    },
    {
      code: 'weird',
      label: 'Неизвестная схема',
      paramsSchema: { oneOf: [{ type: 'string' }, { type: 'integer' }] },
      isEnabled: true,
    },
  ],
};

const context = { meta, entity: 'deal', currentRuleId: 5 };

function errorsFor(actions: AutomationAction[]) {
  return validateActions(actions, context);
}

describe('JSON Schema validator', () => {
  it('validates required, type, enum and additional properties', () => {
    const schema = meta.actions[1].paramsSchema;
    expect(validateJsonSchema(schema, { title: 'Задача', priority: 'high' })).toEqual([]);
    const errors = validateJsonSchema(schema, { priority: 'urgent', extra: true }, 'actions.0.params');
    expect(errors.map((error) => error.path)).toEqual([
      'actions.0.params.title',
      'actions.0.params.priority',
      'actions.0.params.extra',
    ]);
  });

  it('validates arrays and nested objects', () => {
    const schema = meta.actions[5].paramsSchema;
    expect(validateJsonSchema(schema, { url: 'https://example.com', headers: { 'X-Test': '1' } })).toEqual([]);
    expect(validateJsonSchema(schema, { url: 'https://example.com', headers: { 'X-Test': 1 } })).toEqual([
      { path: 'headers.X-Test', message: 'Значение должно быть строкой.' },
    ]);
  });

  it('detects unsupported schema keywords', () => {
    expect(schemaHasUnsupported(meta.actions[6].paramsSchema)).toBe(true);
    expect(actionSchemaFields(actionTypeByCode(meta, 'weird'))).toBeNull();
  });
});

describe('action schema fields', () => {
  it('maps dynamic fields, labels and kinds', () => {
    const fields = actionSchemaFields(actionTypeByCode(meta, 'create_task'));
    expect(fields?.map((field) => [field.key, field.kind, field.required])).toEqual([
      ['title', 'string', true],
      ['priority', 'enum', false],
    ]);
  });

  it('treats amount params as money and object params as JSON', () => {
    const fields = actionSchemaFields({
      code: 'create_invoice',
      label: 'Счёт',
      isEnabled: true,
      paramsSchema: {
        type: 'object',
        properties: {
          amount: { type: 'integer', minimum: 1 },
          headers: { type: 'object' },
        },
      },
    });
    expect(fields?.find((field) => field.key === 'amount')?.kind).toBe('money');
    expect(fields?.find((field) => field.key === 'headers')?.kind).toBe('json');
  });

  it('builds default params for delay/branch/set_field', () => {
    expect(defaultActionParams(actionTypeByCode(meta, 'delay'), meta, 'deal')).toEqual({ minutes: 15 });
    expect(defaultActionParams(actionTypeByCode(meta, 'branch'), meta, 'deal')).toEqual({
      if: [],
      then: [],
      else: [],
    });
    expect(defaultActionParams(actionTypeByCode(meta, 'set_field'), meta, 'deal')).toEqual({
      field: 'amount',
    });
  });

  it('offers active custom fields for set_field and keeps readonly fields out', () => {
    const names = setFieldOptions(meta, 'deal').map((field) => field.name);
    expect(names).toContain('custom.priority');
    expect(names).toContain('custom.tags');
    expect(names).toContain('custom.owner');
    expect(names).not.toContain('id');
    expect(isWritableSetField(meta, 'deal', 'custom.priority')).toBe(true);
    expect(isWritableSetField(meta, 'deal', 'id')).toBe(false);
    expect(isWritableSetField(meta, 'deal', 'custom.archived')).toBe(false);
  });
});

describe('action validation', () => {
  it('accepts valid actions and schema-required fields', () => {
    expect(
      errorsFor([
        { type: 'create_task', params: { title: 'Позвонить', priority: 'high' } },
        { type: 'set_field', params: { field: 'amount', value: 100 } },
      ]),
    ).toEqual([]);
  });

  it('reports missing and extra params with action paths', () => {
    const errors = errorsFor([
      { type: 'create_task', params: { priority: 'low' } },
      { type: 'create_task', params: { title: 'X', unknown: true } },
    ]);
    expect(errors.some((error) => error.path === 'actions.0.params.title')).toBe(true);
    expect(errors.some((error) => error.path === 'actions.1.params.unknown')).toBe(true);
  });

  it('validates branch conditions and nested actions recursively', () => {
    const errors = errorsFor([
      {
        type: 'branch',
        params: {
          if: [{ field: 'amount', operator: 'contains', value: 'x' }],
          then: [{ type: 'create_task', params: {} }],
          else: [],
        },
      },
    ]);
    expect(errors.some((error) => error.path === 'actions.0.params.if.0.operator')).toBe(true);
    expect(errors.some((error) => error.path === 'actions.0.params.then.0.params.title')).toBe(true);
  });

  it('requires at least one branch action', () => {
    const errors = errorsFor([{ type: 'branch', params: { if: [], then: [], else: [] } }]);
    expect(errors.some((error) => error.path === 'actions.0.params.then')).toBe(true);
  });

  it('validates delay, run_rule and self-reference', () => {
    const errors = errorsFor([
      { type: 'delay', params: { minutes: 0 } },
      { type: 'run_rule', params: { ruleId: 5 } },
      { type: 'run_rule', params: {} },
    ]);
    expect(errors.some((error) => error.path === 'actions.0.params')).toBe(true);
    expect(errors.some((error) => error.path === 'actions.1.params.ruleId')).toBe(true);
    expect(errors.some((error) => error.path === 'actions.2.params.ruleId')).toBe(true);
  });

  it('rejects unsafe http urls', () => {
    const errors = errorsFor([
      { type: 'http_request', params: { url: 'http://example.com' } },
      { type: 'http_request', params: { url: 'https://127.0.0.1/hook' } },
      { type: 'http_request', params: { url: 'https://example.com/hook' } },
    ]);
    expect(errors.some((error) => error.path === 'actions.0.params.url')).toBe(true);
    expect(errors.some((error) => error.path === 'actions.1.params.url')).toBe(true);
    expect(errors.some((error) => error.path === 'actions.2.params.url')).toBe(false);
  });

  it('rejects read-only set_field targets', () => {
    const errors = errorsFor([{ type: 'set_field', params: { field: 'id', value: 1 } }]);
    expect(errors.some((error) => error.path === 'actions.0.params.field')).toBe(true);
  });

  it('accepts typed set_field values for custom fields', () => {
    expect(
      errorsFor([
        { type: 'set_field', params: { field: 'custom.priority', value: 'high' } },
        { type: 'set_field', params: { field: 'custom.tags', value: ['a', 'b'] } },
        { type: 'set_field', params: { field: 'custom.owner', value: 42 } },
      ]),
    ).toEqual([]);
  });

  it('rejects invalid custom set_field values and archived fields', () => {
    const errors = errorsFor([
      { type: 'set_field', params: { field: 'custom.priority', value: 'urgent' } },
      { type: 'set_field', params: { field: 'custom.tags', value: ['a', 'x'] } },
      { type: 'set_field', params: { field: 'custom.owner', value: 0 } },
      { type: 'set_field', params: { field: 'custom.archived', value: 1 } },
    ]);
    expect(errors.some((error) => error.path === 'actions.0.params.value')).toBe(true);
    expect(errors.some((error) => error.path === 'actions.1.params.value')).toBe(true);
    expect(errors.some((error) => error.path === 'actions.2.params.value')).toBe(true);
    expect(errors.some((error) => error.path === 'actions.3.params.field')).toBe(true);
  });

  it('rejects unknown action types', () => {
    const errors = errorsFor([{ type: 'unknown', params: {} }]);
    expect(errors[0].path).toBe('actions.0.type');
  });
});
