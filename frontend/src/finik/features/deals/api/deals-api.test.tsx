/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { act, renderHook, waitFor } from '@testing-library/react';
import { QueryClientProvider } from '@tanstack/react-query';
import { makeQueryClient } from '../../../../test/render';
import { asKopecks } from '../../../shared/lib/money';
import type { DealStage } from '../../../entities/deal';

vi.mock('../../../shared/api/http-client', () => ({
  apiRequest: vi.fn(),
  apiDownload: vi.fn(),
  apiUpload: vi.fn(),
}));

import { apiRequest } from '../../../shared/api/http-client';
import { useKanbanStagePages, useReplaceDealItemsMutation } from './deals-api';

const mockedApiRequest = vi.mocked(apiRequest);

const stage: DealStage = {
  id: 1,
  pipelineId: 1,
  name: 'Новая',
  sortOrder: 0,
  color: null,
  group: 'open',
};

function pageResponse(page: number) {
  const start = (page - 1) * 50;
  const count = Math.max(0, Math.min(50, 130 - start));
  return {
    items: Array.from({ length: count }, (_, index) => ({
      id: start + index + 1,
      title: `Сделка ${start + index + 1}`,
      amount: 1000,
      currency: 'RUB',
      pipelineId: 1,
      stageId: 1,
      status: 'open',
      tags: [],
    })),
    total: 130,
    page,
    perPage: 50,
    pages: 3,
  };
}

const queryClient = makeQueryClient();

function wrapper({ children }: { children: ReactNode }) {
  return <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>;
}

describe('useKanbanStagePages', () => {
  it('loads the first 50 cards and appends the next page on demand', async () => {
    mockedApiRequest.mockImplementation(async (_path, options) => {
      const params = (options?.params ?? {}) as Record<string, unknown>;
      return pageResponse(Number(params.page ?? 1));
    });

    const { result } = renderHook(
      () =>
        useKanbanStagePages({
          pipelineId: 1,
          stages: [stage],
          enabled: true,
        }),
      { wrapper },
    );

    await waitFor(() => {
      expect(result.current.states[1]?.deals).toHaveLength(50);
    });
    expect(result.current.states[1]?.total).toBe(130);
    expect(result.current.states[1]?.hasMore).toBe(true);
    expect(mockedApiRequest).toHaveBeenCalledWith(
      '/deals',
      expect.objectContaining({
        params: expect.objectContaining({ page: 1, perPage: 50, stageId: 1 }),
      }),
    );

    act(() => result.current.loadMore(1));

    await waitFor(() => {
      expect(result.current.states[1]?.deals).toHaveLength(100);
    });
    expect(result.current.states[1]?.deals[99]?.id).toBe(100);
    expect(result.current.states[1]?.hasMore).toBe(true);
    expect(mockedApiRequest).toHaveBeenCalledWith(
      '/deals',
      expect.objectContaining({
        params: expect.objectContaining({ page: 2, perPage: 50, stageId: 1 }),
      }),
    );

    act(() => result.current.loadMore(1));

    await waitFor(() => {
      expect(result.current.states[1]?.deals).toHaveLength(130);
    });
    expect(result.current.states[1]?.hasMore).toBe(false);
  });

  it('passes fresh and mine filters to stage pages', async () => {
    mockedApiRequest.mockClear();
    mockedApiRequest.mockImplementation(async () => pageResponse(1));

    const { result } = renderHook(
      () =>
        useKanbanStagePages({
          pipelineId: 1,
          stages: [stage],
          enabled: true,
          fresh: true,
          mine: true,
        }),
      { wrapper },
    );

    await waitFor(() => {
      expect(result.current.states[1]?.deals).toHaveLength(50);
    });
    expect(mockedApiRequest).toHaveBeenCalledWith(
      '/deals',
      expect.objectContaining({
        params: expect.objectContaining({ fresh: '1', mine: '1', stageId: 1 }),
      }),
    );
  });
});

describe('useReplaceDealItemsMutation', () => {
  it('sends PUT with discountPercent and maps computed totals from response', async () => {
    const client = makeQueryClient();
    mockedApiRequest.mockReset();
    mockedApiRequest.mockResolvedValue([
      {
        id: 10,
        dealId: 5,
        name: 'Товар',
        unit: 'шт',
        quantity: '2',
        price: 100000,
        subtotal: 200000,
        discountPercent: 10,
        discountAmount: 20000,
        amount: 180000,
        vatRate: 20,
        vatAmount: 30000,
      },
    ]);

    const { result } = renderHook(() => useReplaceDealItemsMutation(5), {
      wrapper: ({ children }: { children: ReactNode }) => (
        <QueryClientProvider client={client}>{children}</QueryClientProvider>
      ),
    });

    const payload = [
      {
        name: 'Товар',
        quantity: '2',
        price: asKopecks(100000),
        unit: 'шт',
        productId: null,
        vatRate: 20,
        sortOrder: 0,
        discountPercent: 10,
      },
    ];
    const saved = await result.current.mutateAsync({ items: payload });

    expect(mockedApiRequest).toHaveBeenCalledWith(
      '/deals/5/items',
      { method: 'PUT', body: { items: payload } },
    );
    expect(saved?.[0]).toMatchObject({
      discountPercent: 10,
      discountAmount: 20000,
      amount: 180000,
    });
  });
});
