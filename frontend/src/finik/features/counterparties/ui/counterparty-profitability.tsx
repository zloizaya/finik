/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { Label, PlaceholderContainer, Table } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ChartBar } from '@gravity-ui/icons';
import { useCustomerProfitabilityQuery } from '../../customer-analytics/api/customer-analytics-api';
import { ErrorState, ReportWarnings, SectionLoader } from '../../../shared/ui';
import { formatDateRu, lastMonthsRanges, today } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import styles from './counterparty-sections.module.css';

interface DetailRow {
  id: string;
  label: string;
  value: string;
}

const DETAIL_COLUMNS: TableColumnConfig<DetailRow>[] = [
  { id: 'label', name: 'Показатель', template: (row) => row.label },
  { id: 'value', name: 'Значение', align: 'end', template: (row) => row.value },
];

/** Вкладка «Рентабельность»: KPI-карточки с акцентами + структура + детали. */
export function CounterpartyProfitability({ counterpartyId }: { counterpartyId: number }) {
  const from = lastMonthsRanges(12)[0].from;
  const to = today();
  const query = useCustomerProfitabilityQuery(from, to, true, { counterpartyId, perPage: 1 });

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  }

  const data = query.data;
  const row = data?.byCounterparty[0];
  if (!data || !row) {
    return (
      <PlaceholderContainer
        image={<ChartBar width={40} height={40} aria-hidden />}
        title="Данных для расчёта рентабельности нет"
        description="За последние 12 месяцев по контрагенту не было поступлений"
        size="m"
        maxWidth={480}
        align="center"
        qa="counterparty-profitability"
      />
    );
  }

  const income = Number(row.income);
  const expense = Number(row.directExpense);
  const margin = Number(row.margin);
  const positive = margin >= 0;
  const share = (value: number) => `${Math.min(100, Math.max(0, (value / (income || 1)) * 100))}%`;

  const details: DetailRow[] = [
    { id: 'invoices', label: 'Оплат', value: String(row.invoiceCount) },
    { id: 'avg', label: 'Средний чек', value: formatKopecks(row.avgInvoiceAmount) },
    {
      id: 'first',
      label: 'Первая оплата',
      value: row.firstIncomeAt ? formatDateRu(row.firstIncomeAt) : '—',
    },
    {
      id: 'last',
      label: 'Последняя оплата',
      value: row.lastIncomeAt ? formatDateRu(row.lastIncomeAt) : '—',
    },
    {
      id: 'lifetime',
      label: 'Жизнь, дней',
      value: row.lifetimeDays === null ? '—' : String(row.lifetimeDays),
    },
    { id: 'period', label: 'Период', value: `${formatDateRu(from)} — ${formatDateRu(to)}` },
  ];

  return (
    <div className={styles.stack} data-qa="counterparty-profitability">
      <div className={styles.kpiGrid}>
        <div className={`${styles.kpiCard} ${styles.kpiCardIncome}`}>
          <span className={styles.kpiLabel}>Доход</span>
          <span className={`${styles.kpiValue} ${styles.kpiValuePositive}`}>
            {formatKopecks(row.income)}
          </span>
        </div>
        <div className={`${styles.kpiCard} ${styles.kpiCardExpense}`}>
          <span className={styles.kpiLabel}>Прямые расходы</span>
          <span className={`${styles.kpiValue} ${styles.kpiValueDanger}`}>
            {formatKopecks(row.directExpense)}
          </span>
        </div>
        <div className={`${styles.kpiCard} ${styles.kpiCardMargin}`}>
          <span className={styles.kpiLabel}>Маржа</span>
          <span
            className={`${styles.kpiValue} ${styles.kpiValueLarge} ${
              positive ? styles.kpiValuePositive : styles.kpiValueDanger
            }`}
          >
            {formatKopecks(row.margin)}
          </span>
        </div>
        <div className={styles.kpiCard}>
          <span className={styles.kpiLabel}>Маржа, %</span>
          <span>
            <Label size="m" theme={positive ? 'success' : 'danger'}>
              {row.marginPercent === null ? '—' : `${row.marginPercent}%`}
            </Label>
          </span>
        </div>
      </div>

      <section>
        <div className={styles.sectionHeader}>
          <h3 className={styles.sectionTitle}>Структура</h3>
        </div>
        <div className={styles.structure}>
          <div className={styles.structureRow}>
            <div className={styles.structureHead}>
              <span className={styles.fieldLabel}>Доход</span>
              <span className={styles.amount}>{formatKopecks(row.income)}</span>
            </div>
            <div className={styles.structureTrack}>
              <div
                className={`${styles.structureFill} ${styles.structureFillIncome}`}
                style={{ width: share(income) }}
              />
            </div>
          </div>
          <div className={styles.structureRow}>
            <div className={styles.structureHead}>
              <span className={styles.fieldLabel}>Прямые расходы</span>
              <span className={styles.amount}>{formatKopecks(row.directExpense)}</span>
            </div>
            <div className={styles.structureTrack}>
              <div
                className={`${styles.structureFill} ${styles.structureFillExpense}`}
                style={{ width: share(expense) }}
              />
            </div>
          </div>
          <div className={styles.structureRow}>
            <div className={styles.structureHead}>
              <span className={styles.fieldLabel}>Маржа</span>
              <span className={styles.amount}>{formatKopecks(row.margin)}</span>
            </div>
            <div className={styles.structureTrack}>
              <div
                className={`${styles.structureFill} ${styles.structureFillMargin}`}
                style={{ width: share(Math.max(margin, 0)) }}
              />
            </div>
          </div>
        </div>
      </section>

      <section>
        <div className={styles.sectionHeader}>
          <h3 className={styles.sectionTitle}>Детали</h3>
        </div>
        <Table
          columns={DETAIL_COLUMNS}
          data={details}
          getRowId={(item) => item.id}
          width="max"
          className={styles.detailsTable}
          qa="counterparty-profitability-details"
        />
      </section>

      <ReportWarnings warnings={data.warnings} qa="counterparty-profitability-warnings" />
    </div>
  );
}
