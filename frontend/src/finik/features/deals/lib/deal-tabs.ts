/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export const DEAL_TAB_IDS = [
  'activities',
  'items',
  'invoices',
  'documents',
  'payments',
  'history',
] as const;

export type DealTabId = (typeof DEAL_TAB_IDS)[number];

export const DEAL_ACTIVITY_SEGMENT_IDS = ['all', 'tasks', 'comments', 'events'] as const;

export type DealActivitySegment = (typeof DEAL_ACTIVITY_SEGMENT_IDS)[number];

export const DEFAULT_DEAL_TAB: DealTabId = 'activities';
export const DEFAULT_ACTIVITY_SEGMENT: DealActivitySegment = 'all';

export const DEAL_ACTIVITY_SEGMENTS: ReadonlyArray<{
  id: DealActivitySegment;
  label: string;
}> = [
  { id: 'all', label: 'Все' },
  { id: 'tasks', label: 'Задачи' },
  { id: 'comments', label: 'Комментарии' },
  { id: 'events', label: 'События' },
];

export interface DealTabState {
  tab: DealTabId;
  segment: DealActivitySegment;
  /** Нужно ли переписать hash после нормализации legacy-значений. */
  legacyRedirect: boolean;
}

export function isDealTabId(value: string): value is DealTabId {
  return (DEAL_TAB_IDS as readonly string[]).includes(value);
}

export function isDealActivitySegment(value: string): value is DealActivitySegment {
  return (DEAL_ACTIVITY_SEGMENT_IDS as readonly string[]).includes(value);
}

/**
 * Разбирает legacy и актуальные значения `?tab=`/`?segment=`.
 *
 * Старые вкладки `tasks` и `comments` ведут в «Активности» с выбранным
 * сегментом, `postings` — в «Платежи». Возвращает флаг необходимости
 * заменить адрес, чтобы старые ссылки нормализовались на месте.
 */
export function parseDealTabState(search: string): DealTabState {
  const params = new URLSearchParams(search);
  const rawTab = params.get('tab');
  const rawSegment = params.get('segment');
  let tab: DealTabId = DEFAULT_DEAL_TAB;
  let segment: DealActivitySegment = isDealActivitySegment(rawSegment ?? '')
    ? (rawSegment as DealActivitySegment)
    : DEFAULT_ACTIVITY_SEGMENT;
  let legacyRedirect = false;

  if (rawTab === 'tasks') {
    tab = 'activities';
    segment = 'tasks';
    legacyRedirect = true;
  } else if (rawTab === 'comments') {
    tab = 'activities';
    segment = 'comments';
    legacyRedirect = true;
  } else if (rawTab === 'postings') {
    tab = 'payments';
    legacyRedirect = true;
  } else if (rawTab === 'feed' || rawTab === 'activity') {
    tab = 'activities';
    legacyRedirect = true;
  } else if (rawTab !== null && isDealTabId(rawTab)) {
    tab = rawTab;
    if (rawTab !== 'activities' && rawSegment !== null) {
      legacyRedirect = true;
    }
  } else if (rawTab !== null) {
    legacyRedirect = true;
  }

  if (rawSegment !== null && !isDealActivitySegment(rawSegment)) {
    segment = DEFAULT_ACTIVITY_SEGMENT;
    legacyRedirect = true;
  }

  return { tab, segment, legacyRedirect };
}

/** Активная вкладка из текущего hash (`#/deals/1?tab=history`). */
export function dealTabStateFromHash(hash?: string): DealTabState {
  if (typeof window === 'undefined') {
    return { tab: DEFAULT_DEAL_TAB, segment: DEFAULT_ACTIVITY_SEGMENT, legacyRedirect: false };
  }
  const source = hash ?? window.location.hash;
  const queryIndex = source.indexOf('?');
  const search = queryIndex === -1 ? '' : source.slice(queryIndex + 1);
  return parseDealTabState(search);
}

/** Совместимость со старым импортом: активная вкладка из hash. */
export function dealTabFromHash(): DealTabId {
  return dealTabStateFromHash().tab;
}

/**
 * Пишет `tab` (и при необходимости `segment`) в hash-query, сохраняя
 * остальные параметры (фильтры истории и т.п.).
 */
export function writeDealTabToHash(tab: DealTabId, segment?: DealActivitySegment): void {
  if (typeof window === 'undefined') return;

  const hash = window.location.hash;
  const [path, query = ''] = hash.replace(/^#/, '').split('?');
  const params = new URLSearchParams(query);
  params.set('tab', tab);
  if (tab === 'activities' && segment !== undefined) {
    if (segment === DEFAULT_ACTIVITY_SEGMENT) params.delete('segment');
    else params.set('segment', segment);
  } else if (tab !== 'activities') {
    params.delete('segment');
  }
  const search = params.toString();
  const nextHash = `#${path}${search ? `?${search}` : ''}`;

  if (nextHash !== hash) {
    window.history.replaceState(null, '', nextHash);
  }
}

/** Читает сегмент активностей из hash (для legacy `?tab=tasks/comments`). */
export function activitySegmentFromHash(search: string): DealActivitySegment {
  return parseDealTabState(search).segment;
}

export function normalizeDealHashTab(hash: string): string {
  const queryIndex = hash.indexOf('?');
  if (queryIndex === -1) return hash;
  const path = hash.slice(0, queryIndex);
  const state = parseDealTabState(hash.slice(queryIndex + 1));
  if (!state.legacyRedirect) return hash;
  const params = new URLSearchParams(hash.slice(queryIndex + 1));
  params.set('tab', state.tab);
  if (state.tab === 'activities' && state.segment !== DEFAULT_ACTIVITY_SEGMENT) {
    params.set('segment', state.segment);
  } else {
    params.delete('segment');
  }
  const search = params.toString();
  return search ? `${path}?${search}` : path;
}
