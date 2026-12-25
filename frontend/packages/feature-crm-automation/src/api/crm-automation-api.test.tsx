/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { act, renderHook, waitFor } from '@testing-library/react';
import { QueryClientProvider } from '@tanstack/react-query';
import { makeQueryClient } from '@/test/render';
import { qk } from '@/finik/shared/api/query-keys';
import type { AutomationRule } from '@/finik/entities/crm-automation';

vi.mock('@/finik/shared/api/http-client', () => ({
  apiRequest: vi.fn(),
}));

import { apiRequest } from '@/finik/shared/api/http-client';
import {
  useReorderAutomationRulesMutation,
  useRunAutomationRuleMutation,
} from './crm-automation-api';

const mockedApiRequest = vi.mocked(apiRequest);

function rule(id: number, priority: number): AutomationRule {
  return {
    id,
    name: `Правило ${id}`,
    description: null,
    entity: 'deal',
    event: 'deal.created',
    conditions: [],
    actions: [],
    isActive: true,
    priority,
    stopOnMatch: false,
    runOnce: false,
    legalEntityId: null,
    createdByUserId: 1,
    version: 1,
    targetFilter: null,
    createdAt: '2026-11-30T10:00:00+00:00',
    updatedAt: null,
    deletedAt: null,
  };
}

function makeWrapper(queryClient = makeQueryClient()) {
  return {
    queryClient,
    Wrapper({ children }: { children: ReactNode }) {
      return <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>;
    },
  };
}

describe('CRM automation mutations', () => {
  it('reorders cached rules optimistically and rolls back on error', async () => {
    mockedApiRequest.mockReset();
    const { queryClient, Wrapper } = makeWrapper();
    const filters = { page: 1, perPage: 50 };
    const key = qk.crmAutomationRules(filters);
    queryClient.setQueryData(key, {
      items: [rule(1, 10), rule(2, 20)],
      total: 2,
      page: 1,
      perPage: 50,
      pages: 1,
    });

    let resolveRequest: ((value: { reordered: number }) => void) | undefined;
    mockedApiRequest.mockImplementationOnce(
      () =>
        new Promise((resolve) => {
          resolveRequest = resolve;
        }),
    );

    const { result } = renderHook(() => useReorderAutomationRulesMutation(), { wrapper: Wrapper });
    act(() => {
      result.current.mutate([
        { id: 2, priority: 10 },
        { id: 1, priority: 20 },
      ]);
    });

    await waitFor(() => {
      const cached = queryClient.getQueryData<{ items: AutomationRule[] }>(key);
      expect(cached?.items.map((item) => item.id)).toEqual([2, 1]);
      expect(cached?.items.map((item) => item.priority)).toEqual([10, 20]);
    });

    await act(async () => {
      resolveRequest?.({ reordered: 2 });
    });
    await waitFor(() => expect(result.current.isSuccess).toBe(true));

    // Error rolls back the optimistic snapshot.
    mockedApiRequest.mockRejectedValueOnce(new Error('boom'));
    const { result: errorResult } = renderHook(() => useReorderAutomationRulesMutation(), {
      wrapper: Wrapper,
    });
    await act(async () => {
      await errorResult.current
        .mutateAsync([
          { id: 1, priority: 10 },
          { id: 2, priority: 20 },
        ])
        .catch(() => undefined);
    });
    await waitFor(() => {
      const cached = queryClient.getQueryData<{ items: AutomationRule[] }>(key);
      expect(cached?.items.map((item) => item.id)).toEqual([2, 1]);
    });
  });

  it('invalidates rules/summary and logs after manual run', async () => {
    mockedApiRequest.mockReset();
    mockedApiRequest.mockResolvedValueOnce({
      jobId: 9,
      status: 'queued',
      idempotencyKey: 'key',
    });
    const { queryClient, Wrapper } = makeWrapper();
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries');
    const { result } = renderHook(() => useRunAutomationRuleMutation(), { wrapper: Wrapper });

    await act(async () => {
      await result.current.mutateAsync({ id: 1, entityId: 42 });
    });

    expect(mockedApiRequest).toHaveBeenCalledWith(
      '/crm/automation/rules/1/run',
      expect.objectContaining({
        method: 'POST',
        body: { entityId: 42 },
        headers: expect.objectContaining({ 'Idempotency-Key': expect.any(String) }),
      }),
    );
    await waitFor(() => {
      expect(invalidate).toHaveBeenCalledWith({ queryKey: qk.crmAutomationRulesRoot });
      expect(invalidate).toHaveBeenCalledWith({ queryKey: ['crm-automation', 'logs'] });
    });
  });
});
