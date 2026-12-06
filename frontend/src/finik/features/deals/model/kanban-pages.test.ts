/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { QueryClient } from '@tanstack/react-query';
import { dealFromApi, type DealStage } from '../../../entities/deal';
import { qk } from '../../../shared/api/query-keys';
import {
  moveDealsBetweenStagePages,
  restoreStagePageSnapshots,
  type DealStagePage,
} from './kanban-pages';

function makeDeal(id: number, stageId: number) {
  return dealFromApi({
    id,
    title: `Сделка ${id}`,
    amount: 1000,
    currency: 'RUB',
    pipelineId: 1,
    stageId,
    status: 'open',
    tags: [],
  });
}

function makeStage(id: number, group: 'open' | 'won' | 'lost' = 'open'): DealStage {
  return { id, pipelineId: 1, name: `Стадия ${id}`, sortOrder: id, color: null, group };
}

function page(items: ReturnType<typeof makeDeal>[], total: number): DealStagePage {
  return { items, total, page: 1, perPage: 50, pages: Math.ceil(total / 50) };
}

describe('moveDealsBetweenStagePages', () => {
  it('moves loaded cards between stage caches and updates totals', () => {
    const client = new QueryClient();
    const sourceKey = qk.dealKanbanStagePage(1, null, 1, 1);
    const targetKey = qk.dealKanbanStagePage(1, null, 2, 1);
    const source = page([makeDeal(1, 1), makeDeal(2, 1)], 2);
    const target = page([makeDeal(3, 2)], 1);
    client.setQueryData(sourceKey, source);
    client.setQueryData(targetKey, target);

    const snapshots = moveDealsBetweenStagePages(client, 1, null, [2], makeStage(2));

    const nextSource = client.getQueryData<DealStagePage>(sourceKey);
    const nextTarget = client.getQueryData<DealStagePage>(targetKey);
    expect(nextSource?.items.map((deal) => deal.id)).toEqual([1]);
    expect(nextSource?.total).toBe(1);
    expect(nextTarget?.items.map((deal) => deal.id)).toEqual([2, 3]);
    expect(nextTarget?.items[0].stageId).toBe(2);
    expect(nextTarget?.items[0].status).toBe('open');
    expect(nextTarget?.total).toBe(2);

    restoreStagePageSnapshots(client, snapshots);
    expect(client.getQueryData<DealStagePage>(sourceKey)).toEqual(source);
    expect(client.getQueryData<DealStagePage>(targetKey)).toEqual(target);
  });

  it('marks moved deal as closed when target stage group is won', () => {
    const client = new QueryClient();
    const sourceKey = qk.dealKanbanStagePage(1, null, 1, 1);
    const targetKey = qk.dealKanbanStagePage(1, null, 3, 1);
    client.setQueryData(sourceKey, page([makeDeal(7, 1)], 1));
    client.setQueryData(targetKey, page([], 0));

    moveDealsBetweenStagePages(client, 1, null, [7], makeStage(3, 'won'));

    const moved = client.getQueryData<DealStagePage>(targetKey)?.items[0];
    expect(moved?.status).toBe('won');
    expect(moved?.closedAt).not.toBeNull();
  });

  it('uses filtered stage-page keys when fresh/mine filters are active', () => {
    const client = new QueryClient();
    const sourceKey = qk.dealKanbanStagePage(1, null, 1, 1, true, true);
    const targetKey = qk.dealKanbanStagePage(1, null, 2, 1, true, true);
    client.setQueryData(sourceKey, page([makeDeal(8, 1)], 1));
    client.setQueryData(targetKey, page([], 0));

    moveDealsBetweenStagePages(client, 1, null, [8], makeStage(2), {
      fresh: true,
      mine: true,
    });

    expect(client.getQueryData<DealStagePage>(sourceKey)?.items).toEqual([]);
    expect(client.getQueryData<DealStagePage>(targetKey)?.items.map((deal) => deal.id)).toEqual([8]);
  });
});
