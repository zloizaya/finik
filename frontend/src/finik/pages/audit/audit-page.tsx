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

import { AuditTab } from '../../features/audit/ui/audit-tab';
import { PageHeader } from '../../shared/ui';
import styles from './audit-page.module.css';

/** Журнал аудита как отдельная страница (`#/audit`). */
export function AuditPage() {
  return (
    <div className={styles.page}>
      <PageHeader
        title="Аудит"
        subtitle="Кто и что менял в системе: события по дням, фильтры и детали изменений"
      />
      <AuditTab />
    </div>
  );
}
