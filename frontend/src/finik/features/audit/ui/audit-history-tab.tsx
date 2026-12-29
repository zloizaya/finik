/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Label, Table, Text, Tooltip } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import {
  AUDIT_ACTION_LABELS,
  AUDIT_ACTION_THEMES,
  type AuditLog,
} from '../../../entities/audit';
import { formatDateTimeRu } from '../../../shared/lib/date';
import { EmptyState, ErrorState } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import { useAuditHistoryQuery } from '../api/audit-api';
import { summarizeChanges } from '../model/audit-descriptions';
import { AuditLogModal } from './audit-detail-modal';
import styles from './audit.module.css';

const columns: TableColumnConfig<AuditLog>[] = [
  {
    id: 'createdAt',
    name: 'Дата и время',
    width: '20%',
    template: (log) => (
      <time dateTime={log.createdAt.replace(' ', 'T')}>
        {formatDateTimeRu(log.createdAt)}
      </time>
    ),
  },
  {
    id: 'action',
    name: 'Действие',
    width: 140,
    template: (log) => (
      <Label size="xs" theme={AUDIT_ACTION_THEMES[log.action]}>
        {AUDIT_ACTION_LABELS[log.action] ?? log.action}
      </Label>
    ),
  },
  {
    id: 'userId',
    name: 'Пользователь',
    width: '24%',
    template: (log) => {
      if (log.userId === null) return <span className={styles.muted}>Система</span>;
      const name = log.userName?.trim() || `Пользователь #${log.userId}`;
      return (
        <span className={styles.userCell} title={log.userEmail ?? name}>
          <span className={styles.userName}>{name}</span>
          {log.userEmail ? <span className={styles.userEmail}>{log.userEmail}</span> : null}
        </span>
      );
    },
  },
  {
    id: 'changes',
    name: 'Изменения',
    template: (log) => {
      const summary = summarizeChanges(log);
      return (
        <Tooltip content={summary} placement="top" openDelay={300}>
          <Text as="span" color="secondary" ellipsis title={summary} className={styles.changeSummary}>
            {summary}
          </Text>
        </Tooltip>
      );
    },
  },
];

/** Вкладка «История» карточки сущности: GET /audit/entities/{type}/{id}/history. */
export function AuditHistoryTab({ entityType, entityId }: { entityType: string; entityId: string }) {
  const historyQuery = useAuditHistoryQuery(entityType, entityId);
  const [detail, setDetail] = useState<AuditLog | null>(null);

  let content: React.ReactNode;
  if (historyQuery.isLoading) {
    content = <TableSkeleton rows={4} columns={4} label="Загрузка истории изменений" />;
  } else if (historyQuery.isError) {
    content = (
      <ErrorState
        message={`Не удалось загрузить историю: ${historyQuery.error.message}`}
        onRetry={() => void historyQuery.refetch()}
      />
    );
  } else if (!historyQuery.data || historyQuery.data.length === 0) {
    content = (
      <EmptyState
        title="История пока пуста"
        description="После создания и изменения счёта здесь появятся записи аудита."
      />
    );
  } else {
    content = (
      <Table
        columns={columns}
        data={historyQuery.data}
        onRowClick={setDetail}
        getRowId={(log) => String(log.id)}
        width="max"
        className={styles.table}
        qa="audit-history-table"
        aria-label="История изменений сущности"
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
