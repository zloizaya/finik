/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { isModuleEnabled, type ModuleMap, type ModuleKey } from '../../../entities/module';
import { getSettingMetadata } from './settings-metadata';

export type SettingsTab =
  | 'system'
  | 'payroll'
  | 'modules'
  | 'bank'
  | 'bots'
  | 'crm'
  | 'tasks'
  | 'absences'
  | 'onec'
  | 'dadata'
  | 'salebot'
  | 'bizon365'
  | 'uis'
  | 'wazzup'
  | 'currency'
  | 'templates'
  | 'numbering'
  | 'security';

export type SettingsGroupId = 'general' | 'integrations' | 'workflows' | 'documents' | 'security';

export interface SettingsGroupDefinition {
  id: SettingsGroupId;
  label: string;
  tabs: readonly SettingsTab[];
}

export interface SettingsGroupWithTabs {
  group: SettingsGroupDefinition;
  tabs: SettingsTab[];
}

export const SETTINGS_GROUPS: readonly SettingsGroupDefinition[] = [
  {
    id: 'general',
    label: 'Общее',
    tabs: ['system', 'payroll', 'modules', 'currency'],
  },
  {
    id: 'integrations',
    label: 'Интеграции',
    tabs: ['bank', 'bots', 'crm', 'onec', 'dadata', 'salebot', 'bizon365', 'uis', 'wazzup'],
  },
  {
    id: 'workflows',
    label: 'Рабочие процессы',
    tabs: ['tasks', 'absences'],
  },
  {
    id: 'documents',
    label: 'Документы',
    tabs: ['templates', 'numbering'],
  },
  {
    id: 'security',
    label: 'Безопасность',
    tabs: ['security'],
  },
];

export const SETTINGS_TABS: readonly SettingsTab[] = SETTINGS_GROUPS.flatMap(
  (group) => group.tabs,
);

export const TAB_MODULE: Partial<Record<SettingsTab, ModuleKey>> = {
  bank: 'bank',
  bots: 'bot',
  crm: 'crm',
  tasks: 'task',
  absences: 'absence',
  onec: 'onec',
  dadata: 'dadata',
  salebot: 'salebot',
  bizon365: 'bizon365',
  uis: 'uis',
  wazzup: 'wazzup',
  templates: 'document-template',
};

export const TAB_LABELS: Record<SettingsTab, string> = {
  system: 'Системные',
  payroll: 'Зарплата',
  modules: 'Модули',
  bank: 'Банки',
  bots: 'Мессенджеры',
  crm: 'CRM',
  tasks: 'Задачи',
  absences: 'Отсутствия',
  onec: '1С',
  dadata: 'DaData',
  salebot: 'Salebot',
  bizon365: 'Bizon365',
  uis: 'UIS Телефония',
  wazzup: 'Wazzup',
  currency: 'Валюты',
  templates: 'Шаблоны документов',
  numbering: 'Нумерация документов',
  security: 'Безопасность',
};

/** Дополнительные поисковые слова для вкладок, которых нет в их названии. */
const TAB_KEYWORDS: Partial<Record<SettingsTab, readonly string[]>> = {
  system: ['приложение', 'ндс', 'ставка', 'экспорт', 'бюджет', 'закупки', 'дивиденды', 'платежи'],
  payroll: ['зарплата', 'фот', 'ндфл', 'выплаты', 'начисления'],
  modules: ['модули', 'подключение модулей', 'возможности'],
  bank: ['банки', 'банковские подключения', 'синхронизация'],
  bots: ['мессенджеры', 'telegram', 'телеграм', 'бот'],
  crm: ['crm', 'сделки', 'воронки'],
  tasks: ['задачи', 'статусы', 'этапы', 'воркспейсы', 'проекты'],
  absences: ['отсутствия', 'отпуска', 'больничные'],
  onec: ['1с', '1c', 'обмен', 'вебхук'],
  dadata: ['dadata', 'контрагенты', 'подсказки', 'адреса'],
  salebot: ['salebot', 'интеграция', 'клиенты'],
  bizon365: ['bizon365', 'вебинары'],
  uis: ['uis', 'телефония', 'звонки'],
  wazzup: ['wazzup', 'whatsapp', 'ватсап', 'мессенджер'],
  currency: ['валюты', 'курсы', 'курс валют'],
  templates: ['шаблоны', 'документы', 'договоры', 'счета'],
  numbering: ['нумерация', 'номера документов', 'счет', 'счёт'],
  security: ['безопасность', 'очистка данных', 'защита'],
};

/** Ключи метаданных настроек, относящиеся к вкладке (для поиска по названиям и описаниям). */
const TAB_SETTING_KEYS: Partial<Record<SettingsTab, readonly string[]>> = {
  system: [
    'vat.rate',
    'vat.retro_rules',
    'export.format',
    'budget.warning_threshold',
    'purchase.approval_threshold',
    'dividend.safe_ratio',
    'payment.execution.default_channel',
  ],
  payroll: [
    'payroll.amount_display',
    'payroll.default_ndfl_payer',
    'payroll.default_payout_frequency',
    'payroll.default_payment_day',
    'payroll.default_payment_day_2',
    'payroll.default_payment_weekday',
  ],
  currency: ['currency.default'],
  crm: ['crm.default_currency', 'crm.auto_lose_overdue_days', 'crm.managers_see_only_own_deals'],
  onec: ['1c.webhook_url'],
};

export const SETTINGS_TAB_STORAGE_KEY = 'finik.settings.tab';
export const SETTINGS_NAV_COLLAPSED_STORAGE_KEY = 'finik.settings.nav.collapsed';
export const SETTINGS_NAV_GROUPS_STORAGE_KEY = 'finik.settings.nav.groups';

export type SettingsGroupExpansion = Partial<Record<SettingsGroupId, boolean>>;

export interface SettingsSearchSegment {
  text: string;
  match: boolean;
}

/** Разбивает строку на совпавшие и не совпавшие с поисковым запросом фрагменты. */
export function splitSettingsSearchHighlight(
  text: string,
  query: string,
): SettingsSearchSegment[] {
  const tokens = normalizeSearchText(query).split(/\s+/).filter(Boolean);
  if (tokens.length === 0 || text === '') return [{ text, match: false }];

  const lowerText = text.toLowerCase().replace(/ё/g, 'е');
  const ranges: Array<[number, number]> = [];
  for (const token of tokens) {
    let from = 0;
    while (from < lowerText.length) {
      const index = lowerText.indexOf(token, from);
      if (index === -1) break;
      ranges.push([index, index + token.length]);
      from = index + token.length;
    }
  }
  if (ranges.length === 0) return [{ text, match: false }];

  ranges.sort((a, b) => a[0] - b[0]);
  const merged: Array<[number, number]> = [];
  for (const range of ranges) {
    const last = merged[merged.length - 1];
    if (last && range[0] <= last[1]) {
      last[1] = Math.max(last[1], range[1]);
    } else {
      merged.push([...range]);
    }
  }

  const segments: SettingsSearchSegment[] = [];
  let cursor = 0;
  for (const [start, end] of merged) {
    if (start > cursor) segments.push({ text: text.slice(cursor, start), match: false });
    segments.push({ text: text.slice(start, end), match: true });
    cursor = end;
  }
  if (cursor < text.length) segments.push({ text: text.slice(cursor), match: false });
  return segments;
}

export function readSettingsNavCollapsed(
  storage: Pick<Storage, 'getItem'> | null | undefined,
): boolean | null {
  if (!storage) return null;
  try {
    const raw = storage.getItem(SETTINGS_NAV_COLLAPSED_STORAGE_KEY);
    if (raw === '1' || raw === 'true') return true;
    if (raw === '0' || raw === 'false') return false;
    return null;
  } catch {
    return null;
  }
}

export function writeSettingsNavCollapsed(
  storage: Pick<Storage, 'setItem'> | null | undefined,
  collapsed: boolean,
): void {
  if (!storage) return;
  try {
    storage.setItem(SETTINGS_NAV_COLLAPSED_STORAGE_KEY, collapsed ? '1' : '0');
  } catch {
    // storage unavailable — ignore
  }
}

export function readSettingsGroupExpansion(
  storage: Pick<Storage, 'getItem'> | null | undefined,
): SettingsGroupExpansion {
  if (!storage) return {};
  try {
    const raw = storage.getItem(SETTINGS_NAV_GROUPS_STORAGE_KEY);
    if (!raw) return {};
    const parsed: unknown = JSON.parse(raw);
    if (!parsed || typeof parsed !== 'object') return {};
    const result: SettingsGroupExpansion = {};
    for (const group of SETTINGS_GROUPS) {
      const value = (parsed as Record<string, unknown>)[group.id];
      if (typeof value === 'boolean') result[group.id] = value;
    }
    return result;
  } catch {
    return {};
  }
}

export function writeSettingsGroupExpansion(
  storage: Pick<Storage, 'setItem'> | null | undefined,
  expansion: SettingsGroupExpansion,
): void {
  if (!storage) return;
  try {
    storage.setItem(SETTINGS_NAV_GROUPS_STORAGE_KEY, JSON.stringify(expansion));
  } catch {
    // storage unavailable — ignore
  }
}

export function isSettingsTab(value: string | null | undefined): value is SettingsTab {
  return typeof value === 'string' && (SETTINGS_TABS as readonly string[]).includes(value);
}

export function normalizeSettingsTab(value: string | null | undefined): SettingsTab | null {
  if (typeof value !== 'string') return null;
  const normalized = value === 'document-templates' ? 'templates' : value;
  return isSettingsTab(normalized) ? normalized : null;
}

export function settingsGroupForTab(tab: SettingsTab): SettingsGroupDefinition | undefined {
  return SETTINGS_GROUPS.find((group) => group.tabs.includes(tab));
}

export function settingsGroupIdForTab(tab: SettingsTab): SettingsGroupId | undefined {
  return settingsGroupForTab(tab)?.id;
}

function normalizeSearchText(value: string): string {
  return value
    .toLowerCase()
    .replace(/ё/g, 'е')
    .replace(/[^a-zа-я0-9]+/gi, ' ')
    .trim();
}

function tabSearchText(tab: SettingsTab, group: SettingsGroupDefinition): string {
  const parts: string[] = [
    group.label,
    TAB_LABELS[tab],
    tab,
    ...(TAB_KEYWORDS[tab] ?? []),
  ];

  for (const key of TAB_SETTING_KEYS[tab] ?? []) {
    parts.push(key);
    const meta = getSettingMetadata(key);
    if (meta) {
      parts.push(meta.label, meta.description);
    }
  }

  return parts.join(' ');
}

export interface SettingsVisibilityInput {
  fullSettings: boolean;
  taskSettings: boolean;
  absenceSettings: boolean;
  numberingVisible: boolean;
  modules: ModuleMap | undefined;
}

/** Видимые вкладки с учётом RBAC и включённых модулей. */
export function visibleSettingsTabs({
  fullSettings,
  taskSettings,
  absenceSettings,
  numberingVisible,
  modules,
}: SettingsVisibilityInput): SettingsTab[] {
  const moduleVisible = (tab: SettingsTab) => {
    const moduleKey = TAB_MODULE[tab];
    return moduleKey === undefined || isModuleEnabled(modules, moduleKey);
  };

  if (fullSettings) {
    return SETTINGS_TABS.filter((tab) => {
      if (tab === 'numbering') return numberingVisible;
      return moduleVisible(tab) && (tab !== 'absences' || absenceSettings);
    });
  }

  // Узкий доступ: manager/accountant открывают read-only «Задачи» и «Нумерацию документов».
  const narrow: SettingsTab[] = [];
  if (numberingVisible) narrow.push('numbering');
  if (taskSettings && moduleVisible('tasks')) narrow.push('tasks');
  return narrow;
}

/** Группы с непустым списком видимых вкладок. */
export function visibleSettingsGroups(
  visibleTabs: readonly SettingsTab[],
): SettingsGroupWithTabs[] {
  const visible = new Set(visibleTabs);
  return SETTINGS_GROUPS.map((group) => ({
    group,
    tabs: group.tabs.filter((tab) => visible.has(tab)),
  })).filter((item) => item.tabs.length > 0);
}

/**
 * Поиск по видимым вкладкам, названиям групп, ключевым словам и метаданным настроек.
 * Пустой запрос возвращает пустой список (обычная навигация остаётся на месте).
 */
export function searchSettingsGroups(
  visibleTabs: readonly SettingsTab[],
  query: string,
): SettingsGroupWithTabs[] {
  const normalizedQuery = normalizeSearchText(query);
  if (normalizedQuery === '') return [];

  const tokens = normalizedQuery.split(/\s+/).filter(Boolean);
  const visible = new Set(visibleTabs);

  return SETTINGS_GROUPS.map((group) => {
    const groupTabs = group.tabs.filter((tab) => visible.has(tab));
    if (groupTabs.length === 0) return null;

    const normalizedGroupLabel = normalizeSearchText(group.label);
    const groupMatches = tokens.every((token) => normalizedGroupLabel.includes(token));

    const tabs = groupTabs.filter((tab) => {
      if (groupMatches) return true;
      const haystack = normalizeSearchText(tabSearchText(tab, group));
      return tokens.every((token) => haystack.includes(token));
    });

    return tabs.length > 0 ? { group, tabs } : null;
  }).filter((item): item is SettingsGroupWithTabs => item !== null);
}

/** Нижний регистр, ё→е и токенизация — общая нормализация для поиска и тестов. */
export function normalizeSettingsSearch(value: string): string {
  return normalizeSearchText(value);
}

export function parseSettingsTabFromHash(hash: string | null | undefined): SettingsTab | null {
  if (!hash) return null;
  const queryIndex = hash.indexOf('?');
  if (queryIndex === -1) return null;
  const raw = new URLSearchParams(hash.slice(queryIndex + 1)).get('tab');
  return normalizeSettingsTab(raw);
}

export function resolveInitialSettingsTab({
  hash,
  stored,
  fallback,
}: {
  hash: string | null | undefined;
  stored: string | null | undefined;
  fallback: SettingsTab;
}): SettingsTab {
  return parseSettingsTabFromHash(hash) ?? normalizeSettingsTab(stored) ?? fallback;
}

export function buildSettingsTabHash(currentHash: string, tab: SettingsTab): string {
  const hash = currentHash || '#/settings';
  const queryIndex = hash.indexOf('?');
  const params = new URLSearchParams(queryIndex === -1 ? '' : hash.slice(queryIndex + 1));
  params.set('tab', tab);
  const base = queryIndex === -1 ? hash : hash.slice(0, queryIndex);
  return `${base}?${params.toString()}`;
}

export function readSettingsTabStorage(
  storage: Pick<Storage, 'getItem'> | null | undefined,
): SettingsTab | null {
  if (!storage) return null;
  try {
    const raw = storage.getItem(SETTINGS_TAB_STORAGE_KEY);
    return normalizeSettingsTab(raw);
  } catch {
    return null;
  }
}

export function writeSettingsTabStorage(
  storage: Pick<Storage, 'setItem'> | null | undefined,
  tab: SettingsTab,
): void {
  if (!storage) return;
  try {
    storage.setItem(SETTINGS_TAB_STORAGE_KEY, tab);
  } catch {
    // storage unavailable — ignore
  }
}
