/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  auditPeriodLabel,
  buildAuditPeriodRange,
  countActiveAuditFilters,
  DEFAULT_AUDIT_FILTERS,
  parseAuditFilters,
  pluralizeRu,
  toAuditFilters,
  toAuditQuery,
} from './audit-filters';

const NOW = new Date(2026, 11, 9, 15, 30); // 9 декабря 2026, локальное время

describe('audit filters', () => {
  it('parses empty URL into defaults', () => {
    expect(parseAuditFilters(new URLSearchParams())).toEqual(DEFAULT_AUDIT_FILTERS);
  });

  it('parses and validates the full URL state', () => {
    const parsed = parseAuditFilters(
      new URLSearchParams({
        entityType: 'rbac_role',
        entityId: '8',
        userId: '2',
        action: 'update',
        period: 'custom',
        from: '2026-12-01',
        to: '2026-12-09',
        sort: 'user',
        order: 'asc',
        page: '2',
        perPage: '100',
      }),
    );

    expect(parsed).toMatchObject({
      entityType: 'rbac_role',
      entityId: '8',
      userId: '2',
      action: 'update',
      period: 'custom',
      from: '2026-12-01',
      to: '2026-12-09',
      sort: 'user',
      order: 'asc',
      page: 2,
      perPage: 100,
    });
  });

  it('falls back for unknown URL values', () => {
    const parsed = parseAuditFilters(
      new URLSearchParams({
        entityType: 'Not Valid!',
        entityId: 'abc',
        userId: '---',
        action: 'drop',
        period: 'century',
        from: '2026-12-09',
        to: '2026-12-01',
        sort: 'salary',
        order: 'sideways',
        page: '-1',
        perPage: '999',
      }),
    );

    expect(parsed.entityType).toBe('');
    expect(parsed.entityId).toBe('');
    expect(parsed.userId).toBe('');
    expect(parsed.action).toBe('all');
    expect(parsed.period).toBe('all');
    expect(parsed.from).toBe('');
    expect(parsed.to).toBe('');
    expect(parsed.sort).toBe('createdAt');
    expect(parsed.order).toBe('desc');
    expect(parsed.page).toBe(1);
    expect(parsed.perPage).toBe(50);
  });

  it('rejects a custom period with an inverted range', () => {
    const parsed = parseAuditFilters(
      new URLSearchParams({ period: 'custom', from: '2026-12-09', to: '2026-12-01' }),
    );

    expect(parsed.period).toBe('all');
  });

  it('builds preset ranges inclusively', () => {
    expect(buildAuditPeriodRange({ period: 'today', from: '', to: '' }, NOW)).toEqual({
      from: '2026-12-09',
      to: '2026-12-09',
    });
    expect(buildAuditPeriodRange({ period: 'yesterday', from: '', to: '' }, NOW)).toEqual({
      from: '2026-12-08',
      to: '2026-12-08',
    });
    expect(buildAuditPeriodRange({ period: 'week', from: '', to: '' }, NOW)).toEqual({
      from: '2026-12-03',
      to: '2026-12-09',
    });
    expect(buildAuditPeriodRange({ period: 'month', from: '', to: '' }, NOW)).toEqual({
      from: '2026-11-10',
      to: '2026-12-09',
    });
    expect(
      buildAuditPeriodRange(
        { period: 'custom', from: '2026-12-01', to: '2026-12-09' },
        NOW,
      ),
    ).toEqual({ from: '2026-12-01', to: '2026-12-09' });
    expect(buildAuditPeriodRange({ period: 'all', from: '', to: '' }, NOW)).toBeNull();
  });

  it('converts state into API query params', () => {
    const state = {
      ...DEFAULT_AUDIT_FILTERS,
      entityType: 'wallet',
      entityId: '42',
      userId: '2',
      action: 'update' as const,
      period: 'week' as const,
      sort: 'user' as const,
      order: 'asc' as const,
      page: 3,
      perPage: 20,
    };

    expect(toAuditFilters(state, NOW)).toMatchObject({
      entityType: 'wallet',
      entityId: '42',
      userId: '2',
      action: 'update',
      from: '2026-12-03',
      to: '2026-12-09',
      sort: 'user',
      order: 'asc',
    });
    expect(toAuditQuery(state, NOW)).toMatchObject({ page: 3, perPage: 20 });
  });

  it('counts active filters and ignores pagination', () => {
    expect(countActiveAuditFilters(DEFAULT_AUDIT_FILTERS)).toBe(0);
    expect(
      countActiveAuditFilters({
        ...DEFAULT_AUDIT_FILTERS,
        entityType: 'wallet',
        action: 'delete',
        period: 'week',
        sort: 'user',
        order: 'asc',
        page: 5,
      }),
    ).toBe(4);
  });

  it('labels periods and pluralizes counts', () => {
    expect(auditPeriodLabel({ period: 'all', from: '', to: '' })).toBe('Все время');
    expect(auditPeriodLabel({ period: 'week', from: '', to: '' })).toBe('7 дней');
    expect(
      auditPeriodLabel({ period: 'custom', from: '2026-12-01', to: '2026-12-09' }),
    ).toBe('01.12.2026 — 09.12.2026');

    expect(pluralizeRu(1, ['событие', 'события', 'событий'])).toBe('событие');
    expect(pluralizeRu(3, ['событие', 'события', 'событий'])).toBe('события');
    expect(pluralizeRu(11, ['событие', 'события', 'событий'])).toBe('событий');
  });
  it('accepts sync action in URL and query', () => {
    const parsed = parseAuditFilters(new URLSearchParams({ action: 'sync' }));
    expect(parsed.action).toBe('sync');
    expect(toAuditFilters({ ...DEFAULT_AUDIT_FILTERS, action: 'sync' }).action).toBe('sync');
  });

});
