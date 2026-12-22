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

import { useEffect, useMemo, useState } from 'react';
import { Button, Card, Label, Select, Table, Text, Tooltip } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { AppTabs as Tabs } from '@/finik/shared/ui/app-tabs';
import { Chart } from '@gravity-ui/charts';
import type { ChartData } from '@gravity-ui/charts';
import { DatePicker, RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import { isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import {
  UI_DATE_FORMAT,
  formatDateRu,
  fromApiDate,
  isRangeValid,
  toApiDate,
} from '../../shared/lib/date';
import { asKopecks, formatKopecks, kopecksToRubles, type Kopecks } from '../../shared/lib/money';
import { triggerBlobDownload } from '../../shared/lib/download';
import {
  DataPagination,
  EmptyState,
  ErrorState,
  PageHeader,
  ReportWarnings,
  SectionLoader,
  StatRow,
} from '../../shared/ui';
import { SortableHeader, TableSkeleton, type SortOrder } from '../../shared/ui/data-table';
import { usePageState } from '../../shared/lib/use-pagination';
import type {
  ArApCounterpartyRow,
  ArApKind,
  BalanceSheet,
  BalanceSheetWallet,
  CashFlow,
  CategorySplit,
  IncomeStatement,
  ReportMethod,
} from '../../entities/report';
import type { TrialBalanceRow } from '../../entities/trial-balance';
import type { CustomerCohortCell, CustomerProfitabilityRow } from '../../entities/customer-analytics';
import {
  useArApQuery,
  useBalanceSheetQuery,
  useCashFlowQuery,
  useIncomeStatementQuery,
} from '../../features/reports/api/report-api';
import { useTrialBalanceQuery } from '../../features/reports/api/trial-balance-api';
import { AccountCardModal } from '../../features/reports/ui/account-card-modal';
import {
  useCustomerCohortsQuery,
  useCustomerProfitabilityQuery,
  type CustomerProfitabilitySort,
} from '../../features/customer-analytics/api/customer-analytics-api';
import { useReportMethodStore } from '../../features/reports/model/report-method-store';
import { useReportDepartmentStore } from '../../features/reports/model/report-department-store';
import {
  formatReportsPeriod,
  useReportsViewState,
} from '../../features/reports/model/reports-view-state';
import { DepartmentSelect } from '../../features/departments/ui/department-select';
import { navigateToCounterparty } from '../../app/router';
import { VatRetroModal } from '../../features/vat/ui/vat-retro-modal';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { ProjectSelect } from '../../features/projects/ui/project-select';
import {
  isReportTab,
  visibleReportTabs,
  type ReportTab,
} from '../../features/reports/model/report-registry';
import { useAuthStore } from '../../features/auth/model/auth-store';
import styles from './reports-page.module.css';

/** Опции переключателя метода учёта (этап N6). */
const METHOD_OPTIONS: { value: ReportMethod; content: string }[] = [
  { value: 'cash', content: 'Кассовый' },
  { value: 'accrual', content: 'Начисления' },
];

interface PeriodRange {
  from: string;
  to: string;
}

const AR_AP_KIND_LABELS: Record<ArApKind, string> = {
  receivable: 'Дебиторка',
  payable: 'Кредиторка',
};

const AR_AP_KIND_TITLES: Record<ArApKind, string> = {
  receivable: 'Нам должны',
  payable: 'Мы должны',
};

function csvEscape(value: string | number): string {
  return `"${String(value).replaceAll('"', '""')}"`;
}

function downloadCsv(filename: string, lines: Array<Array<string | number>>): void {
  const content = lines.map((line) => line.map(csvEscape).join(';')).join('\n');
  const blob = new Blob([`\uFEFF${content}`], { type: 'text/csv;charset=utf-8' });
  triggerBlobDownload(blob, filename);
}

const NEGATIVE_BALANCE_HINT =
  'Отрицательное сальдо означает, что обороты по категории превысили входящий остаток: расходы больше доходов (или наоборот) с учётом периода.';

const OVERDUE_HINT =
  'Просрочено — сумма долга с истёкшим сроком оплаты на выбранную дату. Колонки 0–30, 31–60, 61–90 и 90+ распределяют именно просроченную сумму по дням просрочки; ещё не просроченный долг входит только в «Всего».';

const METHOD_LABELS: Record<ReportMethod, string> = {
  cash: 'Кассовый',
  accrual: 'Начисления',
};

function EmptyCell() {
  return (
    <Tooltip content="Нет данных">
      <span className={styles.emptyCell} tabIndex={0} aria-label="Нет данных">
        —
      </span>
    </Tooltip>
  );
}

function AmountValue({ amount, danger = false }: { amount: number; danger?: boolean }) {
  return (
    <span className={danger ? styles.amountDanger : styles.amount}>
      {formatKopecks(asKopecks(amount))}
    </span>
  );
}

function BalanceAmount({ amount }: { amount: number }) {
  if (amount < 0) {
    return (
      <Tooltip content={NEGATIVE_BALANCE_HINT}>
        <span
          className={styles.amountDanger}
          tabIndex={0}
          aria-label={`${formatKopecks(asKopecks(amount))}. ${NEGATIVE_BALANCE_HINT}`}
        >
          {formatKopecks(asKopecks(amount))}
          <span aria-hidden> *</span>
        </span>
      </Tooltip>
    );
  }
  return <span className={styles.amount}>{formatKopecks(asKopecks(amount))}</span>;
}

function CardTitle({ children }: { children: React.ReactNode }) {
  return <h3 className={styles.cardTitle}>{children}</h3>;
}

function CardCaption({ children }: { children: React.ReactNode }) {
  return (
    <Text variant="body-1" color="secondary" className={styles.cardCaption}>
      {children}
    </Text>
  );
}

/** Table for a P&L category split (income or expense). */
function SplitTableCard({
  title,
  splits,
  qa,
  emptyDescription,
  resetAction,
}: {
  title: string;
  splits: CategorySplit[];
  qa: string;
  emptyDescription: string;
  resetAction?: React.ReactNode;
}) {
  const columns: TableColumnConfig<CategorySplit>[] = [
    {
      id: 'categoryName',
      name: 'Категория',
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (row) => <span className={styles.amount}>{formatKopecks(row.amount)}</span>,
    },
  ];

  return (
    <Card view="raised" className={styles.tableCard}>
      <div className={styles.tableCardHeader}>
        <CardTitle>{title}</CardTitle>
      </div>
      {splits.length === 0 ? (
        <div className={styles.tableCardEmpty}>
          <EmptyState title="Нет данных" description={emptyDescription} action={resetAction} />
        </div>
      ) : (
        <Table columns={columns} data={splits} qa={qa} width="max" />
      )}
    </Card>
  );
}

/** GET /reports/income-statement — totals plus income/expense tables by category. */
function PnlSection({ from, to, projectId, resetAction }: PeriodRange & { projectId: number | null; resetAction?: React.ReactNode }) {
  const query = useIncomeStatementQuery(from, to, true, projectId);

  if (query.isLoading) {
    return <TableSkeleton rows={5} columns={4} label="Загрузка отчёта о прибылях и убытках" />;
  }
  if (query.isError) {
    return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  }
  if (!query.data) {
    return <EmptyState title="Нет данных" description="За выбранный период операций не было" action={resetAction} />;
  }

  const data: IncomeStatement = query.data;
  const profitTone: 'success' | 'danger' = data.profit >= 0 ? 'success' : 'danger';
  const ebitdaTone: 'success' | 'danger' = data.ebitda >= 0 ? 'success' : 'danger';
  const ebitdaMargin =
    data.ebitdaMarginPercent === null ? '—' : `${data.ebitdaMarginPercent}%`;
  const methodologyText = data.methodology
    ? `EBITDA = прибыль + амортизация + налоги. Амортизация: ${
        data.methodology.amortizationIncluded ? 'включена' : 'не включена'
      }; налоги: ${data.methodology.taxesIncluded ? 'включены' : 'не включены'} (база: ${
        data.methodology.taxesBasis === 'cash' ? 'кассовый метод' : data.methodology.taxesBasis
      }); проценты: ${data.methodology.interestsIncluded ? 'включены' : 'не включены'}.`
    : 'EBITDA = прибыль + амортизация + налоги.';

  return (
    <div className={styles.section}>
      <Card view="raised" className={styles.paddedCard}>
        <CardTitle>Итоги за период</CardTitle>
        <CardCaption>
          {formatDateRu(data.period.from)} — {formatDateRu(data.period.to)}
        </CardCaption>
        <div className={styles.statList}>
          <StatRow label="Доходы" value={`+${formatKopecks(data.income)}`} tone="success" />
          <StatRow label="Расходы" value={`−${formatKopecks(data.expense)}`} tone="danger" />
          <StatRow label="Прибыль" value={formatKopecks(data.profit)} tone={profitTone} />
          <StatRow label="EBITDA" value={formatKopecks(data.ebitda)} tone={ebitdaTone} />
        </div>
        <Tooltip content={methodologyText} placement="bottom">
          <span className={styles.ebitdaMargin} data-qa="pnl-ebitda-margin">
            ≈ EBITDA margin: {ebitdaMargin}
          </span>
        </Tooltip>
      </Card>

      <ReportWarnings warnings={data.warnings} qa="pnl-report-warnings" />

      <div className={styles.tablesGrid}>
        <SplitTableCard
          title="Доходы по категориям"
          splits={data.incomeByCategory}
          qa="pnl-table-income"
          emptyDescription="Нет доходов за выбранный период"
          resetAction={resetAction}
        />
        <SplitTableCard
          title="Расходы по категориям"
          splits={data.expenseByCategory}
          qa="pnl-table-expense"
          emptyDescription="Нет расходов за выбранный период"
          resetAction={resetAction}
        />
      </div>

      <div className={styles.tablesGrid}>
        <SplitTableCard
          title="Доходы по статьям"
          splits={data.incomeByArticle.map((split) => ({
            categoryId: split.articleId,
            categoryName: split.articleName,
            amount: split.amount,
          }))}
          qa="pnl-table-income-articles"
          emptyDescription="Нет доходов по статьям за выбранный период"
          resetAction={resetAction}
        />
        <SplitTableCard
          title="Расходы по статьям"
          splits={data.expenseByArticle.map((split) => ({
            categoryId: split.articleId,
            categoryName: split.articleName,
            amount: split.amount,
          }))}
          qa="pnl-table-expense-articles"
          emptyDescription="Нет расходов по статьям за выбранный период"
          resetAction={resetAction}
        />
      </div>
    </div>
  );
}

/** GET /reports/cash-flow — operating/investing/financing activity totals. */
function CashFlowSection({ from, to, projectId, resetAction }: PeriodRange & { projectId: number | null; resetAction?: React.ReactNode }) {
  const query = useCashFlowQuery(from, to, true, projectId);

  if (query.isLoading) {
    return <TableSkeleton rows={4} columns={3} label="Загрузка движения денег" />;
  }
  if (query.isError) {
    return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  }
  if (!query.data) {
    return <EmptyState title="Нет данных" description="За выбранный период операций не было" action={resetAction} />;
  }

  const data: CashFlow = query.data;
  const flowTone = (amount: number): 'success' | 'danger' => (amount >= 0 ? 'success' : 'danger');

  return (
    <div className={styles.section}>
      <Card view="raised" className={styles.paddedCard}>
        <CardTitle>Итоги за период</CardTitle>
        <CardCaption>
          {formatDateRu(data.period.from)} — {formatDateRu(data.period.to)}
        </CardCaption>
        <div className={styles.statList} data-qa="cash-flow-list">
          <StatRow
            label="Операционная деятельность"
            value={formatKopecks(data.operating)}
            tone={flowTone(data.operating)}
          />
          <StatRow
            label="Инвестиционная деятельность"
            value={formatKopecks(data.investing)}
            tone={flowTone(data.investing)}
          />
          <StatRow
            label="Финансовая деятельность"
            value={formatKopecks(data.financing)}
            tone={flowTone(data.financing)}
          />
          <StatRow
            label="Итого изменение"
            value={formatKopecks(data.netChange)}
            tone={flowTone(data.netChange)}
          />
        </div>
      </Card>

      <ReportWarnings warnings={data.warnings} qa="cash-flow-report-warnings" />
    </div>
  );
}

/** GET /reports/balance-sheet — assets/liabilities/equity and per-wallet balances. */
function BalanceSection({ asOf, projectId, resetAction }: { asOf: string; projectId: number | null; resetAction?: React.ReactNode }) {
  const query = useBalanceSheetQuery(asOf, true, projectId);
  const method = useReportMethodStore((s) => s.method);

  if (query.isLoading) {
    return <TableSkeleton rows={5} columns={4} label="Загрузка баланса" />;
  }
  if (query.isError) {
    return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  }
  if (!query.data) {
    return <EmptyState title="Нет данных" description="На выбранную дату данных нет" action={resetAction} />;
  }

  const data: BalanceSheet = query.data;
  const columns: TableColumnConfig<BalanceSheetWallet>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (wallet) => <span className={styles.walletName}>{wallet.name}</span>,
    },
    {
      id: 'currency',
      name: 'Валюта',
      template: (wallet) => (
        <Label theme="info"
          size="xs"
          qa={`balance-currency-${wallet.id}`}>{wallet.currency}</Label>
      ),
    },
    {
      id: 'balance',
      name: 'Баланс на дату',
      align: 'end',
      template: (wallet) => <span className={styles.amount}>{formatKopecks(wallet.balance)}</span>,
    },
  ];

  return (
    <div className={styles.section}>
      <Card view="raised" className={styles.paddedCard}>
        <CardTitle>Итоги</CardTitle>
        <CardCaption>На дату {formatDateRu(data.asOf)}</CardCaption>
        <div className={styles.statList}>
          <StatRow label="Активы" value={formatKopecks(data.assets)} />
          {method === 'accrual' ? (
            <StatRow label="в т. ч. дебиторка" value={formatKopecks(data.receivables)} />
          ) : null}
          <StatRow label="Обязательства" value={formatKopecks(data.liabilities)} />
          {method === 'accrual' ? (
            <StatRow label="в т. ч. кредиторка" value={formatKopecks(data.payables)} />
          ) : null}
          <StatRow label="Капитал" value={formatKopecks(data.equity)} />
        </div>
      </Card>

      <ReportWarnings warnings={data.warnings} qa="balance-report-warnings" />

      <Card view="raised" className={styles.tableCard}>
        <div className={styles.tableCardHeader}>
          <CardTitle>Кошельки</CardTitle>
        </div>
        {data.wallets.length === 0 ? (
          <div className={styles.tableCardEmpty}>
            <EmptyState
              title="Нет кошельков"
              description="На выбранную дату кошельки не заведены"
              action={resetAction}
            />
          </div>
        ) : (
          <Table columns={columns} data={data.wallets} qa="balance-sheet-wallets" width="max" />
        )}
      </Card>
    </div>
  );
}

type TrialBalanceDisplayRow = TrialBalanceRow & { isTotal?: boolean };
type TrialBalanceSortField =
  | 'categoryName'
  | 'type'
  | 'openingBalance'
  | 'debit'
  | 'credit'
  | 'closingBalance';

const TRIAL_SORT_FIELDS: readonly TrialBalanceSortField[] = [
  'categoryName',
  'type',
  'openingBalance',
  'debit',
  'credit',
  'closingBalance',
];

/** GET /reports/trial-balance — оборотно-сальдовая ведомость по категориям. */
function TrialBalanceSection({
  from,
  to,
  projectId,
  resetAction,
}: PeriodRange & { projectId: number | null; resetAction?: React.ReactNode }) {
  // API signature: (asOf, from, to, enabled, projectId). The report period is
  // the filter range, so asOf is its end date (the backend computes the rest).
  const query = useTrialBalanceQuery(to, from, to, true, projectId);
  const pageState = usePageState(50);
  const resetPage = pageState.reset;
  const [selected, setSelected] = useState<{ id: number; name: string } | null>(null);
  const [sort, setSort] = useState<{ field: TrialBalanceSortField; order: SortOrder }>({
    field: 'categoryName',
    order: 'asc',
  });
  const method = useReportMethodStore((s) => s.method);
  const departmentId = useReportDepartmentStore((s) => s.departmentId);

  useEffect(() => {
    resetPage();
  }, [from, to, projectId, sort.field, sort.order, resetPage]);

  const data = query.data;

  const rows = useMemo<TrialBalanceDisplayRow[]>(() => {
    const source = data?.rows ?? [];
    const direction = sort.order === 'asc' ? 1 : -1;
    return [...source].sort((left, right) => {
      if (sort.field === 'categoryName') {
        return left.categoryName.localeCompare(right.categoryName, 'ru') * direction;
      }
      if (sort.field === 'type') {
        return left.type.localeCompare(right.type) * direction;
      }
      return (left[sort.field] - right[sort.field]) * direction;
    });
  }, [data, sort]);

  const totals = useMemo(
    () => ({
      openingBalance: asKopecks(rows.reduce((sum, row) => sum + row.openingBalance, 0)),
      debit: asKopecks(rows.reduce((sum, row) => sum + row.debit, 0)),
      credit: asKopecks(rows.reduce((sum, row) => sum + row.credit, 0)),
      closingBalance: asKopecks(rows.reduce((sum, row) => sum + row.closingBalance, 0)),
    }),
    [rows],
  );

  const pageRows = useMemo<TrialBalanceDisplayRow[]>(() => {
    const startIndex = (pageState.page - 1) * pageState.perPage;
    const slice = rows.slice(startIndex, startIndex + pageState.perPage);
    if (rows.length === 0) return [];
    return [
      ...slice,
      {
        categoryId: -1,
        categoryName: 'Итого',
        type: 'income',
        ...totals,
        isTotal: true,
      },
    ];
  }, [rows, totals, pageState.page, pageState.perPage]);

  if (query.isLoading) {
    return (
      <Card view="raised" className={styles.tableCard}>
        <div className={styles.paddedCard}>
          <TableSkeleton rows={6} columns={6} label="Загрузка оборотно-сальдовой ведомости" />
        </div>
      </Card>
    );
  }
  if (query.isError) {
    return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  }
  if (!data) {
    return (
      <EmptyState
        title="Нет данных"
        description="За выбранный период оборотов не было"
        action={resetAction}
      />
    );
  }

  const handleSort = (field: string) => {
    const nextField = field as TrialBalanceSortField;
    if (!TRIAL_SORT_FIELDS.includes(nextField)) return;
    setSort((previous) =>
      previous.field === nextField
        ? { field: nextField, order: previous.order === 'asc' ? 'desc' : 'asc' }
        : {
            field: nextField,
            order:
              nextField === 'categoryName' || nextField === 'type' ? 'asc' : 'desc',
          },
    );
  };

  const sortHeader = (label: string, field: TrialBalanceSortField, align: 'start' | 'end' = 'start') => (
    <SortableHeader
      label={label}
      field={field}
      sort={sort.field}
      order={sort.order}
      onSort={handleSort}
      align={align}
    />
  );

  const columns: TableColumnConfig<TrialBalanceDisplayRow>[] = [
    {
      id: 'categoryName',
      name: () => sortHeader('Категория', 'categoryName'),
      template: (row) => <span className={styles.walletName}>{row.categoryName}</span>,
    },
    {
      id: 'type',
      name: () => sortHeader('Раздел', 'type'),
      template: (row) =>
        row.isTotal ? null : (
          <Label theme={row.type === 'income' ? 'success' : 'warning'} size="xs">
            {row.type === 'income' ? 'Доходы' : 'Расходы'}
          </Label>
        ),
    },
    {
      id: 'openingBalance',
      name: () => sortHeader('Сальдо на начало', 'openingBalance', 'end'),
      align: 'end',
      template: (row) => <BalanceAmount amount={row.openingBalance} />,
    },
    {
      id: 'debit',
      name: () => sortHeader('Дебет', 'debit', 'end'),
      align: 'end',
      template: (row) => <AmountValue amount={row.debit} />,
    },
    {
      id: 'credit',
      name: () => sortHeader('Кредит', 'credit', 'end'),
      align: 'end',
      template: (row) => <AmountValue amount={row.credit} />,
    },
    {
      id: 'closingBalance',
      name: () => sortHeader('Сальдо на конец', 'closingBalance', 'end'),
      align: 'end',
      template: (row) => <BalanceAmount amount={row.closingBalance} />,
    },
  ];

  const exportCsv = () => {
    const lines: Array<Array<string | number>> = [
      [
        'Отчёт',
        'Оборотно-сальдовая ведомость',
        'Период',
        formatReportsPeriod({ from: data.from, to: data.to }),
        'Валюта',
        data.baseCurrency,
        'Проект',
        projectId ?? 'все',
        'Подразделение',
        departmentId ?? 'все',
        'Метод учёта',
        METHOD_LABELS[method],
      ],
      [
        'Категория',
        'Раздел',
        'Сальдо на начало',
        'Дебет',
        'Кредит',
        'Сальдо на конец',
      ],
    ];
    for (const row of rows) {
      lines.push([
        row.categoryName,
        row.type === 'income' ? 'Доходы' : 'Расходы',
        kopecksToRubles(asKopecks(row.openingBalance)).toFixed(2),
        kopecksToRubles(asKopecks(row.debit)).toFixed(2),
        kopecksToRubles(asKopecks(row.credit)).toFixed(2),
        kopecksToRubles(asKopecks(row.closingBalance)).toFixed(2),
      ]);
    }
    lines.push([
      'Итого',
      '',
      kopecksToRubles(asKopecks(totals.openingBalance)).toFixed(2),
      kopecksToRubles(asKopecks(totals.debit)).toFixed(2),
      kopecksToRubles(asKopecks(totals.credit)).toFixed(2),
      kopecksToRubles(asKopecks(totals.closingBalance)).toFixed(2),
    ]);
    downloadCsv(`trial-balance-${data.from}_${data.to}.csv`, lines);
  };

  const methodology = data.methodology;
  const methodologyLines = [
    methodology.openingBeforeFrom
      ? 'Сальдо на начало периода рассчитывается на дату, предшествующую началу периода.'
      : 'Сальдо на начало периода переносится из данных на начало периода.',
    methodology.transfersExcluded
      ? 'Внутренние переводы между счетами исключены из оборотов.'
      : 'Внутренние переводы между счетами включены в обороты.',
    methodology.dividendsAsExpense
      ? 'Выплаченные дивиденды отнесены к расходам.'
      : 'Выплаченные дивиденды не отнесены к расходам.',
    `Курс для входящего остатка: ${formatDateRu(methodology.openingRateDate)}; курс для оборотов: ${formatDateRu(methodology.turnoverRateDate)}.`,
    `Исходящее сальдо: ${methodology.closingComputedAs}.`,
  ];

  return (
    <div className={styles.section}>
      <Card view="raised" className={styles.tableCard}>
        <div className={styles.blockHeader}>
          <div>
            <CardTitle>Оборотно-сальдовая ведомость</CardTitle>
            <CardCaption>
              {formatReportsPeriod({ from: data.from, to: data.to })} · валюта {data.baseCurrency}
            </CardCaption>
          </div>
          <Tooltip content="Будут выгружены данные за выбранный период и фильтры">
            <Button view="outlined" onClick={exportCsv} qa="trial-balance-export">
              Экспорт CSV
            </Button>
          </Tooltip>
        </div>
        {rows.length === 0 ? (
          <div className={styles.tableCardEmpty}>
            <EmptyState
              title="Нет данных"
              description="За выбранный период оборотов не было"
              action={resetAction}
            />
          </div>
        ) : (
          <div className={styles.tableScroll} data-qa="trial-balance-table-scroll">
            <Table
              columns={columns}
              data={pageRows}
              qa="trial-balance-table"
              width="max"
              getRowId={(row) => (row.isTotal ? '__total__' : String(row.categoryId))}
              getRowClassNames={(row) => (row.isTotal ? [styles.totalRow] : [])}
              onRowClick={(row) => {
                if (row.isTotal) return;
                setSelected({ id: row.categoryId, name: row.categoryName });
              }}
            />
          </div>
        )}
        <DataPagination
          page={{
            items: pageRows,
            total: rows.length,
            page: pageState.page,
            perPage: pageState.perPage,
            pages: Math.max(1, Math.ceil(rows.length / pageState.perPage)),
          }}
          onPageChange={pageState.onPageChange}
          hideControlsOnSinglePage
        />
        <Text variant="body-2" color="secondary" className={styles.footnote}>
          * Отрицательное сальдо рассчитывается по данным выбранного периода: если обороты
          превысили входящий остаток, сальдо показывается со знаком минус и пояснением в
          подсказке. Нулевые значения показываются как 0,00 ₽.
        </Text>
        <details className={styles.methodology} data-qa="trial-balance-methodology">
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

      <ReportWarnings warnings={data.warnings} qa="trial-balance-warnings" />

      <AccountCardModal
        open={selected !== null}
        categoryId={selected?.id ?? null}
        categoryName={selected?.name ?? ''}
        from={from}
        to={to}
        onClose={() => setSelected(null)}
      />
    </div>
  );
}

type ArApSortField =
  | 'counterpartyName'
  | 'amount'
  | 'overdueAmount'
  | 'd0_30'
  | 'd31_60'
  | 'd61_90'
  | 'd90plus';
type ArApDisplayRow = ArApCounterpartyRow & { isTotal?: boolean };

const AR_AP_SORT_FIELDS: readonly ArApSortField[] = [
  'counterpartyName',
  'amount',
  'overdueAmount',
  'd0_30',
  'd31_60',
  'd61_90',
  'd90plus',
];

/** GET /reports/receivables и /reports/payables — задолженность по контрагентам с бакетами просрочки. */
function ArApSection({
  kind,
  projectId,
  asOf,
  resetAction,
}: {
  kind: ArApKind;
  projectId: number | null;
  asOf: string;
  resetAction?: React.ReactNode;
}) {
  const query = useArApQuery(kind, asOf, true, projectId);
  const pageState = usePageState(50);
  const resetPage = pageState.reset;
  const [sort, setSort] = useState<{ field: ArApSortField; order: SortOrder }>({
    field: 'overdueAmount',
    order: 'desc',
  });
  const method = useReportMethodStore((s) => s.method);
  const departmentId = useReportDepartmentStore((s) => s.departmentId);

  useEffect(() => {
    resetPage();
  }, [asOf, projectId, kind, sort.field, sort.order, resetPage]);

  const data = query.data;

  const sortedRows = useMemo<ArApCounterpartyRow[]>(() => {
    const source = data?.byCounterparty ?? [];
    const direction = sort.order === 'asc' ? 1 : -1;
    return [...source].sort((left, right) => {
      if (sort.field === 'counterpartyName') {
        return left.counterpartyName.localeCompare(right.counterpartyName, 'ru') * direction;
      }
      const leftValue =
        sort.field === 'amount' || sort.field === 'overdueAmount'
          ? left[sort.field]
          : left.buckets[sort.field];
      const rightValue =
        sort.field === 'amount' || sort.field === 'overdueAmount'
          ? right[sort.field]
          : right.buckets[sort.field];
      return (leftValue - rightValue) * direction;
    });
  }, [data, sort]);

  const totals = useMemo(
    () => ({
      amount: asKopecks(sortedRows.reduce((sum, row) => sum + row.amount, 0)),
      overdueAmount: asKopecks(sortedRows.reduce((sum, row) => sum + row.overdueAmount, 0)),
      d0_30: asKopecks(sortedRows.reduce((sum, row) => sum + row.buckets.d0_30, 0)),
      d31_60: asKopecks(sortedRows.reduce((sum, row) => sum + row.buckets.d31_60, 0)),
      d61_90: asKopecks(sortedRows.reduce((sum, row) => sum + row.buckets.d61_90, 0)),
      d90plus: asKopecks(sortedRows.reduce((sum, row) => sum + row.buckets.d90plus, 0)),
    }),
    [sortedRows],
  );

  const pageRows = useMemo<ArApDisplayRow[]>(() => {
    const startIndex = (pageState.page - 1) * pageState.perPage;
    const slice = sortedRows.slice(startIndex, startIndex + pageState.perPage);
    if (sortedRows.length === 0) return [];
    return [
      ...slice,
      {
        counterpartyId: -1,
        counterpartyName: 'Итого',
        amount: totals.amount,
        overdueAmount: totals.overdueAmount,
        buckets: {
          d0_30: totals.d0_30,
          d31_60: totals.d31_60,
          d61_90: totals.d61_90,
          d90plus: totals.d90plus,
        },
        isTotal: true,
      },
    ];
  }, [sortedRows, totals, pageState.page, pageState.perPage]);

  const activeAsOf = data?.asOf ?? asOf;

  const exportCsv = () => {
    const lines: Array<Array<string | number>> = [
      [
        'Отчёт',
        AR_AP_KIND_LABELS[kind],
        'На дату',
        activeAsOf,
        'Проект',
        projectId ?? 'все',
        'Подразделение',
        departmentId ?? 'все',
        'Метод учёта',
        METHOD_LABELS[method],
      ],
      [
        'Контрагент',
        'Всего',
        'Просрочено',
        '0–30 дн.',
        '31–60 дн.',
        '61–90 дн.',
        '90+ дн.',
      ],
    ];
    for (const row of sortedRows) {
      lines.push([
        row.counterpartyName,
        kopecksToRubles(asKopecks(row.amount)).toFixed(2),
        kopecksToRubles(asKopecks(row.overdueAmount)).toFixed(2),
        kopecksToRubles(asKopecks(row.buckets.d0_30)).toFixed(2),
        kopecksToRubles(asKopecks(row.buckets.d31_60)).toFixed(2),
        kopecksToRubles(asKopecks(row.buckets.d61_90)).toFixed(2),
        kopecksToRubles(asKopecks(row.buckets.d90plus)).toFixed(2),
      ]);
    }
    lines.push([
      'Итого',
      kopecksToRubles(asKopecks(totals.amount)).toFixed(2),
      kopecksToRubles(asKopecks(totals.overdueAmount)).toFixed(2),
      kopecksToRubles(asKopecks(totals.d0_30)).toFixed(2),
      kopecksToRubles(asKopecks(totals.d31_60)).toFixed(2),
      kopecksToRubles(asKopecks(totals.d61_90)).toFixed(2),
      kopecksToRubles(asKopecks(totals.d90plus)).toFixed(2),
    ]);
    downloadCsv(`arap-${kind}-${activeAsOf}.csv`, lines);
  };

  if (query.isLoading) {
    return (
      <div className={styles.section}>
        <Card view="raised" className={styles.paddedCard}>
          <TableSkeleton rows={2} columns={3} label="Загрузка сводки задолженности" />
        </Card>
        <Card view="raised" className={styles.tableCard}>
          <div className={styles.paddedCard}>
            <TableSkeleton rows={6} columns={7} label="Загрузка таблицы задолженности" />
          </div>
        </Card>
      </div>
    );
  }
  if (query.isError) {
    return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  }
  if (!data) {
    return (
      <EmptyState
        title="Нет данных"
        description="На выбранную дату данных нет"
        action={resetAction}
      />
    );
  }

  const handleSort = (field: string) => {
    const nextField = field as ArApSortField;
    if (!AR_AP_SORT_FIELDS.includes(nextField)) return;
    setSort((previous) =>
      previous.field === nextField
        ? { field: nextField, order: previous.order === 'asc' ? 'desc' : 'asc' }
        : { field: nextField, order: nextField === 'counterpartyName' ? 'asc' : 'desc' },
    );
  };

  const sortHeader = (label: string, field: ArApSortField, align: 'start' | 'end' = 'start') => (
    <SortableHeader
      label={label}
      field={field}
      sort={sort.field}
      order={sort.order}
      onSort={handleSort}
      align={align}
    />
  );

  const bucketCell = (row: ArApDisplayRow, key: 'd0_30' | 'd31_60' | 'd61_90' | 'd90plus') => {
    const value = row.buckets[key];
    if (row.isTotal || value !== 0) return <AmountValue amount={value} />;
    return <EmptyCell />;
  };

  const columns: TableColumnConfig<ArApDisplayRow>[] = [
    {
      id: 'counterpartyName',
      name: () => sortHeader('Контрагент', 'counterpartyName'),
      template: (row) => <span className={styles.walletName}>{row.counterpartyName}</span>,
    },
    {
      id: 'amount',
      name: () => sortHeader('Всего', 'amount', 'end'),
      align: 'end',
      template: (row) =>
        row.isTotal || row.amount !== 0 ? <AmountValue amount={row.amount} /> : <EmptyCell />,
    },
    {
      id: 'overdueAmount',
      name: () => sortHeader('Просрочено', 'overdueAmount', 'end'),
      align: 'end',
      template: (row) => {
        if (row.overdueAmount === 0) return row.isTotal ? <AmountValue amount={0} /> : <EmptyCell />;
        return (
          <Tooltip content={OVERDUE_HINT}>
            <span className={styles.amountDanger} tabIndex={0}>
              {formatKopecks(asKopecks(row.overdueAmount))}
            </span>
          </Tooltip>
        );
      },
    },
    {
      id: 'd0_30',
      name: () => sortHeader('0–30 дн.', 'd0_30', 'end'),
      align: 'end',
      template: (row) => bucketCell(row, 'd0_30'),
    },
    {
      id: 'd31_60',
      name: () => sortHeader('31–60 дн.', 'd31_60', 'end'),
      align: 'end',
      template: (row) => bucketCell(row, 'd31_60'),
    },
    {
      id: 'd61_90',
      name: () => sortHeader('61–90 дн.', 'd61_90', 'end'),
      align: 'end',
      template: (row) => bucketCell(row, 'd61_90'),
    },
    {
      id: 'd90plus',
      name: () => sortHeader('90+ дн.', 'd90plus', 'end'),
      align: 'end',
      template: (row) => bucketCell(row, 'd90plus'),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      width: 110,
      template: (row) =>
        row.isTotal ? null : (
          <Button
            view="flat"
            size="s"
            qa={`arap-open-${kind}-${row.counterpartyId}`}
            aria-label={`Открыть контрагента ${row.counterpartyName}`}
            onClick={(event) => {
              event.stopPropagation();
              navigateToCounterparty(row.counterpartyId);
            }}
          >
            Открыть
          </Button>
        ),
    },
  ];

  const empty = data.byCounterparty.length === 0;

  return (
    <div className={styles.section}>
      <Card view="raised" className={styles.kpiCard}>
        <div className={styles.kpiHeader}>
          <div className={styles.kpiTitleBlock}>
            <Text variant="subheader-2" color="secondary">
              {AR_AP_KIND_TITLES[kind]}
            </Text>
            <Label
              theme={kind === 'receivable' ? 'success' : 'danger'}
              size="s"
              qa={`arap-kind-label-${kind}`}
            >
              {kind === 'receivable' ? 'Дебиторская задолженность' : 'Кредиторская задолженность'}
            </Label>
          </div>
          <Tooltip content="Выгрузить CSV с задолженностью на выбранную дату и текущими фильтрами">
            <Button view="outlined" size="s" onClick={exportCsv} qa={`arap-export-${kind}`}>
              Экспорт CSV
            </Button>
          </Tooltip>
        </div>
        <div
          className={`${styles.kpiAmount} ${
            kind === 'receivable' ? styles.kpiAmountSuccess : styles.kpiAmountDanger
          }`}
          data-qa={`arap-total-${kind}`}
        >
          {formatKopecks(asKopecks(data.total))}
        </div>
        <div className={styles.kpiMeta}>
          <Text variant="body-2" color="secondary">
            На дату {formatDateRu(data.asOf)}
          </Text>
          <Text variant="body-2" color="secondary">
            {kind === 'receivable'
              ? 'Контрагенты должны нам — положительная дебиторская задолженность'
              : 'Мы должны контрагентам — кредиторская задолженность к оплате'}
          </Text>
        </div>
      </Card>

      <ReportWarnings warnings={data.warnings} qa={`arap-report-warnings-${kind}`} />

      <Card view="raised" className={styles.tableCard}>
        <div className={styles.blockHeader}>
          <div>
            <CardTitle>По контрагентам</CardTitle>
            <Tooltip content={OVERDUE_HINT}>
              <span className={styles.hintText} tabIndex={0}>
                Просрочено — долг с истёкшим сроком оплаты; колонки 0–30 … 90+ — распределение
                просрочки по дням.
              </span>
            </Tooltip>
          </div>
        </div>
        {empty ? (
          <div className={styles.tableCardEmpty}>
            <EmptyState
              title="Задолженности нет"
              description={`Никто не должен по направлению «${AR_AP_KIND_LABELS[kind]}» на выбранную дату`}
              action={resetAction}
            />
          </div>
        ) : (
          <div className={styles.tableScroll} data-qa={`arap-table-scroll-${kind}`}>
            <Table
              columns={columns}
              data={pageRows}
              qa={`arap-table-${kind}`}
              width="max"
              getRowId={(row) => (row.isTotal ? '__total__' : String(row.counterpartyId))}
              getRowClassNames={(row) => (row.isTotal ? [styles.totalRow] : [])}
              onRowClick={(row) => {
                if (row.isTotal) return;
                navigateToCounterparty(row.counterpartyId);
              }}
            />
          </div>
        )}
        {!empty && sortedRows.length > pageState.perPage ? (
          <DataPagination
            page={{
              items: pageRows,
              total: sortedRows.length,
              page: pageState.page,
              perPage: pageState.perPage,
              pages: Math.ceil(sortedRows.length / pageState.perPage),
            }}
            onPageChange={pageState.onPageChange}
          />
        ) : null}
      </Card>
    </div>
  );
}


/** Опции сортировки таблицы рентабельности (`?sort=`, этап P1). */
const CUSTOMER_SORT_OPTIONS: { value: CustomerProfitabilitySort; content: string }[] = [
  { value: 'margin', content: 'По марже' },
  { value: 'income', content: 'По доходу' },
  { value: 'ltv', content: 'По LTV' },
];

/** LTV когорт — брендовый синий Finik. */
const COHORT_LTV_COLOR = '#2563eb';

/** «YYYY-MM-01» → «YYYY-MM» для заголовков когортной матрицы. */
function formatMonth(value: string): string {
  return value.slice(0, 7);
}

/** GET /reports/customer-cohorts — когортная матрица (этап P1). */
function CohortsCard() {
  const query = useCustomerCohortsQuery(12);

  const cells = useMemo(() => {
    const rows = query.data?.cohorts ?? [];
    return [...rows].sort(
      (a, b) => a.cohortMonth.localeCompare(b.cohortMonth) || a.month.localeCompare(b.month),
    );
  }, [query.data]);

  const chartData = useMemo<ChartData | null>(() => {
    if (cells.length === 0) return null;
    // LTV у всех ячеек когорты одинаков — берём первое вхождение.
    const ltvByCohort = new Map<string, Kopecks>();
    for (const cell of cells) {
      if (!ltvByCohort.has(cell.cohortMonth)) ltvByCohort.set(cell.cohortMonth, cell.ltv);
    }
    const categories = [...ltvByCohort.keys()].sort();
    return {
      xAxis: { type: 'category', categories: categories.map(formatMonth) },
      legend: { enabled: false },
      series: {
        data: [
          {
            type: 'bar-x',
            name: 'LTV',
            color: COHORT_LTV_COLOR,
            data: categories.map((month) => ({
              x: formatMonth(month),
              y: kopecksToRubles(ltvByCohort.get(month) ?? asKopecks(0)),
            })),
          },
        ],
      },
    };
  }, [cells]);

  const columns: TableColumnConfig<CustomerCohortCell>[] = [
    {
      id: 'cohortMonth',
      name: 'Когорта',
      template: (cell) => <span className={styles.walletName}>{formatMonth(cell.cohortMonth)}</span>,
    },
    { id: 'month', name: 'Месяц', template: (cell) => formatMonth(cell.month) },
    { id: 'newCustomers', name: 'Новых', align: 'end' },
    { id: 'activeCustomers', name: 'Активных', align: 'end' },
    { id: 'retainedCustomers', name: 'С поступлениями', align: 'end' },
    {
      id: 'retentionPercent',
      name: 'Retention, %',
      align: 'end',
      template: (cell) => `${cell.retentionPercent}%`,
    },
    {
      id: 'income',
      name: 'Доход',
      align: 'end',
      template: (cell) => <span className={styles.amount}>{formatKopecks(cell.income)}</span>,
    },
    {
      id: 'margin',
      name: 'Маржа',
      align: 'end',
      template: (cell) => (
        <span className={cell.margin < 0 ? styles.amountDanger : styles.amount}>
          {formatKopecks(cell.margin)}
        </span>
      ),
    },
    {
      id: 'ltv',
      name: 'LTV',
      align: 'end',
      template: (cell) => <span className={styles.amount}>{formatKopecks(cell.ltv)}</span>,
    },
  ];

  let content: React.ReactNode;
  if (query.isLoading) {
    content = <SectionLoader />;
  } else if (query.isError) {
    content = (
      <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />
    );
  } else if (cells.length === 0) {
    content = (
      <EmptyState
        title="Когорт пока нет"
        description="За последние 12 месяцев не было ни одной оплаты"
      />
    );
  } else {
    content = (
      <>
        {chartData ? (
          <div className={styles.chartContainer} data-qa="cohort-chart">
            <Chart data={chartData} lang="ru" />
          </div>
        ) : null}
        <Table
          columns={columns}
          data={cells}
          qa="cohort-table"
          width="max"
          getRowId={(cell) => `${cell.cohortMonth}|${cell.month}`}
        />
      </>
    );
  }

  return (
    <Card view="raised" className={styles.tableCard}>
      <div className={styles.tableCardHeader}>
        <CardTitle>Когорты и LTV</CardTitle>
        <CardCaption>
          Когорта — месяцы первой оплаты; Retention — доля клиентов с поступлениями в месяце
        </CardCaption>
      </div>
      <ReportWarnings warnings={query.data?.warnings ?? []} qa="cohort-report-warnings" />
      {content}
    </Card>
  );
}

/** GET /reports/customer-profitability — вкладка «Клиенты» (этап P1). */
function CustomersSection({ from, to, projectId, resetAction }: PeriodRange & { projectId: number | null; resetAction?: React.ReactNode }) {
  const pageState = usePageState(50);
  const [sort, setSort] = useState<CustomerProfitabilitySort>('margin');
  const query = useCustomerProfitabilityQuery(from, to, true, {
    projectId,
    ...pageState.params,
    sort,
  });

  const resetPage = pageState.reset;

  // Смена периода/сортировки/проекта возвращает на первую страницу.
  useEffect(() => {
    resetPage();
  }, [from, to, projectId, sort, resetPage]);

  const columns: TableColumnConfig<CustomerProfitabilityRow>[] = [
    {
      id: 'counterpartyName',
      name: 'Контрагент',
      template: (row) => <span className={styles.walletName}>{row.counterpartyName}</span>,
    },
    {
      id: 'income',
      name: 'Доход',
      align: 'end',
      template: (row) => <span className={styles.amount}>{formatKopecks(row.income)}</span>,
    },
    {
      id: 'directExpense',
      name: 'Прямые расходы',
      align: 'end',
      template: (row) => <span className={styles.amount}>{formatKopecks(row.directExpense)}</span>,
    },
    {
      id: 'margin',
      name: 'Маржа',
      align: 'end',
      template: (row) => (
        <span className={row.margin < 0 ? styles.amountDanger : styles.amount}>
          {formatKopecks(row.margin)}
        </span>
      ),
    },
    {
      id: 'marginPercent',
      name: 'Маржа, %',
      align: 'end',
      template: (row) =>
        row.marginPercent === null ? <Text color="secondary">—</Text> : `${row.marginPercent}%`,
    },
    { id: 'invoiceCount', name: 'Оплат', align: 'end' },
    {
      id: 'avgInvoiceAmount',
      name: 'Средний чек',
      align: 'end',
      template: (row) => <span className={styles.amount}>{formatKopecks(row.avgInvoiceAmount)}</span>,
    },
    {
      id: 'firstIncomeAt',
      name: 'Первая оплата',
      template: (row) =>
        row.firstIncomeAt ? formatDateRu(row.firstIncomeAt) : <Text color="secondary">—</Text>,
    },
    {
      id: 'lastIncomeAt',
      name: 'Последняя оплата',
      template: (row) =>
        row.lastIncomeAt ? formatDateRu(row.lastIncomeAt) : <Text color="secondary">—</Text>,
    },
    {
      id: 'lifetimeDays',
      name: 'Жизнь, дн.',
      align: 'end',
      template: (row) =>
        row.lifetimeDays === null ? <Text color="secondary">—</Text> : row.lifetimeDays,
    },
    {
      id: 'currency',
      name: 'Валюта',
      template: (row) =>
        row.warning === null ? (
          <Label theme="info" size="xs">
            {row.currency}
          </Label>
        ) : (
          <Label theme="warning" size="xs" qa={`customers-warning-${row.counterpartyId}`}>
            {row.currency} ⚠
          </Label>
        ),
    },
  ];

  if (query.isLoading) {
    return <TableSkeleton rows={5} columns={5} label="Загрузка рентабельности клиентов" />;
  }
  if (query.isError) {
    return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  }
  if (!query.data) {
    return <EmptyState title="Нет данных" description="За выбранный период операций не было" action={resetAction} />;
  }

  const data = query.data;
  const marginTone: 'success' | 'danger' = data.totals.margin >= 0 ? 'success' : 'danger';

  return (
    <div className={styles.section}>
      <Card view="raised" className={styles.paddedCard}>
        <CardTitle>Итоги по клиентам</CardTitle>
        <CardCaption>
          {formatDateRu(data.from)} — {formatDateRu(data.to)} · только прямые расходы по
          контрагенту
        </CardCaption>
        <div className={styles.statList} data-qa="customers-totals">
          <StatRow label="Доходы" value={formatKopecks(data.totals.income)} tone="success" />
          <StatRow label="Прямые расходы" value={formatKopecks(data.totals.expense)} tone="danger" />
          <StatRow label="Маржа" value={formatKopecks(data.totals.margin)} tone={marginTone} />
          <StatRow
            label="Маржа, %"
            value={data.totals.marginPercent === null ? '—' : `${data.totals.marginPercent}%`}
            tone={marginTone}
          />
          <StatRow label="Клиентов" value={String(data.totals.customers)} />
        </div>
      </Card>

      <ReportWarnings warnings={data.warnings} qa="customers-report-warnings" />

      <Card view="raised" className={styles.tableCard}>
        <div className={styles.tableCardHeader}>
          <CardTitle>Рентабельность по контрагентам</CardTitle>
          <div className={styles.filterField} data-qa="customers-sort-select">
            <span className={styles.filterLabel}>Сортировка</span>
            <Select
              value={[sort]}
              options={CUSTOMER_SORT_OPTIONS}
              onUpdate={(value) => {
                const raw = value[0];
                if (raw === 'margin' || raw === 'income' || raw === 'ltv') setSort(raw);
              }}
            />
          </div>
        </div>
        {data.byCounterparty.length === 0 ? (
          <div className={styles.tableCardEmpty}>
            <EmptyState
              title="Нет клиентов"
              description="За выбранный период не было поступлений по контрагентам"
              action={resetAction}
            />
          </div>
        ) : (
          <Table
            columns={columns}
            data={data.byCounterparty}
            qa="customers-table"
            width="max"
            getRowId={(row) => String(row.counterpartyId)}
            onRowClick={(row) => navigateToCounterparty(row.counterpartyId)}
          />
        )}
        <DataPagination
          page={{
            items: data.byCounterparty,
            total: data.total,
            page: data.page,
            perPage: data.perPage,
            pages: data.pages,
          }}
          onPageChange={pageState.onPageChange}
        />
      </Card>

      <CohortsCard />
    </div>
  );
}

/** Reports page: unified filters, period/as-of reports. */
export function ReportsPage({ initialTab }: { initialTab?: ReportTab } = {}) {
  const projectEnabled = useModuleEnabled('project');
  const vatEnabled = useModuleEnabled('vat');
  const modules = useAuthStore((state) => state.modules);
  const [vatRetroOpen, setVatRetroOpen] = useState(false);
  const method = useReportMethodStore((s) => s.method);
  const setMethod = useReportMethodStore((s) => s.setMethod);
  const reportDepartmentId = useReportDepartmentStore((state) => state.departmentId);
  const setReportDepartmentId = useReportDepartmentStore((state) => state.setDepartmentId);

  const availableTabs = useMemo(
    () => visibleReportTabs(modules).map((item) => item.id as ReportTab),
    [modules],
  );
  const view = useReportsViewState({
    initialTab,
    availableTabs,
    initialDepartmentId: reportDepartmentId,
    initialMethod: method,
  });
  const { filters, activeTab, activeFilterCount, canResetFilters } = view;
  const rangeValid = isRangeValid(filters.from, filters.to);

  // URL — источник истины: синхронизируем персистентные сторы, которые
  // используются API-хуками отчётов (метод и подразделение).
  useEffect(() => {
    if (method !== filters.method) setMethod(filters.method);
    if (reportDepartmentId !== filters.departmentId) setReportDepartmentId(filters.departmentId);
  }, [filters.method, filters.departmentId, method, reportDepartmentId, setMethod, setReportDepartmentId]);

  const rangePickerValue = useMemo<{ start: DateTime; end: DateTime } | null>(() => {
    const start = fromApiDate(filters.from);
    const end = fromApiDate(filters.to);
    if (!start || !end) return null;
    return { start, end };
  }, [filters.from, filters.to]);

  const asOfValue = useMemo(() => fromApiDate(filters.asOf), [filters.asOf]);

  const handleTabSelect = (tabId: string) => {
    if (isReportTab(tabId)) view.setTab(tabId);
  };

  const handleRangeUpdate = (value: RangeValue<DateTime> | null) => {
    const start = value?.start && isDateTimeValid(value.start) ? toApiDate(value.start) : null;
    const end = value?.end && isDateTimeValid(value.end) ? toApiDate(value.end) : null;
    if (!start || !end) return;
    view.updateFilters({ from: start, to: end });
  };

  const handleAsOfUpdate = (value: DateTime | null) => {
    if (!value || !isDateTimeValid(value)) return;
    view.updateFilters({ asOf: toApiDate(value) });
  };

  const handleProjectChange = (value: number | null) => {
    view.updateFilters({ projectId: value });
  };

  const handleDepartmentUpdate = (value: string) => {
    const next = value === '' ? null : Number(value);
    setReportDepartmentId(next);
    view.updateFilters({ departmentId: next });
  };

  const handleMethodUpdate = (value: string) => {
    if (value !== 'cash' && value !== 'accrual') return;
    setMethod(value);
    view.updateFilters({ method: value });
  };

  const resetAllFilters = () => {
    setMethod('cash');
    setReportDepartmentId(null);
    view.resetFilters();
  };

  const resetAction = canResetFilters ? (
    <Button view="outlined" size="m" onClick={resetAllFilters} qa="reports-reset-empty">
      Сбросить фильтры
    </Button>
  ) : undefined;

  const isPeriodTab =
    activeTab === 'pnl' ||
    activeTab === 'cash' ||
    activeTab === 'trial-balance' ||
    activeTab === 'customers';
  const isAsOfTab = activeTab === 'balance' || activeTab === 'receivables' || activeTab === 'payables';

  return (
    <div className={styles.page}>
      <PageHeader
        title="Отчёты"
        subtitle="Прибыли и убытки, движение денег и баланс — управленческая отчётность"
        actions={
          vatEnabled ? (
            <Tooltip content="Ретро-разбор НДС: анализ ставок и применение выбранных предложений">
              <Button view="outlined" onClick={() => setVatRetroOpen(true)} qa="report-vat-retro-open">
                Ретро-НДС
              </Button>
            </Tooltip>
          ) : undefined
        }
      />

      <div className={styles.tabsScroll}>
        <Tabs
          size="m"
          activeTab={activeTab}
          items={visibleReportTabs(modules)}
          onSelectTab={handleTabSelect}
          className={styles.tabs}
          qa="reports-tabs"
          aria-label="Отчёты"
        />
      </div>

      <div data-qa="reports-filters">
        <Card view="raised" className={styles.filterCard}>
          <div className={styles.filterHeader}>
            <div className={styles.filterTitleRow}>
              <Text variant="subheader-2">
                Фильтры{activeFilterCount > 0 ? ` · ${activeFilterCount}` : ''}
              </Text>
              {activeFilterCount > 0 ? (
                <Label theme="info" size="xs" qa="reports-active-filters-count">
                  Активно: {activeFilterCount}
                </Label>
              ) : null}
            </div>
            <Tooltip
              content={
                canResetFilters
                  ? 'Сбросить все фильтры отчёта'
                  : 'Все фильтры уже установлены по умолчанию'
              }
            >
              <span className={styles.resetAnchor} tabIndex={canResetFilters ? undefined : 0}>
                <Button
                  view="flat"
                  size="s"
                  onClick={resetAllFilters}
                  disabled={!canResetFilters}
                  qa="reports-reset-filters"
                >
                  Сбросить фильтры
                </Button>
              </span>
            </Tooltip>
          </div>

          <div className={styles.filterGrid}>
            {isPeriodTab ? (
              <div className={styles.filterField} data-qa="report-range-picker">
                <span className={styles.filterLabel}>Период отчёта</span>
                <RangeDatePicker
                  value={rangePickerValue}
                  onUpdate={handleRangeUpdate}
                  format={UI_DATE_FORMAT}
                  validationState={rangeValid ? undefined : 'invalid'}
                  errorMessage={rangeValid ? undefined : 'Дата начала позже даты окончания'}
                  aria-label="Период отчёта"
                />
              </div>
            ) : null}

            {isAsOfTab ? (
              <div className={styles.filterField} data-qa="report-asof-picker">
                <span className={styles.filterLabel}>На дату</span>
                <DatePicker
                  value={asOfValue}
                  onUpdate={handleAsOfUpdate}
                  format={UI_DATE_FORMAT}
                  aria-label="На дату"
                />
              </div>
            ) : null}

            {projectEnabled ? (
              <>
                <div className={styles.filterField} data-qa="report-project-select">
                  <span className={styles.filterLabel}>Проект</span>
                  <ProjectSelect
                    value={filters.projectId}
                    onChange={handleProjectChange}
                    emptyLabel="Все проекты"
                    width="max"
                  />
                </div>
                <div className={styles.filterField} data-qa="report-department-select">
                  <span className={styles.filterLabel}>Подразделение</span>
                  <DepartmentSelect
                    value={
                      filters.departmentId === null ? '' : String(filters.departmentId)
                    }
                    onUpdate={handleDepartmentUpdate}
                    placeholder="Все подразделения"
                    qa="report-department-select-input"
                    hideLabel
                  />
                </div>
                <div className={styles.filterField} data-qa="report-method-select">
                  <span className={styles.filterLabel}>Метод учёта</span>
                  <Select
                    value={[filters.method]}
                    options={METHOD_OPTIONS}
                    onUpdate={(value) => {
                      const raw = value[0];
                      if (raw === 'cash' || raw === 'accrual') handleMethodUpdate(raw);
                    }}
                    aria-label="Метод учёта"
                  />
                </div>
              </>
            ) : null}
          </div>
        </Card>
      </div>

      {activeTab === 'pnl' ? (
        <div className={styles.tabContent}>
          <PnlSection
            from={filters.from}
            to={filters.to}
            projectId={filters.projectId}
            resetAction={resetAction}
          />
        </div>
      ) : null}

      {activeTab === 'cash' ? (
        <div className={styles.tabContent}>
          <CashFlowSection
            from={filters.from}
            to={filters.to}
            projectId={filters.projectId}
            resetAction={resetAction}
          />
        </div>
      ) : null}

      {activeTab === 'balance' ? (
        <div className={styles.tabContent}>
          <BalanceSection
            asOf={filters.asOf}
            projectId={filters.projectId}
            resetAction={resetAction}
          />
        </div>
      ) : null}

      {activeTab === 'trial-balance' ? (
        <div className={styles.tabContent}>
          <TrialBalanceSection
            from={filters.from}
            to={filters.to}
            projectId={filters.projectId}
            resetAction={resetAction}
          />
        </div>
      ) : null}

      {activeTab === 'receivables' ? (
        <div className={styles.tabContent}>
          <ArApSection
            kind="receivable"
            projectId={filters.projectId}
            asOf={filters.asOf}
            resetAction={resetAction}
          />
        </div>
      ) : null}

      {activeTab === 'payables' ? (
        <div className={styles.tabContent}>
          <ArApSection
            kind="payable"
            projectId={filters.projectId}
            asOf={filters.asOf}
            resetAction={resetAction}
          />
        </div>
      ) : null}

      {activeTab === 'customers' ? (
        <div className={styles.tabContent}>
          <CustomersSection
            from={filters.from}
            to={filters.to}
            projectId={filters.projectId}
            resetAction={resetAction}
          />
        </div>
      ) : null}

      {vatEnabled ? (
        <VatRetroModal open={vatRetroOpen} onClose={() => setVatRetroOpen(false)} />
      ) : null}
    </div>
  );
}
