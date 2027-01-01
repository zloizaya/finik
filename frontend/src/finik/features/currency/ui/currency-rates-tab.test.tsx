/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { CurrencyRatesTab } from './currency-rates-tab';
import {
  useCurrencyRatesQuery,
  useDeleteCurrencyRateMutation,
  useImportCbrRatesMutation,
} from '../api/currency-api';
import { notifySuccess, notifyWarning } from '../../../shared/lib/toasts';

vi.mock('../api/currency-api', () => ({
  useCurrencyRatesQuery: vi.fn(),
  useDeleteCurrencyRateMutation: vi.fn(),
  useImportCbrRatesMutation: vi.fn(),
  useCreateCurrencyRateMutation: vi.fn(),
  useUpdateCurrencyRateMutation: vi.fn(),
}));

vi.mock('./currency-rate-form-modal', () => ({ CurrencyRateFormModal: () => null }));

vi.mock('../../../shared/lib/toasts', () => ({
  notifyError: vi.fn(),
  notifySuccess: vi.fn(),
  notifyWarning: vi.fn(),
}));

const mockRatesQuery = vi.mocked(useCurrencyRatesQuery);
const mockImportMutation = vi.mocked(useImportCbrRatesMutation);
const mockDeleteMutation = vi.mocked(useDeleteCurrencyRateMutation);
const mockNotifySuccess = vi.mocked(notifySuccess);
const mockNotifyWarning = vi.mocked(notifyWarning);

const emptyRates = {
  items: [],
  total: 0,
  page: 1,
  perPage: 50,
  pages: 0,
  conversion: null,
};

function setupImportResult(result: {
  date: string;
  baseCurrency: string;
  imported: number;
  skipped: number;
  source: 'cbr';
}) {
  const mutateAsync = vi.fn().mockResolvedValue(result);
  mockRatesQuery.mockReturnValue({
    data: emptyRates,
    isLoading: false,
    isError: false,
    error: null,
    refetch: vi.fn(),
  } as unknown as ReturnType<typeof useCurrencyRatesQuery>);
  mockImportMutation.mockReturnValue({
    mutateAsync,
    isPending: false,
  } as unknown as ReturnType<typeof useImportCbrRatesMutation>);
  mockDeleteMutation.mockReturnValue({
    mutateAsync: vi.fn(),
    isPending: false,
  } as unknown as ReturnType<typeof useDeleteCurrencyRateMutation>);
  return mutateAsync;
}

describe('CurrencyRatesTab', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('warns when CBR import saved no rates instead of showing success', async () => {
    setupImportResult({
      date: '2027-01-01',
      baseCurrency: 'RUB',
      imported: 0,
      skipped: 54,
      source: 'cbr',
    });

    renderWithProviders(<CurrencyRatesTab />);
    fireEvent.click(
      document.querySelector<HTMLElement>('[data-qa="currency-rate-import"]') as HTMLElement,
    );

    await waitFor(() => expect(mockNotifyWarning).toHaveBeenCalledTimes(1));
    expect(mockNotifyWarning).toHaveBeenCalledWith(
      'Курсы не загружены',
      expect.stringContaining('пропущено 54'),
    );
    expect(mockNotifyWarning).toHaveBeenCalledWith(
      'Курсы не загружены',
      expect.stringContaining('RUB'),
    );
    expect(mockNotifySuccess).not.toHaveBeenCalled();
  });

  it('shows the success toast when at least one rate was imported', async () => {
    setupImportResult({
      date: '2027-01-01',
      baseCurrency: 'RUB',
      imported: 3,
      skipped: 1,
      source: 'cbr',
    });

    renderWithProviders(<CurrencyRatesTab />);
    fireEvent.click(
      document.querySelector<HTMLElement>('[data-qa="currency-rate-import"]') as HTMLElement,
    );

    await waitFor(() => expect(mockNotifySuccess).toHaveBeenCalledTimes(1));
    expect(mockNotifySuccess).toHaveBeenCalledWith(
      'Курсы загружены',
      '2027-01-01: импортировано 3, пропущено 1',
    );
    expect(mockNotifyWarning).not.toHaveBeenCalled();
  });
});
