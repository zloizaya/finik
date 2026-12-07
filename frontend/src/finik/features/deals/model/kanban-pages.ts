/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { QueryClient, QueryKey } from '@tanstack/react-query';
import type { Deal, DealStage } from '../../../entities/deal';
import { qk } from '../../../shared/api/query-keys';

/** Страница сделок одной kanban-колонки (`GET /deals?stageId=&page=`). */
export interface DealStagePage {
  items: Deal[];
  total: number;
  page: number;
  perPage: number;
  pages: number;
}

export interface DealStagePageState {
  deals: Deal[];
  total: number;
  hasMore: boolean;
  isLoading: boolean;
  isLoadingMore: boolean;
  isError: boolean;
}

export type DealStagePageSnapshot = [QueryKey, DealStagePage | undefined];

function toTargetStage(deal: Deal, stage: DealStage): Deal {
  return {
    ...deal,
    stageId: stage.id,
    stage,
    status: stage.group,
    closedAt: stage.group === 'open' ? null : deal.closedAt ?? new Date().toISOString(),
  };
}

function sameKey(left: QueryKey, right: QueryKey): boolean {
  if (left.length !== right.length) return false;
  return left.every((value, index) => value === right[index]);
}

/**
 * Оптимистично переносит сделки между уже загруженными страницами колонок.
 * Возвращает снимки кэша для отката при ошибке мутации.
 */
export function moveDealsBetweenStagePages(
  client: QueryClient,
  pipelineId: number | null,
  legalEntityId: number | null,
  ids: readonly number[],
  targetStage: DealStage,
  filters: { fresh?: boolean; mine?: boolean } = {},
): DealStagePageSnapshot[] {
  if (ids.length === 0) return [];

  const fresh = filters.fresh ?? false;
  const mine = filters.mine ?? false;
  const idSet = new Set(ids);
  const prefix = qk.dealKanbanStagePagePrefix(pipelineId, legalEntityId, fresh, mine);
  const entries = client.getQueriesData<DealStagePage>({ queryKey: prefix });
  const snapshots: DealStagePageSnapshot[] = [];
  const moving: Deal[] = [];

  for (const [key, data] of entries) {
    if (!data) continue;

    snapshots.push([key, data]);
    const moved = data.items.filter((deal) => idSet.has(deal.id));
    if (moved.length === 0) continue;

    moving.push(...moved.map((deal) => toTargetStage(deal, targetStage)));
    const remaining = data.items.filter((deal) => !idSet.has(deal.id));
    client.setQueryData<DealStagePage>(key, {
      ...data,
      items: remaining,
      total: Math.max(0, data.total - moved.length),
    });
  }

  const targetKey = qk.dealKanbanStagePage(pipelineId, legalEntityId, targetStage.id, 1, fresh, mine);
  const target = client.getQueryData<DealStagePage>(targetKey);
  if (target && moving.length > 0) {
    if (!snapshots.some(([key]) => sameKey(key, targetKey))) {
      snapshots.push([targetKey, target]);
    }

    const alreadyThere = new Set(target.items.map((deal) => deal.id));
    const additions = moving.filter((deal) => !alreadyThere.has(deal.id));
    if (additions.length > 0) {
      client.setQueryData<DealStagePage>(targetKey, {
        ...target,
        items: [...additions, ...target.items],
        total: target.total + additions.length,
      });
    }
  }

  return snapshots;
}

export function restoreStagePageSnapshots(
  client: QueryClient,
  snapshots: readonly DealStagePageSnapshot[],
): void {
  for (const [key, data] of snapshots) {
    client.setQueryData(key, data);
  }
}
