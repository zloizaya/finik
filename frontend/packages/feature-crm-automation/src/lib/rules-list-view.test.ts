/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  DEMO_BADGE_LABEL,
  EMPTY_CONDITIONS_LABEL,
  EMPTY_CONDITIONS_TOOLTIP,
  PRIORITY_TOOLTIP,
  RULE_ACTION_LABELS,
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
  reservedRuleStatusPresentation,
  ruleContentBadges,
  ruleContentLabel,
  ruleDateInfo,
  ruleStatusPresentation,
  ruleTitlePresentation,
  rulesCountLabel,
  summaryItemText,
  summaryItemTooltip,
  AUTOMATION_PER_PAGE_STORAGE_KEY,
  AUTOMATION_SUMMARY_LABELS,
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
    expect(AUTOMATION_SUMMARY_LABELS).toEqual({
      all: 'Всего',
      active: 'Активные',
      inactive: 'Выключенные',
    });
    const summary = buildRulesSummary({ total: 5, active: 3, inactive: 2 });
    expect(summary).toEqual({ total: 5, active: 3, inactive: 2 });
    expect(formatRulesSummaryText(summary)).toBe(
      'Всего: 5 · Активные: 3 · Выключенные: 2',
    );
    const items = automationSummaryItems(summary);
    expect(items.map((item) => [item.label, item.count, item.status, item.disabled])).toEqual([
      ['Всего', 5, '', false],
      ['Активные', 3, 'active', false],
      ['Выключенные', 2, 'inactive', false],
    ]);
    expect(items.map(summaryItemText)).toEqual(['Всего: 5', 'Активные: 3', 'Выключенные: 2']);
    expect(items.map((item) => item.fullLabel)).toEqual([
      'Всего правил',
      'Активные правила',
      'Выключенные правила',
    ]);
    expect(summaryItemTooltip(items[0], true)).toBe('Всего правил: 5. Показать все правила');
    expect(summaryItemTooltip(items[1], true)).toBe(
      'Активные правила: 3. Нажмите повторно, чтобы сбросить фильтр',
    );
    expect(summaryItemTooltip(items[1], false)).toBe(
      'Активные правила: 3. Нажмите, чтобы показать активные правила',
    );
  });

  it('does not fabricate draft/error buckets absent from API', () => {
    const items = automationSummaryItems(buildRulesSummary({ total: 1, active: 1, inactive: 0 }));
    expect(items.map((item) => item.key)).toEqual(['all', 'active', 'inactive']);
    expect(items.some((item) => /Черновик|Ошибк|draft|error/i.test(item.label))).toBe(false);
  });

  it('reserves draft/error buckets for future API fields and hides them at zero', () => {
    const zero = buildRulesSummary({
      total: 3,
      active: 1,
      inactive: 2,
      draft: 0,
      error: 0,
    });
    expect(automationSummaryItems(zero).map((item) => item.key)).toEqual([
      'all',
      'active',
      'inactive',
    ]);

    const withReserved = buildRulesSummary({
      total: 5,
      active: 2,
      inactive: 2,
      draft: 1,
      error: 0,
    });
    const items = automationSummaryItems(withReserved);
    expect(items.map((item) => item.key)).toEqual(['all', 'active', 'inactive', 'draft']);
    const draft = items[3];
    expect(draft).toMatchObject({
      label: 'Черновики',
      count: 1,
      status: null,
      disabled: true,
    });
    expect(summaryItemTooltip(draft, false)).toContain('Фильтр по этому статусу пока недоступен');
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
  it('maps only real statuses from isActive and reserves draft/error badges', () => {
    expect(automationRuleStatus(rule({ isActive: true }))).toBe('active');
    expect(automationRuleStatus(rule({ isActive: false }))).toBe('inactive');
    expect(ruleStatusPresentation(rule({ isActive: true }))).toMatchObject({
      kind: 'switch',
      status: 'active',
      label: 'Активно',
      theme: 'success',
    });
    expect(ruleStatusPresentation(rule({ isActive: false }))).toMatchObject({
      kind: 'switch',
      status: 'inactive',
      label: 'Выключено',
      theme: 'normal',
    });
    expect(reservedRuleStatusPresentation('draft')).toEqual({
      kind: 'badge',
      status: 'draft',
      label: 'Черновик',
      theme: 'warning',
    });
    expect(reservedRuleStatusPresentation('error')).toEqual({
      kind: 'badge',
      status: 'error',
      label: 'Ошибка',
      theme: 'danger',
    });
    expect(RULE_STATUS_LABELS).toEqual({
      active: 'Активно',
      inactive: 'Выключено',
      draft: 'Черновик',
      error: 'Ошибка',
    });
  });

  it('formats zero conditions and non-zero conditions/actions badges', () => {
    expect(conditionsCountText(0)).toBe('Без условий');
    expect(conditionsCountText(1)).toBe('Условий: 1');
    expect(conditionsCountText(4)).toBe('Условий: 4');
    expect(actionsCountText(2)).toBe('Действий: 2');
    expect(ruleContentLabel(0, 1)).toBe(`${EMPTY_CONDITIONS_LABEL} · Действий: 1`);
    expect(ruleContentLabel(2, 3)).toBe('Условий: 2 · Действий: 3');
    expect(EMPTY_CONDITIONS_TOOLTIP).toBe(
      'Правило выполняется для всех событий сущности',
    );
    expect(ruleContentBadges(rule({ conditions: [], actions: [] }))).toEqual({
      conditions: { text: 'Без условий', tooltip: EMPTY_CONDITIONS_TOOLTIP, empty: true },
      actions: { text: 'Действий: 0', tooltip: null, empty: true },
    });
    expect(
      ruleContentBadges(
        rule({
          conditions: [{ field: 'amount', operator: 'gt', value: 1 }],
          actions: [{ type: 'create_task', params: {} }],
        }),
      ),
    ).toEqual({
      conditions: { text: 'Условий: 1', tooltip: null, empty: false },
      actions: { text: 'Действий: 1', tooltip: null, empty: false },
    });
  });

  it('strips service prefixes and extracts nested demo prefixes', () => {
    expect(ruleTitlePresentation(rule({ name: 'CRM: Первый контакт', description: null }))).toMatchObject({
      title: 'Первый контакт',
      description: null,
      isDemo: false,
      originalTitle: 'CRM: Первый контакт',
    });
    expect(
      ruleTitlePresentation(
        rule({
          name: 'CRM: Демо-правило: Уведомление',
          description: 'Демо-правило: CRM: Описание правила',
        }),
      ),
    ).toMatchObject({
      title: 'Уведомление',
      description: 'Описание правила',
      isDemo: true,
      originalTitle: 'CRM: Демо-правило: Уведомление',
      originalDescription: 'Демо-правило: CRM: Описание правила',
    });
    expect(
      ruleTitlePresentation(
        rule({ name: 'Демо-правило: CRM: CRM: Вложенные префиксы', description: null }),
      ),
    ).toMatchObject({
      title: 'Вложенные префиксы',
      isDemo: true,
    });
    expect(DEMO_BADGE_LABEL).toBe('Демо');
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

  it('humanizes fallback codes instead of leaking raw technical codes', () => {
    expect(
      describeRuleConditions(
        rule({ conditions: [{ field: 'custom.lead_source', operator: 'starts_with', value: 'web' }] }),
        undefined,
      ),
    ).toEqual(['lead source начинается с web']);
    expect(
      describeRuleActions(rule({ actions: [{ type: 'send_notification', params: {} }] }), undefined),
    ).toEqual(['Отправить уведомление']);
    expect(PRIORITY_TOOLTIP).toBe('Приоритет выполнения: меньшее число — раньше');
    expect(RULE_ACTION_LABELS).toMatchObject({
      test: 'Тест (dry-run)',
      run: 'Запустить',
      edit: 'Изменить',
      duplicate: 'Копировать',
      moveUp: 'Переместить выше',
      moveDown: 'Переместить ниже',
      remove: 'Удалить',
    });
  });

  it('formats human date with label and tooltip for created/updated', () => {
    const createdOnly = ruleDateInfo(rule());
    expect(createdOnly.display).toBe('30.11.2026');
    expect(createdOnly.label).toBe('Создано');
    expect(createdOnly.tooltip).toBe('Создано: 30.11.2026 10:00');
    expect(createdOnly.wasUpdated).toBe(false);

    const updated = ruleDateInfo(
      rule({ updatedAt: '2026-12-01T12:30:00+00:00' }),
    );
    expect(updated.display).toBe('01.12.2026');
    expect(updated.label).toBe('Изменено');
    expect(updated.tooltip).toBe(
      'Создано: 30.11.2026 10:00 · Изменено: 01.12.2026 12:30',
    );
    expect(updated.wasUpdated).toBe(true);
  });
});
