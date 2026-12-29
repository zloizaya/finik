'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Button, Card, Icon, Label, Select, Skeleton, Table, Text, Tooltip } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Chart } from '@gravity-ui/charts';
import type { ChartData } from '@gravity-ui/charts';
import { FileText } from '@gravity-ui/icons';
import type { CustomerCohortCell, CustomerProfitabilityRow } from '../../../entities/customer-analytics';
import type { ReportMethod, ReportWarning } from '../../../entities/report';
import { formatDateRu } from '../../../shared/lib/date';
import { triggerBlobDownload } from '../../../shared/lib/download';
import { asKopecks, kopecksToRubles, type Kopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MEDIA_MOBILE, useMediaQuery } from '../../../shared/lib/use-media-query';
import { usePageState } from '../../../shared/lib/use-pagination';
import { DataPagination, EmptyState, ErrorState, ReportWarnings } from '../../../shared/ui';
import { SortableHeader, TableSkeleton } from '../../../shared/ui/data-table';
import { navigateToCounterparty } from '../../../app/router';
import {
  fetchCustomerProfitabilityPage,
  useCustomerCohortsQuery,
  useCustomerProfitabilityQuery,
  type CustomerProfitabilitySort,
} from '../../customer-analytics/api/customer-analytics-api';
import {
  CUSTOMER_FORMULA_HINTS,
  buildCohortsCsv,
  buildCustomersCsv,
  formatCustomerMonth,
  formatCustomerMoney,
  formatCustomerPercent,
  sortCohortCells,
  sortCustomerRows,
  type CustomerCohortSortField,
  type CustomerCsvCell,
  type CustomerProfitabilitySortField,
  type CustomerSortOrder,
} from '../model/customers-model';
import styles from './customers-section.module.css';

const MEDIA_WIDE = '(min-width: 1280px)';

const METHOD_LABELS: Record<ReportMethod, string> = {
  cash: 'Кассовый',
  accrual: 'Начисления',
};

const CUSTOMER_SORT_OPTIONS: { value: CustomerProfitabilitySort; content: string }[] = [
  { value: 'margin', content: 'По марже' },
  { value: 'income', content: 'По доходу' },
  { value: 'ltv', content: 'По LTV' },
];

const COHORT_SORT_OPTIONS: { value: CustomerCohortSortField; content: string }[] = [
  { value: 'cohortMonth', content: 'По когорте' },
  { value: 'month', content: 'По месяцу' },
  { value: 'newCustomers', content: 'По новым' },
  { value: 'activeCustomers', content: 'По активным' },
  { value: 'retainedCustomers', content: 'По поступлениям' },
  { value: 'retentionPercent', content: 'По Retention' },
  { value: 'income', content: 'По доходу' },
  { value: 'margin', content: 'По марже' },
  { value: 'ltv', content: 'По LTV' },
];

function csvEscape(value: string | number): string {
  return `"${String(value).replaceAll('"', '""')}"`;
}

function downloadCsv(filename: string, lines: CustomerCsvCell[][]): void {
  const content = lines.map((line) => line.map(csvEscape).join(';')).join('\n');
  const blob = new Blob([`\uFEFF${content}`], { type: 'text/csv;charset=utf-8' });
  triggerBlobDownload(blob, filename);
}

function errorMessage(error: unknown): string {
  return error instanceof Error ? error.message : 'Неизвестная ошибка';
}

function CustomerKpi({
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
  tone?: 'default' | 'positive' | 'danger';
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

function CustomersSummary({
  data,
  method,
}: {
  data: {
    from: string;
    to: string;
    baseCurrency: string;
    totals: {
      income: Kopecks;
      expense: Kopecks;
      margin: Kopecks;
      marginPercent: number | null;
      customers: number;
    };
  };
  method: ReportMethod;
}) {
  const period = `${formatDateRu(data.from)} — ${formatDateRu(data.to)}`;
  const marginNegative = data.totals.margin < 0;
  const percentNegative = data.totals.marginPercent !== null && data.totals.marginPercent < 0;
  const percentMissing = data.totals.marginPercent === null;
  return (
    <Card view="raised" className={styles.summaryCard} qa="customers-summary">
      <div className={styles.cardHeader}>
        <div className={styles.headingBlock}>
          <Text as="h3" variant="subheader-2">
            Итоги по клиентам
          </Text>
          <Text color="secondary" variant="body-2" qa="customers-summary-period">
            {period} · {METHOD_LABELS[method]}
          </Text>
        </div>
      </div>
      <div className={styles.explanationRow}>
        <Tooltip content={CUSTOMER_FORMULA_HINTS.directExpense}>
          <span className={styles.explanation} tabIndex={0}>
            Только прямые расходы по контрагенту — косвенные расходы здесь не распределяются.
          </span>
        </Tooltip>
      </div>
      <div className={styles.kpiPrimaryGrid}>
        <CustomerKpi
          primary
          label="Доходы"
          value={formatCustomerMoney(data.totals.income, data.baseCurrency)}
          hint="Доходы по контрагентам за выбранный период."
          qa="customers-kpi-income"
          tone="positive"
        />
        <CustomerKpi
          primary
          label="Прямые расходы"
          value={formatCustomerMoney(data.totals.expense, data.baseCurrency)}
          hint={CUSTOMER_FORMULA_HINTS.directExpense}
          qa="customers-kpi-expense"
          tone="danger"
        />
        <CustomerKpi
          primary
          label="Маржа"
          value={formatCustomerMoney(data.totals.margin, data.baseCurrency)}
          hint={CUSTOMER_FORMULA_HINTS.margin}
          qa="customers-kpi-margin"
          tone={marginNegative ? 'danger' : 'positive'}
          negative={marginNegative}
          negativeLabel="Отрицательная маржа"
          negativeHint="Отрицательная маржа: прямые расходы превысили доходы за период."
        />
      </div>
      <div className={styles.kpiSecondaryGrid}>
        <CustomerKpi
          label="Маржа, %"
          value={formatCustomerPercent(data.totals.marginPercent)}
          hint={
            percentMissing
              ? 'Нет данных: доход за период равен нулю.'
              : percentNegative
                ? 'Отрицательная рентабельность: маржа ниже нуля. Маржа, % = маржа / доходы × 100%.'
                : CUSTOMER_FORMULA_HINTS.marginPercent
          }
          qa="customers-kpi-margin-percent"
          tone={percentNegative ? 'danger' : 'default'}
          negative={percentNegative}
          negativeLabel="Отрицательная рентабельность"
          negativeHint="Маржа отрицательна: расходы превысили доходы."
        />
        <CustomerKpi
          label="Клиентов"
          value={String(data.totals.customers)}
          hint="Количество контрагентов с поступлениями за выбранный период."
          qa="customers-kpi-customers"
        />
      </div>
    </Card>
  );
}

function CustomersSkeleton() {
  return (
    <div className={styles.section} role="status" aria-busy="true" aria-label="Загрузка рентабельности клиентов">
      <Card view="raised" className={styles.summaryCard}>
        <div className={styles.cardHeader}>
          <Skeleton width={200} height={22} />
        </div>
        <div className={styles.kpiPrimaryGrid}>
          {[0, 1, 2].map((item) => (
            <div key={item} className={styles.kpiCard}>
              <Skeleton width={100} height={12} />
              <Skeleton width={150} height={26} />
            </div>
          ))}
        </div>
        <div className={styles.kpiSecondaryGrid}>
          {[0, 1].map((item) => (
            <div key={item} className={styles.kpiCard}>
              <Skeleton width={100} height={12} />
              <Skeleton width={120} height={22} />
            </div>
          ))}
        </div>
      </Card>
      <Card view="raised" className={styles.tableCard}>
        <div className={styles.cardHeader}>
          <Skeleton width={240} height={20} />
        </div>
        <TableSkeleton rows={5} columns={5} label="Загрузка таблицы рентабельности" />
      </Card>
    </div>
  );
}

function CounterpartyName({ name }: { name: string }) {
  return (
    <Tooltip content={name}>
      <span className={styles.ellipsis} title={name} tabIndex={0}>
        {name}
      </span>
    </Tooltip>
  );
}

function CurrencyBadge({ row }: { row: CustomerProfitabilityRow }) {
  if (row.warning === null) {
    return (
      <Label theme="info" size="xs">
        {row.currency}
      </Label>
    );
  }
  return (
    <Tooltip content={row.warning}>
      <span className={styles.badgeWrap} tabIndex={0}>
        <Label theme="warning" size="xs" qa={`customers-warning-${row.counterpartyId}`}>
          {row.currency} ⚠
        </Label>
      </span>
    </Tooltip>
  );
}

function MarginValue({
  value,
  currency,
  compact = false,
}: {
  value: Kopecks;
  currency: string;
  compact?: boolean;
}) {
  if (value < 0) {
    return (
      <Tooltip content="Отрицательная маржа: расходы превысили доходы">
        <span
          className={`${compact ? styles.cardValue : styles.amount} ${styles.amountDanger}`}
          tabIndex={0}
          aria-label={`${formatCustomerMoney(value, currency)}. Отрицательная маржа`}
        >
          {formatCustomerMoney(value, currency)}
        </span>
      </Tooltip>
    );
  }
  return (
    <span className={compact ? styles.cardValue : styles.amount}>
      {formatCustomerMoney(value, currency)}
    </span>
  );
}

function PercentValue({ value, compact = false }: { value: number | null; compact?: boolean }) {
  if (value === null) {
    return (
      <Tooltip content="Нет данных: доход за период равен нулю">
        <span
          className={compact ? styles.cardValueMuted : styles.muted}
          tabIndex={0}
          aria-label="Нет данных: доход за период равен нулю"
        >
          —
        </span>
      </Tooltip>
    );
  }
  if (value < 0) {
    return (
      <Tooltip content="Отрицательная рентабельность: маржа ниже нуля">
        <span
          className={`${compact ? styles.cardValue : styles.amount} ${styles.amountDanger}`}
          tabIndex={0}
          aria-label={`${formatCustomerPercent(value)}. Отрицательная рентабельность`}
        >
          {formatCustomerPercent(value)}
        </span>
      </Tooltip>
    );
  }
  return <span className={compact ? styles.cardValue : styles.amount}>{formatCustomerPercent(value)}</span>;
}

function CustomerCard({
  row,
  currency,
  onOpen,
}: {
  row: CustomerProfitabilityRow;
  currency: string;
  onOpen: () => void;
}) {
  const marginNegative = row.margin < 0;
  return (
    <li className={styles.customerCard} data-qa={`customer-card-${row.counterpartyId}`}>
      <div className={styles.customerCardHead}>
        <Button view="flat" size="s" className={styles.customerNameButton} onClick={onOpen}>
          {row.counterpartyName}
        </Button>
        <CurrencyBadge row={row} />
      </div>
      <dl className={styles.cardMetrics}>
        <div className={styles.cardMetric}>
          <dt>Доход</dt>
          <dd className={styles.cardValue}>{formatCustomerMoney(row.income, currency)}</dd>
        </div>
        <div className={styles.cardMetric}>
          <dt>Прямые расходы</dt>
          <dd className={styles.cardValue}>{formatCustomerMoney(row.directExpense, currency)}</dd>
        </div>
        <div className={styles.cardMetric}>
          <dt>Маржа</dt>
          <dd>
            <MarginValue value={row.margin} currency={currency} compact />
            {marginNegative ? (
              <span className={styles.cardNegativeNote}>Убыток по контрагенту</span>
            ) : null}
          </dd>
        </div>
        <div className={styles.cardMetric}>
          <dt>Маржа, %</dt>
          <dd>
            <PercentValue value={row.marginPercent} compact />
          </dd>
        </div>
        <div className={styles.cardMetric}>
          <dt>Оплат</dt>
          <dd className={styles.cardValue}>{row.invoiceCount}</dd>
        </div>
        <div className={styles.cardMetric}>
          <dt>Средний чек</dt>
          <dd className={styles.cardValue}>{formatCustomerMoney(row.avgInvoiceAmount, currency)}</dd>
        </div>
        <div className={styles.cardMetric}>
          <dt>Первая оплата</dt>
          <dd className={row.firstIncomeAt ? styles.cardValue : styles.cardValueMuted}>
            {row.firstIncomeAt ? formatDateRu(row.firstIncomeAt) : '—'}
          </dd>
        </div>
        <div className={styles.cardMetric}>
          <dt>Последняя оплата</dt>
          <dd className={row.lastIncomeAt ? styles.cardValue : styles.cardValueMuted}>
            {row.lastIncomeAt ? formatDateRu(row.lastIncomeAt) : '—'}
          </dd>
        </div>
        <div className={styles.cardMetric}>
          <dt>Жизнь, дн.</dt>
          <dd className={row.lifetimeDays === null ? styles.cardValueMuted : styles.cardValue}>
            {row.lifetimeDays ?? '—'}
          </dd>
        </div>
      </dl>
    </li>
  );
}

function ProfitabilityCard({
  from,
  to,
  projectId,
  departmentId,
  method,
  sort,
  onSortChange,
  data,
  resetAction,
  isMobile,
  isWide,
  onPageChange,
}: {
  from: string;
  to: string;
  projectId: number | null;
  departmentId: number | null;
  method: ReportMethod;
  sort: CustomerProfitabilitySort;
  onSortChange: (sort: CustomerProfitabilitySort) => void;
  data: {
    from: string;
    to: string;
    baseCurrency: string;
    totals: {
      income: Kopecks;
      expense: Kopecks;
      margin: Kopecks;
      marginPercent: number | null;
      customers: number;
    };
    byCounterparty: CustomerProfitabilityRow[];
    warnings: ReportWarning[];
    page: number;
    perPage: number;
    total: number;
    pages: number;
  };
  resetAction?: ReactNode;
  isMobile: boolean;
  isWide: boolean;
  onPageChange: (page: number, perPage: number) => void;
}) {
  const [localSort, setLocalSort] = useState<{
    field: CustomerProfitabilitySortField;
    order: CustomerSortOrder;
  } | null>(null);
  const [exporting, setExporting] = useState(false);

  const sortedRows = useMemo(
    () =>
      localSort
        ? sortCustomerRows(data.byCounterparty, localSort.field, localSort.order)
        : data.byCounterparty,
    [data.byCounterparty, localSort],
  );

  const handleSort = (field: string) => {
    const next = field as CustomerProfitabilitySortField;
    if (localSort?.field === next) {
      setLocalSort({ field: next, order: localSort.order === 'asc' ? 'desc' : 'asc' });
      return;
    }
    setLocalSort({
      field: next,
      order:
        next === 'counterpartyName' || next === 'firstIncomeAt' || next === 'lastIncomeAt'
          ? 'asc'
          : 'desc',
    });
  };

  const sortHeader = (
    label: string,
    field: CustomerProfitabilitySortField,
    align: 'start' | 'end' = 'start',
  ) => (
    <SortableHeader
      label={label}
      field={field}
      sort={localSort?.field ?? ''}
      order={localSort?.order ?? 'asc'}
      onSort={handleSort}
      align={align}
    />
  );

  const currency = data.baseCurrency;
  const nameCell = (row: CustomerProfitabilityRow) => <CounterpartyName name={row.counterpartyName} />;

  const desktopColumns: TableColumnConfig<CustomerProfitabilityRow>[] = [
    {
      id: 'counterpartyName',
      name: () => sortHeader('Контрагент', 'counterpartyName'),
      template: nameCell,
    },
    {
      id: 'income',
      name: () => sortHeader('Доход', 'income', 'end'),
      align: 'end',
      width: 96,
      template: (row) => (
        <span className={styles.amount}>{formatCustomerMoney(row.income, currency)}</span>
      ),
    },
    {
      id: 'directExpense',
      name: () => sortHeader('Прямые расходы', 'directExpense', 'end'),
      align: 'end',
      width: 112,
      template: (row) => (
        <span className={styles.amount}>{formatCustomerMoney(row.directExpense, currency)}</span>
      ),
    },
    {
      id: 'margin',
      name: () => sortHeader('Маржа', 'margin', 'end'),
      align: 'end',
      width: 96,
      template: (row) => <MarginValue value={row.margin} currency={currency} />,
    },
    {
      id: 'marginPercent',
      name: () => sortHeader('Маржа, %', 'marginPercent', 'end'),
      align: 'end',
      width: 78,
      template: (row) => <PercentValue value={row.marginPercent} />,
    },
    {
      id: 'invoiceCount',
      name: () => sortHeader('Оплат', 'invoiceCount', 'end'),
      align: 'end',
      width: 56,
      template: (row) => <span className={styles.amount}>{row.invoiceCount}</span>,
    },
    {
      id: 'avgInvoiceAmount',
      name: () => sortHeader('Средний чек', 'avgInvoiceAmount', 'end'),
      align: 'end',
      width: 96,
      template: (row) => (
        <span className={styles.amount}>{formatCustomerMoney(row.avgInvoiceAmount, currency)}</span>
      ),
    },
    {
      id: 'firstIncomeAt',
      name: () => sortHeader('Первая оплата', 'firstIncomeAt'),
      width: 84,
      template: (row) =>
        row.firstIncomeAt ? (
          <span className={styles.date}>{formatDateRu(row.firstIncomeAt)}</span>
        ) : (
          <span className={styles.muted}>—</span>
        ),
    },
    {
      id: 'lastIncomeAt',
      name: () => sortHeader('Последняя оплата', 'lastIncomeAt'),
      width: 84,
      template: (row) =>
        row.lastIncomeAt ? (
          <span className={styles.date}>{formatDateRu(row.lastIncomeAt)}</span>
        ) : (
          <span className={styles.muted}>—</span>
        ),
    },
    {
      id: 'lifetimeDays',
      name: () => sortHeader('Жизнь, дн.', 'lifetimeDays', 'end'),
      align: 'end',
      width: 66,
      template: (row) =>
        row.lifetimeDays === null ? (
          <span className={styles.muted}>—</span>
        ) : (
          <span className={styles.amount}>{row.lifetimeDays}</span>
        ),
    },
    {
      id: 'currency',
      name: 'Валюта',
      width: 56,
      template: (row) => <CurrencyBadge row={row} />,
    },
  ];

  const tabletColumns: TableColumnConfig<CustomerProfitabilityRow>[] = [
    {
      id: 'counterpartyName',
      name: () => sortHeader('Контрагент', 'counterpartyName'),
      template: (row) => (
        <div className={styles.operationCell}>
          <CounterpartyName name={row.counterpartyName} />
          <span className={styles.secondaryLine} title={`Оплат: ${row.invoiceCount} · Средний чек: ${formatCustomerMoney(row.avgInvoiceAmount, currency)}`}>
            Оплат: {row.invoiceCount} · Средний чек: {formatCustomerMoney(row.avgInvoiceAmount, currency)}
          </span>
          <span className={styles.secondaryLine}>
            Первая: {row.firstIncomeAt ? formatDateRu(row.firstIncomeAt) : '—'} · Последняя:{' '}
            {row.lastIncomeAt ? formatDateRu(row.lastIncomeAt) : '—'} · Жизнь:{' '}
            {row.lifetimeDays ?? '—'} дн.
          </span>
          <div className={styles.operationMeta}>
            <CurrencyBadge row={row} />
          </div>
        </div>
      ),
    },
    {
      id: 'income',
      name: () => sortHeader('Доход', 'income', 'end'),
      align: 'end',
      width: 90,
      template: (row) => (
        <span className={styles.amount}>{formatCustomerMoney(row.income, currency)}</span>
      ),
    },
    {
      id: 'directExpense',
      name: () => sortHeader('Прямые расходы', 'directExpense', 'end'),
      align: 'end',
      width: 108,
      template: (row) => (
        <span className={styles.amount}>{formatCustomerMoney(row.directExpense, currency)}</span>
      ),
    },
    {
      id: 'margin',
      name: () => sortHeader('Маржа', 'margin', 'end'),
      align: 'end',
      width: 90,
      template: (row) => <MarginValue value={row.margin} currency={currency} />,
    },
    {
      id: 'marginPercent',
      name: () => sortHeader('Маржа, %', 'marginPercent', 'end'),
      align: 'end',
      width: 72,
      template: (row) => <PercentValue value={row.marginPercent} />,
    },
  ];

  const columns = isWide ? desktopColumns : tabletColumns;

  const exportCsv = async () => {
    setExporting(true);
    try {
      let page = 1;
      let pages = 1;
      const allRows: CustomerProfitabilityRow[] = [];
      let first = null;
      do {
        const response = await fetchCustomerProfitabilityPage(from, to, {
          projectId,
          sort,
          page,
          perPage: 200,
        });
        first ??= response;
        allRows.push(...response.byCounterparty);
        pages = response.pages;
        page += 1;
      } while (page <= pages);
      if (!first) return;
      const ordered = localSort ? sortCustomerRows(allRows, localSort.field, localSort.order) : allRows;
      const report = { ...first, byCounterparty: ordered, total: allRows.length };
      const filename = `customers-${from}_${to}.csv`;
      downloadCsv(
        filename,
        buildCustomersCsv(report, {
          methodLabel: METHOD_LABELS[method],
          projectId,
          departmentId,
        }),
      );
      notifySuccess('Экспорт CSV', `Файл ${filename} сформирован`);
    } catch (error) {
      notifyError('Не удалось экспортировать CSV', errorMessage(error));
    } finally {
      setExporting(false);
    }
  };

  const hasRows = sortedRows.length > 0;
  const pageModel = {
    items: sortedRows,
    total: data.total,
    page: data.page,
    perPage: data.perPage,
    pages: data.pages,
  };

  return (
    <Card view="raised" className={styles.tableCard} qa="customers-card">
      <div className={styles.cardHeader}>
        <div className={styles.headingBlock}>
          <Text as="h3" variant="subheader-2">
            Рентабельность по контрагентам
          </Text>
          <Text color="secondary" variant="body-2" qa="customers-table-caption">
            {formatDateRu(data.from)} — {formatDateRu(data.to)} · {METHOD_LABELS[method]}
          </Text>
        </div>
        <div className={styles.actions}>
          <div className={styles.sortControl}>
            <span className={styles.controlLabel}>Сортировка</span>
            <Select
              value={[sort]}
              options={CUSTOMER_SORT_OPTIONS}
              onUpdate={(value) => {
                const raw = value[0];
                if (raw === 'margin' || raw === 'income' || raw === 'ltv') {
                  setLocalSort(null);
                  onSortChange(raw);
                }
              }}
              aria-label="Сортировка рентабельности"
              qa="customers-sort-select"
              width={160}
            />
          </div>
          <Tooltip content="Выгрузка всех контрагентов за выбранный период и с учётом фильтров">
            <Button
              view="outlined"
              size="m"
              loading={exporting}
              onClick={() => void exportCsv()}
              qa="customers-export"
            >
              Экспорт CSV
            </Button>
          </Tooltip>
        </div>
      </div>

      {!hasRows ? (
        <div className={styles.tableEmpty}>
          <EmptyState
            icon={<Icon data={FileText} size={40} aria-hidden />}
            title="Нет клиентов"
            description="За выбранный период не было поступлений по контрагентам. Измените период или сбросьте фильтры."
            action={resetAction}
          />
        </div>
      ) : isMobile ? (
        <ul className={styles.cards} data-qa="customers-cards" aria-label="Рентабельность по контрагентам">
          {sortedRows.map((row) => (
            <CustomerCard
              key={row.counterpartyId}
              row={row}
              currency={currency}
              onOpen={() => navigateToCounterparty(row.counterpartyId)}
            />
          ))}
        </ul>
      ) : (
        <div className={styles.tableWrap}>
          <Table
            columns={columns}
            data={sortedRows}
            qa="customers-table"
            getRowId={(row) => String(row.counterpartyId)}
            onRowClick={(row) => navigateToCounterparty(row.counterpartyId)}
          />
        </div>
      )}

      {hasRows ? (
        <div className={styles.paginationWrap}>
          <DataPagination
            page={pageModel}
            onPageChange={onPageChange}
            showRange
            hideControlsOnSinglePage
          />
        </div>
      ) : null}

      <ReportWarnings warnings={data.warnings} qa="customers-report-warnings" />
    </Card>
  );
}

function CohortsCard({ isMobile, isWide, resetAction }: { isMobile: boolean; isWide: boolean; resetAction?: ReactNode }) {
  const query = useCustomerCohortsQuery(12);
  const [cohortSort, setCohortSort] = useState<{
    field: CustomerCohortSortField;
    order: CustomerSortOrder;
  }>({ field: 'cohortMonth', order: 'asc' });
  const [exporting, setExporting] = useState(false);

  const cells = useMemo(() => {
    const rows = query.data?.cohorts ?? [];
    return sortCohortCells(rows, cohortSort.field, cohortSort.order);
  }, [query.data, cohortSort]);

  const chartData = useMemo<ChartData | null>(() => {
    if (cells.length === 0) return null;
    const ltvByCohort = new Map<string, Kopecks>();
    for (const cell of cells) {
      if (!ltvByCohort.has(cell.cohortMonth)) ltvByCohort.set(cell.cohortMonth, cell.ltv);
    }
    const categories = [...ltvByCohort.keys()].sort();
    return {
      xAxis: { type: 'category', categories: categories.map(formatCustomerMonth) },
      legend: { enabled: false },
      series: {
        data: [
          {
            type: 'bar-x',
            name: 'LTV',
            color: 'var(--g-color-base-brand)',
            data: categories.map((month) => ({
              x: formatCustomerMonth(month),
              y: kopecksToRubles(ltvByCohort.get(month) ?? asKopecks(0)),
            })),
          },
        ],
      },
    };
  }, [cells]);

  const handleSort = (field: string) => {
    const next = field as CustomerCohortSortField;
    if (cohortSort.field === next) {
      setCohortSort({ field: next, order: cohortSort.order === 'asc' ? 'desc' : 'asc' });
      return;
    }
    setCohortSort({
      field: next,
      order: next === 'cohortMonth' || next === 'month' ? 'asc' : 'desc',
    });
  };

  const sortHeader = (label: string, field: CustomerCohortSortField, align: 'start' | 'end' = 'start') => (
    <SortableHeader
      label={label}
      field={field}
      sort={cohortSort.field}
      order={cohortSort.order}
      onSort={handleSort}
      align={align}
    />
  );

  const currency = query.data?.baseCurrency ?? 'RUB';
  const retentionValue = (cell: CustomerCohortCell) => (
    <Tooltip content={CUSTOMER_FORMULA_HINTS.retention}>
      <span className={styles.amount} tabIndex={0}>
        {formatCustomerPercent(cell.retentionPercent)}
      </span>
    </Tooltip>
  );
  const ltvValue = (cell: CustomerCohortCell, compact = false) => (
    <Tooltip content={CUSTOMER_FORMULA_HINTS.ltv}>
      <span className={compact ? styles.cardValue : styles.amount} tabIndex={0}>
        {formatCustomerMoney(cell.ltv, currency)}
      </span>
    </Tooltip>
  );

  const desktopColumns: TableColumnConfig<CustomerCohortCell>[] = [
    {
      id: 'cohortMonth',
      name: () => sortHeader('Когорта', 'cohortMonth'),
      template: (cell) => <span className={styles.strong}>{formatCustomerMonth(cell.cohortMonth)}</span>,
    },
    {
      id: 'month',
      name: () => sortHeader('Месяц', 'month'),
      template: (cell) => formatCustomerMonth(cell.month),
    },
    {
      id: 'newCustomers',
      name: () => sortHeader('Новых', 'newCustomers', 'end'),
      align: 'end',
      width: 52,
      template: (cell) => <span className={styles.amount}>{cell.newCustomers}</span>,
    },
    {
      id: 'activeCustomers',
      name: () => sortHeader('Активных', 'activeCustomers', 'end'),
      align: 'end',
      width: 58,
      template: (cell) => <span className={styles.amount}>{cell.activeCustomers}</span>,
    },
    {
      id: 'retainedCustomers',
      name: () => sortHeader('С поступлениями', 'retainedCustomers', 'end'),
      align: 'end',
      width: 78,
      template: (cell) => <span className={styles.amount}>{cell.retainedCustomers}</span>,
    },
    {
      id: 'retentionPercent',
      name: () => sortHeader('Retention, %', 'retentionPercent', 'end'),
      align: 'end',
      width: 72,
      template: retentionValue,
    },
    {
      id: 'income',
      name: () => sortHeader('Доход', 'income', 'end'),
      align: 'end',
      width: 86,
      template: (cell) => (
        <span className={styles.amount}>{formatCustomerMoney(cell.income, currency)}</span>
      ),
    },
    {
      id: 'margin',
      name: () => sortHeader('Маржа', 'margin', 'end'),
      align: 'end',
      width: 86,
      template: (cell) => <MarginValue value={cell.margin} currency={currency} />,
    },
    {
      id: 'ltv',
      name: () => sortHeader('LTV', 'ltv', 'end'),
      align: 'end',
      width: 86,
      template: (cell) => ltvValue(cell),
    },
  ];

  const tabletColumns: TableColumnConfig<CustomerCohortCell>[] = [
    {
      id: 'cohortMonth',
      name: 'Когорта',
      width: 68,
      template: (cell) => <span className={styles.strong}>{formatCustomerMonth(cell.cohortMonth)}</span>,
    },
    {
      id: 'month',
      name: 'Месяц',
      width: 64,
      template: (cell) => formatCustomerMonth(cell.month),
    },
    {
      id: 'clients',
      name: () => (
        <Tooltip content="Новые клиенты / активные клиенты когорты">
          <span className={styles.headerHint} tabIndex={0}>Клиенты</span>
        </Tooltip>
      ),
      width: 78,
      template: (cell) => (
        <Tooltip content={`Новых: ${cell.newCustomers} · Активных: ${cell.activeCustomers}`}>
          <span className={styles.amount} tabIndex={0}>
            {cell.newCustomers} / {cell.activeCustomers}
          </span>
        </Tooltip>
      ),
    },
    {
      id: 'retention',
      name: () => (
        <Tooltip content="С поступлениями / Retention, %">
          <span className={styles.headerHint} tabIndex={0}>Удержание</span>
        </Tooltip>
      ),
      width: 84,
      template: (cell) => (
        <Tooltip content={`${CUSTOMER_FORMULA_HINTS.retention} С поступлениями: ${cell.retainedCustomers}.`}>
          <span className={styles.amount} tabIndex={0}>
            {cell.retainedCustomers} / {formatCustomerPercent(cell.retentionPercent)}
          </span>
        </Tooltip>
      ),
    },
    {
      id: 'income',
      name: 'Доход',
      align: 'end',
      width: 82,
      template: (cell) => (
        <span className={styles.amount}>{formatCustomerMoney(cell.income, currency)}</span>
      ),
    },
    {
      id: 'margin',
      name: 'Маржа',
      align: 'end',
      width: 82,
      template: (cell) => <MarginValue value={cell.margin} currency={currency} />,
    },
    {
      id: 'ltv',
      name: 'LTV',
      align: 'end',
      width: 82,
      template: (cell) => ltvValue(cell),
    },
  ];

  const columns = isWide ? desktopColumns : tabletColumns;

  const exportCsv = () => {
    if (!query.data) return;
    setExporting(true);
    try {
      const filename = `cohorts-${query.data.from}_${query.data.to}.csv`;
      downloadCsv(filename, buildCohortsCsv({ ...query.data, cohorts: cells }));
      notifySuccess('Экспорт CSV', `Файл ${filename} сформирован`);
    } finally {
      setExporting(false);
    }
  };

  let content: ReactNode;
  if (query.isLoading) {
    content = (
      <div className={styles.cohortSkeleton} role="status" aria-busy="true" aria-label="Загрузка когорт и LTV">
        <Skeleton width="100%" height={240} />
        <TableSkeleton rows={4} columns={6} label="Загрузка когортной таблицы" />
      </div>
    );
  } else if (query.isError) {
    content = <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  } else if (cells.length === 0) {
    content = (
      <div className={styles.tableEmpty}>
        <EmptyState
          icon={<Icon data={FileText} size={40} aria-hidden />}
          title="Когорт пока нет"
          description="За последние 12 месяцев не было ни одной оплаты. Измените период или сбросьте фильтры."
          action={resetAction}
        />
      </div>
    );
  } else {
    content = (
      <>
        {chartData ? (
          <div
            className={styles.chartWrap}
            data-qa="cohort-chart"
            role="img"
            aria-label="Столбчатая диаграмма LTV по когортам первой оплаты"
          >
            <Text variant="body-2" color="secondary" className={styles.chartCaption}>
              LTV по когортам первой оплаты
            </Text>
            <div className={styles.chartCanvas}>
              <Chart data={chartData} lang="ru" />
            </div>
          </div>
        ) : null}
        {isMobile ? (
          <ul className={styles.cohortCards} data-qa="cohort-cards" aria-label="Когорты и LTV">
            {cells.map((cell) => (
              <li
                key={`${cell.cohortMonth}|${cell.month}`}
                className={styles.cohortCard}
                data-qa={`cohort-card-${cell.cohortMonth}-${cell.month}`}
              >
                <div className={styles.cohortCardHead}>
                  <span className={styles.strong}>Когорта {formatCustomerMonth(cell.cohortMonth)}</span>
                  <span className={styles.muted}>Месяц {formatCustomerMonth(cell.month)}</span>
                </div>
                <dl className={styles.cardMetrics}>
                  <div className={styles.cardMetric}>
                    <dt>Новых</dt>
                    <dd className={styles.cardValue}>{cell.newCustomers}</dd>
                  </div>
                  <div className={styles.cardMetric}>
                    <dt>Активных</dt>
                    <dd className={styles.cardValue}>{cell.activeCustomers}</dd>
                  </div>
                  <div className={styles.cardMetric}>
                    <dt>С поступлениями</dt>
                    <dd className={styles.cardValue}>{cell.retainedCustomers}</dd>
                  </div>
                  <div className={styles.cardMetric}>
                    <dt>Retention, %</dt>
                    <dd>{retentionValue(cell)}</dd>
                  </div>
                  <div className={styles.cardMetric}>
                    <dt>Доход</dt>
                    <dd className={styles.cardValue}>{formatCustomerMoney(cell.income, currency)}</dd>
                  </div>
                  <div className={styles.cardMetric}>
                    <dt>Маржа</dt>
                    <dd>
                      <MarginValue value={cell.margin} currency={currency} compact />
                    </dd>
                  </div>
                  <div className={styles.cardMetric}>
                    <dt>LTV</dt>
                    <dd>{ltvValue(cell, true)}</dd>
                  </div>
                </dl>
              </li>
            ))}
          </ul>
        ) : (
          <div className={styles.tableWrap}>
            <Table
              columns={columns}
              data={cells}
              qa="cohort-table"
                getRowId={(cell) => `${cell.cohortMonth}|${cell.month}`}
            />
          </div>
        )}
      </>
    );
  }

  return (
    <Card view="raised" className={styles.tableCard} qa="cohort-card">
      <div className={styles.cardHeader}>
        <div className={styles.headingBlock}>
          <Text as="h3" variant="subheader-2">
            Когорты и LTV
          </Text>
          <Text color="secondary" variant="body-2" className={styles.cohortCaption}>
            Когорта — месяц первой оплаты; Retention — доля клиентов с поступлениями в месяце;
            LTV — маржа когорты на клиента.
          </Text>
        </div>
        <div className={styles.actions}>
          <div className={styles.sortControl}>
            <span className={styles.controlLabel}>Сортировка</span>
            <Select
              value={[cohortSort.field]}
              options={COHORT_SORT_OPTIONS}
              onUpdate={(value) => {
                const raw = value[0] as CustomerCohortSortField | undefined;
                if (raw) {
                  setCohortSort({
                    field: raw,
                    order: raw === 'cohortMonth' || raw === 'month' ? 'asc' : 'desc',
                  });
                }
              }}
              aria-label="Сортировка когорт"
              qa="cohort-sort-select"
              width={180}
            />
          </div>
          <Tooltip content="Выгрузка когортной матрицы в CSV">
            <Button
              view="outlined"
              size="m"
              loading={exporting}
              disabled={!query.data}
              onClick={exportCsv}
              qa="cohorts-export"
            >
              Экспорт CSV
            </Button>
          </Tooltip>
        </div>
      </div>
      <ReportWarnings warnings={query.data?.warnings ?? []} qa="cohort-report-warnings" />
      {content}
    </Card>
  );
}

export interface CustomersSectionProps {
  from: string;
  to: string;
  projectId: number | null;
  departmentId: number | null;
  method: ReportMethod;
  resetAction?: ReactNode;
}

/** GET /reports/customer-profitability + /reports/customer-cohorts — вкладка «Клиенты». */
export function CustomersSection({
  from,
  to,
  projectId,
  departmentId,
  method,
  resetAction,
}: CustomersSectionProps) {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const isWide = useMediaQuery(MEDIA_WIDE);
  const [sort, setSort] = useState<CustomerProfitabilitySort>('margin');
  const pageState = usePageState(50);
  const resetPage = pageState.reset;
  const query = useCustomerProfitabilityQuery(from, to, true, {
    projectId,
    ...pageState.params,
    sort,
  });

  useEffect(() => {
    resetPage();
  }, [from, to, projectId, departmentId, sort, resetPage]);

  const main = (() => {
    if (query.isLoading) return <CustomersSkeleton />;
    if (query.isError) {
      return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
    }
    if (!query.data) {
      return (
        <EmptyState
          icon={<Icon data={FileText} size={40} aria-hidden />}
          title="Нет данных"
          description="За выбранный период операций не было. Измените период или сбросьте фильтры."
          action={resetAction}
        />
      );
    }
    return (
      <>
        <CustomersSummary data={query.data} method={method} />
        <ProfitabilityCard
          from={from}
          to={to}
          projectId={projectId}
          departmentId={departmentId}
          method={method}
          sort={sort}
          onSortChange={setSort}
          data={query.data}
          resetAction={resetAction}
          isMobile={isMobile}
          isWide={isWide}
          onPageChange={pageState.onPageChange}
        />
      </>
    );
  })();

  return (
    <div className={styles.section}>
      {main}
      <CohortsCard isMobile={isMobile} isWide={isWide} resetAction={resetAction} />
    </div>
  );
}
