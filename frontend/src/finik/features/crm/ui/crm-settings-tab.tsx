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

import { useState } from 'react';
import { Tabs } from '@gravity-ui/uikit/legacy';
import type { TabsItemProps } from '@gravity-ui/uikit/legacy';
import { useMeQuery } from '../../auth/api/auth-api';
import { EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { CrmGeneralTab } from './crm-general-tab';
import { CrmIntegrationTab } from './crm-integration-tab';
import { CrmPipelinesTab } from './crm-pipelines-tab';
import { CrmDealTypesTab } from './crm-deal-types-tab';
import { CrmTagsTab } from './crm-tags-tab';
import { CrmCurrenciesTab } from './crm-currencies-tab';
import { CrmOneCTab } from './crm-onec-tab';
import styles from './crm-settings-tab.module.css';

type CrmTab = 'general' | 'integration' | 'pipelines' | 'types' | 'tags' | 'currencies' | 'onec';

const TABS: TabsItemProps[] = [
  { id: 'general', title: 'Основные' },
  { id: 'integration', title: 'Интеграция' },
  { id: 'pipelines', title: 'Воронки и стадии' },
  { id: 'types', title: 'Типы' },
  { id: 'tags', title: 'Теги' },
  { id: 'currencies', title: 'Валюты' },
  { id: 'onec', title: '1С' },
];

/** Настройки → CRM: 7 подвкладок, только для admin. */
export function CrmSettingsTab() {
  const [activeTab, setActiveTab] = useState<CrmTab>('general');
  const meQuery = useMeQuery(true);

  if (meQuery.isLoading) return <SectionLoader />;
  if (meQuery.isError) {
    return <ErrorState message="Не удалось проверить права доступа" onRetry={() => void meQuery.refetch()} />;
  }
  if (!meQuery.data?.roles.includes('admin')) {
    return (
      <EmptyState
        title="Доступ только для администратора"
        description="Настройки CRM (воронки, типы, теги, валюты, 1С) доступны роли admin."
      />
    );
  }

  return (
    <div className={styles.container}>
      <Tabs
        size="m"
        activeTab={activeTab}
        items={TABS}
        onSelectTab={(tabId) => setActiveTab(tabId as CrmTab)}
        className={styles.tabs}
        qa="crm-settings-tabs"
      />
      {activeTab === 'general' ? <CrmGeneralTab /> : null}
      {activeTab === 'integration' ? <CrmIntegrationTab /> : null}
      {activeTab === 'pipelines' ? <CrmPipelinesTab /> : null}
      {activeTab === 'types' ? <CrmDealTypesTab /> : null}
      {activeTab === 'tags' ? <CrmTagsTab /> : null}
      {activeTab === 'currencies' ? <CrmCurrenciesTab /> : null}
      {activeTab === 'onec' ? <CrmOneCTab /> : null}
    </div>
  );
}
