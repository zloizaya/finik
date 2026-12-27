/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '@/test/render';
import type { UisSettings } from '../entities';
import { UisSettingsTab } from './uis-settings-tab';

const mocks = vi.hoisted(() => ({
  settings: {} as UisSettings,
  update: vi.fn(),
  test: vi.fn(),
  notifySuccess: vi.fn(),
  notifyError: vi.fn(),
  users: [{ userId: 'u1', email: 'a@finik.local', firstName: 'Анна', lastName: 'Иванова', middleName: null, phone: null, roles: ['admin'] }],
}));

vi.mock('../api/uis-api', () => ({
  useUisSettingsQuery: () => ({
    data: mocks.settings,
    isLoading: false,
    isError: false,
    refetch: vi.fn(),
  }),
  useUpdateUisSettingsMutation: () => ({ mutateAsync: mocks.update, isPending: false }),
  useTestUisConnectionMutation: () => ({ mutateAsync: mocks.test, isPending: false }),
}));
vi.mock('@/finik/features/auth/api/auth-api', () => ({
  useUsersQuery: () => ({ data: mocks.users, isLoading: false, isError: false, refetch: vi.fn() }),
}));
vi.mock('@/finik/shared/lib/toasts', () => ({
  notifySuccess: mocks.notifySuccess,
  notifyError: mocks.notifyError,
}));

function settings(overrides: Partial<UisSettings> = {}): UisSettings {
  return {
    enabled: true,
    apiEndpoint: 'https://uis.example.ru',
    tokenConfigured: true,
    webhookPath: '/uis/webhook/secret',
    webhookUrl: 'https://finik.example.ru/uis/webhook/secret',
    webhookConfigured: true,
    webhookError: null,
    employeeMap: { u1: '1001' },
    ...overrides,
  };
}

describe('UisSettingsTab', () => {
  beforeEach(() => {
    mocks.settings = settings();
    mocks.update.mockReset().mockResolvedValue(undefined);
    mocks.test.mockReset();
    mocks.notifySuccess.mockReset();
    mocks.notifyError.mockReset();
  });

  it('saves existing backend contract field isEnabled and shows token state', async () => {
    renderWithProviders(<UisSettingsTab />);
    expect(screen.getByRole('heading', { name: 'UIS Телефония' })).toBeInTheDocument();
    expect(screen.getByText('Токен сохранён')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));
    await waitFor(() =>
      expect(mocks.update).toHaveBeenCalledWith({
        isEnabled: true,
        apiEndpoint: 'https://uis.example.ru',
      }),
    );
  });

  it('validates endpoint URL and shows inline connection result', async () => {
    mocks.test.mockResolvedValue({ ok: true, employees: [] });
    renderWithProviders(<UisSettingsTab />);
    const endpoint = screen.getByLabelText(/API Endpoint/);
    fireEvent.change(endpoint, { target: { value: 'not-a-url' } });
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));
    expect(await screen.findByText(/Укажите URL вида/)).toBeInTheDocument();
    expect(mocks.update).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: 'Проверить подключение' }));
    expect(await screen.findByText('Подключение к UIS работает')).toBeInTheDocument();
  });

  it('validates SIP extension before saving employee map', async () => {
    mocks.settings = settings({ employeeMap: {} });
    renderWithProviders(<UisSettingsTab />);
    const input = document.querySelector<HTMLInputElement>('#uis-employee-extension-u1');
    expect(input).not.toBeNull();
    fireEvent.change(input as HTMLInputElement, { target: { value: '12' } });
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить номера' }));
    expect(await screen.findByText('Укажите 3–6 цифр, например 1001')).toBeInTheDocument();
    expect(mocks.update).not.toHaveBeenCalled();
  });

  it('shows callout when webhook is not configured', () => {
    mocks.settings = settings({
      webhookConfigured: false,
      webhookUrl: null,
      webhookPath: null,
      webhookError: 'Мастер-ключ не настроен.',
    });
    renderWithProviders(<UisSettingsTab />);
    expect(screen.getByText('Webhook недоступен')).toBeInTheDocument();
    expect(screen.getByText('Мастер-ключ не настроен.')).toBeInTheDocument();
  });
});
