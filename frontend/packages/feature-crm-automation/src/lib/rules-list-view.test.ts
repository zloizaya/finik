/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  EMPTY_CONDITIONS_LABEL,
  EMPTY_CONDITIONS_TOOLTIP,
  RULE_STATUS_LABELS,
  actionsCountText,
  automationRuleStatus,
  automationSummaryItems,
  buildAutomationHash,
  buildRulesSummary,
  computeRulesSummary,
  conditionsCountText,
  countActiveFilters,
  describeRuleActions,
  describeRuleConditions,
  formatRulesSummaryText,
  parseAutomationUrlState,
  pluralizeRu,
  ruleContentLabel,
  ruleDateInfo,
  rulesCountLabel,
  AUTOMATION_PER_PAGE_STORAGE_KEY,
  AUTOMATION_TAB_STORAGE_KEY,
} from './rules-list-view';
import type { AutomationMeta, AutomationRule } from '@/finik/entities/crm-automation';

function storage(values: Record<string, string>): Pick<Storage, 'getItem'> {
  return {
    getItem: (key: string) => values[key] ?? null,
  };
}

const META: AutomationMeta = {
  entities: [
    {
      code: 'deal',
      label: 'Сделка',
      events: [{ code: 'deal.created', label: 'Сделка создана' }],
    },
  ],
  scheduleEvents: [{ code: 'schedule.daily', label: 'Ежедневно' }],
  operators: ['gt', 'eq'],
  operatorLabels: { gt: 'больше', eq: 'равно' },
  fieldTypes: [],
  fields: {
    deal: {
      amount: {
        name: 'amount',
        label: 'Сумма',
        type: 'money',
        operators: ['gt'],
        nullable: false,
        enumValues: null,
        options: null,
        referenceTarget: null,
      },
    },
  },
  customFields: {},
  supportsCustomFields: false,
  actions: [
    {
      code: 'create_task',
      label: 'Создать задачу',
      paramsSchema: {},
      isEnabled: true,
    },
  ],
};

function rule(overrides: Partial<AutomationRule> = {}): AutomationRule {
  return {
    id: 1,
    name: 'Правило',
    description: null,
    entity: 'deal',
    event: 'deal.created',
    conditions: [],
    actions: [],
    isActive: true,
    priority: 10,
    stopOnMatch: false,
    runOnce: false,
    legalEntityId: null,
    createdByUserId: 1,
    version: 1,
    targetFilter: null,
    createdAt: '2026-11-30T10:00:00+00:00',
    updatedAt: null,
    deletedAt: null,
    ...overrides,
  };
}

describe('automation URL state', () => {
  it('uses URL values as primary source', () => {
    const state = parseAutomationUrlState(
      '?tab=logs&entity=deal&event=deal.created&status=active&search=сделка&page=2&perPage=20&other=1',
      storage({
        [AUTOMATION_TAB_STORAGE_KEY]: 'rules',
        [AUTOMATION_PER_PAGE_STORAGE_KEY]: '100',
      }),
    );
    expect(state).toEqual({
      tab: 'logs',
      entity: 'deal',
      event: 'deal.created',
      status: 'active',
      search: 'сделка',
      page: 2,
      perPage: 20,
    });
  });

  it('falls back to localStorage only for tab and perPage when URL lacks them', () => {
    const state = parseAutomationUrlState(
      '?entity=deal',
      storage({
        [AUTOMATION_TAB_STORAGE_KEY]: 'logs',
        [AUTOMATION_PER_PAGE_STORAGE_KEY]: '100',
      }),
    );
    expect(state.tab).toBe('logs');
    expect(state.perPage).toBe(100);
    expect(state.entity).toBe('deal');
    expect(state.status).toBe('');
    expect(state.page).toBe(1);
  });

  it('ignores invalid URL values and falls back safely', () => {
    const state = parseAutomationUrlState(
      '?tab=unknown&status=bad&page=-3&perPage=999',
      storage({ [AUTOMATION_PER_PAGE_STORAGE_KEY]: '200' }),
    );
    expect(state.tab).toBe('rules');
    expect(state.status).toBe('');
    expect(state.page).toBe(1);
    expect(state.perPage).toBe(200);
  });

  it('serializes state preserving unrelated params', () => {
    const hash = buildAutomationHash('#/crm/automation?other=1&tab=logs&entity=invoice', {
      tab: 'rules',
      entity: 'deal',
      event: 'deal.created',
      status: 'inactive',
      search: '  крупная  ',
      page: 3,
      perPage: 20,
    });
    const params = new URLSearchParams(hash.split('?')[1]);
    expect(params.get('other')).toBe('1');
    expect(params.get('tab')).toBeNull();
    expect(params.get('entity')).toBe('deal');
    expect(params.get('event')).toBe('deal.created');
    expect(params.get('status')).toBe('inactive');
    expect(params.get('search')).toBe('крупная');
    expect(params.get('page')).toBe('3');
    expect(params.get('perPage')).toBe('20');
  });

  it('omits default values and cleans managed keys', () => {
    const hash = buildAutomationHash(
      '#/crm/automation?tab=logs&entity=deal&page=2&perPage=20&keep=yes',
      {
        tab: 'rules',
        entity: '',
        event: '',
        status: '',
        search: '',
        page: 1,
        perPage: 50,
      },
    );
    expect(hash).toBe('#/crm/automation?keep=yes');
  });

  it('counts active filters including debounced search text', () => {
    expect(
      countActiveFilters({ entity: '', event: '', status: '', search: '   ' }),
    ).toBe(0);
    expect(
      countActiveFilters({ entity: 'deal', event: '', status: 'active', search: 'x' }),
    ).toBe(3);
  });
});

describe('automation summary and pluralization', () => {
  it('builds clickable summary items from real API counts', () => {
    const summary = buildRulesSummary({ total: 5, active: 3, inactive: 2 });
    expect(summary).toEqual({ total: 5, active: 3, inactive: 2 });
    expect(formatRulesSummaryText(summary)).toBe(
      'Всего правил: 5 · Активных: 3 · Выключенных: 2',
    );
    expect(automationSummaryItems(summary).map((item) => [item.label, item.count, item.status])).toEqual([
      ['Всего правил', 5, ''],
      ['Активных', 3, 'active'],
      ['Выключенных', 2, 'inactive'],
    ]);
  });

  it('does not fabricate draft/error buckets absent from API', () => {
    const items = automationSummaryItems(buildRulesSummary({ total: 1, active: 1, inactive: 0 }));
    expect(items.map((item) => item.key)).toEqual(['all', 'active', 'inactive']);
    expect(items.some((item) => /Черновик|Ошибк|draft|error/i.test(item.label))).toBe(false);
  });

  it('computes summary from rules fallback', () => {
    expect(computeRulesSummary([rule({ isActive: true }), rule({ isActive: false })])).toEqual({
      total: 2,
      active: 1,
      inactive: 1,
    });
    expect(computeRulesSummary([])).toEqual({ total: 0, active: 0, inactive: 0 });
  });

  it('pluralizes Russian nouns', () => {
    expect(pluralizeRu(1, ['правило', 'правила', 'правил'])).toBe('правило');
    expect(pluralizeRu(2, ['правило', 'правила', 'правил'])).toBe('правила');
    expect(pluralizeRu(5, ['правило', 'правила', 'правил'])).toBe('правил');
    expect(pluralizeRu(11, ['правило', 'правила', 'правил'])).toBe('правил');
    expect(pluralizeRu(21, ['правило', 'правила', 'правил'])).toBe('правило');
    expect(rulesCountLabel(3)).toBe('3 правила');
  });
});

describe('automation rule view-model', () => {
  it('maps only real statuses from isActive', () => {
    expect(automationRuleStatus(rule({ isActive: true }))).toBe('active');
    expect(automationRuleStatus(rule({ isActive: false }))).toBe('inactive');
    expect(RULE_STATUS_LABELS).toEqual({ active: 'Активно', inactive: 'Выключено' });
    expect(Object.values(RULE_STATUS_LABELS)).toHaveLength(2);
  });

  it('formats zero conditions and non-zero conditions/actions', () => {
    expect(conditionsCountText(0)).toBe(EMPTY_CONDITIONS_LABEL);
    expect(conditionsCountText(1)).toBe('Условий: 1');
    expect(conditionsCountText(4)).toBe('Условий: 4');
    expect(actionsCountText(2)).toBe('Действий: 2');
    expect(ruleContentLabel(0, 1)).toBe(`${EMPTY_CONDITIONS_LABEL} · Действий: 1`);
    expect(ruleContentLabel(2, 3)).toBe('Условий: 2 · Действий: 3');
    expect(EMPTY_CONDITIONS_TOOLTIP).toMatch(/всем подходящим сущностям/);
  });

  it('describes conditions and actions in human-readable form', () => {
    const conditions = describeRuleConditions(
      rule({ conditions: [{ field: 'amount', operator: 'gt', value: 1000 }] }),
      META,
    );
    expect(conditions).toEqual(['Сумма больше 1000']);

    const grouped = describeRuleConditions(
      rule({
        conditions: [
          { field: 'amount', operator: 'gt', value: 1000 },
          {
            logic: 'or',
            conditions: [{ field: 'amount', operator: 'eq', value: 0 }],
          },
        ],
      }),
      META,
    );
    expect(grouped).toEqual(['Сумма больше 1000', 'Сумма равно 0']);

    expect(
      describeRuleActions(
        rule({ actions: [{ type: 'create_task', params: { title: 'Позвонить', description: 'Текст' } }] }),
        META,
      ),
    ).toEqual(['Создать задачу (title: Позвонить, description: Текст)']);
    expect(describeRuleActions(rule({ actions: [] }), META)).toEqual([]);
  });

  it('formats human date with tooltip for created/updated', () => {
    const createdOnly = ruleDateInfo(rule());
    expect(createdOnly.display).toBe('30.11.2026');
    expect(createdOnly.tooltip).toContain('Создано: 30.11.2026 10:00');
    expect(createdOnly.wasUpdated).toBe(false);

    const updated = ruleDateInfo(
      rule({ updatedAt: '2026-12-01T12:30:00+00:00' }),
    );
    expect(updated.display).toBe('01.12.2026');
    expect(updated.tooltip).toContain('Создано: 30.11.2026 10:00');
    expect(updated.tooltip).toContain('Изменено: 01.12.2026 12:30');
    expect(updated.wasUpdated).toBe(true);
  });
});
