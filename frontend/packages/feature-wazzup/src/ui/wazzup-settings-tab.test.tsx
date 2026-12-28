/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { fireEvent, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { renderWithProviders } from '@/test/render';
import { WazzupSettingsTab } from './wazzup-settings-tab';

const mocks = vi.hoisted(() => ({
  settingsQuery: vi.fn(),
  channelsQuery: vi.fn(),
  updateMutation: vi.fn(),
  syncMutation: vi.fn(),
  updateMutateAsync: vi.fn(),
  syncMutateAsync: vi.fn(),
  notifySuccess: vi.fn(),
  notifyError: vi.fn(),
  imboxEnabled: true,
}));

vi.mock('../api/wazzup-api', () => ({
  useWazzupSettingsQuery: () => mocks.settingsQuery(),
  useWazzupChannelsQuery: () => mocks.channelsQuery(),
  useUpdateWazzupSettingsMutation: () => mocks.updateMutation(),
  useSyncWazzupChannelsMutation: () => mocks.syncMutation(),
}));

vi.mock('@/finik/shared/lib/toasts', () => ({
  notifyError: mocks.notifyError,
  notifySuccess: mocks.notifySuccess,
}));

vi.mock('@/finik/features/modules/ui/module-gate', () => ({
  useModuleEnabled: () => mocks.imboxEnabled,
}));

const SETTINGS = {
  apiKeyConfigured: true,
  webhookRegistered: true,
  webhookRegisteredAt: '2026-12-28T10:00:00+00:00',
  webhookUri: 'https://finik.test/wazzup/webhook/secret',
  webhookPath: '/wazzup/webhook/secret',
  webhookUrl: 'https://finik.test/wazzup/webhook/secret',
  webhookError: null,
  lastSyncAt: '2026-12-28T10:00:00+00:00',
};

const CHANNELS = {
  items: [
    {
      id: 1,
      channelId: 'ch-1',
      transport: 'whatsapp',
      name: 'Основной WhatsApp',
      status: 'qr',
      statusLabel: 'Требуется QR-код',
      reason: null,
      needsAttention: true,
      hasQr: true,
      createdAt: '2026-12-28T10:00:00+00:00',
      updatedAt: '2026-12-28T10:05:00+00:00',
    },
    {
      id: 2,
      channelId: 'ch-2',
      transport: 'telegram',
      name: 'Поддержка Telegram',
      status: 'active',
      statusLabel: 'Подключён',
      reason: null,
      needsAttention: false,
      hasQr: false,
      createdAt: '2026-12-28T10:00:00+00:00',
      updatedAt: '2026-12-28T10:05:00+00:00',
    },
  ],
  total: 2,
  lastSyncAt: '2026-12-28T10:00:00+00:00',
};

function qa<T extends HTMLElement = HTMLElement>(name: string): T | null {
  return document.querySelector<T>(`[data-qa="${name}"]`);
}

function input(name: string): HTMLInputElement {
  const element = qa(name)?.querySelector('input') ?? qa<HTMLInputElement>(name);
  if (!(element instanceof HTMLInputElement)) throw new Error(`Input [data-qa="${name}"] not found`);
  return element;
}

describe('WazzupSettingsTab', () => {
  beforeEach(() => {
    mocks.updateMutateAsync.mockReset().mockResolvedValue(SETTINGS);
    mocks.syncMutateAsync.mockReset().mockResolvedValue(SETTINGS);
    mocks.notifySuccess.mockReset();
    mocks.notifyError.mockReset();
    mocks.imboxEnabled = true;
    mocks.settingsQuery.mockReturnValue({ isLoading: false, isError: false, data: SETTINGS });
    mocks.channelsQuery.mockReturnValue({ isLoading: false, isError: false, data: CHANNELS });
    mocks.updateMutation.mockReturnValue({ isPending: false, mutateAsync: mocks.updateMutateAsync });
    mocks.syncMutation.mockReturnValue({ isPending: false, mutateAsync: mocks.syncMutateAsync });
    Object.defineProperty(navigator, 'clipboard', {
      value: { writeText: vi.fn().mockResolvedValue(undefined) },
      configurable: true,
    });
  });

  it('renders loading skeleton and settings error state', () => {
    mocks.settingsQuery.mockReturnValue({ isLoading: true, isError: false, data: undefined });
    const { rerender } = renderWithProviders(<WazzupSettingsTab />);
    expect(qa('wazzup-settings-loading')).not.toBeNull();

    const refetch = vi.fn();
    mocks.settingsQuery.mockReturnValue({
      isLoading: false,
      isError: true,
      error: new Error('Network error'),
      refetch,
      data: undefined,
    });
    rerender(<WazzupSettingsTab />);
    expect(screen.getByText('Network error')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }));
    expect(refetch).toHaveBeenCalled();
  });

  it('shows connected status, webhook URL, QR warning and channels table', () => {
    renderWithProviders(<WazzupSettingsTab />);
    expect(qa('wazzup-overall-status')?.textContent).toBe('Подключено');
    expect(screen.getByText('Ключ сохранён')).toBeInTheDocument();
    expect(qa('wazzup-webhook-url')?.textContent).toContain('https://finik.test/wazzup/webhook/secret');
    expect(screen.getAllByText(/Требуется пересканировать QR-код/).length).toBeGreaterThan(0);
    expect(qa('wazzup-channel-ch-1')).not.toBeNull();
    expect(qa('wazzup-channel-ch-2')).not.toBeNull();
    expect(screen.getAllByText('WhatsApp').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Telegram').length).toBeGreaterThan(0);
  });

  it('validates empty key and saves a new key with inline feedback', async () => {
    mocks.settingsQuery.mockReturnValue({
      isLoading: false,
      isError: false,
      data: { ...SETTINGS, apiKeyConfigured: false, webhookRegistered: false, webhookUrl: null },
    });
    renderWithProviders(<WazzupSettingsTab />);
    expect(qa('wazzup-overall-status')?.textContent).toBe('Не настроено');

    fireEvent.click(qa('wazzup-save') as HTMLButtonElement);
    expect(await screen.findByText('Введите API-ключ Wazzup, чтобы подключить интеграцию.')).toBeInTheDocument();
    expect(mocks.updateMutateAsync).not.toHaveBeenCalled();

    fireEvent.change(input('wazzup-api-key'), { target: { value: 'wz-test-key' } });
    expect(qa('wazzup-unsaved-indicator')).not.toBeNull();
    fireEvent.click(qa('wazzup-api-key-toggle') as HTMLButtonElement);
    expect(input('wazzup-api-key').type).toBe('text');

    fireEvent.click(qa('wazzup-save') as HTMLButtonElement);
    await waitFor(() => expect(mocks.updateMutateAsync).toHaveBeenCalledWith({ apiKey: 'wz-test-key' }));
    await waitFor(() => expect(qa('wazzup-save-feedback')).not.toBeNull());
    expect(mocks.notifySuccess).toHaveBeenCalled();
    expect(input('wazzup-api-key').value).toBe('');
  });

  it('re-registers webhook with empty payload when key already configured', async () => {
    renderWithProviders(<WazzupSettingsTab />);
    fireEvent.click(qa('wazzup-save') as HTMLButtonElement);
    await waitFor(() => expect(mocks.updateMutateAsync).toHaveBeenCalledWith({}));
    expect(mocks.notifySuccess).toHaveBeenCalledWith(
      'Настройки сохранены',
      'Webhook перерегистрирован в Wazzup.',
    );
  });

  it('shows webhook error callout and warning when not registered', () => {
    mocks.settingsQuery.mockReturnValue({
      isLoading: false,
      isError: false,
      data: { ...SETTINGS, webhookRegistered: false, webhookError: 'Wazzup API вернул HTTP 500' },
    });
    renderWithProviders(<WazzupSettingsTab />);
    expect(qa('wazzup-overall-status')?.textContent).toBe('Ошибка');
    expect(qa('wazzup-connection-error')?.textContent).toContain('Wazzup API вернул HTTP 500');
    expect(qa('wazzup-webhook-warning')).not.toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Открыть инструкцию' }));
    expect(qa('wazzup-instructions-dialog')).not.toBeNull();
  });

  it('syncs channels with count toast and handles sync error retry', async () => {
    renderWithProviders(<WazzupSettingsTab />);
    fireEvent.click(screen.getByRole('button', { name: 'Синхронизировать каналы' }));
    await waitFor(() => expect(mocks.syncMutateAsync).toHaveBeenCalled());
    await waitFor(() =>
      expect(mocks.notifySuccess).toHaveBeenCalledWith(
        'Каналы Wazzup синхронизированы',
        'Получено каналов: 2',
      ),
    );

    mocks.syncMutateAsync.mockRejectedValueOnce(new Error('sync failed'));
    fireEvent.click(screen.getByRole('button', { name: 'Синхронизировать каналы' }));
    await waitFor(() => expect(qa('wazzup-sync-error')).not.toBeNull());
    expect(screen.getByRole('button', { name: 'Повторить' })).toBeInTheDocument();
  });

  it('disables sync without API key and shows empty channels state', () => {
    mocks.settingsQuery.mockReturnValue({
      isLoading: false,
      isError: false,
      data: { ...SETTINGS, apiKeyConfigured: false, webhookRegistered: false, webhookUrl: null },
    });
    mocks.channelsQuery.mockReturnValue({
      isLoading: false,
      isError: false,
      data: { items: [], total: 0, lastSyncAt: null },
    });
    renderWithProviders(<WazzupSettingsTab />);
    expect(qa('wazzup-channels-empty')).not.toBeNull();
    const emptySync = qa<HTMLButtonElement>('wazzup-empty-sync');
    expect(emptySync?.disabled).toBe(true);
    expect(document.querySelector('[aria-label="Сначала сохраните API-ключ"]')).not.toBeNull();
  });

  it('filters and sorts channels locally, copies webhook and channel id', async () => {
    renderWithProviders(<WazzupSettingsTab />);
    fireEvent.change(input('wazzup-channels-search'), { target: { value: 'telegram' } });
    expect(qa('wazzup-channel-ch-1')).toBeNull();
    expect(qa('wazzup-channel-ch-2')).not.toBeNull();
    fireEvent.change(input('wazzup-channels-search'), { target: { value: 'нет такого' } });
    expect(qa('wazzup-channels-filter-empty')).not.toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Сбросить поиск' }));
    expect(qa('wazzup-channel-ch-1')).not.toBeNull();

    fireEvent.click(qa('wazzup-copy-webhook') as HTMLButtonElement);
    await waitFor(() =>
      expect(navigator.clipboard.writeText).toHaveBeenCalledWith(SETTINGS.webhookUrl),
    );
    fireEvent.click(qa('wazzup-copy-channel-ch-1') as HTMLButtonElement);
    await waitFor(() => expect(navigator.clipboard.writeText).toHaveBeenCalledWith('ch-1'));
    expect(qa('wazzup-imbox-link-ch-1')?.getAttribute('href')).toBe('#/imbox');
  });

  it('notifies settings page about dirty state and blocks unload', () => {
    const onDirtyChange = vi.fn();
    renderWithProviders(<WazzupSettingsTab onDirtyChange={onDirtyChange} />);
    fireEvent.change(input('wazzup-api-key'), { target: { value: 'draft-key' } });
    expect(onDirtyChange).toHaveBeenCalledWith(true);
    const event = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(event);
    expect(event.defaultPrevented).toBe(true);
  });
});
