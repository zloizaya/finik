/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '@/test/render';
import type { Bizon365Settings } from '@/finik/entities/bizon365';
import { Bizon365SettingsTab } from './bizon365-settings-tab';

const mocks = vi.hoisted(() => ({
  settings: {} as Bizon365Settings,
  update: vi.fn(),
  test: vi.fn(),
  syncAll: vi.fn(),
  notifySuccess: vi.fn(),
  notifyError: vi.fn(),
}));

vi.mock('../api/bizon365-api', () => ({
  useBizon365SettingsQuery: () => ({
    data: mocks.settings,
    isLoading: false,
    isError: false,
    refetch: vi.fn(),
  }),
  useUpdateBizon365SettingsMutation: () => ({ mutateAsync: mocks.update, isPending: false }),
  useTestBizon365ConnectionMutation: () => ({ mutateAsync: mocks.test, isPending: false }),
  useBizon365SyncStatusQuery: () => ({
    data: {
      enabled: true,
      tokenConfigured: true,
      projectId: 'P1',
      lastSyncAt: null,
      counts: { webinars: 3, viewers: 12, orders: 2, unmatchedViewers: 1, unmatchedOrders: 0 },
    },
    isLoading: false,
    isError: false,
    refetch: vi.fn(),
  }),
  useSyncBizon365AllMutation: () => ({ mutateAsync: mocks.syncAll, isPending: false }),
}));
vi.mock('@/finik/shared/lib/permissions', () => ({
  PERMISSIONS: { bizon365Sync: 'bizon365/sync/webinars' },
  usePermission: () => true,
}));
vi.mock('@/finik/shared/lib/toasts', () => ({
  notifySuccess: mocks.notifySuccess,
  notifyError: mocks.notifyError,
}));

function settings(overrides: Partial<Bizon365Settings> = {}): Bizon365Settings {
  return { enabled: true, projectId: 'P1', tokenConfigured: true, lastSyncAt: null, ...overrides };
}

describe('Bizon365SettingsTab', () => {
  beforeEach(() => {
    mocks.settings = settings();
    mocks.update.mockReset().mockResolvedValue(undefined);
    mocks.test.mockReset();
    mocks.syncAll.mockReset();
    mocks.notifySuccess.mockReset();
    mocks.notifyError.mockReset();
  });

  it('saves project id and shows inline connection result', async () => {
    mocks.test.mockResolvedValue({ ok: true, projects: [{ id: '1', name: 'Проект' }] });
    renderWithProviders(<Bizon365SettingsTab />);
    const project = screen.getByLabelText(/Project ID/);
    fireEvent.change(project, { target: { value: 'P2' } });
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));
    await waitFor(() =>
      expect(mocks.update).toHaveBeenCalledWith({ enabled: true, projectId: 'P2' }),
    );
    fireEvent.click(screen.getByRole('button', { name: 'Проверить подключение' }));
    expect(await screen.findByText('Подключение работает, проектов: 1')).toBeInTheDocument();
  });

  it('shows empty sync state and runs orchestrated sync with summary', async () => {
    mocks.syncAll.mockResolvedValue({
      webinars: { created: 1, updated: 2, skipped: 0, total: 3 },
      viewers: { created: 4, updated: 5, skipped: 0, total: 9 },
      orders: { created: 2, updated: 1, skipped: 0, total: 3 },
      match: { matched: 8, unmatched: 1, ambiguous: 0 },
    });
    renderWithProviders(<Bizon365SettingsTab />);
    expect(screen.getByText('Синхронизация ещё не выполнялась')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Синхронизировать сейчас' }));
    expect(await screen.findByText('Синхронизация завершена')).toBeInTheDocument();
    expect(screen.getByText(/Вебинары: обработано 3/)).toBeInTheDocument();
    expect(screen.getByText(/Зрители: обработано 9/)).toBeInTheDocument();
    expect(mocks.syncAll).toHaveBeenCalledTimes(1);
  });

  it('shows token callout when API token is not configured', () => {
    mocks.settings = settings({ tokenConfigured: false });
    renderWithProviders(<Bizon365SettingsTab />);
    expect(screen.getByText('API-токен не задан')).toBeInTheDocument();
  });
});
