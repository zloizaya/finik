/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '@/test/render';
import type { DaDataSettings } from '../../../entities/counterparty';
import { DaDataSettingsTab } from './dadata-settings-tab';

const mocks = vi.hoisted(() => ({
  settings: {} as DaDataSettings,
  update: vi.fn(),
  notifySuccess: vi.fn(),
  notifyError: vi.fn(),
}));

vi.mock('../api/counterparties-api', () => ({
  useDaDataSettingsQuery: () => ({
    data: mocks.settings,
    isLoading: false,
    isError: false,
    refetch: vi.fn(),
  }),
  useUpdateDaDataSettingsMutation: () => ({ mutateAsync: mocks.update, isPending: false }),
}));
vi.mock('../../../shared/lib/toasts', () => ({
  notifySuccess: mocks.notifySuccess,
  notifyError: mocks.notifyError,
}));

function settings(overrides: Partial<DaDataSettings> = {}): DaDataSettings {
  return {
    configured: true,
    enabled: true,
    apiKeyConfigured: true,
    secretConfigured: true,
    suggestionsUrl: 'https://suggestions.dadata.ru',
    cleanerUrl: 'https://cleaner.dadata.ru',
    ...overrides,
  };
}

describe('DaDataSettingsTab', () => {
  beforeEach(() => {
    mocks.settings = settings();
    mocks.update.mockReset().mockResolvedValue(undefined);
    mocks.notifySuccess.mockReset();
    mocks.notifyError.mockReset();
  });

  it('does not show connection test and validates URLs', async () => {
    renderWithProviders(<DaDataSettingsTab />);
    expect(screen.queryByRole('button', { name: /Проверить/ })).not.toBeInTheDocument();
    const suggestions = screen.getByLabelText('Suggestions URL');
    fireEvent.change(suggestions, { target: { value: 'not-url' } });
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить ключи' }));
    expect(await screen.findByText(/Укажите URL вида/)).toBeInTheDocument();
    expect(mocks.update).not.toHaveBeenCalled();
  });

  it('saves all fields in one PATCH and omits empty secrets', async () => {
    renderWithProviders(<DaDataSettingsTab />);
    const secret = document.querySelector<HTMLInputElement>('#dadata-secret');
    expect(secret).not.toBeNull();
    fireEvent.change(secret as HTMLInputElement, { target: { value: 'new-secret' } });
    const cleaner = screen.getByLabelText('Cleaner URL');
    fireEvent.change(cleaner, { target: { value: 'https://cleaner.example.ru' } });
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить ключи' }));
    await waitFor(() =>
      expect(mocks.update).toHaveBeenCalledWith({
        enabled: true,
        suggestions_url: 'https://suggestions.dadata.ru',
        cleaner_url: 'https://cleaner.example.ru',
        secret: 'new-secret',
      }),
    );
    expect(mocks.update.mock.calls[0][0]).not.toHaveProperty('api_key');
  });

  it('shows missing keys callout when API key is absent', () => {
    mocks.settings = settings({ configured: false, apiKeyConfigured: false });
    renderWithProviders(<DaDataSettingsTab />);
    expect(screen.getByText('Ключи DaData не заданы')).toBeInTheDocument();
  });
});
