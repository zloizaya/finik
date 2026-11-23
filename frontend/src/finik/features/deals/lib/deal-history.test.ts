/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { AuditLog } from '../../../entities/audit';
import type { Deal, DealPipeline } from '../../../entities/deal';
import type { CurrencyCode } from '../../../entities/currency';
import {
  buildDealHistoryEntries,
  type DealHistoryContext,
} from './deal-history';

const PIPELINES: DealPipeline[] = [
  {
    id: 1,
    name: 'Продажи',
    isDefault: true,
    sortOrder: 0,
    autoWonStageId: 3,
    autoLostStageId: 4,
    dealsCount: 1,
    stages: [
      { id: 1, pipelineId: 1, name: 'Новая', sortOrder: 0, color: null, group: 'open' },
      { id: 2, pipelineId: 1, name: 'Переговоры', sortOrder: 1, color: null, group: 'open' },
      { id: 3, pipelineId: 1, name: 'Успех', sortOrder: 2, color: null, group: 'won' },
      { id: 4, pipelineId: 1, name: 'Провал', sortOrder: 3, color: null, group: 'lost' },
    ],
  },
];

const DEAL = {
  id: 1,
  title: 'Внедрение CRM',
  amount: 150000,
  currency: 'RUB',
  pipelineId: 1,
  stageId: 1,
  status: 'open',
  dueDate: '2026-12-01',
  tags: [],
  counterparty: { id: 1, name: 'ООО Ромашка', phone: null, email: null },
  responsible: { id: 2, name: 'Борисов Борис' },
  project: null,
  contract: null,
  pipeline: PIPELINES[0],
  stage: PIPELINES[0]?.stages[0] ?? null,
  type: null,
  contactId: null,
} as unknown as Deal;

const CURRENCY_CODES: CurrencyCode[] = [
  { code: 'RUB', name: 'Российский рубль', symbol: '₽', minorUnits: 2, isDefault: true },
];

const CONTEXT: DealHistoryContext = {
  deal: DEAL,
  pipelines: PIPELINES,
  types: [],
  tags: [],
  currencyCodes: CURRENCY_CODES,
};

function log(overrides: Partial<AuditLog>): AuditLog {
  return {
    id: 1,
    entityType: 'deal',
    entityId: '1',
    action: 'update',
    userId: '1',
    changes: {},
    createdAt: '2026-11-23 10:00:00',
    userName: 'Абрамов Алексей Викторович',
    userRoles: ['admin'],
    labels: {},
    ...overrides,
  };
}

describe('buildDealHistoryEntries', () => {
  it('sorts newest first and maps create to a human action', () => {
    const entries = buildDealHistoryEntries(
      [
        log({ id: 1, action: 'create', changes: {}, createdAt: '2026-11-20 08:00:00' }),
        log({
          id: 2,
          changes: { amount: { old: 100000, new: 150000 } },
          createdAt: '2026-11-21 09:00:00',
        }),
      ],
      CONTEXT,
    );

    expect(entries.map((entry) => entry.type)).toEqual(['update', 'create']);
    expect(entries[0]?.action).toBe('Изменил сумму сделки');
    expect(entries[1]?.action).toBe('Создал сделку');
  });

  it('formats amount diffs with the deal currency', () => {
    const normalize = (value: string | undefined) =>
      (value ?? '').replace(/[\u00A0\u202F]/g, ' ');

    const [entry] = buildDealHistoryEntries(
      [log({ changes: { amount: { old: 100000, new: 150000 } } })],
      CONTEXT,
    );

    expect(entry?.details[0]?.label).toBe('Сумма');
    expect(normalize(entry?.details[0]?.oldText)).toBe('1 000,00 ₽');
    expect(normalize(entry?.details[0]?.newText)).toBe('1 500,00 ₽');
  });

  it('maps stage events and avoids duplicating the same stage transition', () => {
    const entries = buildDealHistoryEntries(
      [
        log({
          id: 2,
          changes: {
            event: 'deal.stage_changed',
            reason: 'manual',
            stageId: { old: 1, new: 2 },
            status: { old: 'open', new: 'open' },
          },
          labels: { stageId: { old: 'Новая', new: 'Переговоры' } },
        }),
        log({
          id: 1,
          changes: { stageId: { old: 1, new: 2 } },
          labels: { stageId: { old: 'Новая', new: 'Переговоры' } },
        }),
      ],
      CONTEXT,
    );

    expect(entries).toHaveLength(1);
    expect(entries[0]?.type).toBe('stage');
    expect(entries[0]?.action).toBe('Сменил стадию на «Переговоры»');
  });

  it('marks automated stage changes as system actions', () => {
    const [entry] = buildDealHistoryEntries(
      [
        log({
          userId: null,
          userName: null,
          userRoles: [],
          changes: { event: 'deal.auto_won', reason: 'payment_received', stageId: 3 },
          labels: { stageId: { new: 'Успех' } },
        }),
      ],
      CONTEXT,
    );

    expect(entry?.isSystem).toBe(true);
    expect(entry?.action).toBe('Автоматически сменил стадию на «Успех»');
    expect(entry?.actorName).toBe('Система');
  });

  it('shows added and removed tags by name', () => {
    const [entry] = buildDealHistoryEntries(
      [
        log({
          changes: { tags: { old: [1, 2], new: [2, 3] } },
          labels: { tags: { old: ['VIP', 'Старый'], new: ['Старый', 'Новый'] } },
        }),
      ],
      CONTEXT,
    );

    expect(entry?.action).toBe('Изменил теги сделки');
    expect(entry?.details[0]).toEqual({
      label: 'Теги',
      added: ['Новый'],
      removed: ['VIP'],
    });
  });

  it('maps document and payment-link events to business language', () => {
    const entries = buildDealHistoryEntries(
      [
        log({
          id: 2,
          changes: {
            event: 'deal.payment_link_sent',
            invoiceNumber: 'СЧ-1',
            channel: 'email',
            recipient: 'client@example.com',
          },
          createdAt: '2026-11-23 12:40:00',
        }),
        log({
          id: 1,
          changes: {
            event: 'deal.document_attached',
            documentTitle: 'КП.docx',
            documentKind: 'other',
            documentSource: 'generate',
          },
          createdAt: '2026-11-23 12:35:00',
        }),
      ],
      CONTEXT,
    );

    expect(entries[0]?.action).toBe('Отправил платёжную ссылку');
    expect(entries[0]?.details).toEqual([
      { label: 'Счёт', value: '№ СЧ-1' },
      { label: 'Канал', value: 'Email' },
      { label: 'Получатель', value: 'client@example.com' },
    ]);
    expect(entries[1]?.type).toBe('document');
    expect(entries[1]?.action).toBe('Сгенерировал документ');
  });
});
