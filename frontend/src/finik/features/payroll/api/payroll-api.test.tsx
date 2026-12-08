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
import { useUpdateEmployeeUserMutation } from './payroll-api';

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
