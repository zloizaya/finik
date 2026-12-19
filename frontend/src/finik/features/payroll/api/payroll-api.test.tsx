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

vi.mock('../../../shared/api/http-client', () => ({
  apiRequest: vi.fn(),
}));

import { apiRequest } from '../../../shared/api/http-client';
import {
  useCreatePayrollAdjustmentMutation,
  useRecalculatePayrollMutation,
  useUpdateEmployeeUserMutation,
  useUpdatePayrollCalendarMutation,
} from './payroll-api';

const mockedApiRequest = vi.mocked(apiRequest);

describe('useUpdateEmployeeUserMutation', () => {
  it('PUTs the mapping and invalidates employee queries', async () => {
    mockedApiRequest.mockReset();

    const queryClient = makeQueryClient();
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries');

    function TestWrapper({ children }: { children: ReactNode }) {
      return <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>;
    }

    const { result } = renderHook(() => useUpdateEmployeeUserMutation(), {
      wrapper: TestWrapper,
    });

    await act(async () => {
      await result.current.mutateAsync({ id: 5, userId: 3 });
    });

    expect(mockedApiRequest).toHaveBeenCalledWith('/employees/5/user', {
      method: 'PUT',
      body: { userId: 3 },
    });
    await waitFor(() => {
      expect(invalidate).toHaveBeenCalledWith({ queryKey: ['employees'] });
    });
    expect(invalidate).toHaveBeenCalledWith({ queryKey: ['payroll'] });
  });
});


describe('payroll statutory API hooks', () => {
  it('recalculates payroll and invalidates payroll queries', async () => {
    mockedApiRequest.mockReset();
    const queryClient = makeQueryClient();
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries');
    function TestWrapper({ children }: { children: ReactNode }) {
      return <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>;
    }
    const { result } = renderHook(() => useRecalculatePayrollMutation(), { wrapper: TestWrapper });

    await act(async () => {
      await result.current.mutateAsync(42);
    });

    expect(mockedApiRequest).toHaveBeenCalledWith('/payroll/42/recalculate', { method: 'POST' });
    await waitFor(() => {
      expect(invalidate).toHaveBeenCalledWith({ queryKey: ['payroll'] });
    });
  });

  it('saves a calendar year through PUT and invalidates that year', async () => {
    mockedApiRequest.mockReset();
    const queryClient = makeQueryClient();
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries');
    function TestWrapper({ children }: { children: ReactNode }) {
      return <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>;
    }
    const { result } = renderHook(() => useUpdatePayrollCalendarMutation(), { wrapper: TestWrapper });
    const days = [{ date: '2026-01-01', isWorking: false, note: 'Новый год' }];

    await act(async () => {
      await result.current.mutateAsync({ year: 2026, days });
    });

    expect(mockedApiRequest).toHaveBeenCalledWith('/payroll/calendars/2026', {
      method: 'PUT',
      body: { days },
    });
    await waitFor(() => {
      expect(invalidate).toHaveBeenCalledWith({ queryKey: ['payroll-calendar', 2026] });
    });
  });

  it('creates an adjustment and invalidates adjustment queries', async () => {
    mockedApiRequest.mockReset();
    const queryClient = makeQueryClient();
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries');
    function TestWrapper({ children }: { children: ReactNode }) {
      return <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>;
    }
    const { result } = renderHook(() => useCreatePayrollAdjustmentMutation(), { wrapper: TestWrapper });
    const payload = {
      employeeId: 3,
      period: '2026-09-10',
      kind: 'bonus' as const,
      amount: 100000,
      taxable: true,
      contributionBase: false,
    };

    await act(async () => {
      await result.current.mutateAsync(payload);
    });

    expect(mockedApiRequest).toHaveBeenCalledWith('/payroll/adjustments', {
      method: 'POST',
      body: payload,
    });
    await waitFor(() => {
      expect(invalidate).toHaveBeenCalledWith({ queryKey: ['payroll-adjustments'] });
    });
  });
});
