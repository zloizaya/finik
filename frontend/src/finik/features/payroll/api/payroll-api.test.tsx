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
  useCreateSickLeaveMutation,
  usePreviewPayrollCalendarSourceMutation,
  usePreviewSickLeaveMutation,
  useRecalculatePayrollMutation,
  useSyncPayrollCalendarSourceMutation,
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

  it('previews and syncs an external production calendar source', async () => {
    mockedApiRequest.mockReset();
    const queryClient = makeQueryClient();
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries');
    function TestWrapper({ children }: { children: ReactNode }) {
      return <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>;
    }

    mockedApiRequest.mockResolvedValueOnce({
      year: 2026,
      source: 'xmlcalendar.ru',
      fromCache: false,
      fetchedAt: '2026-12-20T10:30:00+03:00',
      forecast: false,
      totalDays: 365,
      workingDays: 247,
      weekendDays: 118,
      holidayDays: 14,
      shortenedDays: 4,
      totalHours: 1972,
      conflictsCount: 1,
      conflictingDates: ['2026-01-01'],
      warnings: [],
    } as never);
    const preview = renderHook(() => usePreviewPayrollCalendarSourceMutation(), { wrapper: TestWrapper });
    let previewResult: Awaited<ReturnType<typeof preview.result.current.mutateAsync>> | undefined;
    await act(async () => {
      previewResult = await preview.result.current.mutateAsync({ year: 2026, force: true });
    });
    expect(mockedApiRequest).toHaveBeenCalledWith('/payroll/calendars/2026/source-preview', {
      params: { force: 1 },
    });
    expect(previewResult?.conflictingDates).toEqual(['2026-01-01']);

    mockedApiRequest.mockResolvedValueOnce({
      year: 2026,
      source: 'xmlcalendar.ru',
      fromCache: false,
      fetchedAt: '2026-12-20T10:30:00+03:00',
      forecast: false,
      totalDays: 1,
      workingDays: 1,
      days: [{ date: '2026-01-01', isWorking: true, dayType: 'working', hours: 8, note: null, source: 'external', isOverride: false }],
      updated: 1,
      skippedOverrides: 2,
      warnings: [],
    } as never);
    const sync = renderHook(() => useSyncPayrollCalendarSourceMutation(), { wrapper: TestWrapper });
    await act(async () => {
      await sync.result.current.mutateAsync({ year: 2026, force: false, overwriteOverrides: true });
    });
    expect(mockedApiRequest).toHaveBeenCalledWith('/payroll/calendars/2026/sync', {
      method: 'POST',
      body: { force: false, overwriteOverrides: true },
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

  it('previews a sick leave and maps the calculation response without saving', async () => {
    mockedApiRequest.mockReset();
    mockedApiRequest.mockResolvedValueOnce({
      employeeId: 3,
      employeeName: 'Иванов Иван Иванович',
      certificateNumber: 'ЭЛН-1',
      issueDate: '2026-04-01',
      startDate: '2026-04-01',
      endDate: '2026-04-10',
      cause: 'general_illness',
      causeLabel: 'Общее заболевание',
      policyId: 1,
      policyName: 'Политика 2026',
      currency: 'RUB',
      employerAmount: 300000,
      sfrAmount: 700000,
      grossAmount: 1000000,
      ndfl: 130000,
      ndflEmployer: 39000,
      ndflSfr: 91000,
      contributions: 90000,
      netAmount: 261000,
      netSfrAmount: 609000,
      totalNetAmount: 870000,
      breakdown: { daily: { benefitKopecks: 100000 } },
      warnings: ['manual_earnings_year_2024_used'],
    } as never);
    const queryClient = makeQueryClient();
    function TestWrapper({ children }: { children: ReactNode }) {
      return <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>;
    }
    const { result } = renderHook(() => usePreviewSickLeaveMutation(), { wrapper: TestWrapper });
    const payload = {
      employeeId: 3,
      certificateNumber: 'ЭЛН-1',
      startDate: '2026-04-01',
      endDate: '2026-04-10',
      cause: 'general_illness' as const,
    };

    let preview: Awaited<ReturnType<typeof result.current.mutateAsync>> | undefined;
    await act(async () => {
      preview = await result.current.mutateAsync(payload);
    });

    expect(mockedApiRequest).toHaveBeenCalledWith('/payroll/sick-leaves/calculate', {
      method: 'POST',
      body: payload,
    });
    expect(preview?.employerAmount).toBe(300000);
    expect(preview?.sfrAmount).toBe(700000);
    expect(preview?.causeLabel).toBe('Общее заболевание');
    expect(preview?.warnings).toEqual(['manual_earnings_year_2024_used']);
  });

  it('creates a sick leave draft and invalidates sick leave and payroll queries', async () => {
    mockedApiRequest.mockReset();
    mockedApiRequest.mockResolvedValueOnce({
      id: 11,
      employeeId: 3,
      employeeName: 'Иванов Иван Иванович',
      certificateNumber: 'ЭЛН-1',
      issueDate: '2026-04-01',
      startDate: '2026-04-01',
      endDate: '2026-04-10',
      cause: 'general_illness',
      status: 'draft',
      employerAmount: 300000,
      sfrAmount: 700000,
      grossAmount: 1000000,
      ndfl: 130000,
      ndflEmployer: 39000,
      ndflSfr: 91000,
      contributions: 90000,
      netAmount: 261000,
      netSfrAmount: 609000,
      totalNetAmount: 870000,
      createdAt: '2026-04-01T00:00:00+00:00',
      updatedAt: null,
    } as never);
    const queryClient = makeQueryClient();
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries');
    function TestWrapper({ children }: { children: ReactNode }) {
      return <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>;
    }
    const { result } = renderHook(() => useCreateSickLeaveMutation(), { wrapper: TestWrapper });
    const payload = {
      employeeId: 3,
      certificateNumber: 'ЭЛН-1',
      startDate: '2026-04-01',
      endDate: '2026-04-10',
      cause: 'general_illness' as const,
    };

    await act(async () => {
      await result.current.mutateAsync(payload);
    });

    expect(mockedApiRequest).toHaveBeenCalledWith('/payroll/sick-leaves', {
      method: 'POST',
      body: payload,
    });
    await waitFor(() => {
      expect(invalidate).toHaveBeenCalledWith({ queryKey: ['payroll-sick-leaves'] });
      expect(invalidate).toHaveBeenCalledWith({ queryKey: ['payroll'] });
    });
  });
});
