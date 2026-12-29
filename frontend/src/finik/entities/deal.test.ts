/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  dealAutomationPreviewFromApi,
  dealFeedTaskFromApi,
  dealFromApi,
  dealItemFromApi,
  dealKanbanFromApi,
  dealPipelineFromApi,
  dealTagFromApi,
} from './deal';

const baseDeal = {
  id: 7,
  externalId: 'ext-7',
  title: 'Внедрение',
  description: 'Проект',
  amount: 150050,
  currency: 'USD',
  pipelineId: 1,
  stageId: 3,
  typeId: 2,
  counterpartyId: 5,
  responsibleId: 9,
  projectId: null,
  contractId: null,
  status: 'open',
  closedAt: null,
  automationPaused: false,
  dueDate: '2026-12-01',
  createdAt: '2026-11-01T10:00:00+00:00',
  updatedAt: null,
  deletedAt: null,
  pipeline: { id: 1, name: 'Продажи', isDefault: true, sortOrder: 0, autoWonStageId: null, autoLostStageId: null, dealsCount: 3 },
  stage: { id: 3, pipelineId: 1, name: 'Переговоры', sortOrder: 2, color: '#00ff00', group: 'open' },
  type: { id: 2, name: 'Новый клиент', color: null, sortOrder: 0, isActive: true, usageCount: 4 },
  tags: [{ id: 4, name: 'VIP', color: '#ff0000', sortOrder: 0, isActive: true, usageCount: 1 }],
  counterparty: { id: 5, name: 'ООО Ромашка', phone: '+7', email: 'a@b.c' },
  responsible: { id: 9, name: 'Иван' },
  project: null,
  contract: null,
};

describe('dealFromApi', () => {
  it('maps amounts, nested refs and status', () => {
    const deal = dealFromApi(baseDeal);
    expect(deal.amount).toBe(150050);
    expect(deal.currency).toBe('USD');
    expect(deal.status).toBe('open');
    expect(deal.stage?.group).toBe('open');
    expect(deal.counterparty?.name).toBe('ООО Ромашка');
    expect(deal.tags[0].name).toBe('VIP');
    expect(deal.pipeline?.stages).toEqual([]);
    expect(deal.customFields).toEqual({});
  });

  it('maps custom field values from the deal detail response', () => {
    const deal = dealFromApi({
      ...baseDeal,
      customFields: { client_budget: 150050, tags: ['a', 'b'], flag: false },
    });

    expect(deal.customFields).toEqual({
      client_budget: 150050,
      tags: ['a', 'b'],
      flag: false,
    });
  });

  it('keeps nulls for missing optional refs', () => {
    const deal = dealFromApi({ ...baseDeal, type: null, counterparty: null, responsible: null });
    expect(deal.type).toBeNull();
    expect(deal.counterparty).toBeNull();
    expect(deal.responsible).toBeNull();
  });
});

describe('dealPipelineFromApi', () => {
  it('maps stages and auto stage ids', () => {
    const pipeline = dealPipelineFromApi({
      id: 1,
      name: 'Продажи',
      isDefault: true,
      sortOrder: 0,
      autoWonStageId: 10,
      autoLostStageId: 11,
      dealsCount: 5,
      stages: [
        { id: 10, pipelineId: 1, name: 'Успех', sortOrder: 3, color: null, group: 'won', dealsCount: 2 },
      ],
    });
    expect(pipeline.autoWonStageId).toBe(10);
    expect(pipeline.stages[0].group).toBe('won');
    expect(pipeline.stages[0].dealsCount).toBe(2);
  });
});

describe('dealKanbanFromApi', () => {
  it('maps columns, totals and missing rates', () => {
    const kanban = dealKanbanFromApi({
      pipeline: { id: 1, name: 'Продажи', isDefault: true, sortOrder: 0, dealsCount: 1, stages: [] },
      stages: [
        {
          stage: { id: 3, pipelineId: 1, name: 'Переговоры', sortOrder: 2, color: '#0f0', group: 'open' },
          totals: [{ stageId: 3, currency: 'JPY', amount: 1500, count: 1 }],
          convertedTotal: 100000,
          conversionComplete: false,
          missingRates: ['KWD'],
          deals: [baseDeal],
        },
      ],
      totals: [{ stageId: 3, currency: 'JPY', amount: 1500, count: 1 }],
      convertedTotal: 100000,
      conversionComplete: false,
      missingRates: ['KWD'],
    });
    expect(kanban.stages).toHaveLength(1);
    expect(kanban.stages[0].totals[0].currency).toBe('JPY');
    expect(kanban.stages[0].totals[0].amount).toBe(1500);
    expect(kanban.stages[0].missingRates).toEqual(['KWD']);
    expect(kanban.stages[0].total).toBe(1);
    expect(kanban.stages[0].deals[0].id).toBe(7);
  });

  it('prefers explicit column total when the deals page is not loaded', () => {
    const kanban = dealKanbanFromApi({
      pipeline: { id: 1, name: 'Продажи', isDefault: true, sortOrder: 0, dealsCount: 13000, stages: [] },
      stages: [
        {
          stage: { id: 3, pipelineId: 1, name: 'Переговоры', sortOrder: 2, color: '#0f0', group: 'open' },
          totals: [{ stageId: 3, currency: 'RUB', amount: 500000, count: 13000 }],
          convertedTotal: 500000,
          conversionComplete: true,
          missingRates: [],
          total: 13000,
          deals: [],
        },
      ],
      totals: [],
      convertedTotal: 0,
      conversionComplete: true,
      missingRates: [],
    });

    expect(kanban.stages[0].total).toBe(13000);
    expect(kanban.stages[0].deals).toEqual([]);
  });
});

describe('dealTagFromApi', () => {
  it('maps usage count and active flag', () => {
    expect(dealTagFromApi({ id: 4, name: 'VIP', color: '#f00', sortOrder: 1, isActive: false, usageCount: 3 })).toEqual({
      id: 4,
      name: 'VIP',
      color: '#f00',
      sortOrder: 1,
      isActive: false,
      usageCount: 3,
      createdAt: undefined,
      updatedAt: null,
    });
  });
});

describe('dealFeedTaskFromApi', () => {
  it('keeps the element discriminator and maps the task type', () => {
    const task = dealFeedTaskFromApi({
      type: 'task',
      id: 12,
      title: 'Позвонить',
      description: 'Тип: Звонок · Время: 10:00',
      status: 'todo',
      priority: 'normal',
      dueDate: '2026-12-05',
      completedAt: null,
      assigneeId: null,
      authorId: 1,
      entityType: 'deal',
      entityId: 1,
      taskTypeId: 3,
      taskType: { id: 3, name: 'Встреча', color: '#F59E0B', isActive: true },
      createdAt: '2026-12-01T10:00:00+00:00',
      updatedAt: null,
    });

    expect(task.type).toBe('task');
    expect(task.taskTypeId).toBe(3);
    expect(task.taskType?.name).toBe('Встреча');
  });

  it('tolerates old feed payloads without taskType', () => {
    const task = dealFeedTaskFromApi({ id: 5, title: 'Старая задача' });

    expect(task.taskTypeId).toBeNull();
    expect(task.taskType).toBeNull();
  });
});

describe('dealAutomationPreviewFromApi', () => {
  it('maps read-only preview items', () => {
    const preview = dealAutomationPreviewFromApi({
      items: [
        {
          dealId: 7,
          title: 'Сделка',
          invoiceId: 12,
          invoiceNumber: 'С-1',
          daysOverdue: 14,
          remainingAmount: 504050,
          currency: 'KWD',
        },
      ],
      total: 1,
    });
    expect(preview.total).toBe(1);
    expect(preview.items[0].remainingAmount).toBe(504050);
    expect(preview.items[0].daysOverdue).toBe(14);
  });
});

describe('dealItemFromApi', () => {
  it('maps discount fields returned by the additive deal item contract', () => {
    const item = dealItemFromApi({
      id: 1,
      dealId: 2,
      name: 'Товар',
      unit: 'шт',
      quantity: '2',
      price: 100000,
      subtotal: 200000,
      discountPercent: 10,
      discountAmount: 20000,
      amount: 180000,
      totalAmount: 180000,
      vatRate: 20,
      vatAmount: 30000,
    });

    expect(item.subtotal).toBe(200000);
    expect(item.discountPercent).toBe(10);
    expect(item.discountAmount).toBe(20000);
    expect(item.amount).toBe(180000);
  });

  it('falls back to zero discount for old responses without discount fields', () => {
    const item = dealItemFromApi({
      id: 1,
      dealId: 2,
      name: 'Старая позиция',
      quantity: '1',
      price: 75000,
      amount: 75000,
    });

    expect(item.discountPercent).toBe(0);
    expect(item.subtotal).toBe(75000);
    expect(item.discountAmount).toBe(0);
    expect(item.amount).toBe(75000);
  });
});
