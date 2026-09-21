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

import { ContentCard, PageHeader } from '../../shared/ui';
import { ExportForm } from '../../features/export/ui/export-form';
import styles from './export-page.module.css';

/** Export page: GET /export — CSV/JSON download of operations for 1C. */
export function ExportPage() {
  return (
    <div className={styles.page}>
      <PageHeader
        title="Экспорт"
        subtitle="Выгрузка доходов и расходов за период в формате CSV или JSON"
      />
      <ContentCard ariaLabel="Форма экспорта операций" className={styles.formCard}>
        <ExportForm />
      </ContentCard>
    </div>
  );
}
