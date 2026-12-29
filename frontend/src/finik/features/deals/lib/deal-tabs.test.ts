/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  isDealActivitySegment,
  isDealTabId,
  normalizeDealHashTab,
  parseDealTabState,
} from './deal-tabs';

describe('deal tab routing', () => {
  it('defaults to activities/all for empty or unknown query', () => {
    expect(parseDealTabState('')).toEqual({
      tab: 'activities',
      segment: 'all',
      legacyRedirect: false,
    });
    expect(parseDealTabState('tab=unknown&segment=nope')).toEqual({
      tab: 'activities',
      segment: 'all',
      legacyRedirect: true,
    });
  });

  it('redirects legacy tasks/comments tabs into activities segments', () => {
    expect(parseDealTabState('tab=tasks')).toEqual({
      tab: 'activities',
      segment: 'tasks',
      legacyRedirect: true,
    });
    expect(parseDealTabState('tab=comments')).toEqual({
      tab: 'activities',
      segment: 'comments',
      legacyRedirect: true,
    });
    expect(normalizeDealHashTab('#/deals/5?tab=tasks&foo=1')).toBe(
      '#/deals/5?tab=activities&foo=1&segment=tasks',
    );
  });

  it('keeps modern tabs and segments and maps legacy postings to payments', () => {
    expect(parseDealTabState('tab=items')).toEqual({
      tab: 'items',
      segment: 'all',
      legacyRedirect: false,
    });
    expect(parseDealTabState('tab=activities&segment=events')).toEqual({
      tab: 'activities',
      segment: 'events',
      legacyRedirect: false,
    });
    expect(parseDealTabState('tab=postings')).toEqual({
      tab: 'payments',
      segment: 'all',
      legacyRedirect: true,
    });
    expect(normalizeDealHashTab('#/deals/5?tab=postings')).toBe(
      '#/deals/5?tab=payments',
    );
  });

  it('drops segment outside of activities when normalizing', () => {
    expect(parseDealTabState('tab=history&segment=comments').legacyRedirect).toBe(true);
    expect(normalizeDealHashTab('#/deals/5?tab=history&segment=comments')).toBe(
      '#/deals/5?tab=history',
    );
  });

  it('exposes type guards for ids', () => {
    expect(isDealTabId('activities')).toBe(true);
    expect(isDealTabId('tasks')).toBe(false);
    expect(isDealActivitySegment('comments')).toBe(true);
    expect(isDealActivitySegment('unknown')).toBe(false);
  });
});
