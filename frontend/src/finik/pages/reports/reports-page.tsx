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
import { Tabs } from '@gravity-ui/uikit/legacy';
import type { TabsItemProps } from '@gravity-ui/uikit/legacy';
import { Chart } from '@gravity-ui/charts';
import type { ChartData } from '@gravity-ui/charts';
import { DatePicker, RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import {
  API_DATE_FORMAT,
  UI_DATE_FORMAT,
  currentMonthRange,
  isRangeValid,
  toApiDate,
  today,
} from '../../shared/lib/date';
import { asKopecks, formatKopecks, kopecksToRubles, type Kopecks } from '../../shared/lib/money';
import { triggerBlobDownload } from '../../shared/lib/download';
import {
  DataPagination,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  ReportWarnings,
  SectionLoader,
  StatRow,
} from '../../shared/ui';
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
import { DepartmentSelect } from '../../features/departments/ui/department-select';
import { navigateToArAp, navigateToCounterparty } from '../../app/router';
import { VatRetroModal } from '../../features/vat/ui/vat-retro-modal';
import { useAllProjectsQuery } from '../../features/projects/api/projects-api';
import styles from './reports-page.module.css';

type ReportTab =
  | 'pnl'
  | 'cash'
  | 'balance'
  | 'trial-balance'
  | 'receivables'
  | 'payables'
  | 'customers';

/** Опции переключателя метода учёта (этап N6). */
const METHOD_OPTIONS: { value: ReportMethod; content: string }[] = [
  { value: 'cash', content: 'Кассовый' },
  { value: 'accrual', content: 'Начисления' },
];

interface PeriodRange {
  from: string;
  to: string;
}

const TAB_ITEMS: TabsItemProps[] = [
  { id: 'pnl', title: 'Прибыли и убытки' },
  { id: 'cash', title: 'Движение денег' },
  { id: 'balance', title: 'Баланс' },
  { id: 'trial-balance', title: 'ОСВ' },
  { id: 'receivables', title: 'Дебиторка' },
  { id: 'payables', title: 'Кредиторка' },
  { id: 'customers', title: 'Клиенты' },
];

const AR_AP_KIND_LABELS: Record<ArApKind, string> = {
  receivable: 'Дебиторка',
  payable: 'Кредиторка',
};

const AR_AP_KIND_TITLES: Record<ArApKind, string> = {
  receivable: 'Нам должны',
  payable: 'Мы должны',
};

function isReportTab(value: string): value is ReportTab {
  return (
    value === 'pnl' ||
    value === 'cash' ||
    value === 'balance' ||
    value === 'trial-balance' ||
    value === 'receivables' ||
    value === 'payables' ||
    value === 'customers'
  );
}

/**
 * Local API-date parser: shared/lib/date.ts still calls dateTime(value, format)
 * positionally, which @gravity-ui/date-utils 2.7 ignores (parses as "now") —
 * use object-signature call until the shared helper is fixed.
 */
function fromApiDate(value: string): DateTime | null {
  const parsed = dateTime({ input: value, format: API_DATE_FORMAT });
  return parsed.isValid() ? parsed : null;
}

function formatDateRu(value: string): string {
  const parsed = fromApiDate(value);
  return parsed ? parsed.format(UI_DATE_FORMAT) : value;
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
}: {
  title: string;
  splits: CategorySplit[];
  qa: string;
  emptyDescription: string;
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
          <EmptyState title="Нет данных" description={emptyDescription} />
        </div>
      ) : (
        <Table columns={columns} data={splits} qa={qa} width="max" />
      )}
    </Card>
  );
}

/** GET /reports/income-statement — totals plus income/expense tables by category. */
function PnlSection({ from, to, projectId }: PeriodRange & { projectId: number | null }) {
  const query = useIncomeStatementQuery(from, to, true, projectId);

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  }
  if (!query.data) {
    return <EmptyState title="Нет данных" description="За выбранный период операций не было" />;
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
        />
        <SplitTableCard
          title="Расходы по категориям"
          splits={data.expenseByCategory}
          qa="pnl-table-expense"
          emptyDescription="Нет расходов за выбранный период"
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
        />
      </div>
    </div>
  );
}

/** GET /reports/cash-flow — operating/investing/financing activity totals. */
function CashFlowSection({ from, to, projectId }: PeriodRange & { projectId: number | null }) {
  const query = useCashFlowQuery(from, to, true, projectId);

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  }
  if (!query.data) {
    return <EmptyState title="Нет данных" description="За выбранный период операций не было" />;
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
function BalanceSection({ asOf, projectId }: { asOf: string; projectId: number | null }) {
  const query = useBalanceSheetQuery(asOf, true, projectId);
  const method = useReportMethodStore((s) => s.method);

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  }
  if (!query.data) {
    return <EmptyState title="Нет данных" description="На выбранную дату данных нет" />;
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
            <EmptyState title="Нет кошельков" description="На выбранную дату кошельки не заведены" />
          </div>
        ) : (
          <Table columns={columns} data={data.wallets} qa="balance-sheet-wallets" width="max" />
        )}
      </Card>
    </div>
  );
}

/** GET /reports/trial-balance — оборотно-сальдовая ведомость по категориям. */
function TrialBalanceSection({ from, to, projectId }: PeriodRange & { projectId: number | null }) {
  const query = useTrialBalanceQuery(from, to, to, true, projectId);
  const pageState = usePageState(50);
  const resetPage = pageState.reset;
  const [selected, setSelected] = useState<{ id: number; name: string } | null>(null);

  useEffect(() => {
    resetPage();
  }, [from, to, resetPage]);

  const rows = useMemo(
    () =>
      [...(query.data?.rows ?? [])].sort((left, right) => {
        if (left.type !== right.type) return left.type === 'income' ? -1 : 1;
        return left.categoryName.localeCompare(right.categoryName, 'ru');
      }),
    [query.data],
  );
  const pageRows = useMemo(
    () => rows.slice((pageState.page - 1) * pageState.perPage, pageState.page * pageState.perPage),
    [rows, pageState.page, pageState.perPage],
  );

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  }
  if (!query.data) {
    return <EmptyState title="Нет данных" description="За выбранный период операций не было" />;
  }

  const data = query.data;
  const columns: TableColumnConfig<TrialBalanceRow>[] = [
    {
      id: 'categoryName',
      name: 'Категория',
      template: (row) => <span className={styles.walletName}>{row.categoryName}</span>,
    },
    {
      id: 'type',
      name: 'Раздел',
      template: (row) => (
        <Label theme={row.type === 'income' ? 'success' : 'warning'} size="xs">
          {row.type === 'income' ? 'Доходы' : 'Расходы'}
        </Label>
      ),
    },
    {
      id: 'openingBalance',
      name: 'Сальдо на начало',
      align: 'end',
      template: (row) => <span className={styles.amount}>{formatKopecks(row.openingBalance)}</span>,
    },
    {
      id: 'debit',
      name: 'Дебет',
      align: 'end',
      template: (row) => <span className={styles.amount}>{formatKopecks(row.debit)}</span>,
    },
    {
      id: 'credit',
      name: 'Кредит',
      align: 'end',
      template: (row) => <span className={styles.amount}>{formatKopecks(row.credit)}</span>,
    },
    {
      id: 'closingBalance',
      name: 'Сальдо на конец',
      align: 'end',
      template: (row) => (
        <span className={row.closingBalance < 0 ? styles.amountDanger : styles.amount}>
          {formatKopecks(row.closingBalance)}
        </span>
      ),
    },
  ];

  const exportCsv = () => {
    const header = 'Категория;Раздел;Сальдо на начало;Дебет;Кредит;Сальдо на конец';
    const lines = rows.map((row) =>
      [
        row.categoryName,
        row.type === 'income' ? 'Доходы' : 'Расходы',
        kopecksToRubles(row.openingBalance).toFixed(2),
        kopecksToRubles(row.debit).toFixed(2),
        kopecksToRubles(row.credit).toFixed(2),
        kopecksToRubles(row.closingBalance).toFixed(2),
      ]
        .map((value) => `"${String(value).replaceAll('"', '""')}"`)
        .join(';'),
    );
    const blob = new Blob([`\uFEFF${[header, ...lines].join('\n')}`], {
      type: 'text/csv;charset=utf-8',
    });
    triggerBlobDownload(blob, `trial-balance-${from}_${to}.csv`);
  };

  return (
    <div className={styles.section}>
      <Card view="raised" className={styles.tableCard}>
        <div className={styles.tableCardHeader}>
          <div>
            <CardTitle>Оборотно-сальдовая ведомость</CardTitle>
            <CardCaption>
              {formatDateRu(data.from)} — {formatDateRu(data.to)} · валюта {data.baseCurrency}
            </CardCaption>
          </div>
          <Button view="outlined" onClick={exportCsv} qa="trial-balance-export">
            Экспорт CSV
          </Button>
        </div>
        {rows.length === 0 ? (
          <div className={styles.tableCardEmpty}>
            <EmptyState title="Нет данных" description="За выбранный период оборотов не было" />
          </div>
        ) : (
          <Table
            columns={columns}
            data={pageRows}
            qa="trial-balance-table"
            width="max"
            getRowId={(row) => String(row.categoryId)}
            onRowClick={(row) => setSelected({ id: row.categoryId, name: row.categoryName })}
          />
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
        />
        <CardCaption>
          Сальдо на начало — строго до {formatDateRu(data.from)}; переводы исключены, дивиденды
          отнесены к расходам.
        </CardCaption>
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

/** GET /reports/receivables и /reports/payables — задолженность по контрагентам с бакетами просрочки. */
function ArApSection({ kind, projectId }: { kind: ArApKind; projectId: number | null }) {
  const [asOf, setAsOf] = useState<string>(() => today());
  const query = useArApQuery(kind, asOf, true, projectId);

  const asOfValue = useMemo(() => fromApiDate(asOf), [asOf]);

  const handleAsOfUpdate = (value: DateTime | null) => {
    if (!value || !isDateTimeValid(value)) return;
    setAsOf(toApiDate(value));
  };

  const bucketColumns: TableColumnConfig<ArApCounterpartyRow>[] = [
    {
      id: 'counterpartyName',
      name: 'Контрагент',
      template: (row) => <span className={styles.walletName}>{row.counterpartyName}</span>,
    },
    {
      id: 'amount',
      name: 'Всего',
      align: 'end',
      template: (row) => <span className={styles.amount}>{formatKopecks(row.amount)}</span>,
    },
    {
      id: 'overdueAmount',
      name: 'Просрочено',
      align: 'end',
      template: (row) =>
        row.overdueAmount > 0 ? (
          <span className={styles.amountDanger}>{formatKopecks(row.overdueAmount)}</span>
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
    {
      id: 'd0_30',
      name: '0–30 дн.',
      align: 'end',
      template: (row) => (row.buckets.d0_30 > 0 ? formatKopecks(row.buckets.d0_30) : <Text color="secondary">—</Text>),
    },
    {
      id: 'd31_60',
      name: '31–60 дн.',
      align: 'end',
      template: (row) => (row.buckets.d31_60 > 0 ? formatKopecks(row.buckets.d31_60) : <Text color="secondary">—</Text>),
    },
    {
      id: 'd61_90',
      name: '61–90 дн.',
      align: 'end',
      template: (row) => (row.buckets.d61_90 > 0 ? formatKopecks(row.buckets.d61_90) : <Text color="secondary">—</Text>),
    },
    {
      id: 'd90plus',
      name: '90+ дн.',
      align: 'end',
      template: (row) => (row.buckets.d90plus > 0 ? formatKopecks(row.buckets.d90plus) : <Text color="secondary">—</Text>),
    },
  ];

  let content: React.ReactNode;
  if (query.isLoading) {
    content = <SectionLoader />;
  } else if (query.isError) {
    content = <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  } else if (!query.data) {
    content = <EmptyState title="Нет данных" description="На выбранную дату данных нет" />;
  } else if (query.data.byCounterparty.length === 0) {
    content = (
      <EmptyState
        title="Задолженности нет"
        description={`Никто не должен по направлению «${AR_AP_KIND_LABELS[kind]}» на выбранную дату`}
      />
    );
  } else {
    content = (
      <Table
        columns={bucketColumns}
        data={query.data.byCounterparty}
        qa={`arap-table-${kind}`}
        width="max"
        getRowId={(row) => String(row.counterpartyId)}
      />
    );
  }

  return (
    <div className={styles.section}>
      <Card view="raised" className={styles.paddedCard}>
        <CardTitle>{AR_AP_KIND_TITLES[kind]}</CardTitle>
        <CardCaption>На дату {formatDateRu(query.data?.asOf ?? asOf)}</CardCaption>
        <div className={styles.statList} data-qa={`arap-total-${kind}`}>
          <StatRow label="Итого" value={query.data ? formatKopecks(query.data.total) : '—'} tone={kind === 'receivable' ? 'success' : 'danger'} />
        </div>
      </Card>

      <ReportWarnings warnings={query.data?.warnings ?? []} qa={`arap-report-warnings-${kind}`} />

      <Card view="raised" className={styles.tableCard}>
        <div className={styles.tableCardHeader}>
          <CardTitle>По контрагентам</CardTitle>
        </div>
        {content}
      </Card>

      <div className={styles.filterField} data-qa={`arap-asof-${kind}`}>
        <DatePicker value={asOfValue} onUpdate={handleAsOfUpdate} format={UI_DATE_FORMAT} label="На дату" />
      </div>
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
function CustomersSection({ from, to, projectId }: PeriodRange & { projectId: number | null }) {
  const pageState = usePageState(50);
  const [sort, setSort] = useState<CustomerProfitabilitySort>('margin');
  const query = useCustomerProfitabilityQuery(from, to, true, {
    projectId,
    ...pageState.params,
    sort,
  });

  // Смена периода/сортировки/проекта возвращает на первую страницу.
  useEffect(() => {
    pageState.reset();
  }, [from, to, projectId, sort, pageState]);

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

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  }
  if (!query.data) {
    return <EmptyState title="Нет данных" description="За выбранный период операций не было" />;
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

/** Reports page: P&L and cash flow for a shared period, balance sheet as of a date. */
export function ReportsPage({ initialTab }: { initialTab?: ReportTab } = {}) {
  const [activeTab, setActiveTab] = useState<ReportTab>(initialTab ?? 'pnl');
  // P&L and cash flow share one period; the default is the current calendar month.
  const [range, setRange] = useState<PeriodRange>(() => currentMonthRange());
  const [asOf, setAsOf] = useState<string>(() => today());
  const [projectId, setProjectId] = useState<number | null>(null);
  const [vatRetroOpen, setVatRetroOpen] = useState(false);
  const method = useReportMethodStore((s) => s.method);
  const setMethod = useReportMethodStore((s) => s.setMethod);
  const reportDepartmentId = useReportDepartmentStore((state) => state.departmentId);
  const setReportDepartmentId = useReportDepartmentStore((state) => state.setDepartmentId);

  const projectsQuery = useAllProjectsQuery();
  const projectOptions = useMemo(
    () => [
      { value: '', content: 'Все проекты' },
      ...(projectsQuery.data ?? []).map((project) => ({
        value: String(project.id),
        content: project.name,
      })),
    ],
    [projectsQuery.data],
  );

  const rangeValid = isRangeValid(range.from, range.to);

  const rangePickerValue = useMemo<{ start: DateTime; end: DateTime } | null>(() => {
    const start = fromApiDate(range.from);
    const end = fromApiDate(range.to);
    if (!start || !end) return null;
    return { start, end };
  }, [range.from, range.to]);

  const asOfValue = useMemo(() => fromApiDate(asOf), [asOf]);

  const handleSelectTab = (tabId: string) => {
    if (tabId === 'receivables' || tabId === 'payables') {
      navigateToArAp(tabId === 'receivables' ? 'receivable' : 'payable');
      return;
    }
    if (isReportTab(tabId)) setActiveTab(tabId);
  };

  // A manually typed incomplete range keeps the picker marked invalid
  // and keeps the last full value until both dates are picked again.
  const handleRangeUpdate = (value: RangeValue<DateTime> | null) => {
    const start = value?.start && isDateTimeValid(value.start) ? toApiDate(value.start) : null;
    const end = value?.end && isDateTimeValid(value.end) ? toApiDate(value.end) : null;
    if (!start || !end) return;
    setRange({ from: start, to: end });
  };

  const handleAsOfUpdate = (value: DateTime | null) => {
    if (!value || !isDateTimeValid(value)) return;
    setAsOf(toApiDate(value));
  };

  const periodFilter = (
    <FilterBar>
      <div className={styles.filterField}>
        <span className={styles.filterLabel}>Период отчёта</span>
        <div data-qa="report-range-picker">
          <RangeDatePicker
            value={rangePickerValue}
            onUpdate={handleRangeUpdate}
            format={UI_DATE_FORMAT}
            validationState={rangeValid ? undefined : 'invalid'}
            errorMessage={rangeValid ? undefined : 'Дата начала позже даты окончания'}
          />
        </div>
      </div>
    </FilterBar>
  );

  const projectFilter = (
    <FilterBar>
      <div className={styles.filterField} data-qa="report-project-select">
        <span className={styles.filterLabel}>Проект</span>
        <Select
          value={[projectId === null ? '' : String(projectId)]}
          options={projectOptions}
          onUpdate={(value) => {
            const raw = value[0] ?? '';
            setProjectId(raw === '' ? null : Number(raw));
          }}
        />
      </div>
      <div className={styles.filterField} data-qa="report-department-select">
        <DepartmentSelect
          value={reportDepartmentId === null ? '' : String(reportDepartmentId)}
          onUpdate={(value) => setReportDepartmentId(value === '' ? null : Number(value))}
          placeholder="Все подразделения"
          qa="report-department-select-input"
        />
      </div>
      <div className={styles.filterField} data-qa="report-method-select">
        <span className={styles.filterLabel}>Метод учёта</span>
        <Select
          value={[method]}
          options={METHOD_OPTIONS}
          onUpdate={(value) => {
            const raw = value[0];
            if (raw === 'cash' || raw === 'accrual') setMethod(raw);
          }}
        />
      </div>
    </FilterBar>
  );

  const asOfFilter = (
    <FilterBar>
      <div className={styles.filterField}>
        <span className={styles.filterLabel}>Дата баланса</span>
        <div data-qa="report-asof-picker">
          <DatePicker value={asOfValue} onUpdate={handleAsOfUpdate} format={UI_DATE_FORMAT} />
        </div>
      </div>
    </FilterBar>
  );

  return (
    <div className={styles.page}>
      <PageHeader
        title="Отчёты"
        subtitle="Прибыли и убытки, движение денег и баланс — управленческая отчётность"
        actions={
          <Button view="outlined" onClick={() => setVatRetroOpen(true)} qa="report-vat-retro-open">
            Ретро-НДС
          </Button>
        }
      />

      <Tabs
        size="m"
        activeTab={activeTab}
        items={TAB_ITEMS}
        onSelectTab={handleSelectTab}
        className={styles.tabs}
        qa="reports-tabs"
      />

      {projectFilter}

      {activeTab === 'pnl' ? (
        <div className={styles.tabContent}>
          {periodFilter}
          <PnlSection from={range.from} to={range.to} projectId={projectId} />
        </div>
      ) : null}

      {activeTab === 'cash' ? (
        <div className={styles.tabContent}>
          {periodFilter}
          <CashFlowSection from={range.from} to={range.to} projectId={projectId} />
        </div>
      ) : null}

      {activeTab === 'balance' ? (
        <div className={styles.tabContent}>
          {asOfFilter}
          <BalanceSection asOf={asOf} projectId={projectId} />
        </div>
      ) : null}

      {activeTab === 'trial-balance' ? (
        <div className={styles.tabContent}>
          {periodFilter}
          <TrialBalanceSection from={range.from} to={range.to} projectId={projectId} />
        </div>
      ) : null}

      {activeTab === 'receivables' ? (
        <div className={styles.tabContent}>
          <ArApSection kind="receivable" projectId={projectId} />
        </div>
      ) : null}

      {activeTab === 'payables' ? (
        <div className={styles.tabContent}>
          <ArApSection kind="payable" projectId={projectId} />
        </div>
      ) : null}

      {activeTab === 'customers' ? (
        <div className={styles.tabContent}>
          {periodFilter}
          <CustomersSection from={range.from} to={range.to} projectId={projectId} />
        </div>
      ) : null}

      <VatRetroModal open={vatRetroOpen} onClose={() => setVatRetroOpen(false)} />
    </div>
  );
}
