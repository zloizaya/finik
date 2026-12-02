/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { AutomationMeta } from '../../../entities/crm-automation';
import {
  MAX_CONDITION_DEPTH,
  addConditionToPath,
  canAddConditionGroup,
  conditionsToApi,
  conditionsToEditor,
  createConditionGroup,
  removeConditionAtPath,
  updateConditionAtPath,
  validateConditions,
} from './conditions';

const meta: AutomationMeta = {
  entities: [
    {
      code: 'deal',
      label: 'Сделка',
      events: [{ code: 'deal.created', label: 'Сделка создана' }],
    },
  ],
  scheduleEvents: [{ code: 'schedule.daily', label: 'Ежедневно' }],
  operators: ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'in', 'between', 'is_null', 'changed_from', 'field_ref'],
  operatorLabels: {},
  fieldTypes: [],
  fields: {
    deal: {
      amount: {
        name: 'amount',
        label: 'Сумма',
        type: 'money',
        operators: ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'between', 'in', 'is_null', 'changed_from', 'field_ref'],
        nullable: false,
        enumValues: null,
        options: null,
        referenceTarget: null,
      },
      status: {
        name: 'status',
        label: 'Статус',
        type: 'enum',
        operators: ['eq', 'neq', 'in', 'is_null'],
        nullable: false,
        enumValues: ['open', 'won', 'lost'],
        options: null,
        referenceTarget: null,
      },
      title: {
        name: 'title',
        label: 'Название',
        type: 'string',
        operators: ['eq', 'neq', 'in', 'between', 'is_null', 'changed_from', 'field_ref'],
        nullable: false,
        enumValues: null,
        options: null,
        referenceTarget: null,
      },
      closedAt: {
        name: 'closedAt',
        label: 'Дата закрытия',
        type: 'datetime',
        operators: ['eq', 'gt', 'is_null'],
        nullable: true,
        enumValues: null,
        options: null,
        referenceTarget: null,
      },
      'custom.tags': {
        name: 'custom.tags',
        label: 'Метки',
        type: 'array',
        operators: ['eq', 'neq', 'in', 'contains', 'is_null'],
        nullable: true,
        enumValues: ['a', 'b'],
        options: [
          { value: 'a', label: 'A' },
          { value: 'b', label: 'B' },
        ],
        referenceTarget: null,
      },
    },
  },
  customFields: { deal: [] },
  supportsCustomFields: true,
  actions: [],
};

const context = { meta, entity: 'deal' };

describe('condition mapping', () => {
  it('round-trips a flat AND list', () => {
    const editor = conditionsToEditor([
      { field: 'amount', operator: 'gt', value: 100_000 },
      { field: 'status', operator: 'eq', value: 'open' },
    ]);
    expect(editor.logic).toBe('and');
    expect(editor.conditions).toHaveLength(2);
    expect(conditionsToApi(editor)).toEqual([
      { field: 'amount', operator: 'gt', value: 100_000 },
      { field: 'status', operator: 'eq', value: 'open' },
    ]);
  });

  it('keeps an OR root as a group', () => {
    const editor = conditionsToEditor({
      logic: 'or',
      conditions: [{ field: 'amount', operator: 'gt', value: 1 }],
    });
    expect(editor.logic).toBe('or');
    expect(conditionsToApi(editor)).toEqual({
      logic: 'or',
      conditions: [{ field: 'amount', operator: 'gt', value: 1 }],
    });
  });

  it('updates, adds and removes nested nodes by path', () => {
    let group = createConditionGroup();
    group = addConditionToPath(group, [], { field: 'amount', operator: 'gt', value: 1 });
    group = addConditionToPath(group, [], { logic: 'or', conditions: [] });
    group = updateConditionAtPath(group, [1], (node) =>
      'logic' in node
        ? { ...node, conditions: [{ field: 'status', operator: 'eq', value: 'won' }] }
        : node,
    );
    expect(group.conditions).toHaveLength(2);
    expect(group.conditions[1]).toMatchObject({ logic: 'or' });
    group = removeConditionAtPath(group, [0]);
    expect(group.conditions).toHaveLength(1);
  });

  it('detects the maximum group depth', () => {
    let group = createConditionGroup();
    for (let depth = 0; depth < MAX_CONDITION_DEPTH; depth += 1) {
      group = {
        logic: 'and',
        conditions: [group],
      };
    }
    expect(canAddConditionGroup(group)).toBe(false);
  });
});

describe('condition validation', () => {
  it('accepts every supported operator shape', () => {
    const group = conditionsToEditor([
      { field: 'amount', operator: 'eq', value: 100 },
      { field: 'amount', operator: 'between', value: [100, 200] },
      { field: 'amount', operator: 'in', value: [100, 200] },
      { field: 'status', operator: 'in', value: ['open', 'won'] },
      { field: 'status', operator: 'is_null' },
      { field: 'amount', operator: 'changed_from' },
      { field: 'amount', operator: 'field_ref', value: { field_ref: 'amount' } },
      { field: 'closedAt', operator: 'gt', value: '2026-01-01T10:00:00' },
      { field: 'title', operator: 'eq', value: 'Тест' },
    ]);
    expect(validateConditions(group, context)).toEqual([]);
  });

  it('reports unknown fields, operators and value types with server paths', () => {
    const group = conditionsToEditor([
      { field: 'unknown', operator: 'eq', value: 1 },
      { field: 'amount', operator: 'contains', value: 'x' },
      { field: 'amount', operator: 'gt', value: 'не число' },
      { field: 'status', operator: 'eq', value: 'archived' },
      { field: 'amount', operator: 'between', value: [1] },
      { field: 'amount', operator: 'field_ref', value: { field_ref: 'missing' } },
    ]);
    const errors = validateConditions(group, context);
    expect(errors.some((error) => error.path === 'conditions.0.field')).toBe(true);
    expect(errors.some((error) => error.path === 'conditions.1.operator')).toBe(true);
    expect(errors.some((error) => error.path === 'conditions.2.value')).toBe(true);
    expect(errors.some((error) => error.path === 'conditions.3.value')).toBe(true);
    expect(errors.some((error) => error.path === 'conditions.4.value')).toBe(true);
    expect(errors.some((error) => error.path === 'conditions.5.value')).toBe(true);
  });

  it('requires a value except for unary and change operators', () => {
    const group = conditionsToEditor([
      { field: 'amount', operator: 'is_null' },
      { field: 'amount', operator: 'changed_from' },
      { field: 'amount', operator: 'gt' },
    ]);
    const errors = validateConditions(group, context);
    expect(errors).toHaveLength(1);
    expect(errors[0].path).toBe('conditions.2.value');
  });

  it('reports depth overflow for groups', () => {
    let group = createConditionGroup();
    for (let depth = 0; depth < MAX_CONDITION_DEPTH; depth += 1) {
      group = { logic: 'or', conditions: [group] };
    }
    const errors = validateConditions(group, context);
    expect(errors.some((error) => error.message.includes('Глубина'))).toBe(true);
  });

  it('allows custom.* fields when meta supports them', () => {
    const group = conditionsToEditor([{ field: 'custom.priority', operator: 'eq', value: 'high' }]);
    expect(validateConditions(group, context)).toEqual([]);
  });

  it('validates multiselect custom fields as arrays of options', () => {
    const valid = conditionsToEditor([
      { field: 'custom.tags', operator: 'eq', value: ['a', 'b'] },
      { field: 'custom.tags', operator: 'contains', value: 'a' },
    ]);
    expect(validateConditions(valid, context)).toEqual([]);

    const invalid = conditionsToEditor([
      { field: 'custom.tags', operator: 'eq', value: ['a', 'x'] },
      { field: 'custom.tags', operator: 'contains', value: 'x' },
      { field: 'custom.tags', operator: 'eq', value: [1] },
    ]);
    const errors = validateConditions(invalid, context);
    expect(errors.some((error) => error.path === 'conditions.0.value')).toBe(true);
    expect(errors.some((error) => error.path === 'conditions.1.value')).toBe(true);
    expect(errors.some((error) => error.path === 'conditions.2.value')).toBe(true);
  });
});
