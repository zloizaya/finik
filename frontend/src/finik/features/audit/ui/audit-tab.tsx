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

import { useEffect, useState } from 'react';
import { Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import {
  AUDIT_ACTION_LABELS,
  AUDIT_ACTION_THEMES,
  type AuditAction,
  type AuditFilters,
  type AuditLog,
} from '../../../entities/audit';
import { formatDateTimeRu, fromApiDate, toApiDate } from '../../../shared/lib/date';
import {
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  FilterBar,
  SectionLoader,
} from '../../../shared/ui';
import { usePageState } from '../../../shared/lib/use-pagination';
import { useAuditLogsQuery } from '../api/audit-api';
import { AuditLogModal } from './audit-detail-modal';
import { summarizeChanges } from './audit-changes';
import styles from './audit.module.css';

const ACTION_OPTIONS = [
  { value: 'all', content: 'Любое действие' },
  ...Object.entries(AUDIT_ACTION_LABELS).map(([value, content]) => ({ value, content })),
];

const ENTITY_TYPE_OPTIONS = [
  'wallet',
  'category',
  'transaction',
  'budget',
  'counterparty',
  'contract',
  'invoice',
  'setting',
  'rbac_role',
  'user',
].map((value) => ({ value, content: value }));

function isAuditAction(value: string): value is AuditAction {
  return value in AUDIT_ACTION_LABELS;
}

const columns: TableColumnConfig<AuditLog>[] = [
  {
    id: 'createdAt',
    name: 'Дата и время',
    template: (log) => formatDateTimeRu(log.createdAt),
  },
  {
    id: 'entityType',
    name: 'Сущность',
    template: (log) => <Text variant="code-2">{log.entityType}</Text>,
  },
  {
    id: 'entityId',
    name: 'ID',
    template: (log) => <Text variant="code-2">{log.entityId}</Text>,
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

/** Журнал аудита с фильтрами: GET /audit (только admin). */
export function AuditTab() {
  const [entityType, setEntityType] = useState<string>('');
  const [entityId, setEntityId] = useState<string>('');
  const [userId, setUserId] = useState<string>('');
  const [action, setAction] = useState<string>('all');
  const [period, setPeriod] = useState<{ from: string | null; to: string | null }>({
    from: null,
    to: null,
  });
  const paging = usePageState();
  const resetPaging = paging.reset;

  const filters: AuditFilters = {
    entityType: entityType || null,
    entityId: entityId || null,
    userId: userId || null,
    action: isAuditAction(action) ? action : null,
    from: period.from,
    to: period.to,
  };
  // Смена любого фильтра возвращает журнал на первую страницу.
  useEffect(() => {
    resetPaging();
  }, [entityType, entityId, userId, action, period.from, period.to, resetPaging]);

  const logsQuery = useAuditLogsQuery({ ...filters, ...paging.params });
  const [detail, setDetail] = useState<AuditLog | null>(null);

  const start = period.from ? fromApiDate(period.from) : null;
  const end = period.to ? fromApiDate(period.to) : null;
  const periodValue: RangeValue<DateTime> | null = start && end ? { start, end } : null;

  let content: React.ReactNode;
  if (logsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (logsQuery.isError) {
    content = (
      <ErrorState message={logsQuery.error.message} onRetry={() => void logsQuery.refetch()} />
    );
  } else if (!logsQuery.data || logsQuery.data.items.length === 0) {
    content = (
      <EmptyState title="Записей нет" description="По заданным фильтрам ничего не найдено" />
    );
  } else {
    content = (
      <>
        <Table
          columns={columns}
          data={logsQuery.data.items}
          onRowClick={setDetail}
          getRowId={(log) => String(log.id)}
          width="max"
          qa="audit-table"
        />
        <DataPagination page={logsQuery.data} onPageChange={paging.onPageChange} />
      </>
    );
  }

  return (
    <div>
      <FilterBar>
        <Select
          label="Сущность"
          width="max"
          value={[entityType]}
          options={[{ value: 'all', content: 'Любая' }, ...ENTITY_TYPE_OPTIONS]}
          onUpdate={(value) => {
            const next = value[0] ?? 'all';
            setEntityType(next === 'all' ? '' : next);
          }}
          qa="audit-entity-type-filter"
        />
        <TextInput
          label="ID сущности"
          placeholder="Например 42"
          className={styles.filterField}
          value={entityId}
          onUpdate={setEntityId}
          hasClear
          qa="audit-entity-id-filter"
        />
        <TextInput
          label="Пользователь"
          placeholder="ID пользователя"
          className={styles.filterField}
          value={userId}
          onUpdate={setUserId}
          hasClear
          qa="audit-user-id-filter"
        />
        <Select
          label="Действие"
          width="max"
          value={[action]}
          options={ACTION_OPTIONS}
          onUpdate={(value) => {
            const next = value[0] ?? 'all';
            if (isAuditAction(next) || next === 'all') setAction(next);
          }}
          qa="audit-action-filter"
        />
        <div className={styles.dateFilterField}>
          <RangeDatePicker
            label="Период"
            format="DD.MM.YYYY"
            className={styles.dateFilterField}
            value={periodValue}
            onUpdate={(value) => {
              if (!value) {
                setPeriod({ from: null, to: null });
                return;
              }
              setPeriod({ from: toApiDate(value.start), to: toApiDate(value.end) });
            }}
            aria-label="Период аудита"
          />
        </div>
      </FilterBar>

      <ContentCard ariaLabel="Журнал аудита">
        {content}
      </ContentCard>

      <AuditLogModal log={detail} onClose={() => setDetail(null)} />
    </div>
  );
}