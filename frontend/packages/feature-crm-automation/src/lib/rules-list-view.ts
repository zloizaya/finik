/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
  type AutomationConditionNode,
  type AutomationFieldMeta,
  type AutomationMeta,
  type AutomationRule,
  automationActionLabel,
  countAutomationActions,
  countAutomationConditions,
} from '@/finik/entities/crm-automation';
import { formatDateRu, formatDateTimeRu } from '@/finik/shared/lib/date';
import { DEFAULT_PER_PAGE } from '@/finik/shared/api/pagination';

export type AutomationTab = 'rules' | 'logs';
export type AutomationStatusFilter = '' | 'active' | 'inactive';

export interface AutomationListFilters {
  entity: string;
  event: string;
  status: AutomationStatusFilter;
  search: string;
}

export interface AutomationUrlState extends AutomationListFilters {
  tab: AutomationTab;
  page: number;
  perPage: number;
}

export const AUTOMATION_TAB_STORAGE_KEY = 'finik.crm-automation.tab';
export const AUTOMATION_PER_PAGE_STORAGE_KEY = 'finik.crm-automation.per-page';
export const AUTOMATION_PER_PAGE_OPTIONS = [20, 50, 100, 200] as const;
export const AUTOMATION_DEFAULT_PER_PAGE = DEFAULT_PER_PAGE;
export const AUTOMATION_RULES_COMPACT_MEDIA = '(max-width: 1099px)';

const MANAGED_URL_KEYS = ['tab', 'entity', 'event', 'status', 'search', 'page', 'perPage'] as const;

type StorageLike = Pick<Storage, 'getItem'>;

function storageGet(storage: StorageLike | null | undefined, key: string): string | null {
  if (!storage) return null;
  try {
    return storage.getItem(key);
  } catch {
    return null;
  }
}

export function isAutomationTab(value: string | null | undefined): value is AutomationTab {
  return value === 'rules' || value === 'logs';
}

export function isAutomationPerPage(value: number): boolean {
  return (AUTOMATION_PER_PAGE_OPTIONS as readonly number[]).includes(value);
}

export function parseAutomationStatus(value: string | null): AutomationStatusFilter {
  return value === 'active' || value === 'inactive' ? value : '';
}

function parsePositiveInt(value: string | null): number | null {
  if (value === null || value.trim() === '') return null;
  const parsed = Number(value);
  return Number.isInteger(parsed) && parsed > 0 ? parsed : null;
}

/**
 * Читает состояние списка правил из query-строки hash-адреса.
 * URL — первичный источник; localStorage используется только как fallback
 * для вкладки и размера страницы, когда соответствующих параметров в URL нет.
 */
export function parseAutomationUrlState(
  search: string,
  storage?: StorageLike | null,
): AutomationUrlState {
  const params = new URLSearchParams(search.startsWith('?') ? search.slice(1) : search);

  const rawTab = params.get('tab');
  const storedTab = storageGet(storage, AUTOMATION_TAB_STORAGE_KEY);
  const tab: AutomationTab = isAutomationTab(rawTab)
    ? rawTab
    : isAutomationTab(storedTab)
      ? storedTab
      : 'rules';

  const rawPerPage = parsePositiveInt(params.get('perPage'));
  const storedPerPage = parsePositiveInt(storageGet(storage, AUTOMATION_PER_PAGE_STORAGE_KEY));
  const perPage = rawPerPage !== null && isAutomationPerPage(rawPerPage)
    ? rawPerPage
    : storedPerPage !== null && isAutomationPerPage(storedPerPage)
      ? storedPerPage
      : AUTOMATION_DEFAULT_PER_PAGE;

  return {
    tab,
    entity: params.get('entity') ?? '',
    event: params.get('event') ?? '',
    status: parseAutomationStatus(params.get('status')),
    search: params.get('search') ?? '',
    page: parsePositiveInt(params.get('page')) ?? 1,
    perPage,
  };
}

/**
 * Собирает hash с обновлёнными управляемыми параметрами, сохраняя
 * посторонние query-параметры (например, фильтры других вкладок).
 */
export function buildAutomationHash(currentHash: string, state: AutomationUrlState): string {
  const hash = currentHash === '' ? '#/crm/automation' : currentHash;
  const queryIndex = hash.indexOf('?');
  const base = queryIndex >= 0 ? hash.slice(0, queryIndex) : hash;
  const currentQuery = queryIndex >= 0 ? hash.slice(queryIndex + 1) : '';
  const params = new URLSearchParams(currentQuery);

  for (const key of MANAGED_URL_KEYS) {
    params.delete(key);
  }

  if (state.tab === 'logs') params.set('tab', 'logs');
  if (state.entity !== '') params.set('entity', state.entity);
  if (state.event !== '') params.set('event', state.event);
  if (state.status === 'active' || state.status === 'inactive') params.set('status', state.status);
  const trimmedSearch = state.search.trim();
  if (trimmedSearch !== '') params.set('search', trimmedSearch);
  if (state.page > 1) params.set('page', String(state.page));
  if (state.perPage !== AUTOMATION_DEFAULT_PER_PAGE) params.set('perPage', String(state.perPage));

  const query = params.toString();
  return query === '' ? base : `${base}?${query}`;
}

export function countActiveFilters(filters: AutomationListFilters): number {
  return (
    (filters.entity.trim() === '' ? 0 : 1) +
    (filters.event.trim() === '' ? 0 : 1) +
    (filters.status === '' ? 0 : 1) +
    (filters.search.trim() === '' ? 0 : 1)
  );
}

/** Русская форма слова для числа: 1 правило / 2 правила / 5 правил. */
export function pluralizeRu(count: number, forms: readonly [string, string, string]): string {
  const abs = Math.abs(count);
  const mod100 = abs % 100;
  const mod10 = abs % 10;
  if (mod100 >= 11 && mod100 <= 14) return forms[2];
  if (mod10 === 1) return forms[0];
  if (mod10 >= 2 && mod10 <= 4) return forms[1];
  return forms[2];
}

export function rulesCountLabel(count: number): string {
  return `${count} ${pluralizeRu(count, ['правило', 'правила', 'правил'])}`;
}

export interface AutomationRulesSummary {
  total: number | null;
  active: number | null;
  inactive: number | null;
}

export const AUTOMATION_SUMMARY_LABELS = {
  all: 'Всего правил',
  active: 'Активных',
  inactive: 'Выключенных',
} as const;

export type AutomationSummaryKey = keyof typeof AUTOMATION_SUMMARY_LABELS;

export interface AutomationSummaryItem {
  key: AutomationSummaryKey;
  label: string;
  count: number | null;
  status: AutomationStatusFilter;
}

/**
 * Сводка по реальным полям API. Backend отдаёт только `isActive` (и мягкое
 * удаление), поэтому «Черновики» и «С ошибками» не выдумываются: правил с
 * такими статусами в контракте нет. При появлении полей их можно добавить
 * отдельными элементами, не ломая существующие.
 */
export function buildRulesSummary(counts: AutomationRulesSummary): AutomationRulesSummary {
  return {
    total: counts.total,
    active: counts.active,
    inactive: counts.inactive,
  };
}

export function computeRulesSummary(
  rules: ReadonlyArray<Pick<AutomationRule, 'isActive'>>,
): { total: number; active: number; inactive: number } {
  const active = rules.filter((rule) => rule.isActive).length;
  return { total: rules.length, active, inactive: rules.length - active };
}

export function automationSummaryItems(summary: AutomationRulesSummary): AutomationSummaryItem[] {
  return [
    { key: 'all', label: AUTOMATION_SUMMARY_LABELS.all, count: summary.total, status: '' },
    { key: 'active', label: AUTOMATION_SUMMARY_LABELS.active, count: summary.active, status: 'active' },
    { key: 'inactive', label: AUTOMATION_SUMMARY_LABELS.inactive, count: summary.inactive, status: 'inactive' },
  ];
}

export function formatRulesSummaryText(summary: AutomationRulesSummary): string {
  const display = (value: number | null): string => (value === null ? '—' : String(value));
  return [
    `${AUTOMATION_SUMMARY_LABELS.all}: ${display(summary.total)}`,
    `${AUTOMATION_SUMMARY_LABELS.active}: ${display(summary.active)}`,
    `${AUTOMATION_SUMMARY_LABELS.inactive}: ${display(summary.inactive)}`,
  ].join(' · ');
}

export type AutomationRuleStatus = 'active' | 'inactive';

export const RULE_STATUS_LABELS: Record<AutomationRuleStatus, string> = {
  active: 'Активно',
  inactive: 'Выключено',
};

export const RULE_STATUS_THEMES: Record<AutomationRuleStatus, 'success' | 'normal'> = {
  active: 'success',
  inactive: 'normal',
};

export function automationRuleStatus(rule: Pick<AutomationRule, 'isActive'>): AutomationRuleStatus {
  return rule.isActive ? 'active' : 'inactive';
}

export const EMPTY_CONDITIONS_LABEL = 'Без условий (всегда)';
export const EMPTY_CONDITIONS_TOOLTIP =
  'Правило без условий применяется ко всем подходящим сущностям при выбранном событии.';

export function conditionsCountText(count: number): string {
  return count === 0 ? EMPTY_CONDITIONS_LABEL : `Условий: ${count}`;
}

export function actionsCountText(count: number): string {
  return `Действий: ${count}`;
}

export function ruleContentLabel(conditionsCount: number, actionsCount: number): string {
  return `${conditionsCountText(conditionsCount)} · ${actionsCountText(actionsCount)}`;
}

export function ruleContentCounts(rule: Pick<AutomationRule, 'conditions' | 'actions'>): {
  conditions: number;
  actions: number;
} {
  return {
    conditions: countAutomationConditions(rule.conditions),
    actions: countAutomationActions(rule.actions),
  };
}

export interface RuleDateInfo {
  display: string;
  iso: string;
  tooltip: string;
  wasUpdated: boolean;
}

export function formatAutomationDateTime(value: string): string {
  if (value.trim() === '') return '—';
  return formatDateTimeRu(value.replace('T', ' '));
}

export function ruleDateInfo(
  rule: Pick<AutomationRule, 'createdAt' | 'updatedAt'>,
): RuleDateInfo {
  const created = rule.createdAt;
  const updated = rule.updatedAt;
  const source = updated ?? created;

  if (!source) {
    return { display: '—', iso: '', tooltip: 'Дата не указана', wasUpdated: false };
  }

  const createdText = formatAutomationDateTime(created);
  const updatedText = updated ? formatAutomationDateTime(updated) : null;
  const tooltip = updatedText
    ? `Создано: ${createdText} · Изменено: ${updatedText}`
    : `Создано: ${createdText}`;

  return {
    display: formatDateRu(source),
    iso: source,
    tooltip,
    wasUpdated: updated !== null,
  };
}

function formatConditionValue(value: unknown, fieldMeta: AutomationFieldMeta | undefined): string {
  if (value === null || value === undefined) return '—';
  if (Array.isArray(value)) {
    return value.map((item) => formatConditionValue(item, fieldMeta)).join(', ');
  }
  if (typeof value === 'object') return JSON.stringify(value);
  const raw = String(value);
  const option = fieldMeta?.options?.find((candidate) => candidate.value === raw);
  return option?.label ?? raw;
}

function conditionNodeLabel(
  node: AutomationConditionNode,
  meta: AutomationMeta | undefined,
  entity: string,
  nested: boolean,
): string {
  if ('logic' in node) {
    if (node.conditions.length === 0) return '—';
    const joiner = node.logic === 'and' ? ' И ' : ' ИЛИ ';
    const parts = node.conditions.map((child) => conditionNodeLabel(child, meta, entity, true));
    if (parts.length === 1) return parts[0];
    const joined = parts.join(joiner);
    return nested ? `(${joined})` : joined;
  }

  const fieldMeta = meta?.fields?.[entity]?.[node.field];
  const fieldLabel = fieldMeta?.label ?? node.field;
  const operatorLabel = meta?.operatorLabels?.[node.operator] ?? node.operator;

  if (node.operator === 'is_null' || node.operator === 'is_not_null') {
    return `${fieldLabel} ${operatorLabel}`;
  }
  return `${fieldLabel} ${operatorLabel} ${formatConditionValue(node.value, fieldMeta)}`;
}

/** Человекочитаемые строки условий для раскрывающейся детали строки. */
export function describeRuleConditions(
  rule: Pick<AutomationRule, 'entity' | 'conditions'>,
  meta: AutomationMeta | undefined,
): string[] {
  const conditions = rule.conditions;
  if (Array.isArray(conditions)) {
    return conditions.map((node) => conditionNodeLabel(node, meta, rule.entity, false));
  }
  if (conditions.conditions.length === 0) return [];
  const joiner = conditions.logic === 'and' ? ' И ' : ' ИЛИ ';
  return [conditions.conditions.map((node) => conditionNodeLabel(node, meta, rule.entity, true)).join(joiner)];
}

function formatActionParams(params: Record<string, unknown>): string {
  const entries = Object.entries(params).filter(
    ([key, value]) =>
      key !== 'then' &&
      key !== 'else' &&
      value !== null &&
      value !== undefined &&
      value !== '',
  );
  return entries
    .slice(0, 3)
    .map(([key, value]) => {
      if (typeof value === 'object') {
        return `${key}: ${JSON.stringify(value)}`;
      }
      return `${key}: ${String(value)}`;
    })
    .join(', ');
}

/** Человекочитаемые строки действий для раскрывающейся детали строки. */
export function describeRuleActions(
  rule: Pick<AutomationRule, 'actions'>,
  meta: AutomationMeta | undefined,
): string[] {
  return rule.actions.map((action) => {
    const label = automationActionLabel(meta, action.type);
    const params = formatActionParams(action.params);
    return params === '' ? label : `${label} (${params})`;
  });
}
