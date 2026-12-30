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
import { Button, DropdownMenu, Label, Table } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowRotateLeft, Pencil } from '@gravity-ui/icons';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import { MEDIA_DESKTOP, MEDIA_MOBILE, MEDIA_TABLET, useMediaQuery } from '../../shared/lib/use-media-query';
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
import {
  TAB_LABELS,
  buildSettingsTabHash,
  parseSettingsTabFromHash,
  readSettingsTabStorage,
  resolveInitialSettingsTab,
  visibleSettingsTabs,
  writeSettingsTabStorage,
  type SettingsTab,
} from '../../features/settings/lib/settings-navigation';
import { SettingsNavigation } from '../../features/settings/ui/settings-navigation';
import { SettingEditModal } from '../../features/settings/ui/setting-edit-modal';
import { SecuritySettingsTab } from '../../features/settings/ui/security-settings-tab';
import { ModulesSettingsTab } from '../../features/modules/ui/modules-settings-tab';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { canViewSettings, canViewTaskSettings, canViewAbsenceSettings, hasRole } from '../../shared/lib/permissions';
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

export type { SettingsTab } from '../../features/settings/lib/settings-navigation';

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

function persistSettingsTab(tab: SettingsTab): void {
  if (typeof window === 'undefined') return;
  writeSettingsTabStorage(window.localStorage, tab);
  const currentHash = window.location.hash || '#/settings';
  const nextHash = buildSettingsTabHash(currentHash, tab);
  if (nextHash === currentHash) return;
  window.history.replaceState(null, '', nextHash);
}

/** Settings page: GET /settings, PATCH /settings/{key}, DELETE /settings/{key}. */
export function SettingsPage({ initialTab = 'system' }: { initialTab?: SettingsTab }) {
  const [activeTab, setActiveTab] = useState(() =>
    typeof window === 'undefined'
      ? initialTab
      : resolveInitialSettingsTab({
          hash: window.location.hash,
          stored: readSettingsTabStorage(window.localStorage),
          fallback: initialTab,
        }),
  );
  const [dirtyTabs, setDirtyTabs] = useState<Partial<Record<SettingsTab, boolean>>>({});
  const [pendingTab, setPendingTab] = useState<SettingsTab | null>(null);
  const [drawerOpen, setDrawerOpen] = useState(false);
  const [navCollapsed, setNavCollapsed] = useState(false);
  const isDesktop = useMediaQuery(MEDIA_DESKTOP);
  const isTablet = useMediaQuery(MEDIA_TABLET);
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const dirtyCallbacks = useMemo(() => {
    const make = (tab: SettingsTab) => (dirty: boolean) => {
      setDirtyTabs((prev) => (prev[tab] === dirty ? prev : { ...prev, [tab]: dirty }));
    };
    return {
      wazzup: make('wazzup'),
      numbering: make('numbering'),
      dadata: make('dadata'),
      salebot: make('salebot'),
      bizon365: make('bizon365'),
      uis: make('uis'),
      bots: make('bots'),
      onec: make('onec'),
    };
  }, []);
  const modules = useAuthStore((s) => s.modules);
  const roles = useAuthStore((s) => s.roles);
  const permissions = useAuthStore((s) => s.permissions);

  const fullSettings = canViewSettings({ roles, permissions });
  const taskSettings = canViewTaskSettings({ roles, permissions });
  const absenceSettings = canViewAbsenceSettings({ roles, permissions });
  const numberingVisible = hasRole({ roles }, 'admin') || permissions.includes('document-numbering/index');

  const visibleTabs = useMemo(
    () =>
      visibleSettingsTabs({
        fullSettings,
        taskSettings,
        absenceSettings,
        numberingVisible,
        modules,
      }),
    [absenceSettings, fullSettings, modules, numberingVisible, taskSettings],
  );

  useEffect(() => {
    const onHashChange = () => {
      const next =
        parseSettingsTabFromHash(window.location.hash) ??
        readSettingsTabStorage(window.localStorage) ??
        initialTab;
      setActiveTab(next);
    };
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

  const currentTabDirty = dirtyTabs[currentTab] === true;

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
    setDirtyTabs((prev) => ({ ...prev, [currentTab]: false }));
    if (next !== null) applyTab(next);
  };

  return (
    <div className={styles.page}>
      <PageHeader
        title="Настройки"
        subtitle="Параметры приложения, банки, мессенджеры, курсы валют и шаблоны документов"
      />

      {visibleTabs.length === 0 ? (
        <EmptyState
          title="Нет доступных разделов настроек"
          description="Обратитесь к администратору, чтобы получить доступ к настройкам."
        />
      ) : (
        <>
          {isMobile ? (
            <div className={styles.mobileToolbar}>
              <Button
                view="outlined"
                onClick={() => setDrawerOpen(true)}
                qa="settings-mobile-open"
              >
                Разделы настроек
              </Button>
              <span className={styles.mobileToolbarTitle}>{TAB_LABELS[currentTab]}</span>
            </div>
          ) : null}
          <div
            className={
              isMobile
                ? styles.compactWorkspace
                : `${styles.workspace}${navCollapsed ? ` ${styles.workspaceCollapsed}` : ''}`
            }
          >
            {!isMobile ? (
              <SettingsNavigation
                isDesktop={isDesktop}
                isTablet={isTablet}
                visibleTabs={visibleTabs}
                activeTab={currentTab}
                onSelectTab={selectTab}
                onCollapsedChange={setNavCollapsed}
              />
            ) : null}
            {isMobile ? (
              <SettingsNavigation
                isDesktop={false}
                isMobile
                drawerOpen={drawerOpen}
                onCloseDrawer={() => setDrawerOpen(false)}
                visibleTabs={visibleTabs}
                activeTab={currentTab}
                onSelectTab={selectTab}
              />
            ) : null}
            <div
              className={styles.content}
              data-qa="settings-content"
              role="region"
              aria-label={TAB_LABELS[currentTab]}
            >
            {currentTab === 'payroll' && <PayrollSettingsTab />}
            {currentTab === 'modules' && <ModulesSettingsTab />}
            {currentTab === 'bank' && <BankConnectionsTab />}
            {currentTab === 'bots' && <BotSettingsTab onDirtyChange={dirtyCallbacks.bots} />}
            {currentTab === 'crm' && <ModuleSlot module="crm" exportName="CrmSettingsTab" />}
            {currentTab === 'tasks' && visibleTabs.includes('tasks') && <TaskSettingsTab />}
            {currentTab === 'absences' && visibleTabs.includes('absences') && (
              <AbsenceTypeSettingsTab />
            )}
            {currentTab === 'onec' && <OnecSettingsTab onDirtyChange={dirtyCallbacks.onec} />}
            {currentTab === 'dadata' && <DaDataSettingsTab onDirtyChange={dirtyCallbacks.dadata} />}
            {currentTab === 'salebot' && (
              <ModuleSlot
                module="salebot"
                exportName="SalebotSettingsTab"
                props={{ onDirtyChange: dirtyCallbacks.salebot }}
              />
            )}
            {currentTab === 'bizon365' && (
              <ModuleSlot
                module="bizon365"
                exportName="Bizon365SettingsTab"
                props={{ onDirtyChange: dirtyCallbacks.bizon365 }}
              />
            )}
            {currentTab === 'uis' && (
              <ModuleSlot
                module="uis"
                exportName="UisSettingsTab"
                props={{ onDirtyChange: dirtyCallbacks.uis }}
              />
            )}
            {currentTab === 'wazzup' && (
              <ModuleSlot
                module="wazzup"
                exportName="WazzupSettingsTab"
                props={{ onDirtyChange: dirtyCallbacks.wazzup }}
              />
            )}
            {currentTab === 'currency' && <CurrencyRatesTab />}
            {currentTab === 'templates' && <DocumentTemplatesTab />}
            {currentTab === 'numbering' && visibleTabs.includes('numbering') && (
              <DocumentNumberingTab onDirtyChange={dirtyCallbacks.numbering} />
            )}
            {currentTab === 'security' && <SecuritySettingsTab />}
            {currentTab === 'system' && <SystemSettingsTab />}
            </div>
          </div>
        </>
      )}
      <ConfirmDialog
        open={pendingTab !== null}
        title={currentTab === 'wazzup' ? 'Выйти из настроек Wazzup?' : 'Выйти из раздела настроек?'}
        message={
          currentTab === 'wazzup'
            ? 'Введённый API-ключ не сохранён. Если выйти сейчас, изменения будут потеряны.'
            : currentTab === 'numbering'
              ? 'Изменения настроек нумерации не сохранены. Если выйти сейчас, они будут потеряны.'
              : 'Изменения в разделе настроек не сохранены. Если выйти сейчас, они будут потеряны.'
        }
        confirmLabel="Выйти без сохранения"
        cancelLabel="Остаться"
        danger
        onConfirm={confirmLeaveDirty}
        onClose={() => setPendingTab(null)}
        qa={
          currentTab === 'wazzup'
            ? 'wazzup-unsaved-confirm'
            : currentTab === 'numbering'
              ? 'numbering-unsaved-confirm'
              : 'settings-unsaved-confirm'
        }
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
