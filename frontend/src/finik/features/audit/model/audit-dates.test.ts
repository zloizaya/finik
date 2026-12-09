/*
 * Finik — система управления финансовым учётом
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { AuditLog } from '../../../entities/audit';
import { auditDateKey, auditDateLabel, groupAuditLogs } from './audit-dates';

const NOW = new Date(2026, 11, 9, 12, 0);

function log(id: number, createdAt: string): AuditLog {
  return {
    id,
    entityType: 'wallet',
    entityId: '1',
    action: 'update',
    userId: '1',
    changes: {},
    createdAt,
  };
}

describe('audit dates', () => {
  it('labels today and yesterday', () => {
    expect(auditDateKey('2026-12-09 10:00:00')).toBe('2026-12-09');
    expect(auditDateLabel('2026-12-09', NOW)).toBe('Сегодня');
    expect(auditDateLabel('2026-12-08', NOW)).toBe('Вчера');
    expect(auditDateLabel('2026-12-07', NOW)).toContain('декабря');
  });

  it('merges non-consecutive rows of the same day', () => {
    const groups = groupAuditLogs(
      [
        log(1, '2026-12-09 10:00:00'),
        log(2, '2026-12-08 11:00:00'),
        log(3, '2026-12-09 12:00:00'),
      ],
      NOW,
    );

    expect(groups).toHaveLength(2);
    expect(groups[0]?.key).toBe('2026-12-09');
    expect(groups[0]?.logs.map((item) => item.id)).toEqual([1, 3]);
    expect(groups[1]?.key).toBe('2026-12-08');
  });

  it('orders day groups ascending when asked', () => {
    const groups = groupAuditLogs(
      [log(1, '2026-12-09 10:00:00'), log(2, '2026-12-08 11:00:00')],
      NOW,
      'asc',
    );

    expect(groups.map((group) => group.key)).toEqual(['2026-12-08', '2026-12-09']);
  });
});
