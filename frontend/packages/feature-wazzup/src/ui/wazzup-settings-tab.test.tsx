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
}));

vi.mock('../api/wazzup-api', () => ({
  useWazzupSettingsQuery: () => mocks.settingsQuery(),
  useWazzupChannelsQuery: () => mocks.channelsQuery(),
  useUpdateWazzupSettingsMutation: () => mocks.updateMutation(),
  useSyncWazzupChannelsMutation: () => mocks.syncMutation(),
}));

vi.mock('@/finik/shared/lib/toasts', () => ({
  notifyError: vi.fn(),
  notifySuccess: vi.fn(),
}));

describe('WazzupSettingsTab', () => {
  beforeEach(() => {
    mocks.updateMutateAsync.mockReset().mockResolvedValue({});
    mocks.syncMutateAsync.mockReset().mockResolvedValue({});
    mocks.settingsQuery.mockReturnValue({
      isLoading: false,
      isError: false,
      data: {
        apiKeyConfigured: true,
        webhookRegistered: true,
        webhookRegisteredAt: '2026-12-28T10:00:00+00:00',
        webhookUri: 'https://finik.test/wazzup/webhook/secret',
        webhookPath: '/wazzup/webhook/secret',
        webhookUrl: 'https://finik.test/wazzup/webhook/secret',
        webhookError: null,
        lastSyncAt: '2026-12-28T10:00:00+00:00',
      },
    });
    mocks.channelsQuery.mockReturnValue({
      isLoading: false,
      isError: false,
      data: {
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
        ],
        total: 1,
        lastSyncAt: '2026-12-28T10:00:00+00:00',
      },
    });
    mocks.updateMutation.mockReturnValue({ isPending: false, mutateAsync: mocks.updateMutateAsync });
    mocks.syncMutation.mockReturnValue({ isPending: false, mutateAsync: mocks.syncMutateAsync });
  });

  it('shows connection status and QR warning', () => {
    renderWithProviders(<WazzupSettingsTab />);
    expect(screen.getByText(/API-ключ: настроен/)).toBeInTheDocument();
    expect(screen.getByText(/Webhook: зарегистрирован/)).toBeInTheDocument();
    expect(screen.getByText(/Требуется пересканировать QR-код/)).toBeInTheDocument();
    expect(document.querySelector('[data-qa="wazzup-channel-ch-1"]')).not.toBeNull();
  });

  it('saves api key and syncs channels', async () => {
    renderWithProviders(<WazzupSettingsTab />);
    const input = document.querySelector<HTMLInputElement>('[data-qa="wazzup-api-key"] input');
    expect(input).not.toBeNull();
    if (!input) throw new Error('wazzup api key input not found');
    fireEvent.change(input, { target: { value: 'wz-test-key' } });
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить и подключить' }));
    await waitFor(() => expect(mocks.updateMutateAsync).toHaveBeenCalledWith({ apiKey: 'wz-test-key' }));
    fireEvent.click(screen.getByRole('button', { name: 'Синхронизировать каналы' }));
    await waitFor(() => expect(mocks.syncMutateAsync).toHaveBeenCalled());
  });
});
