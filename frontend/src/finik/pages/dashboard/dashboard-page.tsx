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

import { useMemo, type ReactNode } from 'react';
import { Button, Card, Label, Progress, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Chart } from '@gravity-ui/charts';
import type { ChartData } from '@gravity-ui/charts';
import { dateTime } from '@gravity-ui/date-utils';
import { ContentCard, EmptyState, ErrorState, PageHeader, ReportWarnings, SectionLoader } from '../../shared/ui';
import {
  asKopecks,
  formatKopecks,
  formatSignedKopecks,
  kopecksToRubles,
  type Kopecks,
} from '../../shared/lib/money';
import {
  API_DATE_FORMAT,
  UI_DATE_FORMAT,
  currentMonthRange,
  lastMonthsRanges,
  today,
} from '../../shared/lib/date';
import { navigate, navigateToArAp } from '../../app/router';
import { missingCurrencyRate } from '../../shared/api/http-client';
import {
  useArApQuery,
  useBalanceSheetQuery,
  useIncomeStatementQuery,
} from '../../features/reports/api/report-api';
import { useBudgetsQuery, useBudgetUsageQuery } from '../../features/budgets/api/budget-api';
import { useUpcomingTaxesQuery } from '../../features/tax/api/tax-api';
import {
  useDueSoonTasksQuery,
  useOverdueTasksQuery,
  useStaleTasksQuery,
} from '../../features/tasks/api/tasks-api';
import {
  useIncompleteDocumentsQuery,
  useStaleDraftsQuery,
} from '../../features/documents/api/documents-api';
import {
  useAllTransactionsQuery,
  useTransactionsQuery,
} from '../../features/transactions/api/transaction-api';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { useSectionGrant } from './use-section-grant';
import { ForecastSection } from './forecast-section';
import { AnomaliesSection } from './anomalies-section';
import { AssistantSection } from './assistant-section';
import { useMeQuery } from '../../features/auth/api/auth-api';
import {
  useLegalEntityConsolidatedQuery,
  useAllLegalEntitiesQuery,
} from '../../features/legal-entity/api/legal-entity-api';
import { useLegalEntityScopeStore } from '../../features/legal-entity/model/legal-entity-scope-store';
import { TAX_REGIME_LABELS } from '../../entities/legal-entity';
import { mergeReportWarnings, type ReportWarning } from '../../entities/report';
import { EMPTY_TRANSACTION_FILTERS } from '../../entities/transaction-filters';
import type { Budget } from '../../entities/budget';
import type { Transaction, TransactionType } from '../../entities/transaction';
import styles from './dashboard-page.module.css';

const MONTHS_COUNT = 6;
const RECENT_TRANSACTIONS_LIMIT = 10;
const INCOME_COLOR = '#2563eb'; // брендовый синий Finik
const EXPENSE_COLOR = '#ff3d64'; // красный палитры Gravity Charts

const TYPE_LABELS: Record<TransactionType, string> = {
  income: 'Доход',
  expense: 'Расход',
  transfer: 'Перевод',
};

const TYPE_LABEL_THEMES: Record<TransactionType, 'success' | 'danger' | 'info'> = {
  income: 'success',
  expense: 'danger',
  transfer: 'info',
};

/**
 * Локальное форматирование Y-m-d -> dd.MM.yyyy.
 * shared formatDateRu сейчас вызывает dateTime(value, format) позиционными аргументами,
 * из-за чего парсится «сейчас» — поэтому здесь корректный объектный вызов
 * dateTime({input, format}).
 */
function formatDateRu(value: string): string {
  const parsed = dateTime({ input: value, format: API_DATE_FORMAT });
  return parsed.isValid() ? parsed.format(UI_DATE_FORMAT) : value;
}

/* --- 1. Карточки-показатели текущего месяца --- */

type StatCardState =
  | { kind: 'loading' }
  | { kind: 'unavailable' }
  | { kind: 'ready'; value: string; tone?: 'success' | 'danger' };

function StatCard({ qa, title, state }: { qa: string; title: string; state: StatCardState }) {
  return (
    <Card view="raised" className={styles.statCard} qa={qa}>
      <Text variant="subheader-3" color="secondary">
        {title}
      </Text>
      {state.kind === 'loading' ? (
        <Text variant="body-2" color="secondary">
          Загрузка…
        </Text>
      ) : state.kind === 'unavailable' ? (
        <>
          <Text variant="subheader-3" className={styles.statValue}>
            —
          </Text>
          <Text variant="caption-1" color="secondary">
            Недоступно
          </Text>
        </>
      ) : (
        <Text
          variant="subheader-3"
          className={`${styles.statValue} ${
            state.tone === 'success'
              ? styles.statValueSuccess
              : state.tone === 'danger'
                ? styles.statValueDanger
                : ''
          }`}
        >
          {state.value}
        </Text>
      )}
    </Card>
  );
}

function toStatCardState(
  isLoading: boolean,
  isError: boolean,
  value: string | null,
  tone?: 'success' | 'danger',
): StatCardState {
  if (isLoading) return { kind: 'loading' };
  if (isError || value === null) return { kind: 'unavailable' };
  return { kind: 'ready', value, tone };
}

/** Доходы за текущий месяц (P&L). Запрос дублируется в трёх карточках — TanStack Query дедуплицирует его. */
function IncomeStatCard() {
  const reportsGrant = useSectionGrant('reports');
  const { from, to } = currentMonthRange();
  const query = useIncomeStatementQuery(from, to, reportsGrant);
  return (
    <StatCard
      qa="dashboard-stat-income"
      title="Доходы"
      state={toStatCardState(query.isLoading, query.isError, query.data ? formatKopecks(query.data.income) : null, 'success')}
    />
  );
}

/** Расходы за текущий месяц (P&L). */
function ExpenseStatCard() {
  const reportsGrant = useSectionGrant('reports');
  const { from, to } = currentMonthRange();
  const query = useIncomeStatementQuery(from, to, reportsGrant);
  return (
    <StatCard
      qa="dashboard-stat-expense"
      title="Расходы"
      state={toStatCardState(query.isLoading, query.isError, query.data ? formatKopecks(query.data.expense) : null, 'danger')}
    />
  );
}

/** Прибыль за текущий месяц (P&L): зелёная при >= 0, красная при < 0. */
function ProfitStatCard() {
  const reportsGrant = useSectionGrant('reports');
  const { from, to } = currentMonthRange();
  const query = useIncomeStatementQuery(from, to, reportsGrant);
  return (
    <StatCard
      qa="dashboard-stat-profit"
      title="Прибыль"
      state={toStatCardState(
        query.isLoading,
        query.isError,
        query.data ? formatKopecks(query.data.profit) : null,
        query.data ? (query.data.profit >= 0 ? 'success' : 'danger') : undefined,
      )}
    />
  );
}

/** Активы на сегодня (балансовый отчёт). */
function AssetsStatCard() {
  const reportsGrant = useSectionGrant('reports');
  const query = useBalanceSheetQuery(today(), reportsGrant);
  return (
    <StatCard
      qa="dashboard-stat-assets"
      title="Активы"
      state={toStatCardState(query.isLoading, query.isError, query.data ? formatKopecks(query.data.assets) : null, 'success')}
    />
  );
}

/* --- 2. Дебиторка и кредиторка --- */

/** Сводка задолженности на сегодня (видна только при доступе к отчётам). */
function ArApSection() {
  const reportsGrant = useAuthStore((s) => s.grants.reports);
  const enabled = reportsGrant === true;
  const asOf = today();
  const receivableQuery = useArApQuery('receivable', asOf, enabled);
  const payableQuery = useArApQuery('payable', asOf, enabled);

  // без доступа к отчётам блок не рендерим вовсе
  if (!enabled) return null;

  return (
    <ContentCard className={styles.sectionCard}>
      <div className={styles.sectionBody} data-qa="dashboard-arap">
        <div className={styles.sectionHeader}>
          <Text variant="subheader-3">Дебиторка и кредиторка</Text>
          <Text variant="caption-1" color="secondary">
            на {formatDateRu(asOf)}
          </Text>
        </div>
        <div className={styles.statGrid}>
          <div className={styles.arapCard}>
            <Text variant="caption-1" color="secondary">
              Дебиторка · нам должны
            </Text>
            <Text variant="subheader-3" className={styles.statValueSuccess}>
              {receivableQuery.isLoading ? 'Загрузка…' : receivableQuery.isError ? '—' : receivableQuery.data ? formatKopecks(receivableQuery.data.total) : '—'}
            </Text>
            <Button view="outlined" size="s" onClick={() => navigateToArAp('receivable')}>
              Отчёт по дебиторке
            </Button>
          </div>
          <div className={styles.arapCard}>
            <Text variant="caption-1" color="secondary">
              Кредиторка · мы должны
            </Text>
            <Text variant="subheader-3" className={styles.statValueDanger}>
              {payableQuery.isLoading ? 'Загрузка…' : payableQuery.isError ? '—' : payableQuery.data ? formatKopecks(payableQuery.data.total) : '—'}
            </Text>
            <Button view="outlined" size="s" onClick={() => navigateToArAp('payable')}>
              Отчёт по кредиторке
            </Button>
          </div>
        </div>
      </div>
    </ContentCard>
  );
}

/* --- 2.5. Консолидированная картина по юрлицам --- */

/**
 * Сводка группы компаний за текущий месяц (только при доступе к
 * consolidated-report — admin и accountant). Учитывает глобальный фильтр
 * «одно окно» (scope в навбаре): при выбранном юрлице таблица показывает
 * только его строку, при «всех» — разбивку по каждому юрлицу и режимам.
 */
function ConsolidatedSection() {
  const meQuery = useMeQuery(true);
  const roles = meQuery.data?.roles ?? [];
  const canViewConsolidated = roles.includes('admin') || roles.includes('accountant');
  const legalEntitiesGrant = useAuthStore((s) => s.grants['legal-entities']);
  const { from, to } = currentMonthRange();
  const legalEntityId = useLegalEntityScopeStore((s) => s.legalEntityId);
  const entitiesQuery = useAllLegalEntitiesQuery();
  const reportQuery = useLegalEntityConsolidatedQuery(from, to, legalEntityId, canViewConsolidated && legalEntitiesGrant === true);

  if (!canViewConsolidated || legalEntitiesGrant !== true) return null;

  const report = reportQuery.data;
  const hasMany = (entitiesQuery.data ?? []).length > 1;

  if (reportQuery.isLoading) {
    return (
      <ContentCard className={styles.sectionCard}>
        <SectionLoader />
      </ContentCard>
    );
  }

  if (reportQuery.isError || !report) {
    return (
      <ContentCard className={styles.sectionCard}>
        <ErrorState message={reportQuery.error?.message ?? 'Не удалось загрузить консолидированный отчёт'} onRetry={() => void reportQuery.refetch()} />
      </ContentCard>
    );
  }

  const entityRows = report.entities.map((entity) => ({
    ...entity,
    incomeStr: formatKopecks(entity.income),
    expenseStr: formatKopecks(entity.expense),
    profitStr: formatKopecks(entity.profit),
    netChangeStr: formatKopecks(entity.netChange),
    assetsStr: formatKopecks(entity.assets),
  }));

  const columns: TableColumnConfig<(typeof entityRows)[number]>[] = [
    { id: 'name', name: 'Юрлицо', template: (row) => <Text>{row.name}</Text> },
    { id: 'taxRegime', name: 'Режим', template: (row) => TAX_REGIME_LABELS[row.taxRegime] },
    { id: 'income', name: 'Доходы', align: 'end', template: (row) => <span className={styles.amountIncome}>{row.incomeStr}</span> },
    { id: 'expense', name: 'Расходы', align: 'end', template: (row) => <span className={styles.amountExpense}>{row.expenseStr}</span> },
    { id: 'profit', name: 'Прибыль', align: 'end', template: (row) => <span className={row.profit >= 0 ? styles.amountIncome : styles.amountExpense}>{row.profitStr}</span> },
    { id: 'netChange', name: 'ДДС', align: 'end', template: (row) => row.netChangeStr },
    { id: 'assets', name: 'Активы', align: 'end', template: (row) => row.assetsStr },
  ];

  return (
    <ContentCard className={styles.sectionCard}>
      <div className={styles.sectionBody} data-qa="dashboard-consolidated">
        <div className={styles.sectionHeader}>
          <Text variant="subheader-3">
            {legalEntityId === null ? 'Группа компаний: консолидировано' : `Юрлицо: ${entityRows[0]?.name ?? ''}`}
          </Text>
          <Text variant="caption-1" color="secondary">
            {formatDateRu(from)} – {formatDateRu(to)} · {report.baseCurrency}
          </Text>
        </div>
        {hasMany && legalEntityId === null ? (
          <div className={styles.statGrid}>
            {report.entities.map((entity) => (
              <div className={styles.arapCard} key={entity.legalEntityId} data-qa={`dashboard-consolidated-entity-${entity.legalEntityId}`}>
                <Text variant="caption-1" color="secondary">
                  {entity.name}
                </Text>
                <Text variant="subheader-3" className={styles.statValue}>
                  {formatKopecks(entity.profit)}
                </Text>
                <Text variant="caption-1" color="secondary">
                  прибыль
                </Text>
              </div>
            ))}
          </div>
        ) : null}
        {entityRows.length > 0 ? (
          <div className={styles.tableWrapper}>
            <Table columns={columns} data={entityRows} getRowId={(row) => String(row.legalEntityId)} width="max" qa="consolidated-table" />
          </div>
        ) : null}
        <div className={styles.statGrid}>
          <div className={styles.arapCard}>
            <Text variant="caption-1" color="secondary">
              Консолидированная прибыль
            </Text>
            <Text variant="subheader-3" className={report.totals.profit >= 0 ? styles.statValueSuccess : styles.statValueDanger}>
              {formatKopecks(report.totals.profit)}
            </Text>
          </div>
          <div className={styles.arapCard}>
            <Text variant="caption-1" color="secondary">
              Консолидированные активы
            </Text>
            <Text variant="subheader-3" className={styles.statValue}>
              {formatKopecks(report.totals.assets)}
            </Text>
          </div>
          <div className={styles.arapCard}>
            <Text variant="caption-1" color="secondary">
              ДДС группы
            </Text>
            <Text variant="subheader-3" className={styles.statValue}>
              {formatKopecks(report.totals.netChange)}
            </Text>
          </div>
        </div>
      </div>
    </ContentCard>
  );
}

/* --- 3. График «Доходы и расходы по месяцам» --- */

function MonthlyChartSection() {
  const transactionsGrant = useSectionGrant('transactions');
  // Агрегация считается по полному набору операций, поэтому все страницы подгружаются.
  const transactionsQuery = useAllTransactionsQuery(EMPTY_TRANSACTION_FILTERS, transactionsGrant);
  const months = useMemo(() => lastMonthsRanges(MONTHS_COUNT), []);

  // Единый запрос транзакций агрегируется на клиенте по месяцам (date.slice(0, 7)).
  const chartData = useMemo<ChartData | null>(() => {
    const all = transactionsQuery.data;
    if (!all) return null;

    const totals = new Map<string, { income: number; expense: number }>();
    for (const month of months) {
      totals.set(month.from.slice(0, 7), { income: 0, expense: 0 });
    }
    for (const transaction of all) {
      const entry = totals.get(transaction.date.slice(0, 7));
      if (!entry) continue;
      if (transaction.type === 'income') entry.income += transaction.amount;
      if (transaction.type === 'expense') entry.expense += transaction.amount;
    }

    const seriesData = (pick: (entry: { income: number; expense: number }) => number) =>
      months.map((month) => {
        const entry = totals.get(month.from.slice(0, 7));
        return { x: month.label, y: entry ? kopecksToRubles(pick(entry) as Kopecks) : 0 };
      });

    return {
      xAxis: { type: 'category', categories: months.map((month) => month.label) },
      legend: { enabled: true },
      series: {
        data: [
          { type: 'bar-x', name: 'Доходы', color: INCOME_COLOR, data: seriesData((entry) => entry.income) },
          { type: 'bar-x', name: 'Расходы', color: EXPENSE_COLOR, data: seriesData((entry) => entry.expense) },
        ],
      },
    };
  }, [transactionsQuery.data, months]);

  let content: ReactNode;
  if (transactionsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (transactionsQuery.isError) {
    content = (
      <ErrorState
        message={transactionsQuery.error.message}
        onRetry={() => void transactionsQuery.refetch()}
      />
    );
  } else if (!chartData) {
    content = <SectionLoader />;
  } else {
    content = (
      <div className={styles.chartContainer} data-qa="dashboard-chart">
        <Chart data={chartData} lang="ru" />
      </div>
    );
  }

  // без доступа к операциям блок не рендерим вовсе
  if (!transactionsGrant) return null;

  return (
    <ContentCard className={styles.sectionCard}>
      <div className={styles.sectionBody}>
        <Text variant="subheader-3">Доходы и расходы по месяцам</Text>
        {content}
      </div>
    </ContentCard>
  );
}

/* --- 3. Последние транзакции --- */

function AmountCell({ transaction }: { transaction: Transaction }) {
  const className =
    transaction.type === 'income'
      ? styles.amountIncome
      : transaction.type === 'expense'
        ? styles.amountExpense
        : styles.amountTransfer;
  return (
    <span className={className}>{formatSignedKopecks(transaction.amount, transaction.type)}</span>
  );
}

function RecentTransactionsSection() {
  const transactionsGrant = useSectionGrant('transactions');
  // Бэкенд сортирует операции по дате убывающе — достаточно первой страницы.
  const transactionsQuery = useTransactionsQuery(
    {
      ...EMPTY_TRANSACTION_FILTERS,
      perPage: RECENT_TRANSACTIONS_LIMIT,
    },
    transactionsGrant,
  );

  const recent = transactionsQuery.data?.items ?? null;

  // В uikit 7.49 колонка задаётся через TableColumnConfig: id/name/template/align (поля accessor нет).
  const columns: TableColumnConfig<Transaction>[] = [
    {
      id: 'date',
      name: 'Дата',
      template: (transaction) => formatDateRu(transaction.date),
    },
    {
      id: 'type',
      name: 'Тип',
      template: (transaction) => (
        <Label size="xs"
          theme={TYPE_LABEL_THEMES[transaction.type]}
          qa={`dashboard-transaction-type-${transaction.id}`}>{TYPE_LABELS[transaction.type]}</Label>
      ),
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (transaction) => <AmountCell transaction={transaction} />,
    },
    {
      id: 'category',
      name: 'Категория',
      template: (transaction) => transaction.categoryName ?? 'Без категории',
    },
    {
      id: 'counterparty',
      name: 'Контрагент',
      template: (transaction) => transaction.counterpartyName ?? '—',
    },
  ];

  let content: ReactNode;
  if (transactionsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (transactionsQuery.isError) {
    content = (
      <ErrorState
        message={transactionsQuery.error.message}
        onRetry={() => void transactionsQuery.refetch()}
      />
    );
  } else if (!recent) {
    content = <SectionLoader />;
  } else if (recent.length === 0) {
    content = (
      <EmptyState
        title="Транзакций пока нет"
        description="Создайте первую операцию на странице «Транзакции»"
      />
    );
  } else {
    content = (
      <div className={styles.tableWrapper}>
        <Table columns={columns} data={recent} qa="dashboard-recent-transactions-table" width="max" />
      </div>
    );
  }

  // без доступа к операциям блок не рендерим вовсе
  if (!transactionsGrant) return null;

  return (
    <ContentCard className={styles.sectionCard}>
      <div className={styles.sectionBody} data-qa="dashboard-recent-transactions">
        <div className={styles.sectionHeader}>
          <Text variant="subheader-3">Последние транзакции</Text>
          <Button view="outlined" size="s" onClick={() => navigate('transactions')}>
            Все транзакции
          </Button>
        </div>
        {content}
      </div>
    </ContentCard>
  );
}

/* --- 4. Бюджеты --- */

function BudgetCard({ budget }: { budget: Budget }) {
  const usageQuery = useBudgetUsageQuery(budget.id);
  const usage = usageQuery.data;
  const exceeded = usage?.thresholdExceeded ?? false;

  return (
    <Card
      view="raised"
      className={`${styles.budgetCard} ${exceeded ? styles.budgetCardExceeded : ''}`}
      qa={`dashboard-budget-${budget.id}`}
    >
      <Text variant="subheader-2" ellipsis>
        {budget.categoryName ?? 'Все расходы'}
      </Text>
      <Text variant="caption-1" color="secondary">
        {formatDateRu(budget.periodStart)} — {formatDateRu(budget.periodEnd)}
      </Text>
      {usageQuery.isLoading ? (
        <Text variant="body-1" color="secondary">
          Загрузка…
        </Text>
      ) : usageQuery.isError || !usage ? (
        <Text variant="body-1" color="secondary">
          Недоступно
        </Text>
      ) : (
        <>
          <Progress
            value={Math.min(100, Math.max(0, usage.percent))}
            theme={exceeded ? 'danger' : 'default'}
            size="s"
            qa={`dashboard-budget-progress-${budget.id}`}
          />
          <Text variant="caption-1" color="secondary">
            {formatKopecks(usage.spent)} из {formatKopecks(usage.limit)} · {usage.percent}%
          </Text>
        </>
      )}
    </Card>
  );
}

function BudgetsSection() {
  const budgetsGrant = useSectionGrant('budgets');
  const budgetsQuery = useBudgetsQuery(undefined, budgetsGrant);

  // Блок самодостаточен: без бюджетов или при ошибке списка страница не ломается.
  if (budgetsQuery.isSuccess && (!budgetsQuery.data || budgetsQuery.data.items.length === 0)) {
    return null;
  }

  let content: ReactNode;
  if (budgetsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (budgetsQuery.isError) {
    content = (
      <ErrorState message={budgetsQuery.error.message} onRetry={() => void budgetsQuery.refetch()} />
    );
  } else if (budgetsQuery.data) {
    content = (
      <div className={styles.budgetRow}>
        {budgetsQuery.data.items.map((budget) => (
          <BudgetCard key={budget.id} budget={budget} />
        ))}
      </div>
    );
  } else {
    content = null;
  }

  // без доступа к бюджетам блок не рендерим вовсе
  if (!budgetsGrant) return null;

  return (
    <ContentCard className={styles.sectionCard}>
      <div className={styles.sectionBody} data-qa="dashboard-budgets">
        <Text variant="subheader-3">Бюджеты</Text>
        {content}
      </div>
    </ContentCard>
  );
}

/* --- Контроль сроков: задачи, налоги, документы --- */

function widgetCount(isLoading: boolean, isError: boolean, total: number | undefined): string {
  if (isLoading) return '…';
  if (isError || total === undefined) return '—';
  return String(total);
}

function OperationsWidgetsSection() {
  const tasksGrant = useSectionGrant('tasks');
  const taxGrant = useSectionGrant('tax');
  const documentsGrant = useSectionGrant('documents');

  const overdueTasks = useOverdueTasksQuery(tasksGrant);
  const staleTasks = useStaleTasksQuery(tasksGrant);
  const dueSoonTasks = useDueSoonTasksQuery(tasksGrant);
  const upcomingTaxes = useUpcomingTaxesQuery(taxGrant);
  const incompleteDocuments = useIncompleteDocumentsQuery(documentsGrant);
  const staleDrafts = useStaleDraftsQuery(documentsGrant);

  if (!tasksGrant && !taxGrant && !documentsGrant) return null;

  const nextTax = upcomingTaxes.data?.obligations[0] ?? null;

  return (
    <ContentCard className={styles.sectionCard}>
      <div className={styles.sectionBody} data-qa="dashboard-operations">
        <div className={styles.sectionHeader}>
          <Text variant="subheader-3">Контроль сроков</Text>
          <Text variant="caption-1" color="secondary">
            требует внимания сейчас
          </Text>
        </div>
        <div className={styles.widgetGrid}>
          {tasksGrant ? (
            <div className={styles.widgetCard} data-qa="dashboard-overdue-tasks">
              <Text variant="caption-1" color="secondary">Просроченные задачи</Text>
              <Text variant="subheader-3" className={styles.statValueDanger}>
                {widgetCount(overdueTasks.isLoading, overdueTasks.isError, overdueTasks.data?.total)}
              </Text>
              <Text variant="caption-1" color="secondary">
                Без движения: {widgetCount(staleTasks.isLoading, staleTasks.isError, staleTasks.data?.total)}
                {' · '}скоро срок: {widgetCount(dueSoonTasks.isLoading, dueSoonTasks.isError, dueSoonTasks.data?.total)}
              </Text>
              <Button view="outlined" size="s" onClick={() => navigate('tasks')}>Открыть задачи</Button>
            </div>
          ) : null}

          {taxGrant ? (
            <div className={styles.widgetCard} data-qa="dashboard-upcoming-taxes">
              <Text variant="caption-1" color="secondary">Ближайшие налоги (30 дней)</Text>
              <Text variant="subheader-3" className={styles.statValue}>
                {widgetCount(upcomingTaxes.isLoading, upcomingTaxes.isError, upcomingTaxes.data?.obligations.length)}
              </Text>
              <Text variant="caption-1" color="secondary">
                {nextTax
                  ? `${formatDateRu(nextTax.dueDate)}${nextTax.amount === null ? '' : ` · ${formatKopecks(asKopecks(nextTax.amount))}`}`
                  : 'Нет обязательств в горизонте 30 дней'}
              </Text>
              <Button view="outlined" size="s" onClick={() => navigate('tax')}>Налоговый календарь</Button>
            </div>
          ) : null}

          {documentsGrant ? (
            <>
              <div className={styles.widgetCard} data-qa="dashboard-incomplete-documents">
                <Text variant="caption-1" color="secondary">Некомплектные документы</Text>
                <Text variant="subheader-3" className={styles.statValueDanger}>
                  {widgetCount(incompleteDocuments.isLoading, incompleteDocuments.isError, incompleteDocuments.data?.total)}
                </Text>
                <Text variant="caption-1" color="secondary">Не хватает обязательных полей или вложений</Text>
                <Button view="outlined" size="s" onClick={() => navigate('documents')}>Открыть реестр</Button>
              </div>
              <div className={styles.widgetCard} data-qa="dashboard-stale-drafts">
                <Text variant="caption-1" color="secondary">Черновики без движения</Text>
                <Text variant="subheader-3" className={styles.statValue}>
                  {widgetCount(staleDrafts.isLoading, staleDrafts.isError, staleDrafts.data?.total)}
                </Text>
                <Text variant="caption-1" color="secondary">Черновики старше 7 дней</Text>
                <Button view="outlined" size="s" onClick={() => navigate('documents')}>Открыть реестр</Button>
              </div>
            </>
          ) : null}
        </div>
      </div>
    </ContentCard>
  );
}

/* --- Страница --- */

/** Dashboard: месячные показатели, график доходов/расходов, последние транзакции, бюджеты. */
/**
 * Непересчитанные суммы в показателях: отчёт всегда считается по доступным
 * курсам, но если курса нет, цифры занижены — предупреждение обязано быть видно.
 * Показываем объединённый список из P&L и балансового отчёта; сами запросы уже
 * выполняются карточками, дополнительных обращений к API нет (TanStack Query
 * дедуплицирует по ключу). Ветка с ошибкой оставлена как страховка на случай,
 * если бэкенд ответит 422 (например, конвертация в переводе).
 */
function MissingRateNotice() {
  const reportsGrant = useSectionGrant('reports');
  const { from, to } = currentMonthRange();
  const pnl = useIncomeStatementQuery(from, to, reportsGrant);
  const assets = useBalanceSheetQuery(today(), reportsGrant);
  const warnings = useMemo(
    () => mergeReportWarnings(pnl.data?.warnings ?? [], assets.data?.warnings ?? []),
    [pnl.data?.warnings, assets.data?.warnings],
  );

  // Страховка на случай, если бэкенд всё же ответил ошибкой о курсе
  // (например, отчёт перевода), — тогда список строим из error_data.
  const rate = missingCurrencyRate(pnl.error) ?? missingCurrencyRate(assets.error);

  if (warnings.length > 0) {
    return <ReportWarnings warnings={warnings} qa="dashboard-missing-rate" />;
  }

  if (!rate) return null;

  return (
    <div className={styles.rateNotice} data-qa="dashboard-missing-rate">
      <Text variant="body-2" className={styles.rateNoticeText}>
        Показатели в базовой валюте недоступны: нет курса {rate.from} → {rate.to} на{' '}
        {formatDateRu(rate.date)}. Добавьте курс валюты в разделе «Настройки → Валюты».
      </Text>
      <Button view="outlined-info" size="s" onClick={() => navigate('settings')} qa="dashboard-missing-rate-fix">
        Перейти к валютам
      </Button>
    </div>
  );
}

export function DashboardPage() {
  // Показатели месяца строятся по P&L и балансовому отчёту: без доступа к отчётам
  // блок целиком скрывается (иначе карточки показывали бы «Недоступно»).
  const reportsGrant = useSectionGrant('reports');

  return (
    <div className={styles.page}>
      <PageHeader title="Дашборд" subtitle="Сводка за текущий месяц" />
      {reportsGrant && (
        <>
          <MissingRateNotice />
          <div className={styles.statGrid}>
            <IncomeStatCard />
            <ExpenseStatCard />
            <ProfitStatCard />
            <AssetsStatCard />
          </div>
        </>
      )}
      <ArApSection />
      <ForecastSection />
      <AnomaliesSection />
      <ConsolidatedSection />
      <MonthlyChartSection />
      <OperationsWidgetsSection />
      <BudgetsSection />
      <RecentTransactionsSection />
      <AssistantSection />
    </div>
  );
}
