'use client';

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

import { useEffect, useMemo, useState } from 'react';
import { DropdownMenu, Label, Table } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { AppTabs as Tabs } from '@/finik/shared/ui/app-tabs';
import { ArrowRotateLeft, Pencil } from '@gravity-ui/icons';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import type { CurrencyCode } from '../../entities/currency';
import type { Setting } from '../../entities/setting';
import {
  useResetSettingMutation,
  useSettingsQuery,
} from '../../features/settings/api/settings-api';
import { useCurrencyCodesQuery } from '../../features/currency/api/currencies-api';
import {
  formatSettingValue,
  resolveSettingMetadata,
} from '../../features/settings/lib/settings-metadata';
import { SettingEditModal } from '../../features/settings/ui/setting-edit-modal';
import { SecuritySettingsTab } from '../../features/settings/ui/security-settings-tab';
import { ModulesSettingsTab } from '../../features/modules/ui/modules-settings-tab';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { canViewSettings, canViewTaskSettings, canViewAbsenceSettings, hasRole } from '../../shared/lib/permissions';
import { isModuleEnabled, type ModuleKey } from '../../entities/module';
import { BankConnectionsTab } from '../../features/bank/ui/bank-connections-tab';
import { CurrencyRatesTab } from '../../features/currency/ui/currency-rates-tab';
import { DocumentTemplatesTab } from '../../features/document-template/ui/document-templates-tab';
import { DocumentNumberingTab } from '../../features/document-numbering/ui/document-numbering-tab';
import { BotSettingsTab } from '../../features/bot/ui/bot-settings-tab';
import { TaskSettingsTab } from '../../features/tasks/ui/task-settings-tab';
import { AbsenceTypeSettingsTab } from '../../features/absences/ui/absence-type-settings-tab';
import { OnecSettingsTab } from '../../features/onec/ui/onec-settings-tab';
import { DaDataSettingsTab } from '../../features/counterparties/ui/dadata-settings-tab';
import { PayrollSettingsTab } from '../../features/payroll/ui/payroll-settings-tab';
import { ModuleSlot } from '../../app/module-slot';
import styles from './settings-page.module.css';

function isDefault(setting: Setting): boolean {
  return setting.value === setting.default;
}

function ValueCell({
  setting,
  currencies,
}: {
  setting: Setting;
  currencies: CurrencyCode[] | undefined;
}) {
  return (
    <span className={styles.valueCell}>
      <span className={styles.valueText}>{formatSettingValue(setting, currencies)}</span>
      {isDefault(setting) ? (
        <Label theme="clear" size="xs" qa={`setting-default-${setting.key}`}>по умолчанию</Label>
      ) : (
        <Label theme="warning" size="xs" qa={`setting-modified-${setting.key}`}>изменено</Label>
      )}
    </span>
  );
}

function RowActions({
  setting,
  onEdit,
  onReset,
}: {
  setting: Setting;
  onEdit: (setting: Setting) => void;
  onReset: (setting: Setting) => void;
}) {
  const label = resolveSettingMetadata(setting).label;
  return (
    <DropdownMenu
      aria-label={`Действия с настройкой «${label}»`}
      items={[
        {
          action: () => onEdit(setting),
          text: 'Изменить',
          iconStart: <Pencil width={16} height={16} />,
          qa: `setting-edit-${setting.key}`,
        },
        {
          action: () => onReset(setting),
          text: 'Сбросить к значению по умолчанию',
          iconStart: <ArrowRotateLeft width={16} height={16} />,
          disabled: isDefault(setting),
          qa: `setting-reset-${setting.key}`,
        },
      ]}
    />
  );
}

export type SettingsTab =
  | 'system'
  | 'payroll'
  | 'modules'
  | 'bank'
  | 'bots'
  | 'crm'
  | 'tasks'
  | 'absences'
  | 'onec'
  | 'dadata'
  | 'salebot'
  | 'bizon365'
  | 'uis'
  | 'wazzup'
  | 'currency'
  | 'templates'
  | 'numbering'
  | 'security';

const SETTINGS_TABS: SettingsTab[] = [
  'system',
  'payroll',
  'modules',
  'bank',
  'bots',
  'crm',
  'tasks',
  'absences',
  'onec',
  'dadata',
  'salebot',
  'bizon365',
  'uis',
  'wazzup',
  'currency',
  'templates',
  'numbering',
  'security',
];

const TAB_MODULE: Partial<Record<SettingsTab, ModuleKey>> = {
  bank: 'bank',
  bots: 'bot',
  crm: 'crm',
  tasks: 'task',
  absences: 'absence',
  onec: 'onec',
  dadata: 'dadata',
  salebot: 'salebot',
  bizon365: 'bizon365',
  uis: 'uis',
  wazzup: 'wazzup',
  templates: 'document-template',
};

const TAB_LABELS: Record<SettingsTab, string> = {
  system: 'Системные',
  payroll: 'Зарплата',
  modules: 'Модули',
  bank: 'Банки',
  bots: 'Мессенджеры',
  crm: 'CRM',
  tasks: 'Задачи',
  absences: 'Отсутствия',
  onec: '1С',
  dadata: 'DaData',
  salebot: 'Salebot',
  bizon365: 'Bizon365',
  uis: 'UIS Телефония',
  wazzup: 'Wazzup',
  currency: 'Валюты',
  templates: 'Шаблоны документов',
  numbering: 'Нумерация документов',
  security: 'Безопасность',
};

const SETTINGS_TAB_STORAGE_KEY = 'finik.settings.tab';

function settingsTabFromStorage(): SettingsTab | null {
  if (typeof window === 'undefined') return null;
  try {
    const raw = window.localStorage.getItem(SETTINGS_TAB_STORAGE_KEY);
    return raw && SETTINGS_TABS.includes(raw as SettingsTab) ? (raw as SettingsTab) : null;
  } catch {
    return null;
  }
}

function settingsTabFromHash(fallback: SettingsTab): SettingsTab {
  if (typeof window === 'undefined') return fallback;
  const queryIndex = window.location.hash.indexOf('?');
  const raw = new URLSearchParams(queryIndex === -1 ? '' : window.location.hash.slice(queryIndex + 1)).get(
    'tab',
  );
  return raw && SETTINGS_TABS.includes(raw as SettingsTab) ? (raw as SettingsTab) : fallback;
}

function initialSettingsTab(fallback: SettingsTab): SettingsTab {
  if (typeof window === 'undefined') return fallback;
  const queryIndex = window.location.hash.indexOf('?');
  const raw = new URLSearchParams(queryIndex === -1 ? '' : window.location.hash.slice(queryIndex + 1)).get(
    'tab',
  );
  if (raw && SETTINGS_TABS.includes(raw as SettingsTab)) return raw as SettingsTab;
  return settingsTabFromStorage() ?? fallback;
}

function persistSettingsTab(tab: SettingsTab): void {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(SETTINGS_TAB_STORAGE_KEY, tab);
  } catch {
    // storage unavailable — ignore
  }
  const currentHash = window.location.hash || '#/settings';
  const queryIndex = currentHash.indexOf('?');
  const params = new URLSearchParams(queryIndex === -1 ? '' : currentHash.slice(queryIndex + 1));
  if (params.get('tab') === tab) return;
  params.set('tab', tab);
  const base = queryIndex === -1 ? currentHash : currentHash.slice(0, queryIndex);
  window.history.replaceState(null, '', `${base}?${params.toString()}`);
}

/** Settings page: GET /settings, PATCH /settings/{key}, DELETE /settings/{key}. */
export function SettingsPage({ initialTab = 'system' }: { initialTab?: SettingsTab }) {
  const [activeTab, setActiveTab] = useState(() => initialSettingsTab(initialTab));
  const [wazzupDirty, setWazzupDirty] = useState(false);
  const [numberingDirty, setNumberingDirty] = useState(false);
  const [pendingTab, setPendingTab] = useState<SettingsTab | null>(null);
  const modules = useAuthStore((s) => s.modules);
  const roles = useAuthStore((s) => s.roles);
  const permissions = useAuthStore((s) => s.permissions);

  const fullSettings = canViewSettings({ roles, permissions });
  const taskSettings = canViewTaskSettings({ roles, permissions });
  const absenceSettings = canViewAbsenceSettings({ roles, permissions });
  const numberingVisible = hasRole({ roles }, 'admin') || permissions.includes('document-numbering/index');

  const visibleTabs = useMemo(
    () => {
      const moduleVisible = (tab: SettingsTab) => {
        const moduleKey = TAB_MODULE[tab];
        return moduleKey === undefined || isModuleEnabled(modules, moduleKey);
      };

      if (fullSettings) {
        return SETTINGS_TABS.filter((tab) => {
          if (tab === 'numbering') return numberingVisible;
          return moduleVisible(tab) && (tab !== 'absences' || absenceSettings);
        });
      }
      // Узкий доступ: manager/accountant открывают read-only «Задачи» и «Нумерацию документов».
      const narrow: SettingsTab[] = [];
      if (numberingVisible) narrow.push('numbering');
      if (taskSettings && moduleVisible('tasks')) narrow.push('tasks');
      return narrow;
    },
    [absenceSettings, fullSettings, modules, numberingVisible, taskSettings],
  );

  useEffect(() => {
    const onHashChange = () => setActiveTab(settingsTabFromHash(settingsTabFromStorage() ?? initialTab));
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, [initialTab]);

  const currentTab = visibleTabs.includes(activeTab) ? activeTab : (visibleTabs[0] ?? 'tasks');

  useEffect(() => {
    if (!visibleTabs.includes(currentTab)) return;
    persistSettingsTab(currentTab);
  }, [currentTab, visibleTabs]);

  const applyTab = (next: SettingsTab) => {
    setActiveTab(next);
    persistSettingsTab(next);
  };

  const currentTabDirty =
    (currentTab === 'wazzup' && wazzupDirty) || (currentTab === 'numbering' && numberingDirty);

  const selectTab = (next: SettingsTab) => {
    if (next === currentTab) return;
    if (currentTabDirty) {
      setPendingTab(next);
      return;
    }
    applyTab(next);
  };

  const confirmLeaveDirty = () => {
    const next = pendingTab;
    setPendingTab(null);
    if (currentTab === 'wazzup') setWazzupDirty(false);
    if (currentTab === 'numbering') setNumberingDirty(false);
    if (next !== null) applyTab(next);
  };

  return (
    <div className={styles.page}>
      <PageHeader
        title="Настройки"
        subtitle="Параметры приложения, банки, мессенджеры, курсы валют и шаблоны документов"
      />

      <Tabs
        size="m"
        activeTab={currentTab}
        items={visibleTabs.map((tab) => ({ id: tab, title: TAB_LABELS[tab] }))}
        onSelectTab={(tabId) => {
          selectTab(tabId as SettingsTab);
        }}
        className={styles.tabs}
        qa="settings-tabs"
      />

      {visibleTabs.length === 0 ? (
        <EmptyState
          title="Нет доступных разделов настроек"
          description="Обратитесь к администратору, чтобы получить доступ к настройкам."
        />
      ) : null}
      {currentTab === 'payroll' && <PayrollSettingsTab />}
      {currentTab === 'modules' && <ModulesSettingsTab />}
      {currentTab === 'bank' && <BankConnectionsTab />}
      {currentTab === 'bots' && <BotSettingsTab />}
      {currentTab === 'crm' && <ModuleSlot module="crm" exportName="CrmSettingsTab" />}
      {currentTab === 'tasks' && visibleTabs.includes('tasks') && <TaskSettingsTab />}
      {currentTab === 'absences' && visibleTabs.includes('absences') && <AbsenceTypeSettingsTab />}
      {currentTab === 'onec' && <OnecSettingsTab />}
      {currentTab === 'dadata' && <DaDataSettingsTab />}
      {currentTab === 'salebot' && <ModuleSlot module="salebot" exportName="SalebotSettingsTab" />}
      {currentTab === 'bizon365' && (
        <ModuleSlot module="bizon365" exportName="Bizon365SettingsTab" />
      )}
      {currentTab === 'uis' && <ModuleSlot module="uis" exportName="UisSettingsTab" />}
      {currentTab === 'wazzup' && (
        <ModuleSlot
          module="wazzup"
          exportName="WazzupSettingsTab"
          props={{ onDirtyChange: setWazzupDirty }}
        />
      )}
      {currentTab === 'currency' && <CurrencyRatesTab />}
      {currentTab === 'templates' && <DocumentTemplatesTab />}
      {currentTab === 'numbering' && visibleTabs.includes('numbering') && (
        <DocumentNumberingTab onDirtyChange={setNumberingDirty} />
      )}
      {currentTab === 'security' && <SecuritySettingsTab />}
      {currentTab === 'system' && <SystemSettingsTab />}
      <ConfirmDialog
        open={pendingTab !== null}
        title={currentTab === 'wazzup' ? 'Выйти из настроек Wazzup?' : 'Выйти из раздела настроек?'}
        message={
          currentTab === 'wazzup'
            ? 'Введённый API-ключ не сохранён. Если выйти сейчас, изменения будут потеряны.'
            : 'Изменения настроек нумерации не сохранены. Если выйти сейчас, они будут потеряны.'
        }
        confirmLabel="Выйти без сохранения"
        cancelLabel="Остаться"
        danger
        onConfirm={confirmLeaveDirty}
        onClose={() => setPendingTab(null)}
        qa={currentTab === 'wazzup' ? 'wazzup-unsaved-confirm' : 'numbering-unsaved-confirm'}
      />
    </div>
  );
}

function SystemSettingsTab() {
  const settingsQuery = useSettingsQuery();
  const resetMutation = useResetSettingMutation();
  const currenciesQuery = useCurrencyCodesQuery();
  const currencies = currenciesQuery.data;

  const [editing, setEditing] = useState<Setting | null>(null);
  const [resetting, setResetting] = useState<Setting | null>(null);

  const handleResetConfirm = () => {
    if (!resetting) return;
    const label = resolveSettingMetadata(resetting).label;
    resetMutation.mutate(resetting.key, {
      onSuccess: () => {
        notifySuccess('Настройка сброшена', label);
        setResetting(null);
      },
      onError: (error) => {
        notifyError('Не удалось сбросить настройку', error.message);
        setResetting(null);
      },
    });
  };

  const columns: TableColumnConfig<Setting>[] = [
    {
      id: 'label',
      name: 'Настройка',
      template: (setting) => {
        const meta = resolveSettingMetadata(setting);
        return (
          <div className={styles.settingCell}>
            <span className={styles.settingLabel}>{meta.label}</span>
            {meta.description ? (
              <span className={styles.settingDescription}>{meta.description}</span>
            ) : null}
          </div>
        );
      },
    },
    {
      id: 'value',
      name: 'Значение',
      template: (setting) => <ValueCell setting={setting} currencies={currencies} />,
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      template: (setting) => (
        <RowActions setting={setting} onEdit={setEditing} onReset={setResetting} />
      ),
    },
  ];

  let content: React.ReactNode;
  if (settingsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (settingsQuery.isError) {
    content = (
      <ErrorState
        message={settingsQuery.error.message}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  } else if (!settingsQuery.data || settingsQuery.data.length === 0) {
    content = (
      <EmptyState
        title="Настройки не найдены"
        description="Список настроек пуст. Проверьте подключение к серверу и повторите попытку."
      />
    );
  } else {
    const generalSettings = settingsQuery.data.filter((setting) => !setting.key.startsWith('payroll.'));
    content = (
      <Table
        columns={columns}
        data={generalSettings}
        qa="settings-table"
        width="max"
        wordWrap
      />
    );
  }

  const resettingLabel = resetting ? resolveSettingMetadata(resetting).label : '';

  return (
    <div>
      <ContentCard className={styles.tableCard} ariaLabel="Таблица настроек">
        {content}
      </ContentCard>

      <SettingEditModal
        setting={editing}
        open={editing !== null}
        onClose={() => setEditing(null)}
      />

      <ConfirmDialog
        open={resetting !== null}
        title="Сбросить настройку?"
        message={
          <>
            Настройка «{resettingLabel}» вернётся к значению по умолчанию. Переопределение будет
            удалено.
          </>
        }
        confirmLabel="Сбросить"
        danger
        loading={resetMutation.isPending}
        onConfirm={handleResetConfirm}
        onClose={() => setResetting(null)}
      />
    </div>
  );
}
