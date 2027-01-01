/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { DaDataSettings } from '../../../entities/counterparty';
import { DaDataSettingsTab } from './dadata-settings-tab';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';

const mocks = vi.hoisted(() => ({
  mutateAsync: vi.fn(),
  settings: {
    configured: false,
    enabled: false,
    apiKeyConfigured: false,
    secretConfigured: false,
    suggestionsUrl: 'https://suggestions.dadata.ru/suggestions/api/4_1/rs',
    cleanerUrl: 'https://cleaner.dadata.ru/api/v1/clean',
  } as DaDataSettings,
}));

vi.mock('../api/counterparties-api', () => ({
  useDaDataSettingsQuery: () => ({
    data: mocks.settings,
    isLoading: false,
    isError: false,
    error: null,
    refetch: vi.fn(),
  }),
  useUpdateDaDataSettingsMutation: () => ({
    mutateAsync: mocks.mutateAsync,
    isPending: false,
  }),
}));

vi.mock('../../../shared/lib/toasts', () => ({
  notifyError: vi.fn(),
  notifySuccess: vi.fn(),
}));

const mockNotifySuccess = vi.mocked(notifySuccess);
const mockNotifyError = vi.mocked(notifyError);

function setSettings(overrides: Partial<DaDataSettings> = {}) {
  mocks.settings = {
    configured: false,
    enabled: false,
    apiKeyConfigured: false,
    secretConfigured: false,
    suggestionsUrl: 'https://suggestions.dadata.ru/suggestions/api/4_1/rs',
    cleanerUrl: 'https://cleaner.dadata.ru/api/v1/clean',
    ...overrides,
  };
  mocks.mutateAsync.mockResolvedValue(mocks.settings);
}

function inputByQa(qaName: string): HTMLInputElement {
  const root = document.querySelector<HTMLElement>(`[data-qa="${qaName}"]`);
  expect(root).not.toBeNull();
  const input = root instanceof HTMLInputElement ? root : root?.querySelector('input');
  expect(input).toBeInstanceOf(HTMLInputElement);
  return input as HTMLInputElement;
}

describe('DaDataSettingsTab', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    setSettings();
  });

  it('saves API key without sending null for blank secret', async () => {
    renderWithProviders(<DaDataSettingsTab />);

    fireEvent.change(inputByQa('dadata-api-key'), { target: { value: 'new-api-key' } });
    fireEvent.click(
      document.querySelector<HTMLElement>('[data-qa="dadata-save-secrets"]') as HTMLElement,
    );

    await waitFor(() => expect(mocks.mutateAsync).toHaveBeenCalledTimes(1));
    const payload = mocks.mutateAsync.mock.calls[0]?.[0] as Record<string, unknown>;
    expect(payload).toEqual({ enabled: false, api_key: 'new-api-key' });
    expect(payload).not.toHaveProperty('secret');
    expect(mockNotifySuccess).toHaveBeenCalled();
    expect(mockNotifyError).not.toHaveBeenCalled();
  });

  it('toggles enabled without sending blank API key or secret', async () => {
    setSettings({ configured: true, apiKeyConfigured: true, secretConfigured: true });
    renderWithProviders(<DaDataSettingsTab />);

    const checkbox = document.querySelector<HTMLInputElement>('[data-qa="dadata-enabled"] input');
    expect(checkbox).not.toBeNull();
    fireEvent.click(checkbox as HTMLInputElement);
    await waitFor(() => expect((checkbox as HTMLInputElement).checked).toBe(true));

    fireEvent.click(
      document.querySelector<HTMLElement>('[data-qa="dadata-save-secrets"]') as HTMLElement,
    );

    await waitFor(() => expect(mocks.mutateAsync).toHaveBeenCalledTimes(1));
    const payload = mocks.mutateAsync.mock.calls[0]?.[0] as Record<string, unknown>;
    expect(payload).toEqual({ enabled: true });
    expect(payload).not.toHaveProperty('api_key');
    expect(payload).not.toHaveProperty('secret');
  });
});
