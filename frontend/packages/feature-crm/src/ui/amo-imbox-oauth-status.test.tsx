/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '@/test/render';
import type { ImboxAmoOAuthStatus } from '@/finik/entities/imbox';
import {
  AmoImboxOAuthStatus,
  buildImboxOAuthReturnUrl,
} from './amo-imbox-oauth-status';

const { useImboxAmoOAuthStatusQueryMock, notifySuccessMock } = vi.hoisted(() => ({
  useImboxAmoOAuthStatusQueryMock: vi.fn(),
  notifySuccessMock: vi.fn(),
}));

vi.mock('../api/crm-api', () => ({
  useImboxAmoOAuthStatusQuery: useImboxAmoOAuthStatusQueryMock,
}));

vi.mock('@/finik/shared/lib/toasts', () => ({
  notifySuccess: notifySuccessMock,
}));

const CONNECTED_STATUS: ImboxAmoOAuthStatus = {
  configured: true,
  missingConfiguration: [],
  status: 'connected',
  accountId: '123',
  subdomain: 'company',
  tokenMask: '***',
  scopes: ['external_chat_history'],
  hasChatHistoryScope: true,
  accessExpiresAt: '2026-12-20T10:15:00+00:00',
  lastError: null,
  reauthRequired: false,
  reauthUrl: '/imbox/amocrm/oauth/start',
  webhookConfigured: true,
};

function queryResult(overrides: Record<string, unknown> = {}) {
  return {
    data: CONNECTED_STATUS,
    isLoading: false,
    isError: false,
    error: null,
    refetch: vi.fn(),
    ...overrides,
  };
}

describe('AmoImboxOAuthStatus', () => {
  beforeEach(() => {
    useImboxAmoOAuthStatusQueryMock.mockReset();
    notifySuccessMock.mockReset();
    window.history.replaceState(null, '', '#/settings?tab=crm&crmTab=integration');
  });

  it('shows connected state with account and token expiry', () => {
    useImboxAmoOAuthStatusQueryMock.mockReturnValue(queryResult());

    renderWithProviders(<AmoImboxOAuthStatus />);

    expect(screen.getByText('amoCRM подключён')).toBeInTheDocument();
    expect(screen.getByText('Подключено')).toBeInTheDocument();
    expect(screen.getByText(/аккаунт 123/)).toBeInTheDocument();
    expect(screen.getByText(/токен действует до 20\.12\.2026 10:15/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Переавторизоваться' })).toBeInTheDocument();
  });

  it('shows reauthorization warning with last error', () => {
    useImboxAmoOAuthStatusQueryMock.mockReturnValue(
      queryResult({
        data: {
          ...CONNECTED_STATUS,
          status: 'invalid',
          hasChatHistoryScope: false,
          reauthRequired: true,
          lastError: 'Токен отклонён amoCRM',
        },
      }),
    );

    renderWithProviders(<AmoImboxOAuthStatus />);

    expect(screen.getByText('Требуется повторная авторизация amoCRM')).toBeInTheDocument();
    expect(screen.getByText('Токен отклонён amoCRM')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Авторизоваться в amoCRM' })).toBeInTheDocument();
  });

  it('shows warning when OAuth application is not configured', () => {
    useImboxAmoOAuthStatusQueryMock.mockReturnValue(
      queryResult({
        data: {
          ...CONNECTED_STATUS,
          configured: false,
          missingConfiguration: ['OAuth client ID', 'OAuth client secret'],
        },
      }),
    );

    renderWithProviders(<AmoImboxOAuthStatus />);

    expect(screen.getAllByText('OAuth amoCRM не настроен').length).toBeGreaterThan(0);
    expect(screen.getByText(/OAuth client ID, OAuth client secret/)).toBeInTheDocument();
  });

  it('shows request error and retries', () => {
    const refetch = vi.fn();
    useImboxAmoOAuthStatusQueryMock.mockReturnValue(
      queryResult({ data: undefined, isError: true, error: new Error('Backend unavailable'), refetch }),
    );

    renderWithProviders(<AmoImboxOAuthStatus />);

    expect(screen.getByText('Backend unavailable')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }));
    expect(refetch).toHaveBeenCalled();
  });

  it('shows success toast and cleans hash after OAuth callback', async () => {
    const refetch = vi.fn();
    useImboxAmoOAuthStatusQueryMock.mockReturnValue(queryResult({ refetch }));
    window.history.replaceState(
      null,
      '',
      '#/settings?tab=crm&crmTab=integration&amocrm=connected',
    );

    renderWithProviders(<AmoImboxOAuthStatus />);

    await waitFor(() => {
      expect(notifySuccessMock).toHaveBeenCalledWith(
        'amoCRM подключён',
        'Статус подключения обновлён',
      );
    });
    expect(window.location.hash).toBe('#/settings?tab=crm&crmTab=integration');
    expect(refetch).toHaveBeenCalled();
  });

  it('builds return URL back to CRM integration settings', () => {
    expect(buildImboxOAuthReturnUrl('https://finik.test')).toBe(
      'https://finik.test/#/settings?tab=crm&crmTab=integration&amocrm=connected',
    );
  });
});
