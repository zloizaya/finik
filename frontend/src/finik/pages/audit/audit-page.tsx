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

import { AuditSupervisorTab } from '../../features/audit/ui/audit-supervisor-tab';
import { AuditTab } from '../../features/audit/ui/audit-tab';
import { useHashFilters } from '../../shared/lib/use-hash-filters';
import { AppTabs } from '../../shared/ui/app-tabs';
import { PageHeader } from '../../shared/ui';
import styles from './audit-page.module.css';

const AUDIT_PAGE_TABS = [
  { id: 'journal', title: 'Журнал' },
  { id: 'supervisor', title: 'Supervisor' },
];

const DEFAULT_PAGE_TAB = { tab: 'journal' } as const;

function parsePageTab(params: URLSearchParams): { tab: 'journal' | 'supervisor' } {
  return { tab: params.get('tab') === 'supervisor' ? 'supervisor' : 'journal' };
}

/** Журнал аудита как отдельная страница (`#/audit`). */
export function AuditPage() {
  const [filters, updateFilters] = useHashFilters(DEFAULT_PAGE_TAB, parsePageTab);
  const activeTab = filters.tab === 'supervisor' ? 'supervisor' : 'journal';

  return (
    <div className={styles.page}>
      <PageHeader
        title="Аудит"
        subtitle="Кто и что менял в системе: события по дням, фильтры и детали изменений"
      />
      <AppTabs
        activeTab={activeTab}
        items={AUDIT_PAGE_TABS}
        onSelectTab={(tab) => updateFilters({ tab: tab === 'supervisor' ? 'supervisor' : 'journal' }, 'push')}
        aria-label="Разделы аудита"
        qa="audit-page-tabs"
      />
      {activeTab === 'supervisor' ? <AuditSupervisorTab /> : <AuditTab />}
    </div>
  );
}
