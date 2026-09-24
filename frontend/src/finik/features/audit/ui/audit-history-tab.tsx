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
import { Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import {
  AUDIT_ACTION_LABELS,
  AUDIT_ACTION_THEMES,
  type AuditLog,
} from '../../../entities/audit';
import { formatDateTimeRu } from '../../../shared/lib/date';
import { EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { useAuditHistoryQuery } from '../api/audit-api';
import { AuditLogModal } from './audit-detail-modal';
import { summarizeChanges } from './audit-changes';

const columns: TableColumnConfig<AuditLog>[] = [
  {
    id: 'createdAt',
    name: 'Дата и время',
    template: (log) => formatDateTimeRu(log.createdAt),
  },
  {
    id: 'action',
    name: 'Действие',
    template: (log) => (
      <Label size="xs" theme={AUDIT_ACTION_THEMES[log.action]}>
        {AUDIT_ACTION_LABELS[log.action]}
      </Label>
    ),
  },
  {
    id: 'userId',
    name: 'Пользователь',
    template: (log) => (log.userId ? <Text variant="code-2">{log.userId}</Text> : <Text color="secondary">—</Text>),
  },
  {
    id: 'changes',
    name: 'Изменения',
    template: (log) => <Text color="secondary">{summarizeChanges(log)}</Text>,
  },
];

/** Вкладка «История» карточки сущности: GET /audit/entities/{type}/{id}/history. */
export function AuditHistoryTab({ entityType, entityId }: { entityType: string; entityId: string }) {
  const historyQuery = useAuditHistoryQuery(entityType, entityId);
  const [detail, setDetail] = useState<AuditLog | null>(null);

  let content: React.ReactNode;
  if (historyQuery.isLoading) {
    content = <SectionLoader />;
  } else if (historyQuery.isError) {
    content = (
      <ErrorState message={historyQuery.error.message} onRetry={() => void historyQuery.refetch()} />
    );
  } else if (!historyQuery.data || historyQuery.data.length === 0) {
    content = (
      <EmptyState title="История пуста" description="Изменений этой сущности пока не было" />
    );
  } else {
    content = (
      <Table
        columns={columns}
        data={historyQuery.data}
        onRowClick={setDetail}
        getRowId={(log) => String(log.id)}
        width="max"
        qa="audit-history-table"
      />
    );
  }

  return (
    <>
      {content}
      <AuditLogModal log={detail} onClose={() => setDetail(null)} />
    </>
  );
}