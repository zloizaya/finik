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

import { useMemo, useState } from 'react';
import { AppTabs as Tabs } from '@/finik/shared/ui/app-tabs';
import type { AppTabItem as TabsItemProps } from '@/finik/shared/ui/app-tabs';
import { useMeQuery } from '@/finik/features/auth/api/auth-api';
import { useModuleEnabled } from '@/finik/features/modules/ui/module-gate';
import { hasPermission, PERMISSIONS } from '@/finik/shared/lib/permissions';
import { EmptyState, ErrorState, SectionLoader } from '@/finik/shared/ui';
import { CrmGeneralTab } from './crm-general-tab';
import { CrmIntegrationTab } from './crm-integration-tab';
import { CrmUserMappingsTab } from './crm-user-mappings-tab';
import { CrmPipelinesTab } from './crm-pipelines-tab';
import { CrmDealTypesTab } from './crm-deal-types-tab';
import { CrmCustomFieldsTab } from '@/finik/features/custom-fields/ui/crm-custom-fields-tab';
import { CrmTagsTab } from './crm-tags-tab';
import { CrmCurrenciesTab } from './crm-currencies-tab';
import { CrmOneCTab } from './crm-onec-tab';
import styles from './crm-settings-tab.module.css';

type CrmTab = 'general' | 'integration' | 'users' | 'pipelines' | 'types' | 'fields' | 'tags' | 'currencies' | 'onec';

const CRM_TABS: CrmTab[] = [
  'general',
  'integration',
  'users',
  'pipelines',
  'types',
  'fields',
  'tags',
  'currencies',
  'onec',
];

function crmTabFromHash(fallback: CrmTab): CrmTab {
  if (typeof window === 'undefined') return fallback;
  const queryIndex = window.location.hash.indexOf('?');
  const raw = new URLSearchParams(queryIndex === -1 ? '' : window.location.hash.slice(queryIndex + 1)).get(
    'crmTab',
  );
  return raw && CRM_TABS.includes(raw as CrmTab) ? (raw as CrmTab) : fallback;
}

const BASE_TABS: TabsItemProps[] = [
  { id: 'general', title: 'Основные' },
  { id: 'integration', title: 'Интеграция' },
  { id: 'users', title: 'Пользователи' },
  { id: 'pipelines', title: 'Воронки и стадии' },
  { id: 'types', title: 'Типы' },
  { id: 'tags', title: 'Теги' },
  { id: 'currencies', title: 'Валюты' },
  { id: 'onec', title: '1С' },
];

/** Настройки → CRM: подвкладки, доступ по RBAC-праву настройки (`setting/index`). */
export function CrmSettingsTab() {
  const [activeTab, setActiveTab] = useState<CrmTab>(() => crmTabFromHash('general'));
  const meQuery = useMeQuery(true);
  const dealEnabled = useModuleEnabled('deal');
  const contactEnabled = useModuleEnabled('contact');
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const fieldsEnabled = dealEnabled || contactEnabled || counterpartyEnabled;

  const tabs = useMemo<TabsItemProps[]>(
    () =>
      fieldsEnabled
        ? [
            ...BASE_TABS.slice(0, 4),
            { id: 'fields', title: 'Дополнительные поля' },
            ...BASE_TABS.slice(4),
          ]
        : BASE_TABS,
    [fieldsEnabled],
  );
  const currentTab = !fieldsEnabled && activeTab === 'fields' ? 'general' : activeTab;

  if (meQuery.isLoading) return <SectionLoader />;
  if (meQuery.isError) {
    return <ErrorState message="Не удалось проверить права доступа" onRetry={() => void meQuery.refetch()} />;
  }
  if (!hasPermission(meQuery.data, PERMISSIONS.settingsView)) {
    return (
      <EmptyState
        title="Нет доступа к настройкам CRM"
        description="Настройки CRM (воронки, типы, поля, теги, валюты, 1С) доступны при наличии RBAC-права setting/index."
      />
    );
  }

  return (
    <div className={styles.container}>
      <Tabs
        size="m"
        activeTab={currentTab}
        items={tabs}
        onSelectTab={(tabId) => setActiveTab(tabId as CrmTab)}
        className={styles.tabs}
        qa="crm-settings-tabs"
      />
      {currentTab === 'general' ? <CrmGeneralTab /> : null}
      {currentTab === 'integration' ? <CrmIntegrationTab /> : null}
      {currentTab === 'users' ? <CrmUserMappingsTab /> : null}
      {currentTab === 'pipelines' ? <CrmPipelinesTab /> : null}
      {currentTab === 'types' ? <CrmDealTypesTab /> : null}
      {currentTab === 'fields' && fieldsEnabled ? <CrmCustomFieldsTab /> : null}
      {currentTab === 'tags' ? <CrmTagsTab /> : null}
      {currentTab === 'currencies' ? <CrmCurrenciesTab /> : null}
      {currentTab === 'onec' ? <CrmOneCTab /> : null}
    </div>
  );
}
