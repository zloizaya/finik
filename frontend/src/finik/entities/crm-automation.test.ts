/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  automationConditionsFromApi,
  automationDryRunFromApi,
  automationLogFromApi,
  automationMetaFromApi,
  automationRuleFromApi,
  automationTemplateFromApi,
  countAutomationActions,
  countAutomationConditions,
} from './crm-automation';

const metaRaw = {
  entities: [
    {
      code: 'deal',
      label: 'Сделка',
      events: [{ code: 'deal.created', label: 'Сделка создана' }],
    },
  ],
  scheduleEvents: [{ code: 'schedule.daily', label: 'Ежедневно' }],
  operators: ['eq', 'gt', 'field_ref'],
  operatorLabels: { eq: 'равно', gt: 'больше', field_ref: 'равно полю' },
  fieldTypes: ['money', 'string'],
  fields: {
    deal: {
      amount: {
        name: 'amount',
        label: 'Сумма',
        type: 'money',
        operators: ['eq', 'gt', 'field_ref'],
        nullable: false,
        enumValues: null,
        options: null,
        referenceTarget: null,
      },
      'custom.priority': {
        name: 'custom.priority',
        label: 'Приоритет',
        type: 'enum',
        operators: ['eq', 'in'],
        nullable: true,
        enumValues: ['low', 'high'],
        options: [
          { value: 'low', label: 'Низкий' },
          { value: 'high', label: 'Высокий' },
        ],
        referenceTarget: null,
      },
    },
  },
  customFields: { deal: [] },
  supportsCustomFields: true,
  actions: [
    {
      code: 'create_task',
      label: 'Создать задачу',
      paramsSchema: { type: 'object', properties: { title: { type: 'string' } } },
      isEnabled: true,
    },
  ],
};

describe('CRM automation mappers', () => {
  it('maps meta, fields, operators and actions', () => {
    const meta = automationMetaFromApi(metaRaw);
    expect(meta.entities[0].label).toBe('Сделка');
    expect(meta.scheduleEvents[0].code).toBe('schedule.daily');
    expect(meta.fields.deal.amount.type).toBe('money');
    expect(meta.fields.deal['custom.priority'].options?.[1]).toEqual({
      value: 'high',
      label: 'Высокий',
    });
    expect(meta.fields.deal['custom.priority'].referenceTarget).toBeNull();
    expect(meta.operatorLabels.gt).toBe('больше');
    expect(meta.actions[0].paramsSchema.type).toBe('object');
  });

  it('maps a rule with nested conditions and actions', () => {
    const rule = automationRuleFromApi({
      id: 7,
      name: 'Крупная сделка',
      entity: 'deal',
      event: 'deal.created',
      conditions: [
        { field: 'amount', operator: 'gt', value: 100_000 },
        {
          logic: 'or',
          conditions: [{ field: 'amount', operator: 'field_ref', value: 'budget' }],
        },
      ],
      actions: [{ type: 'branch', params: { if: [], then: [{ type: 'delay', params: { minutes: 5 } }] } }],
      isActive: true,
      priority: 10,
      version: 3,
      createdAt: '2026-01-01T10:00:00+00:00',
    });
    expect(rule.id).toBe(7);
    expect(rule.version).toBe(3);
    expect(rule.conditions).toHaveLength(2);
    expect(countAutomationConditions(rule.conditions)).toBe(2);
    expect(countAutomationActions(rule.actions)).toBe(2);
  });

  it('normalizes a flat condition object and a single group', () => {
    expect(automationConditionsFromApi({ amount: 100 })).toEqual([
      { field: 'amount', operator: 'eq', value: 100 },
    ]);
    expect(automationConditionsFromApi({ field: 'amount', operator: 'gt', value: 1 })).toEqual([
      { field: 'amount', operator: 'gt', value: 1 },
    ]);
  });

  it('maps dry-run and log payloads', () => {
    const dryRun = automationDryRunFromApi({
      matched: false,
      skippedReason: 'conditions_not_matched',
      matchedPaths: ['conditions.0'],
      conditionsValid: true,
      conditionsErrors: [],
      plannedActions: [{ index: 0, type: 'delay', params: { minutes: 5 }, path: 'actions.0', valid: true, errors: [] }],
    });
    expect(dryRun.matched).toBe(false);
    expect(dryRun.plannedActions[0].type).toBe('delay');

    const log = automationLogFromApi({
      id: 1,
      ruleId: 7,
      entity: 'deal',
      entityId: 42,
      event: 'deal.created',
      status: 'partial',
      matchedConditions: true,
      actionsResult: [{ type: 'create_task', status: 'failed', error: 'boom', durationMs: 12 }],
      causationChain: [7],
      triggeredByType: 'user',
      triggeredByUserId: 2,
      createdAt: '2026-01-01T10:00:00+00:00',
    });
    expect(log.actionsResult[0].error).toBe('boom');
    expect(log.causationChain).toEqual([7]);
  });

  it('maps templates', () => {
    const template = automationTemplateFromApi({
      code: 'deal-created-task',
      title: 'Новая сделка → задача',
      description: 'desc',
      entity: 'deal',
      event: 'deal.created',
      conditions: [],
      actions: [{ type: 'create_task', params: { title: 'Взять в работу' } }],
    });
    expect(template.code).toBe('deal-created-task');
    expect(template.actions[0].type).toBe('create_task');
  });
});
