/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { Deal, DealFeed } from '../../../entities/deal';
import { asKopecks } from '../../../shared/lib/money';
import type { DealHistoryEntry } from './deal-history';
import { buildDealActivityFeed, filterDealActivityItems } from './deal-activity';

const DEAL = {
  id: 1,
  title: 'Внедрение',
  amount: 100000,
  currency: 'RUB',
  createdAt: '2026-11-01T09:00:00+00:00',
  pipeline: null,
  type: null,
  tags: [],
} as unknown as Deal;

function eventEntry(
  id: string,
  type: DealHistoryEntry['type'],
  action: string,
  occurredAt: string,
): DealHistoryEntry {
  return {
    id,
    logId: Number(id) || 1,
    occurredAt,
    type,
    action,
    details: [],
    actorId: '1',
    actorName: 'Иван Менеджер',
    actorRoles: ['manager'],
    isSystem: false,
    log: {} as DealHistoryEntry['log'],
  };
}

const FEED = {
  tasks: [
    {
      type: 'task',
      id: 10,
      title: 'Позвонить клиенту',
      description: null,
      status: 'todo',
      priority: 'normal',
      dueDate: '2026-11-05',
      completedAt: null,
      assigneeId: null,
      authorId: 1,
      entityType: 'deal',
      entityId: 1,
      createdAt: '2026-11-03T10:00:00+00:00',
      updatedAt: null,
    },
    {
      type: 'task',
      id: 11,
      title: 'Отправить договор',
      description: null,
      status: 'done',
      priority: 'normal',
      dueDate: null,
      completedAt: '2026-11-04T10:00:00+00:00',
      assigneeId: null,
      authorId: 1,
      entityType: 'deal',
      entityId: 1,
      createdAt: '2026-11-02T10:00:00+00:00',
      updatedAt: null,
    },
  ],
  documents: [],
  invoices: [],
  comments: [
    {
      type: 'comment',
      id: 20,
      dealId: 1,
      content: 'Клиент просит скидку',
      authorId: 1,
      createdAt: '2026-11-03T12:00:00+00:00',
    },
  ],
  postings: [],
  counts: { tasks: 2, comments: 1, documents: 0, invoices: 0, postings: 0 },
} as unknown as DealFeed;

describe('buildDealActivityFeed', () => {
  it('merges tasks, comments and history events newest-first', () => {
    const items = buildDealActivityFeed({
      deal: DEAL,
      feed: FEED,
      historyEntries: [
        eventEntry('2', 'stage', 'Сменил стадию на «Переговоры»', '2026-11-04T09:00:00+00:00'),
        eventEntry('1', 'update', 'Изменил сумму сделки', '2026-11-02T09:00:00+00:00'),
      ],
    });

    expect(items.map((item) => item.id)).toEqual([
      'event-2',
      'comment-20',
      'task-10',
      'task-11',
      'event-1',
      'event-create-fallback',
    ]);
    expect(items.some((item) => item.kind === 'task')).toBe(true);
    expect(items.some((item) => item.kind === 'comment')).toBe(true);
    expect(items.some((item) => item.kind === 'event')).toBe(true);
  });

  it('filters by segment, search and open-only tasks', () => {
    const items = buildDealActivityFeed({
      deal: DEAL,
      feed: FEED,
      historyEntries: [
        eventEntry('2', 'stage', 'Сменил стадию на «Переговоры»', '2026-11-04T09:00:00+00:00'),
      ],
    });

    expect(filterDealActivityItems(items, { segment: 'tasks', search: '', openTasksOnly: true }))
      .toHaveLength(1);
    expect(filterDealActivityItems(items, { segment: 'comments', search: '', openTasksOnly: false }))
      .toHaveLength(1);
    expect(filterDealActivityItems(items, { segment: 'events', search: 'стадию', openTasksOnly: false }))
      .toHaveLength(1);
    expect(filterDealActivityItems(items, { segment: 'all', search: 'скидку', openTasksOnly: false }))
      .toHaveLength(1);
  });

  it('adds synthetic invoice/payment/document events when history has none', () => {
    const items = buildDealActivityFeed({
      deal: DEAL,
      feed: FEED,
      historyEntries: [],
      documents: [{ id: 1, number: 'Д-1', kind: 'act', createdAt: '2026-11-06T10:00:00+00:00' }],
      invoices: [
        {
          id: 2,
          number: 'С-1',
          createdAt: '2026-11-07T10:00:00+00:00',
          issuedAt: '2026-11-07',
          totalAmount: asKopecks(100000),
          amount: asKopecks(100000),
          currency: 'RUB',
          status: 'sent',
        } as never,
      ],
      payments: [
        {
          id: 3,
          paidAt: '2026-11-08T10:00:00+00:00',
          amount: asKopecks(100000),
          currency: 'RUB',
          source: 'invoice',
          method: 'manual',
          status: 'completed',
          invoiceId: 2,
          invoiceNumber: 'С-1',
          transactionId: 1,
          createdByName: 'Кассир',
          createdByType: 'user',
        },
      ],
    });

    expect(items.filter((item) => item.kind === 'event').map((item) => item.event?.type)).toEqual(
      expect.arrayContaining(['create', 'document', 'invoice', 'payment']),
    );
  });
});
