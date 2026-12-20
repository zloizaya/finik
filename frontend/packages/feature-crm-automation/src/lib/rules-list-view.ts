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
export const AUTOMATION_RULES_COMPACT_MEDIA = '(max-width: 767px)';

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
  /**
   * Зарезервировано под будущие поля API. Сейчас backend отдаёт только
   * `isActive`, поэтому эти счётчики не заполняются и не выдумываются.
   */
  draft?: number | null;
  error?: number | null;
}

export const AUTOMATION_SUMMARY_LABELS = {
  all: 'Всего',
  active: 'Активные',
  inactive: 'Выключенные',
} as const;

export const AUTOMATION_SUMMARY_FULL_LABELS = {
  all: 'Всего правил',
  active: 'Активные правила',
  inactive: 'Выключенные правила',
} as const;

export const AUTOMATION_RESERVED_SUMMARY_LABELS = {
  draft: 'Черновики',
  error: 'С ошибками',
} as const;

export type AutomationSummaryKey = keyof typeof AUTOMATION_SUMMARY_LABELS | 'draft' | 'error';

export interface AutomationSummaryItem {
  key: AutomationSummaryKey;
  label: string;
  fullLabel: string;
  count: number | null;
  status: AutomationStatusFilter | null;
  disabled: boolean;
}

export function summaryItemText(item: Pick<AutomationSummaryItem, 'label' | 'count'>): string {
  return `${item.label}: ${item.count === null ? '—' : item.count}`;
}

export function summaryItemTooltip(
  item: Pick<AutomationSummaryItem, 'key' | 'label' | 'fullLabel' | 'count' | 'disabled'>,
  selected: boolean,
): string {
  const full = `${item.fullLabel}: ${item.count === null ? '—' : item.count}`;
  if (item.disabled) {
    return `${full}. Фильтр по этому статусу пока недоступен`;
  }
  if (selected) {
    return item.key === 'all'
      ? `${full}. Показать все правила`
      : `${full}. Нажмите повторно, чтобы сбросить фильтр`;
  }
  if (item.key === 'all') {
    return `${full}. Показать все правила`;
  }
  return `${full}. Нажмите, чтобы показать ${item.label.toLowerCase()} правила`;
}

/**
 * Сводка по реальным полям API. Backend отдаёт только `isActive` (и мягкое
 * удаление), поэтому «Черновики» и «С ошибками» не выдумываются: правил с
 * такими статусами в контракте нет. Опциональные поля можно передать, когда
 * они появятся в API; при нуле они скрываются, а без поддержки фильтра —
 * показываются неактивными с пояснением.
 */
export function buildRulesSummary(counts: AutomationRulesSummary): AutomationRulesSummary {
  const summary: AutomationRulesSummary = {
    total: counts.total,
    active: counts.active,
    inactive: counts.inactive,
  };
  if (counts.draft !== undefined) summary.draft = counts.draft;
  if (counts.error !== undefined) summary.error = counts.error;
  return summary;
}

export function computeRulesSummary(
  rules: ReadonlyArray<Pick<AutomationRule, 'isActive'>>,
): { total: number; active: number; inactive: number } {
  const active = rules.filter((rule) => rule.isActive).length;
  return { total: rules.length, active, inactive: rules.length - active };
}

export function automationSummaryItems(summary: AutomationRulesSummary): AutomationSummaryItem[] {
  const items: AutomationSummaryItem[] = [
    {
      key: 'all',
      label: AUTOMATION_SUMMARY_LABELS.all,
      fullLabel: AUTOMATION_SUMMARY_FULL_LABELS.all,
      count: summary.total,
      status: '',
      disabled: false,
    },
    {
      key: 'active',
      label: AUTOMATION_SUMMARY_LABELS.active,
      fullLabel: AUTOMATION_SUMMARY_FULL_LABELS.active,
      count: summary.active,
      status: 'active',
      disabled: false,
    },
    {
      key: 'inactive',
      label: AUTOMATION_SUMMARY_LABELS.inactive,
      fullLabel: AUTOMATION_SUMMARY_FULL_LABELS.inactive,
      count: summary.inactive,
      status: 'inactive',
      disabled: false,
    },
  ];

  for (const key of ['draft', 'error'] as const) {
    const count = summary[key];
    if (typeof count === 'number' && count > 0) {
      items.push({
        key,
        label: AUTOMATION_RESERVED_SUMMARY_LABELS[key],
        fullLabel: AUTOMATION_RESERVED_SUMMARY_LABELS[key],
        count,
        status: null,
        disabled: true,
      });
    }
  }

  return items;
}

export function formatRulesSummaryText(summary: AutomationRulesSummary): string {
  return automationSummaryItems(summary)
    .filter((item) => !item.disabled)
    .map((item) => summaryItemText(item))
    .join(' · ');
}

export type AutomationRuleStatus = 'active' | 'inactive' | 'draft' | 'error';
export type AutomationRuleSwitchStatus = 'active' | 'inactive';

export const RULE_STATUS_LABELS: Record<AutomationRuleStatus, string> = {
  active: 'Активно',
  inactive: 'Выключено',
  draft: 'Черновик',
  error: 'Ошибка',
};

export type RuleStatusTheme = 'success' | 'normal' | 'warning' | 'danger';

export const RULE_STATUS_THEMES: Record<AutomationRuleStatus, RuleStatusTheme> = {
  active: 'success',
  inactive: 'normal',
  draft: 'warning',
  error: 'danger',
};

export const RESERVED_RULE_STATUSES = ['draft', 'error'] as const;
export type ReservedRuleStatus = (typeof RESERVED_RULE_STATUSES)[number];

export interface RuleStatusPresentation {
  kind: 'switch' | 'badge';
  status: AutomationRuleStatus;
  label: string;
  theme: RuleStatusTheme;
}

export function automationRuleStatus(
  rule: Pick<AutomationRule, 'isActive'>,
): AutomationRuleSwitchStatus {
  return rule.isActive ? 'active' : 'inactive';
}

/** Реальный статус из API: только active/inactive, переключатель. */
export function ruleStatusPresentation(
  rule: Pick<AutomationRule, 'isActive'>,
): RuleStatusPresentation {
  const status = automationRuleStatus(rule);
  return {
    kind: 'switch',
    status,
    label: RULE_STATUS_LABELS[status],
    theme: RULE_STATUS_THEMES[status],
  };
}

/**
 * Зарезервированные бейджи для будущих статусов без переключателя.
 * Сегодня API их не возвращает, поэтому UI их не выдумывает.
 */
export function reservedRuleStatusPresentation(
  status: ReservedRuleStatus,
): RuleStatusPresentation {
  return {
    kind: 'badge',
    status,
    label: RULE_STATUS_LABELS[status],
    theme: RULE_STATUS_THEMES[status],
  };
}

export const EMPTY_CONDITIONS_LABEL = 'Без условий';
export const EMPTY_CONDITIONS_TOOLTIP = 'Правило выполняется для всех событий сущности';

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

export interface RuleContentBadge {
  text: string;
  tooltip: string | null;
  empty: boolean;
}

export function ruleContentBadges(
  rule: Pick<AutomationRule, 'conditions' | 'actions'>,
): { conditions: RuleContentBadge; actions: RuleContentBadge } {
  const counts = ruleContentCounts(rule);
  return {
    conditions: {
      text: conditionsCountText(counts.conditions),
      tooltip: counts.conditions === 0 ? EMPTY_CONDITIONS_TOOLTIP : null,
      empty: counts.conditions === 0,
    },
    actions: {
      text: actionsCountText(counts.actions),
      tooltip: null,
      empty: counts.actions === 0,
    },
  };
}

export const PRIORITY_TOOLTIP = 'Приоритет выполнения: меньшее число — раньше';

export const RULE_ACTION_LABELS = {
  test: 'Тест (dry-run)',
  run: 'Запустить',
  edit: 'Изменить',
  duplicate: 'Копировать',
  moveUp: 'Переместить выше',
  moveDown: 'Переместить ниже',
  remove: 'Удалить',
} as const;

export const DEMO_BADGE_LABEL = 'Демо';

export interface RuleTitlePresentation {
  title: string;
  description: string | null;
  isDemo: boolean;
  originalTitle: string;
  originalDescription: string | null;
}

const SERVICE_PREFIX_RE = /^\s*crm\s*:\s*/i;
const DEMO_PREFIX_RE = /^\s*демо[\s-]*правило\s*:\s*/i;

function stripRulePrefixes(raw: string): { text: string; isDemo: boolean } {
  let text = raw.trim();
  let isDemo = false;
  for (let index = 0; index < 8; index += 1) {
    if (SERVICE_PREFIX_RE.test(text)) {
      text = text.replace(SERVICE_PREFIX_RE, '').trimStart();
      continue;
    }
    if (DEMO_PREFIX_RE.test(text)) {
      text = text.replace(DEMO_PREFIX_RE, '').trimStart();
      isDemo = true;
      continue;
    }
    break;
  }
  return { text: text.trimEnd(), isDemo };
}

/**
 * Чистит служебные префиксы имени/описания (`CRM:`, `Демо-правило:`),
 * в том числе вложенные и в любом порядке. Исходные строки сохраняются
 * для tooltip'ов.
 */
export function ruleTitlePresentation(
  rule: Pick<AutomationRule, 'name' | 'description'>,
): RuleTitlePresentation {
  const name = stripRulePrefixes(rule.name ?? '');
  const rawDescription = rule.description ?? '';
  const description = rawDescription.trim() === '' ? null : stripRulePrefixes(rawDescription);
  return {
    title: name.text !== '' ? name.text : (rule.name ?? '').trim() || 'Без названия',
    description:
      description !== null && description.text !== '' ? description.text : null,
    isDemo: name.isDemo || description?.isDemo === true,
    originalTitle: rule.name,
    originalDescription: rule.description,
  };
}

export interface RuleDateInfo {
  display: string;
  iso: string;
  tooltip: string;
  wasUpdated: boolean;
  label: 'Изменено' | 'Создано';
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
  const hasUpdated = typeof updated === 'string' && updated.trim() !== '';
  const source = hasUpdated ? updated : created;

  if (!source) {
    return {
      display: '—',
      iso: '',
      tooltip: 'Дата не указана',
      wasUpdated: false,
      label: 'Создано',
    };
  }

  const createdText = formatAutomationDateTime(created);
  const updatedText = hasUpdated ? formatAutomationDateTime(updated) : null;
  const tooltip = updatedText
    ? `Создано: ${createdText} · Изменено: ${updatedText}`
    : `Создано: ${createdText}`;

  return {
    display: formatDateRu(source),
    iso: source,
    tooltip,
    wasUpdated: hasUpdated,
    label: hasUpdated ? 'Изменено' : 'Создано',
  };
}

const OPERATOR_FALLBACK_LABELS: Record<string, string> = {
  eq: 'равно',
  neq: 'не равно',
  gt: 'больше',
  gte: 'больше или равно',
  lt: 'меньше',
  lte: 'меньше или равно',
  in: 'входит в',
  not_in: 'не входит в',
  contains: 'содержит',
  not_contains: 'не содержит',
  starts_with: 'начинается с',
  ends_with: 'заканчивается на',
  is_null: 'не заполнено',
  is_not_null: 'заполнено',
  between: 'между',
  changed_from: 'изменилось с',
  changed_to: 'изменилось на',
  field_ref: 'равно полю',
};

const ACTION_FALLBACK_LABELS: Record<string, string> = {
  create_task: 'Создать задачу',
  send_notification: 'Отправить уведомление',
  update_field: 'Обновить поле',
  delay: 'Отложить выполнение',
  branch: 'Условное ветвление',
  run_rule: 'Запустить другое правило',
  webhook: 'Вызвать webhook',
  change_stage: 'Сменить этап',
  assign_user: 'Назначить ответственного',
};

function humanizeCode(code: string): string {
  const cleaned = code.replace(/^custom\./, '').replace(/[_.]+/g, ' ').trim();
  return cleaned === '' ? code : cleaned;
}

function formatConditionValue(
  value: unknown,
  fieldMeta: AutomationFieldMeta | undefined,
  meta: AutomationMeta | undefined,
  entity: string,
): string {
  if (value === null || value === undefined) return '—';
  if (Array.isArray(value)) {
    return value.map((item) => formatConditionValue(item, fieldMeta, meta, entity)).join(', ');
  }
  if (typeof value === 'object') {
    const record = value as Record<string, unknown>;
    if (typeof record.field_ref === 'string' && record.field_ref !== '') {
      const refMeta = meta?.fields?.[entity]?.[record.field_ref];
      return refMeta?.label ?? humanizeCode(record.field_ref);
    }
    return JSON.stringify(value);
  }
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
  const fieldLabel = fieldMeta?.label ?? humanizeCode(node.field);
  const operatorLabel =
    meta?.operatorLabels?.[node.operator] ??
    OPERATOR_FALLBACK_LABELS[node.operator] ??
    humanizeCode(node.operator);

  if (node.operator === 'is_null' || node.operator === 'is_not_null') {
    return `${fieldLabel} ${operatorLabel}`;
  }
  return `${fieldLabel} ${operatorLabel} ${formatConditionValue(node.value, fieldMeta, meta, entity)}`;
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

function actionLabel(meta: AutomationMeta | undefined, code: string): string {
  return (
    meta?.actions.find((action) => action.code === code)?.label ??
    ACTION_FALLBACK_LABELS[code] ??
    humanizeCode(code)
  );
}

function describeActionList(
  actions: ReadonlyArray<AutomationRule['actions'][number]>,
  meta: AutomationMeta | undefined,
  prefix = '',
): string[] {
  const lines: string[] = [];
  for (const action of actions) {
    const label = actionLabel(meta, action.type);
    const params = formatActionParams(action.params);
    const base = params === '' ? label : `${label} (${params})`;
    lines.push(prefix === '' ? base : `${prefix}${base}`);

    if (action.type === 'branch') {
      const thenActions = Array.isArray(action.params.then)
        ? (action.params.then as AutomationRule['actions'])
        : [];
      const elseActions = Array.isArray(action.params.else)
        ? (action.params.else as AutomationRule['actions'])
        : [];
      lines.push(...describeActionList(thenActions, meta, `${prefix}  Тогда: `));
      lines.push(...describeActionList(elseActions, meta, `${prefix}  Иначе: `));
    }
  }
  return lines;
}

/** Человекочитаемые строки действий для раскрывающейся детали строки. */
export function describeRuleActions(
  rule: Pick<AutomationRule, 'actions'>,
  meta: AutomationMeta | undefined,
): string[] {
  return describeActionList(rule.actions, meta);
}
