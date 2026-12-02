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
import { Tabs } from '@gravity-ui/uikit/legacy';
import type { TabsItemProps } from '@gravity-ui/uikit/legacy';
import { useMeQuery } from '../../auth/api/auth-api';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { CrmGeneralTab } from './crm-general-tab';
import { CrmIntegrationTab } from './crm-integration-tab';
import { CrmPipelinesTab } from './crm-pipelines-tab';
import { CrmDealTypesTab } from './crm-deal-types-tab';
import { CrmDealFieldsTab } from './crm-deal-fields-tab';
import { CrmTagsTab } from './crm-tags-tab';
import { CrmCurrenciesTab } from './crm-currencies-tab';
import { CrmOneCTab } from './crm-onec-tab';
import styles from './crm-settings-tab.module.css';

type CrmTab = 'general' | 'integration' | 'pipelines' | 'types' | 'fields' | 'tags' | 'currencies' | 'onec';

const BASE_TABS: TabsItemProps[] = [
  { id: 'general', title: 'Основные' },
  { id: 'integration', title: 'Интеграция' },
  { id: 'pipelines', title: 'Воронки и стадии' },
  { id: 'types', title: 'Типы' },
  { id: 'tags', title: 'Теги' },
  { id: 'currencies', title: 'Валюты' },
  { id: 'onec', title: '1С' },
];

/** Настройки → CRM: подвкладки, только для admin. */
export function CrmSettingsTab() {
  const [activeTab, setActiveTab] = useState<CrmTab>('general');
  const meQuery = useMeQuery(true);
  const dealEnabled = useModuleEnabled('deal');

  const tabs = useMemo<TabsItemProps[]>(
    () =>
      dealEnabled
        ? [
            ...BASE_TABS.slice(0, 4),
            { id: 'fields', title: 'Поля сделки' },
            ...BASE_TABS.slice(4),
          ]
        : BASE_TABS,
    [dealEnabled],
  );
  const currentTab = !dealEnabled && activeTab === 'fields' ? 'general' : activeTab;

  if (meQuery.isLoading) return <SectionLoader />;
  if (meQuery.isError) {
    return <ErrorState message="Не удалось проверить права доступа" onRetry={() => void meQuery.refetch()} />;
  }
  if (!meQuery.data?.roles.includes('admin')) {
    return (
      <EmptyState
        title="Доступ только для администратора"
        description="Настройки CRM (воронки, типы, поля, теги, валюты, 1С) доступны роли admin."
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
      {currentTab === 'pipelines' ? <CrmPipelinesTab /> : null}
      {currentTab === 'types' ? <CrmDealTypesTab /> : null}
      {currentTab === 'fields' && dealEnabled ? <CrmDealFieldsTab /> : null}
      {currentTab === 'tags' ? <CrmTagsTab /> : null}
      {currentTab === 'currencies' ? <CrmCurrenciesTab /> : null}
      {currentTab === 'onec' ? <CrmOneCTab /> : null}
    </div>
  );
}
