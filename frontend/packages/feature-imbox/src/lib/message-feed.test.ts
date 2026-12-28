/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { ImboxMessage } from '@/finik/entities/imbox';
import {
  buildMessageFeed,
  deliveryStatusLabel,
  isOutgoingMessageError,
  mergeImboxMessages,
  normalizeImboxMessages,
} from './message-feed';

function message(
  id: number,
  overrides: Partial<ImboxMessage> & Pick<ImboxMessage, 'direction' | 'createdAt'>,
): ImboxMessage {
  return {
    id,
    conversationId: 973,
    externalMessageId: `ext-${id}`,
    directionLabel: overrides.direction === 'in' ? 'Входящее' : 'Исходящее',
    senderType: overrides.direction === 'in' ? 'client' : 'user',
    senderTypeLabel: overrides.direction === 'in' ? 'Клиент' : 'Сотрудник',
    senderName: null,
    senderAvatarUrl: null,
    text: null,
    mediaUrl: null,
    mediaType: null,
    mediaMetadata: null,
    attachments: [],
    deliveryStatus: null,
    readAt: null,
    isRead: false,
    updatedAt: null,
    ...overrides,
  };
}

function localIso(year: number, month: number, day: number, hours: number, minutes: number): string {
  return new Date(year, month - 1, day, hours, minutes, 0).toISOString();
}

describe('message-feed', () => {
  it('orders production conversation by id ASC even when incoming timestamps are earlier', () => {
    const production = [
      message(5032, {
        direction: 'out',
        createdAt: localIso(2026, 12, 28, 14, 6),
        text: 'Тг подрубить?',
        deliveryStatus: 'sent',
        senderName: 'Сергей Дёмин',
      }),
      message(5030, {
        direction: 'in',
        createdAt: localIso(2026, 12, 28, 14, 5),
        text: 'Ахахаха.... Работает-)))',
        senderName: 'Иван Петров',
      }),
      message(5029, {
        direction: 'out',
        createdAt: localIso(2026, 12, 28, 14, 5),
        text: 'ответ из финика',
        deliveryStatus: 'read',
        isRead: true,
        senderName: 'Сергей Дёмин',
      }),
      message(5028, {
        direction: 'in',
        createdAt: localIso(2026, 12, 28, 14, 4),
        text: 'Тест',
        senderName: 'Иван Петров',
      }),
      message(5031, {
        direction: 'out',
        createdAt: localIso(2026, 12, 28, 14, 6),
        text: '🥳',
        deliveryStatus: 'sent',
        senderName: 'Сергей Дёмин',
      }),
    ];

    const ordered = normalizeImboxMessages(production);
    expect(ordered.map((item) => item.id)).toEqual([5028, 5029, 5030, 5031, 5032]);
    expect(ordered.map((item) => item.direction)).toEqual(['in', 'out', 'in', 'out', 'out']);
  });

  it('dedupes repeated webhook messages by id and keeps the most complete status', () => {
    const base = message(5029, {
      direction: 'out',
      createdAt: localIso(2026, 12, 28, 14, 5),
      text: 'ответ из финика',
      deliveryStatus: 'sent',
      updatedAt: localIso(2026, 12, 28, 14, 5),
    });
    const delivered = message(5029, {
      direction: 'out',
      createdAt: localIso(2026, 12, 28, 14, 5),
      text: 'ответ из финика',
      deliveryStatus: 'delivered',
      updatedAt: localIso(2026, 12, 28, 14, 6),
    });
    const read = message(5029, {
      direction: 'out',
      createdAt: localIso(2026, 12, 28, 14, 5),
      text: 'ответ из финика',
      deliveryStatus: 'read',
      isRead: true,
      readAt: localIso(2026, 12, 28, 14, 7),
      updatedAt: localIso(2026, 12, 28, 14, 7),
    });

    const merged = mergeImboxMessages([base, read], [delivered, read, base]);
    expect(merged).toHaveLength(1);
    expect(merged[0]?.deliveryStatus).toBe('read');
    expect(merged[0]?.isRead).toBe(true);
  });

  it('groups consecutive same-author messages and separates date boundaries', () => {
    const rows = buildMessageFeed(
      [
        message(1, {
          direction: 'in',
          createdAt: localIso(2026, 12, 27, 23, 50),
          senderName: 'Иван Петров',
        }),
        message(2, {
          direction: 'out',
          createdAt: localIso(2026, 12, 28, 10, 0),
          senderName: 'Сергей Дёмин',
        }),
        message(3, {
          direction: 'out',
          createdAt: localIso(2026, 12, 28, 10, 1),
          senderName: 'Сергей Дёмин',
        }),
        message(4, {
          direction: 'out',
          createdAt: localIso(2026, 12, 28, 10, 2),
          senderName: 'Сергей Дёмин',
        }),
        message(5, {
          direction: 'in',
          createdAt: localIso(2026, 12, 28, 10, 3),
          senderName: 'Иван Петров',
        }),
        message(6, {
          direction: 'in',
          createdAt: localIso(2026, 12, 28, 10, 4),
          senderName: 'Иван Петров',
        }),
        message(7, {
          direction: 'out',
          createdAt: localIso(2026, 12, 28, 10, 5),
          senderName: 'Сергей Дёмин',
        }),
      ],
      new Date(2026, 11, 28, 12, 0),
    );

    expect(rows.map((row) => (row.type === 'date' ? `date:${row.label}` : row.message.id))).toEqual(
      ['date:Вчера', 1, 'date:Сегодня', 2, 3, 4, 5, 6, 7],
    );
    const messageRows = rows.filter((row) => row.type === 'message');
    expect(messageRows.map((row) => row.groupPosition)).toEqual([
      'single',
      'first',
      'middle',
      'last',
      'first',
      'last',
      'single',
    ]);
    expect(messageRows.map((row) => row.showAuthor)).toEqual([
      true,
      true,
      false,
      false,
      true,
      false,
      true,
    ]);
  });

  it('maps delivery statuses including explicit error', () => {
    const base = { direction: 'out' as const, createdAt: localIso(2026, 12, 28, 10, 0) };
    const sent = message(1, { ...base, deliveryStatus: 'sent' });
    const delivered = message(2, { ...base, deliveryStatus: 'delivered' });
    const read = message(3, { ...base, deliveryStatus: 'read', isRead: true });
    const failed = message(4, { ...base, deliveryStatus: 'failed' });
    const incoming = message(5, { direction: 'in', createdAt: base.createdAt });

    expect(deliveryStatusLabel(sent)).toBe('Отправлено');
    expect(deliveryStatusLabel(delivered)).toBe('Доставлено');
    expect(deliveryStatusLabel(read)).toBe('Прочитано');
    expect(deliveryStatusLabel(failed)).toBe('Ошибка');
    expect(deliveryStatusLabel(incoming)).toBeNull();
    expect(isOutgoingMessageError(failed)).toBe(true);
    expect(isOutgoingMessageError(delivered)).toBe(false);
    expect(isOutgoingMessageError(incoming)).toBe(false);
  });
});
