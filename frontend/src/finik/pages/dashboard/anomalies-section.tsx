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

import type { ReactNode } from 'react';
import { Card, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ErrorState, SectionLoader } from '../../shared/ui';
import { CardLink, EmptyRow, SectionHeader } from '../../shared/ui/dashboard';
import { formatKopecks } from '../../shared/lib/money';
import { formatDateRu, fromApiDate, toApiDate, today } from '../../shared/lib/date';
import { navigate } from '../../app/router';
import { useAnomaliesQuery } from '../../features/reports/api/report-api';
import { useSectionGrant } from './use-section-grant';
import type { AnomalyItem, FrequencyAnomaly } from '../../entities/report';
import styles from './dashboard-page.module.css';

const ANOMALY_WINDOW_DAYS = 30;
const MAX_LISTED_ITEMS = 5;

type AnomalyTableRow = {
  id: string;
  qa: string;
  date: string;
  subject: string;
  deviation: ReactNode;
  detail: string;
};

function itemSubject(item: AnomalyItem): string {
  if (item.scope === 'category') {
    return item.categoryName ?? `категория #${item.categoryId ?? '—'}`;
  }
  return item.counterpartyName ?? `контрагент #${item.counterpartyId ?? '—'}`;
}

function frequencySubject(item: FrequencyAnomaly): string {
  return item.groupName;
}

export function AnomaliesSection({ className }: { className?: string }) {
  const enabled = useSectionGrant('anomalies');
  const to = today();
  const toDt = fromApiDate(to);
  const from = toDt === null ? to : toApiDate(toDt.subtract(ANOMALY_WINDOW_DAYS, 'day'));
  const query = useAnomaliesQuery(from, to, enabled);

  if (!enabled) return null;

  if (query.isLoading) {
    return (
      <Card
        view="outlined"
        className={[styles.card, className].filter(Boolean).join(' ')}
        qa="dashboard-anomalies"
      >
        <SectionLoader />
      </Card>
    );
  }

  if (query.isError) {
    return (
      <Card
        view="outlined"
        className={[styles.card, className].filter(Boolean).join(' ')}
        qa="dashboard-anomalies"
      >
        <ErrorState
          message={query.error?.message}
          onRetry={() => {
            void query.refetch();
          }}
        />
      </Card>
    );
  }

  const report = query.data;
  const hasAny = Boolean(report && (report.items.length > 0 || report.frequency.length > 0));

  if (!hasAny) {
    return (
      <div className={className} data-qa="dashboard-anomalies">
        <EmptyRow
          qa="dashboard-anomalies-empty"
          actionLabel="Настроить детектор"
          onAction={() => navigate('settings')}
          actionQa="dashboard-anomalies-fix"
        >
          Аномалий за период не найдено
        </EmptyRow>
      </div>
    );
  }

  if (!report) return null;

  const rows: AnomalyTableRow[] = [];
  for (const item of report.items.slice(0, MAX_LISTED_ITEMS)) {
    rows.push({
      id: `anomaly-${item.transactionId}`,
      qa: `dashboard-anomaly-${item.transactionId}`,
      date: item.date,
      subject: itemSubject(item),
      deviation: <span className={styles.amountExpense}>{formatKopecks(item.amount)}</span>,
      detail: item.deviation === null
        ? 'σ = 0: любое отклонение от среднего'
        : `в среднем ${formatKopecks(item.mean)} ± ${formatKopecks(item.stddev)} · выборка ${item.sampleSize}`,
    });
  }

  const frequencyLimit = Math.max(0, MAX_LISTED_ITEMS - rows.length);
  for (const item of report.frequency.slice(0, frequencyLimit)) {
    rows.push({
      id: `frequency-${item.groupId}-${item.date}`,
      qa: `dashboard-anomaly-frequency-${item.groupId}`,
      date: item.date,
      subject: frequencySubject(item),
      deviation: (
        <Label size="xs" theme="warning">
          всплеск частоты
        </Label>
      ),
      detail: `${item.count} операций при среднем ${item.meanCount} ± ${item.stddevCount} · выборка ${item.sampleSize}`,
    });
  }

  const total = report.items.length + report.frequency.length;
  const columns: TableColumnConfig<AnomalyTableRow>[] = [
    {
      id: 'date',
      name: 'Дата',
      width: 110,
      template: (row) => (
        <span data-qa={row.qa}>
          <Text variant="body-1">{formatDateRu(row.date)}</Text>
        </span>
      ),
    },
    {
      id: 'subject',
      name: 'Объект',
      template: (row) => <Text variant="body-1">{row.subject}</Text>,
    },
    {
      id: 'deviation',
      name: 'Отклонение',
      align: 'end',
      template: (row) => row.deviation,
    },
    {
      id: 'detail',
      name: 'Детали',
      template: (row) => (
        <Text variant="caption-1" color="secondary">
          {row.detail}
        </Text>
      ),
    },
  ];

  return (
    <Card
      view="outlined"
      className={[styles.card, className].filter(Boolean).join(' ')}
      qa="dashboard-anomalies"
    >
      <div className={styles.cardFill}>
        <SectionHeader
          title="Аномалии расходов"
          caption={`${formatDateRu(from)} – ${formatDateRu(to)}`}
          action={<CardLink onClick={() => navigate('reports')}>Все аномалии</CardLink>}
        />
        <Text
          variant="caption-1"
          color="secondary"
          qa="dashboard-anomalies-summary"
          className={styles.anomaliesSummary}
        >
          Проверено операций: {report.summary.checkedTransactions} · суммовых аномалий:{' '}
          {report.summary.anomalies} · всплесков частоты: {report.summary.frequencyAnomalies}
        </Text>
        <div className={styles.tableWrapper}>
          <Table
            columns={columns}
            data={rows}
            getRowId={(row) => row.id}
            width="max"
            qa="dashboard-anomalies-table"
          />
        </div>
        {total > MAX_LISTED_ITEMS ? (
          <Text variant="caption-1" color="secondary">
            Показаны первые {MAX_LISTED_ITEMS} из {total} — полный список в разделе «Отчёты».
          </Text>
        ) : null}
      </div>
    </Card>
  );
}
