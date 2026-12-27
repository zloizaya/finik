/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '@/test/render';
import type { SalebotSettings } from '@/finik/entities/salebot';
import { SalebotSettingsTab } from './salebot-settings-tab';

const mocks = vi.hoisted(() => ({
  settings: {} as SalebotSettings,
  update: vi.fn(),
  test: vi.fn(),
  rotate: vi.fn(),
  updateMapping: vi.fn(),
  deleteMapping: vi.fn(),
  notifySuccess: vi.fn(),
  notifyError: vi.fn(),
}));

vi.mock('../api/salebot-api', () => ({
  useSalebotSettingsQuery: () => ({
    data: mocks.settings,
    isLoading: false,
    isError: false,
    refetch: vi.fn(),
  }),
  useUpdateSalebotSettingsMutation: () => ({ mutateAsync: mocks.update, isPending: false }),
  useTestSalebotConnectionMutation: () => ({ mutateAsync: mocks.test, isPending: false }),
  useRotateSalebotWebhookMutation: () => ({ mutateAsync: mocks.rotate, isPending: false }),
  useSalebotStageMappingsQuery: () => ({
    data: [],
    isLoading: false,
    isError: false,
    refetch: vi.fn(),
  }),
  useUpdateSalebotStageMappingMutation: () => ({ mutate: mocks.updateMapping, isPending: false }),
  useDeleteSalebotStageMappingMutation: () => ({ mutate: mocks.deleteMapping, isPending: false }),
}));
vi.mock('@/finik/features/deals/api/deals-api', () => ({
  useDealPipelinesQuery: () => ({ data: [], isLoading: false, isError: false, refetch: vi.fn() }),
}));
vi.mock('@/finik/shared/lib/toasts', () => ({
  notifySuccess: mocks.notifySuccess,
  notifyError: mocks.notifyError,
}));

function settings(overrides: Partial<SalebotSettings> = {}): SalebotSettings {
  return {
    enabled: true,
    apiKeyConfigured: true,
    defaultGroupId: null,
    webhookPath: '/salebot/webhook/token',
    webhookUrl: 'https://finik.example.ru/salebot/webhook/token',
    lastSyncAt: null,
    notifyDealCreated: false,
    notifyDealStage: false,
    notifyTaskCreated: false,
    dealCreatedTemplate: 'Сделка «{title}» создана',
    dealStageTemplate: 'Этап «{stage}»',
    taskCreatedTemplate: 'Задача «{title}»',
    ...overrides,
  };
}

describe('SalebotSettingsTab', () => {
  beforeEach(() => {
    mocks.settings = settings();
    mocks.update.mockReset().mockResolvedValue(undefined);
    mocks.test.mockReset();
    mocks.rotate.mockReset().mockResolvedValue(undefined);
    mocks.notifySuccess.mockReset();
    mocks.notifyError.mockReset();
  });

  it('saves notifications and templates in a single PATCH with preview', async () => {
    renderWithProviders(<SalebotSettingsTab />);
    expect(screen.getByText('Сделка «Сделка с ООО «Ромашка»» создана')).toBeInTheDocument();
    fireEvent.click(screen.getByText('Уведомлять о создании сделки'));
    const template = screen.getByLabelText('Шаблон: создание сделки');
    fireEvent.change(template, { target: { value: 'Новая сделка {title} на {amount} {currency}' } });
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить уведомления' }));
    await waitFor(() =>
      expect(mocks.update).toHaveBeenCalledWith({
        notifyDealCreated: true,
        notifyDealStage: false,
        notifyTaskCreated: false,
        dealCreatedTemplate: 'Новая сделка {title} на {amount} {currency}',
        dealStageTemplate: 'Этап «{stage}»',
        taskCreatedTemplate: 'Задача «{title}»',
      }),
    );
    expect(mocks.update).toHaveBeenCalledTimes(1);
  });

  it('asks confirmation before rotating webhook URL', async () => {
    renderWithProviders(<SalebotSettingsTab />);
    fireEvent.click(screen.getByRole('button', { name: 'Перегенерировать' }));
    expect(await screen.findByText('Перегенерировать Webhook URL?')).toBeInTheDocument();
    expect(screen.getByText(/Старый Webhook URL перестанет работать/)).toBeInTheDocument();
    const confirm = document.querySelector<HTMLElement>('[data-qa="salebot-rotate-confirm"]');
    expect(confirm).not.toBeNull();
  });

  it('saves API key only when non-empty and shows test result', async () => {
    mocks.test.mockResolvedValue({ connected: true, details: {} });
    renderWithProviders(<SalebotSettingsTab />);
    const keyInput = document.querySelector<HTMLInputElement>('#salebot-api-key');
    expect(keyInput).not.toBeNull();
    fireEvent.change(keyInput as HTMLInputElement, { target: { value: 'new-key' } });
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить ключ' }));
    await waitFor(() => expect(mocks.update).toHaveBeenCalledWith({ apiKey: 'new-key' }));
    fireEvent.click(screen.getByRole('button', { name: 'Проверить соединение' }));
    expect(await screen.findByText('Соединение с Salebot работает')).toBeInTheDocument();
  });

  it('shows mapping empty state with webhook CTA', () => {
    renderWithProviders(<SalebotSettingsTab />);
    expect(screen.getByText('Сопоставлений пока нет')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Скопировать Webhook URL' })).toBeInTheDocument();
  });
});
