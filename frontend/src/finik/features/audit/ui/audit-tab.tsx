/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button } from '@gravity-ui/uikit';
import type { AuditLog, AuditOrder, AuditSort } from '../../../entities/audit';
import { nextSortOrder, useHashFilters } from '../../../shared/lib/use-hash-filters';
import { ContentCard, DataPagination, EmptyState, ErrorState } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import { useAuditLogsQuery } from '../api/audit-api';
import {
  auditPeriodLabel,
  countActiveAuditFilters,
  DEFAULT_AUDIT_FILTERS,
  parseAuditFilters,
  toAuditQuery,
  type AuditFilterState,
} from '../model/audit-filters';
import { AuditFilters } from './audit-filters';
import { AuditLogModal } from './audit-detail-modal';
import { AuditSummary } from './audit-summary';
import { AuditTable } from './audit-table';
import styles from './audit.module.css';

/** Журнал аудита: фильтры, сводка, группировка по дням и детали записи. */
export function AuditTab() {
  const [filters, update] = useHashFilters(DEFAULT_AUDIT_FILTERS, parseAuditFilters);
  const queryFilters = useMemo(() => toAuditQuery(filters), [filters]);
  const logsQuery = useAuditLogsQuery(queryFilters);
  const [selected, setSelected] = useState<AuditLog | null>(null);

  const activeCount = countActiveAuditFilters(filters);
  const hasFilters = activeCount > 0;
  const periodLabel = auditPeriodLabel(filters);

  const handleSort = (field: AuditSort) => {
    const next = nextSortOrder(
      filters.sort,
      filters.order,
      field,
      field === 'user' ? 'asc' : 'desc',
    );
    update({ sort: next.sort as AuditSort, order: next.order as AuditOrder, page: 1 });
  };

  const resetFilters = () => update(DEFAULT_AUDIT_FILTERS);

  let content: React.ReactNode;
  if (logsQuery.isLoading) {
    content = <TableSkeleton rows={8} columns={7} label="Загрузка журнала аудита" />;
  } else if (logsQuery.isError) {
    content = (
      <div className={styles.stateWrap}>
        <ErrorState
          message={logsQuery.error.message}
          onRetry={() => void logsQuery.refetch()}
        />
      </div>
    );
  } else if (!logsQuery.data || logsQuery.data.items.length === 0) {
    content = (
      <div className={styles.stateWrap}>
        <EmptyState
          title="Событий не найдено"
          description={
            hasFilters
              ? 'По заданным фильтрам записей нет. Сбросьте фильтры или измените период.'
              : 'В журнале пока нет записей.'
          }
          action={
            hasFilters ? (
              <Button view="outlined" onClick={resetFilters}>
                Сбросить фильтры
              </Button>
            ) : undefined
          }
        />
      </div>
    );
  } else {
    content = (
      <>
        <AuditTable
          logs={logsQuery.data.items}
          sort={filters.sort}
          order={filters.order}
          onSort={handleSort}
          onSelect={setSelected}
          selectedId={selected?.id ?? null}
          busy={logsQuery.isFetching}
        />
        <div className={styles.paginationWrap}>
          <DataPagination
            page={logsQuery.data}
            showTotal={false}
            onPageChange={(page, perPage) => update({ page, perPage })}
          />
        </div>
      </>
    );
  }

  return (
    <div className={styles.audit}>
      <AuditFilters
        value={filters}
        onChange={(patch: Partial<AuditFilterState>) => update(patch)}
        onReset={resetFilters}
        total={logsQuery.data?.total}
        loading={logsQuery.isLoading}
        error={logsQuery.isError}
      />

      <AuditSummary
        total={logsQuery.data?.total}
        items={logsQuery.data?.items ?? []}
        period={filters.period}
        periodLabel={periodLabel}
        loading={logsQuery.isLoading}
        error={logsQuery.isError}
      />

      <ContentCard ariaLabel="Журнал аудита" className={styles.tableCard}>
        {content}
      </ContentCard>

      <AuditLogModal log={selected} onClose={() => setSelected(null)} />
    </div>
  );
}
