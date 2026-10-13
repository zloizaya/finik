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
import { Label, Text } from '@gravity-ui/uikit';
import { ContentCard, ErrorState, SectionLoader } from '../../shared/ui';
import { formatKopecks } from '../../shared/lib/money';
import { formatDateRu, fromApiDate, toApiDate, today } from '../../shared/lib/date';
import { useAnomaliesQuery } from '../../features/reports/api/report-api';
import { useSectionGrant } from './use-section-grant';
import type { AnomalyItem, FrequencyAnomaly } from '../../entities/report';
import styles from './dashboard-page.module.css';

/** Окно поиска аномалий на дашборде (базовый период — 90 дней до него). */
const ANOMALY_WINDOW_DAYS = 30;
const MAX_LISTED_ITEMS = 5;

/** Имя группы аномалии: категория, контрагент или id, если имя неизвестно. */
function itemSubject(item: AnomalyItem): string {
  if (item.scope === 'category') return item.categoryName ?? `категория #${item.categoryId}`;
  return item.counterpartyName ?? `контрагент #${item.counterpartyId}`;
}

function AnomalyRow({ item }: { item: AnomalyItem }) {
  return (
    <div className={styles.arapCard} data-qa={`dashboard-anomaly-${item.transactionId}`}>
      <Text variant="caption-1" color="secondary">
        {formatDateRu(item.date)} · {itemSubject(item)}
      </Text>
      <Text variant="subheader-3" className={styles.statValueDanger}>
        {formatKopecks(item.amount)}
      </Text>
      <Text variant="caption-1" color="secondary">
        {item.deviation === null
          ? 'σ = 0: любое отклонение от среднего'
          : `в среднем ${formatKopecks(item.mean)} ± ${formatKopecks(item.stddev)} · выборка ${item.sampleSize}`}
      </Text>
      {item.description !== null ? (
        <Text variant="caption-1" ellipsis title={item.description}>
          {item.description}
        </Text>
      ) : null}
    </div>
  );
}

function FrequencyRow({ item }: { item: FrequencyAnomaly }) {
  return (
    <div className={styles.arapCard} data-qa={`dashboard-anomaly-frequency-${item.groupId}`}>
      <Text variant="caption-1" color="secondary">
        {formatDateRu(item.date)} · {item.groupName}
      </Text>
      <Label size="s" theme="warning">
        всплеск частоты
      </Label>
      <Text variant="caption-1" color="secondary">
        {item.count} операций при среднем {item.meanCount} ± {item.stddevCount} · выборка {item.sampleSize}
      </Text>
    </div>
  );
}

/**
 * Виджет «Аномалии расходов» (N5.3): σ-отклонения сумм и всплески частоты
 * за последние 30 дней (базовый период — 90 дней до окна).
 */
export function AnomaliesSection() {
  const enabled = useSectionGrant('anomalies');
  const to = today();
  const toDt = fromApiDate(to);
  const from = toDt === null ? to : toApiDate(toDt.subtract(ANOMALY_WINDOW_DAYS, 'day'));
  const query = useAnomaliesQuery(from, to, enabled);

  if (!enabled) return null;

  let content: ReactNode;
  if (query.isLoading) {
    content = <SectionLoader />;
  } else if (query.isError) {
    content = <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  } else if (!query.data) {
    content = <SectionLoader />;
  } else {
    const report = query.data;
    const hasAny = report.items.length > 0 || report.frequency.length > 0;
    content = hasAny ? (
      <>
        <Text variant="body-2" color="secondary" data-qa="dashboard-anomalies-summary">
          Проверено операций: {report.summary.checkedTransactions} · суммовых аномалий:{' '}
          {report.summary.anomalies} · всплесков частоты: {report.summary.frequencyAnomalies}
        </Text>
        <div className={styles.statGrid}>
          {report.items.slice(0, MAX_LISTED_ITEMS).map((item) => (
            <AnomalyRow key={item.transactionId} item={item} />
          ))}
          {report.frequency.slice(0, MAX_LISTED_ITEMS).map((item) => (
            <FrequencyRow key={`${item.date}-${item.scope}-${item.groupId}`} item={item} />
          ))}
        </div>
        {report.items.length + report.frequency.length > MAX_LISTED_ITEMS * 2 ? (
          <Text variant="caption-1" color="secondary">
            Показаны первые {MAX_LISTED_ITEMS * 2} из{' '}
            {report.items.length + report.frequency.length} — полный список в разделе «Отчёты».
          </Text>
        ) : null}
      </>
    ) : (
      <Text variant="body-2" color="secondary" data-qa="dashboard-anomalies-empty">
        Аномалий за период не найдено.
      </Text>
    );
  }

  return (
    <ContentCard className={styles.sectionCard}>
      <div className={styles.sectionBody} data-qa="dashboard-anomalies">
        <div className={styles.sectionHeader}>
          <Text variant="subheader-3">Аномалии расходов</Text>
          <Text variant="caption-1" color="secondary">
            {formatDateRu(from)} – {formatDateRu(to)}
          </Text>
        </div>
        {content}
      </div>
    </ContentCard>
  );
}
