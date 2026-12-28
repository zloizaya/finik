'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState, type ReactNode } from 'react';
import { Button, Card, Label, Skeleton, Table, Text, Tooltip } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import type { CategorySplit, IncomeStatement, ReportMethod } from '../../../entities/report';
import { formatDateRu } from '../../../shared/lib/date';
import { triggerBlobDownload } from '../../../shared/lib/download';
import { notifySuccess } from '../../../shared/lib/toasts';
import { EmptyState, ErrorState, ReportWarnings } from '../../../shared/ui';
import { SortableHeader, TableSkeleton } from '../../../shared/ui/data-table';
import { useIncomeStatementQuery } from '../api/report-api';
import { useReportMethodStore } from '../model/report-method-store';
import {
  PNL_FORMULA_HINTS,
  PNL_NEGATIVE_HINTS,
  buildPnlCategoryRows,
  buildPnlCsvLines,
  formatPnlFlow,
  formatPnlMoney,
  formatPnlPercent,
  pnlMethodologyLines,
  pnlSplitsTotal,
  type PnlCategoryRow,
  type PnlCsvCell,
  type PnlSortOrder,
  type PnlSplitSortField,
} from '../model/pnl-model';
import styles from './pnl-section.module.css';

const METHOD_TITLES: Record<ReportMethod, string> = {
  cash: 'Кассовый',
  accrual: 'Начисления',
};

const DEFAULT_VISIBLE_ROWS = 8;

function csvEscape(value: string | number): string {
  return `"${String(value).replaceAll('"', '""')}"`;
}

function downloadCsv(filename: string, lines: PnlCsvCell[][]): void {
  const content = lines.map((line) => line.map(csvEscape).join(';')).join('\n');
  const blob = new Blob([`\uFEFF${content}`], { type: 'text/csv;charset=utf-8' });
  triggerBlobDownload(blob, filename);
}

type KpiTone = 'default' | 'positive' | 'danger';

function KpiCard({
  label,
  value,
  hint,
  qa,
  primary = false,
  tone = 'default',
  negative = false,
  negativeLabel,
  negativeHint,
}: {
  label: string;
  value: string;
  hint: string;
  qa: string;
  primary?: boolean;
  tone?: KpiTone;
  negative?: boolean;
  negativeLabel?: string;
  negativeHint?: string;
}) {
  const valueClass =
    tone === 'positive'
      ? styles.kpiAmountPositive
      : tone === 'danger'
        ? styles.kpiAmountDanger
        : styles.kpiAmountDefault;
  return (
    <div
      className={primary ? `${styles.kpiCard} ${styles.kpiCardPrimary}` : styles.kpiCard}
      data-qa={qa}
    >
      <Tooltip content={hint}>
        <span className={styles.kpiLabel} tabIndex={0} aria-label={`${label}. ${hint}`}>
          {label}
        </span>
      </Tooltip>
      <span
        className={`${styles.kpiAmount} ${valueClass}`}
        aria-label={`${label}: ${value}${negative && negativeHint ? `. ${negativeHint}` : ''}`}
      >
        {value}
      </span>
      {negative && negativeLabel ? (
        <Tooltip content={negativeHint}>
          <span className={styles.negativeTag} tabIndex={0}>
            <Label theme="danger" size="s" qa={`${qa}-negative`}>
              {negativeLabel}
            </Label>
          </span>
        </Tooltip>
      ) : null}
    </div>
  );
}

function PnlSkeleton() {
  return (
    <div
      className={styles.section}
      role="status"
      aria-busy="true"
      aria-label="Загрузка отчёта о прибылях и убытках"
    >
      <Card view="raised" className={styles.summaryCard}>
        <div className={styles.summaryHeader}>
          <Skeleton width={220} height={22} />
        </div>
        <div className={styles.kpiPrimaryGrid}>
          {[0, 1, 2].map((item) => (
            <div key={item} className={styles.kpiCard}>
              <Skeleton width={90} height={12} />
              <Skeleton width={170} height={28} />
            </div>
          ))}
        </div>
        <div className={styles.kpiSecondaryGrid}>
          {[0, 1].map((item) => (
            <div key={item} className={styles.kpiCard}>
              <Skeleton width={120} height={12} />
              <Skeleton width={130} height={22} />
            </div>
          ))}
        </div>
      </Card>
      <div className={styles.tablesGrid}>
        {['Загрузка доходов по категориям', 'Загрузка расходов по категориям'].map((label) => (
          <Card key={label} view="raised" className={styles.tableCard}>
            <div className={styles.tableCardHeader}>
              <Skeleton width={200} height={20} />
            </div>
            <TableSkeleton rows={4} columns={3} label={label} />
          </Card>
        ))}
      </div>
    </div>
  );
}

type PnlDisplayRow = PnlCategoryRow & { isTotal?: boolean };

/** Таблица категорий доходов/расходов с сортировкой, долей, итогом и CSV. */
export function PnlCategoryTable({
  title,
  subtitle,
  splits,
  qa,
  emptyDescription,
  resetAction,
  periodLabel,
  filename,
}: {
  title: string;
  subtitle: string;
  splits: CategorySplit[];
  qa: string;
  emptyDescription: string;
  resetAction?: ReactNode;
  periodLabel: string;
  filename: string;
}) {
  const [sortField, setSortField] = useState<PnlSplitSortField>('amount');
  const [sortOrder, setSortOrder] = useState<PnlSortOrder>('desc');
  const [expanded, setExpanded] = useState(false);

  const total = pnlSplitsTotal(splits);
  const allRows = useMemo(
    () => buildPnlCategoryRows(splits, sortField, sortOrder),
    [splits, sortField, sortOrder],
  );
  const visibleRows = expanded ? allRows : allRows.slice(0, DEFAULT_VISIBLE_ROWS);
  const totalRow: PnlDisplayRow = {
    categoryId: null,
    categoryName: 'Итого',
    amount: total,
    sharePercent: total === 0 ? null : 100,
    isUncategorized: false,
    isTotal: true,
  };
  const data: PnlDisplayRow[] = [...visibleRows, totalRow];

  const handleSort = (field: string) => {
    if (field !== 'categoryName' && field !== 'amount' && field !== 'share') return;
    if (sortField === field) {
      setSortOrder(sortOrder === 'asc' ? 'desc' : 'asc');
      return;
    }
    setSortField(field);
    setSortOrder(field === 'categoryName' ? 'asc' : 'desc');
  };

  const sortHeader = (label: string, field: PnlSplitSortField, align: 'start' | 'end' = 'start') => (
    <SortableHeader
      label={label}
      field={field}
      sort={sortField}
      order={sortOrder}
      onSort={handleSort}
      align={align}
    />
  );

  const columns: TableColumnConfig<PnlDisplayRow>[] = [
    {
      id: 'categoryName',
      name: () => sortHeader('Категория', 'categoryName'),
      template: (row) => {
        if (row.isTotal) return <span className={styles.totalLabel}>Итого</span>;
        const name = row.categoryName;
        return (
          <Tooltip content={row.isUncategorized ? 'Операции без категории' : name}>
            <span
              className={
                row.isUncategorized
                  ? `${styles.categoryName} ${styles.uncategorizedName}`
                  : styles.categoryName
              }
              tabIndex={0}
              title={row.isUncategorized ? 'Операции без категории' : name}
              aria-label={row.isUncategorized ? `${name}. Операции без категории` : name}
            >
              {name}
            </span>
          </Tooltip>
        );
      },
    },
    {
      id: 'amount',
      name: () => sortHeader('Сумма', 'amount', 'end'),
      align: 'end',
      template: (row) => (
        <span
          className={
            row.isTotal
              ? styles.totalAmount
              : row.amount < 0
                ? `${styles.amount} ${styles.amountDanger}`
                : styles.amount
          }
        >
          {formatPnlMoney(row.amount)}
        </span>
      ),
    },
    {
      id: 'share',
      name: () => sortHeader('Доля, %', 'share', 'end'),
      align: 'end',
      template: (row) => <span className={styles.share}>{formatPnlPercent(row.sharePercent)}</span>,
    },
  ];

  const exportCsv = () => {
    downloadCsv(filename, buildPnlCsvLines(allRows, total));
    notifySuccess('Экспорт CSV', `Файл ${filename} сформирован`);
  };

  return (
    <Card view="raised" className={styles.tableCard} qa={`${qa}-card`}>
      <div className={styles.tableCardHeader}>
        <div className={styles.tableTitleBlock}>
          <Text as="h3" variant="subheader-2">
            {title}
          </Text>
          <Text color="secondary" variant="body-2">
            {subtitle} · {periodLabel}
          </Text>
        </div>
        <Tooltip content="Выгрузка категорий, сумм, долей и итога в CSV">
          <Button view="outlined" size="m" onClick={exportCsv} qa={`${qa}-export`}>
            Экспорт CSV
          </Button>
        </Tooltip>
      </div>

      {splits.length === 0 ? (
        <div className={styles.tableCardEmpty}>
          <EmptyState
            title="Нет данных за период"
            description={emptyDescription}
            action={resetAction}
          />
        </div>
      ) : (
        <>
          <div className={styles.tableScroll} data-qa={`${qa}-scroll`}>
            <Table
              columns={columns}
              data={data}
              qa={qa}
              width="max"
              getRowId={(row) =>
                row.isTotal ? '__total__' : `${row.categoryId ?? 'none'}-${row.categoryName}`
              }
              getRowClassNames={(row) =>
                row.isTotal
                  ? [styles.totalRow]
                  : row.isUncategorized
                    ? [styles.uncategorizedRow]
                    : []
              }
            />
          </div>
          {allRows.length > DEFAULT_VISIBLE_ROWS ? (
            <div className={styles.showAllWrap}>
              <Button
                view="flat"
                size="m"
                onClick={() => setExpanded((value) => !value)}
                aria-expanded={expanded}
                qa={`${qa}-show-all`}
              >
                {expanded
                  ? 'Свернуть список'
                  : `Показать все категории (${allRows.length})`}
              </Button>
            </div>
          ) : null}
        </>
      )}
    </Card>
  );
}

export interface PnlSectionProps {
  from: string;
  to: string;
  projectId: number | null;
  resetAction?: ReactNode;
}

/** GET /reports/income-statement — KPI, методология и таблицы по категориям. */
export function PnlSection({ from, to, projectId, resetAction }: PnlSectionProps) {
  const query = useIncomeStatementQuery(from, to, true, projectId);
  const method = useReportMethodStore((state) => state.method);

  if (query.isLoading) return <PnlSkeleton />;
  if (query.isError) {
    return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  }
  if (!query.data) {
    return (
      <EmptyState
        title="Нет данных за период"
        description="За выбранный период операций не было. Измените период или сбросьте фильтры."
        action={resetAction}
      />
    );
  }

  const data: IncomeStatement = query.data;
  const period = data.period ?? { from, to };
  const periodLabel = `${formatDateRu(period.from)} — ${formatDateRu(period.to)}`;
  const methodLabel = METHOD_TITLES[method];
  const isUpdating = query.isFetching;
  const profitNegative = data.profit < 0;
  const ebitdaNegative = data.ebitda < 0;
  const marginNegative = data.ebitdaMarginPercent !== null && data.ebitdaMarginPercent < 0;
  const hasAnyData =
    data.income !== 0 ||
    data.expense !== 0 ||
    data.incomeByCategory.length > 0 ||
    data.expenseByCategory.length > 0;
  const methodologyLines = pnlMethodologyLines(method, data.methodology);

  return (
    <div className={styles.section} aria-busy={isUpdating} data-qa="pnl-section">
      <Card view="raised" className={styles.summaryCard} qa="pnl-summary">
        <div className={styles.summaryHeader}>
          <div className={styles.summaryTitleBlock}>
            <Text as="h3" variant="subheader-2">
              Итоги за период
            </Text>
            <Text color="secondary" variant="body-2" qa="pnl-summary-period">
              {periodLabel} · {methodLabel}
            </Text>
          </div>
          {isUpdating ? (
            <span role="status">
              <Label theme="info" size="s" qa="pnl-updating">
                Обновление…
              </Label>
            </span>
          ) : null}
        </div>

        {!hasAnyData ? (
          <div className={styles.summaryEmpty}>
            <EmptyState
              title="Нет данных за период"
              description="За выбранный период операций не было. Измените период или сбросьте фильтры."
              action={resetAction}
            />
          </div>
        ) : (
          <>
            <div className={styles.kpiPrimaryGrid}>
              <KpiCard
                primary
                label="Доходы"
                value={formatPnlFlow(data.income, 'income')}
                hint={PNL_FORMULA_HINTS.income}
                qa="pnl-kpi-income"
                tone="positive"
              />
              <KpiCard
                primary
                label="Расходы"
                value={formatPnlFlow(data.expense, 'expense')}
                hint={PNL_FORMULA_HINTS.expense}
                qa="pnl-kpi-expense"
                tone="danger"
              />
              <KpiCard
                primary
                label="Прибыль"
                value={formatPnlMoney(data.profit)}
                hint={PNL_FORMULA_HINTS.profit}
                qa="pnl-kpi-profit"
                tone={profitNegative ? 'danger' : 'positive'}
                negative={profitNegative}
                negativeLabel="Убыток"
                negativeHint={PNL_NEGATIVE_HINTS.profit}
              />
            </div>
            <div className={styles.kpiSecondaryGrid}>
              <KpiCard
                label="EBITDA"
                value={formatPnlMoney(data.ebitda)}
                hint={PNL_FORMULA_HINTS.ebitda}
                qa="pnl-kpi-ebitda"
                tone={ebitdaNegative ? 'danger' : 'default'}
                negative={ebitdaNegative}
                negativeLabel="Отрицательная EBITDA"
                negativeHint={PNL_NEGATIVE_HINTS.ebitda}
              />
              <KpiCard
                label="EBITDA margin"
                value={formatPnlPercent(data.ebitdaMarginPercent)}
                hint={PNL_FORMULA_HINTS.ebitdaMargin}
                qa="pnl-ebitda-margin"
                tone={marginNegative ? 'danger' : 'default'}
                negative={marginNegative}
                negativeLabel="Отрицательная маржа"
                negativeHint={PNL_NEGATIVE_HINTS.ebitdaMargin}
              />
            </div>
          </>
        )}

        <details className={styles.methodology} data-qa="pnl-methodology">
          <summary className={styles.methodologySummary}>Методология расчёта</summary>
          <ul className={styles.methodologyList}>
            {methodologyLines.map((line) => (
              <li key={line}>
                <Text variant="body-2" color="secondary">
                  {line}
                </Text>
              </li>
            ))}
          </ul>
        </details>
      </Card>

      <ReportWarnings warnings={data.warnings} qa="pnl-report-warnings" />

      <div className={styles.tablesGrid}>
        <PnlCategoryTable
          title="Доходы по категориям"
          subtitle="Структура доходов"
          splits={data.incomeByCategory}
          qa="pnl-table-income"
          emptyDescription="За выбранный период доходов не было. Измените период или сбросьте фильтры."
          resetAction={resetAction}
          periodLabel={periodLabel}
          filename={`pnl-income-${period.from}_${period.to}.csv`}
        />
        <PnlCategoryTable
          title="Расходы по категориям"
          subtitle="Структура расходов"
          splits={data.expenseByCategory}
          qa="pnl-table-expense"
          emptyDescription="За выбранный период расходов не было. Измените период или сбросьте фильтры."
          resetAction={resetAction}
          periodLabel={periodLabel}
          filename={`pnl-expense-${period.from}_${period.to}.csv`}
        />
      </div>
    </div>
  );
}
