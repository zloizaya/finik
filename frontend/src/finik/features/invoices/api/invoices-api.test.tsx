import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { act, renderHook, waitFor } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';

vi.mock('../../../shared/api/http-client', () => ({
  apiRequest: vi.fn(),
  apiDownload: vi.fn(),
}));

import { apiRequest } from '../../../shared/api/http-client';
import { useUpdateInvoiceMutation } from './invoices-api';

const mockedApiRequest = vi.mocked(apiRequest);

describe('useUpdateInvoiceMutation', () => {
  it('invalidates linked document queries after an invoice update', async () => {
    const queryClient = new QueryClient({
      defaultOptions: {
        queries: { retry: false },
        mutations: { retry: false },
      },
    });
    const invalidateSpy = vi.spyOn(queryClient, 'invalidateQueries');
    mockedApiRequest.mockResolvedValue({ id: 1 } as never);

    const wrapper = ({ children }: { children: ReactNode }) => (
      <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
    );
    const { result } = renderHook(() => useUpdateInvoiceMutation(), { wrapper });

    await act(async () => {
      await result.current.mutateAsync({ id: 1, payload: { issuedAt: '2027-01-01' } });
    });

    await waitFor(() => {
      expect(invalidateSpy).toHaveBeenCalledWith({ queryKey: ['documents'] });
    });
    expect(invalidateSpy).toHaveBeenCalledWith({ queryKey: ['document'] });
  });
});
