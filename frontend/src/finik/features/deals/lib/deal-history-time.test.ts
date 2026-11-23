/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  formatHistoryDateTime,
  formatHistoryRelative,
  groupHistoryEntries,
  historyDateKey,
  historyDateLabel,
} from './deal-history-time';

const NOW = new Date(2026, 10, 23, 12, 0, 0);

describe('deal history time helpers', () => {
  it('keeps seconds when the API returns them', () => {
    expect(formatHistoryDateTime('2026-11-23 14:05:09')).toBe('23.11.2026, 14:05:09');
    expect(formatHistoryDateTime('2026-11-23')).toBe('23.11.2026');
  });

  it('renders a relative time for the timeline', () => {
    expect(formatHistoryRelative('2026-11-23 10:00:00', NOW.getTime())).toBe('2 часа назад');
    expect(formatHistoryRelative('2026-11-23 11:59:50', NOW.getTime())).toBe('только что');
  });

  it('labels date groups as today, yesterday or a full date', () => {
    expect(historyDateLabel('2026-11-23', NOW)).toBe('Сегодня');
    expect(historyDateLabel('2026-11-22', NOW)).toBe('Вчера');
    expect(historyDateLabel('2026-11-20', NOW)).toContain('20 ноября');
    expect(historyDateKey('2026-11-23 10:00:00')).toBe('2026-11-23');
  });

  it('groups sorted entries by day without reordering them', () => {
    const groups = groupHistoryEntries(
      [
        { occurredAt: '2026-11-23 12:00:00' },
        { occurredAt: '2026-11-23 10:00:00' },
        { occurredAt: '2026-11-22 18:00:00' },
      ],
      NOW,
    );

    expect(groups.map((group) => group.label)).toEqual(['Сегодня', 'Вчера']);
    expect(groups[0]?.entries).toHaveLength(2);
    expect(groups[1]?.entries).toHaveLength(1);
  });
});
