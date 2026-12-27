/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '@/test/render';
import { useReportSettingsDirty } from '../../shared/ui';
import { SettingsPage } from './settings-page';

const authState = vi.hoisted(() => ({
  roles: ['admin'],
  permissions: ['setting/index'],
  modules: { dadata: true, salebot: true, bizon365: true, uis: true } as Record<string, boolean>,
}));

vi.mock('../../features/auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: typeof authState) => unknown) => selector(authState),
}));
vi.mock('../../shared/lib/permissions', () => ({
  canViewSettings: () => true,
  canViewTaskSettings: () => false,
  canViewAbsenceSettings: () => false,
}));
vi.mock('../../features/settings/api/settings-api', () => ({
  useSettingsQuery: () => ({ data: [], isLoading: false, isError: false, refetch: vi.fn() }),
  useResetSettingMutation: () => ({ mutate: vi.fn(), isPending: false }),
}));
vi.mock('../../features/currency/api/currencies-api', () => ({
  useCurrencyCodesQuery: () => ({ data: [], isLoading: false, isError: false }),
}));
vi.mock('../../features/settings/ui/setting-edit-modal', () => ({ SettingEditModal: () => null }));
vi.mock('../../features/settings/ui/security-settings-tab', () => ({ SecuritySettingsTab: () => <div>Безопасность</div> }));
vi.mock('../../features/modules/ui/modules-settings-tab', () => ({ ModulesSettingsTab: () => <div>Модули</div> }));
vi.mock('../../features/bank/ui/bank-connections-tab', () => ({ BankConnectionsTab: () => <div>Банки</div> }));
vi.mock('../../features/currency/ui/currency-rates-tab', () => ({ CurrencyRatesTab: () => <div>Валюты</div> }));
vi.mock('../../features/document-template/ui/document-templates-tab', () => ({ DocumentTemplatesTab: () => <div>Шаблоны</div> }));
vi.mock('../../features/bot/ui/bot-settings-tab', () => ({ BotSettingsTab: () => <div>Мессенджеры</div> }));
vi.mock('../../features/tasks/ui/task-settings-tab', () => ({ TaskSettingsTab: () => <div>Задачи</div> }));
vi.mock('../../features/absences/ui/absence-type-settings-tab', () => ({ AbsenceTypeSettingsTab: () => <div>Отсутствия</div> }));
vi.mock('../../features/onec/ui/onec-settings-tab', () => ({ OnecSettingsTab: () => <div>1С</div> }));
vi.mock('../../features/payroll/ui/payroll-settings-tab', () => ({ PayrollSettingsTab: () => <div>Зарплата</div> }));
vi.mock('../../app/module-slot', () => ({
  ModuleSlot: ({ module }: { module: string }) => <div data-qa={`slot-${module}`}>{module}</div>,
}));
vi.mock('../../features/counterparties/ui/dadata-settings-tab', () => ({
  DaDataSettingsTab: () => {
    useReportSettingsDirty(true);
    return <div data-qa="dadata-tab">DaData content</div>;
  },
}));

function tab(name: string | RegExp): HTMLElement {
  return screen.getByRole('tab', { name });
}

describe('SettingsPage tab persistence and dirty guard', () => {
  beforeEach(() => {
    window.localStorage.clear();
    window.history.replaceState(null, '', '#/settings?tab=system');
  });

  it('persists selected tab in URL and localStorage', async () => {
    renderWithProviders(<SettingsPage />);
    fireEvent.click(tab('DaData'));
    expect(await screen.findByText('DaData content')).toBeInTheDocument();
    expect(window.localStorage.getItem('finik.settings.activeTab')).toBe('dadata');
    expect(window.location.hash).toContain('tab=dadata');
  });

  it('restores tab from localStorage when hash has no tab', async () => {
    window.history.replaceState(null, '', '#/settings');
    window.localStorage.setItem('finik.settings.activeTab', 'dadata');
    renderWithProviders(<SettingsPage />);
    expect(await screen.findByText('DaData content')).toBeInTheDocument();
    await waitFor(() => expect(window.location.hash).toContain('tab=dadata'));
  });

  it('asks confirmation before leaving a dirty tab', async () => {
    renderWithProviders(<SettingsPage />);
    fireEvent.click(tab('DaData'));
    expect(await screen.findByText('DaData content')).toBeInTheDocument();
    fireEvent.click(tab('Системные'));
    expect(await screen.findByText('Есть несохранённые изменения')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Остаться' }));
    expect(screen.getByText('DaData content')).toBeInTheDocument();
    await waitFor(() =>
      expect(document.querySelector('[data-qa="settings-unsaved-confirm"]')).not.toBeInTheDocument(),
    );
    fireEvent.click(tab('Системные'));
    fireEvent.click(await screen.findByRole('button', { name: 'Перейти без сохранения' }));
    expect(await screen.findByText('Системные')).toBeInTheDocument();
  });

  it('has scrollable tabs wrapper', () => {
    renderWithProviders(<SettingsPage />);
    const tabs = document.querySelector<HTMLElement>('[data-qa="settings-tabs"]');
    expect(tabs).not.toBeNull();
    expect(tabs?.parentElement?.className).toMatch(/tabsScroll/);
  });
});
