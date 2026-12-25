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

import { useMemo, useState } from 'react';
import {
  Alert,
  Button,
  Card,
  Disclosure,
  Flex,
  Label,
  Progress,
  SegmentedRadioGroup,
  Table,
  Text,
} from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import dynamic from 'next/dynamic';
import type { ChartData } from '@gravity-ui/charts';
import { dateTime } from '@gravity-ui/date-utils';
import { EmptyRow, KpiCard, CardLink, ControlCard, SectionHeader } from '../../shared/ui/dashboard';
import { ErrorState, PageHeader, ReportWarnings, SectionLoader } from '../../shared/ui';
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
  currentQuarterRange,
  currentYearRange,
  lastMonthsRanges,
  today,
} from '../../shared/lib/date';
import { isInteractiveRowClick } from '../../shared/lib/table';
import { navigate, navigateToArAp, navigateToTransaction } from '../../app/router';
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
import { useEmployeeCalendarQuery } from '../../features/employee/api/employee-calendar-api';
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
import { useLegalEntityConsolidatedQuery } from '../../features/legal-entity/api/legal-entity-api';
import { useLegalEntityScopeStore } from '../../features/legal-entity/model/legal-entity-scope-store';
import { TAX_REGIME_LABELS, type ConsolidatedEntityRow } from '../../entities/legal-entity';
import { mergeReportWarnings, reportWarningMessage } from '../../entities/report';
import { EMPTY_TRANSACTION_FILTERS } from '../../entities/transaction-filters';
import type { Budget } from '../../entities/budget';
import type { Transaction, TransactionType } from '../../entities/transaction';
import styles from './dashboard-page.module.css';

const Chart = dynamic(
  () => import('@gravity-ui/charts').then((module) => module.Chart),
  {
    ssr: false,
    loading: () => <SectionLoader label="Загрузка графика" />,
  },
);

const MONTHS_COUNT = 6;
const RECENT_TRANSACTIONS_LIMIT = 8;
const INCOME_COLOR = '#2563eb';
const EXPENSE_COLOR = '#ff3d64';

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

type Period = 'month' | 'quarter' | 'year';

const PERIOD_CAPTIONS: Record<Period, string> = {
  month: 'за текущий месяц',
  quarter: 'за квартал',
  year: 'за год',
};

function formatDateRu(value: string): string {
  const parsed = dateTime({ input: value, format: API_DATE_FORMAT });
  return parsed.isValid() ? parsed.format(UI_DATE_FORMAT) : value;
}

function formatPeriodLabel(value: string): string {
  const parsed = dateTime({ input: value, format: API_DATE_FORMAT });
  return parsed.isValid() ? parsed.format('MMM YYYY') : value;
}

function clampPercent(value: number): number {
  return Math.min(100, Math.max(0, value));
}

function joinClassNames(...values: Array<string | false | null | undefined>): string {
  return values.filter(Boolean).join(' ');
}

function widgetCount(isLoading: boolean, isError: boolean, total: number | undefined): string {
  if (isLoading) return '…';
  if (isError || total === undefined) return '—';
  return String(total);
}

function isZeroCount(isLoading: boolean, isError: boolean, total: number | undefined): boolean {
  return !isLoading && !isError && total === 0;
}

/* --- Ярус 1. Главная карточка прибыли --- */

function ProfitCard({
  period,
  onPeriodChange,
  from,
  to,
}: {
  period: Period;
  onPeriodChange: (period: Period) => void;
  from: string;
  to: string;
}) {
  const query = useIncomeStatementQuery(from, to, true);
  const value = query.data ? formatKopecks(query.data.profit) : null;
  const tone = query.data && query.data.profit < 0 ? styles.valueDanger : styles.valueSuccess;

  return (
    <Card
      view="outlined"
      className={joinClassNames(styles.card, styles.profitCard)}
      qa="dashboard-profit-card"
    >
      <Flex direction="column" justifyContent="space-between" gap="3" className={styles.cardFill}>
        <Flex alignItems="flex-start" justifyContent="space-between" gap="3" wrap>
          <Flex direction="column" gap="1" className={styles.profitHeading}>
            <Text as="h2" variant="subheader-2">
              Прибыль за период
            </Text>
            <Text variant="caption-1" color="secondary">
              {PERIOD_CAPTIONS[period]}
            </Text>
          </Flex>
          <SegmentedRadioGroup
            size="s"
            value={period}
            onUpdate={(next) => onPeriodChange(next as Period)}
            qa="dashboard-profit-period"
            aria-label="Период отображения прибыли"
          >
            <SegmentedRadioGroup.Option value="month">Месяц</SegmentedRadioGroup.Option>
            <SegmentedRadioGroup.Option value="quarter">Квартал</SegmentedRadioGroup.Option>
            <SegmentedRadioGroup.Option value="year">Год</SegmentedRadioGroup.Option>
          </SegmentedRadioGroup>
        </Flex>

        <div className={styles.profitValueSlot}>
          {query.isLoading ? (
            <Text variant="body-2" color="secondary">
              Загрузка…
            </Text>
          ) : query.isError || !value ? (
            <Flex direction="column" gap="1">
              <Text variant="header-1" className={styles.valueMuted}>
                —
              </Text>
              <Text variant="caption-2" color="secondary">
                Недоступно
              </Text>
            </Flex>
          ) : (
            <Text
              variant="header-2"
              className={joinClassNames(styles.heroValue, tone)}
              qa="dashboard-stat-profit"
            >
              {value}
            </Text>
          )}
        </div>
      </Flex>
    </Card>
  );
}

/* --- Ярус 1. KPI --- */

function IncomeKpiCard({
  from,
  to,
  caption,
}: {
  from: string;
  to: string;
  caption: string;
}) {
  const query = useIncomeStatementQuery(from, to, true);
  const value = query.data ? formatKopecks(query.data.income) : null;

  return (
    <KpiCard
      qa="dashboard-kpi-income"
      valueQa="dashboard-stat-income"
      title="Доходы"
      value={value ?? '—'}
      caption={caption}
      tone="success"
      loading={query.isLoading}
      unavailable={query.isError || !value}
    />
  );
}

function ExpenseKpiCard({
  from,
  to,
  caption,
}: {
  from: string;
  to: string;
  caption: string;
}) {
  const query = useIncomeStatementQuery(from, to, true);
  const value = query.data ? formatKopecks(query.data.expense) : null;

  return (
    <KpiCard
      qa="dashboard-kpi-expense"
      valueQa="dashboard-stat-expense"
      title="Расходы"
      value={value ?? '—'}
      caption={caption}
      tone="danger"
      loading={query.isLoading}
      unavailable={query.isError || !value}
    />
  );
}

function AssetsKpiCard() {
  const query = useBalanceSheetQuery(today(), true);
  const value = query.data ? formatKopecks(query.data.assets) : null;

  return (
    <KpiCard
      qa="dashboard-kpi-assets"
      valueQa="dashboard-stat-assets"
      title="Активы"
      value={value ?? '—'}
      caption="на сегодня"
      tone="success"
      loading={query.isLoading}
      unavailable={query.isError || !value}
    />
  );
}

/* --- Ярус 1. Баннер методологии --- */

function MethodologyWarning({ from, to }: { from: string; to: string }) {
  const pnl = useIncomeStatementQuery(from, to, true);
  const balance = useBalanceSheetQuery(today(), true);
  const warnings = useMemo(
    () => mergeReportWarnings(pnl.data?.warnings ?? [], balance.data?.warnings ?? []),
    [pnl.data?.warnings, balance.data?.warnings],
  );
  const methodologyWarnings = warnings.filter((warning) => reportWarningMessage(warning) !== null);

  if (methodologyWarnings.length === 0) return null;

  return (
    <Alert
      theme="warning"
      size="s"
      view="outlined"
      qa="dashboard-method-warning"
      message={
        <Flex direction="column" gap="1">
          {methodologyWarnings.map((warning) => {
            const message = reportWarningMessage(warning);
            if (!message) return null;
            return (
              <div key={`${warning.code}-${warning.currency}-${warning.date}`} data-qa="report-warning-item">
                <Text variant="body-1">{message}</Text>
              </div>
            );
          })}
        </Flex>
      }
    />
  );
}

/* --- Ярус 2. Дебиторка / кредиторка --- */

function ArApSection({ className }: { className?: string }) {
  const enabled = useAuthStore((state) => state.grants.reports) === true;
  const asOf = today();
  const receivable = useArApQuery('receivable', asOf, enabled);
  const payable = useArApQuery('payable', asOf, enabled);

  if (!enabled) return null;

  return (
    <Card
      view="outlined"
      className={joinClassNames(styles.card, className)}
      qa="dashboard-ar-ap"
    >
      <Flex
        direction="column"
        justifyContent="space-between"
        gap="3"
        className={styles.cardFill}
        qa="dashboard-arap"
      >
        <SectionHeader title="Дебиторка и кредиторка" caption={`на ${formatDateRu(asOf)}`} />
        <div className={styles.splitGrid}>
          <Flex direction="column" justifyContent="space-between" gap="2" className={styles.splitHalf}>
            <Text variant="caption-1" color="secondary">
              Нам должны
            </Text>
            <Text variant="header-1" className={styles.valueSuccess}>
              {receivable.isLoading ? 'Загрузка…' : receivable.isError || !receivable.data
                ? '—'
                : formatKopecks(receivable.data.total)}
            </Text>
            <Text variant="caption-1" color="secondary">
              Дебиторская задолженность
            </Text>
            <CardLink block onClick={() => navigateToArAp('receivable')}>
              Отчёт по дебиторке
            </CardLink>
          </Flex>
          <Flex direction="column" justifyContent="space-between" gap="2" className={styles.splitHalf}>
            <Text variant="caption-1" color="secondary">
              Мы должны
            </Text>
            <Text variant="header-1" className={styles.valueDanger}>
              {payable.isLoading ? 'Загрузка…' : payable.isError || !payable.data
                ? '—'
                : formatKopecks(payable.data.total)}
            </Text>
            <Text variant="caption-1" color="secondary">
              Кредиторская задолженность
            </Text>
            <CardLink block onClick={() => navigateToArAp('payable')}>
              Отчёт по кредиторке
            </CardLink>
          </Flex>
        </div>
      </Flex>
    </Card>
  );
}

/* --- Ярус 3. Консолидированный отчёт --- */

function ConsolidatedSection({ className }: { className?: string }) {
  const meQuery = useMeQuery(true);
  const roles = meQuery.data?.roles ?? [];
  const canViewConsolidated = roles.includes('admin') || roles.includes('accountant');
  const legalEntitiesGrant = useAuthStore((state) => state.grants['legal-entities']);
  const { from, to } = currentMonthRange();
  const legalEntityId = useLegalEntityScopeStore((state) => state.legalEntityId);
  const reportQuery = useLegalEntityConsolidatedQuery(
    from,
    to,
    legalEntityId,
    canViewConsolidated && legalEntitiesGrant === true,
  );

  if (!canViewConsolidated || legalEntitiesGrant !== true) return null;

  if (reportQuery.isLoading) {
    return (
      <Card view="outlined" className={joinClassNames(styles.card, className)} qa="dashboard-consolidated">
        <SectionLoader />
      </Card>
    );
  }

  if (reportQuery.isError || !reportQuery.data) {
    return (
      <Card view="outlined" className={joinClassNames(styles.card, className)} qa="dashboard-consolidated">
        <ErrorState
          message={reportQuery.error?.message ?? 'Не удалось загрузить консолидированный отчёт'}
          onRetry={() => {
            void reportQuery.refetch();
          }}
        />
      </Card>
    );
  }

  const report = reportQuery.data;
  const entityRows = report.entities;
  const title = legalEntityId === null
    ? 'Группа компаний: консолидировано'
    : `Юрлицо: ${entityRows[0]?.name ?? ''}`;

  const columns: TableColumnConfig<ConsolidatedEntityRow>[] = [
    {
      id: 'name',
      name: 'Юрлицо',
      template: (row) => (
        <span data-qa={`dashboard-consolidated-entity-${row.legalEntityId}`}>
          <Text variant="body-1">{row.name}</Text>
        </span>
      ),
    },
    {
      id: 'taxRegime',
      name: 'Режим',
      template: (row) => <Text variant="body-1">{TAX_REGIME_LABELS[row.taxRegime]}</Text>,
    },
    {
      id: 'income',
      name: 'Доходы',
      align: 'end',
      template: (row) => <span className={styles.amountIncome}>{formatKopecks(row.income)}</span>,
    },
    {
      id: 'expense',
      name: 'Расходы',
      align: 'end',
      template: (row) => <span className={styles.amountExpense}>{formatKopecks(row.expense)}</span>,
    },
    {
      id: 'profit',
      name: 'Прибыль',
      align: 'end',
      template: (row) => (
        <span className={row.profit >= 0 ? styles.amountIncome : styles.amountExpense}>
          {formatKopecks(row.profit)}
        </span>
      ),
    },
    {
      id: 'netChange',
      name: 'ДДС',
      align: 'end',
      template: (row) => <span className={styles.amountTransfer}>{formatKopecks(row.netChange)}</span>,
    },
    {
      id: 'assets',
      name: 'Активы',
      align: 'end',
      template: (row) => <span className={styles.amountTransfer}>{formatKopecks(row.assets)}</span>,
    },
  ];

  return (
    <Card
      view="outlined"
      className={joinClassNames(styles.card, className)}
      qa="dashboard-consolidated"
    >
      <Flex direction="column" gap="4" className={styles.cardFill}>
        <SectionHeader
          title={title}
          caption={`${formatDateRu(from)} – ${formatDateRu(to)} · ${report.baseCurrency}`}
        />

        <div className={styles.totalsRow}>
          <div className={styles.totalItem}>
            <Text variant="caption-1" color="secondary">
              Консолидированная прибыль
            </Text>
            <Text
              variant="header-1"
              className={report.totals.profit >= 0 ? styles.valueSuccess : styles.valueDanger}
            >
              {formatKopecks(report.totals.profit)}
            </Text>
          </div>
          <div className={styles.totalItem}>
            <Text variant="caption-1" color="secondary">
              Консолидированные активы
            </Text>
            <Text variant="header-1">{formatKopecks(report.totals.assets)}</Text>
          </div>
          <div className={styles.totalItem}>
            <Text variant="caption-1" color="secondary">
              ДДС группы
            </Text>
            <Text variant="header-1">{formatKopecks(report.totals.netChange)}</Text>
          </div>
        </div>

        {entityRows.length > 0 ? (
          <Disclosure
            size="m"
            qa="dashboard-consolidated-disclosure"
            summary={<Text variant="body-1">Показать юрлица ({entityRows.length})</Text>}
          >
            <div className={styles.tableWrapper}>
              <Table
                columns={columns}
                data={entityRows}
                getRowId={(row) => String(row.legalEntityId)}
                width="max"
                qa="consolidated-table"
              />
            </div>
          </Disclosure>
        ) : null}
      </Flex>
    </Card>
  );
}

/* --- Ярус 3. График --- */

function MonthlyChartSection({ className }: { className?: string }) {
  const transactionsGrant = useSectionGrant('transactions');
  const allTransactionsQuery = useAllTransactionsQuery(EMPTY_TRANSACTION_FILTERS, transactionsGrant);
  const months = useMemo(() => lastMonthsRanges(MONTHS_COUNT), []);
  const chartData = useMemo<ChartData | null>(() => {
    if (!allTransactionsQuery.data) return null;

    const totals = new Map<string, { income: Kopecks; expense: Kopecks }>();
    for (const month of months) {
      totals.set(month.from.slice(0, 7), { income: 0 as Kopecks, expense: 0 as Kopecks });
    }

    for (const transaction of allTransactionsQuery.data ?? []) {
      const key = transaction.date.slice(0, 7);
      const entry = totals.get(key);
      if (!entry) continue;
      if (transaction.type === 'income') entry.income = (entry.income + transaction.amount) as Kopecks;
      if (transaction.type === 'expense') entry.expense = (entry.expense + transaction.amount) as Kopecks;
    }

    return {
      xAxis: { type: 'category', categories: months.map((month) => month.label) },
      legend: { enabled: false },
      series: {
        data: [
          {
            type: 'bar-x',
            name: 'Доходы',
            color: INCOME_COLOR,
            data: months.map((month) => {
              const entry = totals.get(month.from.slice(0, 7));
              return { x: month.label, y: kopecksToRubles(entry ? entry.income : (0 as Kopecks)) };
            }),
          },
          {
            type: 'bar-x',
            name: 'Расходы',
            color: EXPENSE_COLOR,
            data: months.map((month) => {
              const entry = totals.get(month.from.slice(0, 7));
              return { x: month.label, y: kopecksToRubles(entry ? entry.expense : (0 as Kopecks)) };
            }),
          },
        ],
        options: {
          'bar-x': {
            barMaxWidth: 28,
            borderRadius: 4,
          },
        },
      },
    };
  }, [allTransactionsQuery.data, months]);

  if (!transactionsGrant) return null;

  return (
    <Card
      view="outlined"
      className={joinClassNames(styles.card, className)}
      qa="dashboard-cashflow-chart"
    >
      <Flex direction="column" gap="3" className={styles.cardFill}>
        <SectionHeader
          title="Доходы и расходы по месяцам"
          caption={`последние ${MONTHS_COUNT} месяцев`}
          action={
            <Flex gap="2" alignItems="center">
              <Label theme="info" size="s">
                Доходы
              </Label>
              <Label theme="danger" size="s">
                Расходы
              </Label>
            </Flex>
          }
        />
        {allTransactionsQuery.isLoading ? (
          <SectionLoader />
        ) : allTransactionsQuery.isError ? (
          <ErrorState
            message={allTransactionsQuery.error?.message}
            onRetry={() => {
              void allTransactionsQuery.refetch();
            }}
          />
        ) : !chartData ? (
          <SectionLoader />
        ) : (
          <div className={styles.chartContainer} data-qa="dashboard-chart">
            <Chart data={chartData} lang="ru" />
          </div>
        )}
      </Flex>
    </Card>
  );
}

/* --- Ярус 3. Бюджеты --- */

type BudgetGroup = { name: string; items: Budget[] };

function BudgetLine({ budget }: { budget: Budget }) {
  const usageQuery = useBudgetUsageQuery(budget.id);
  const usage = usageQuery.data;
  const exceeded = usage?.thresholdExceeded ?? false;

  return (
    <div className={styles.budgetLine} data-qa={`dashboard-budget-${budget.id}`}>
      <Flex alignItems="center" justifyContent="space-between" gap="2">
        <Text variant="body-1" ellipsis>
          {budget.categoryName ?? 'Все расходы'}
        </Text>
        <Label size="xs" theme={exceeded ? 'danger' : 'normal'}>
          {formatPeriodLabel(budget.periodStart)}
        </Label>
      </Flex>
      {usageQuery.isLoading ? (
        <Text variant="caption-1" color="secondary">
          Загрузка…
        </Text>
      ) : usageQuery.isError || !usage ? (
        <Text variant="caption-1" color="secondary">
          Недоступно
        </Text>
      ) : (
        <Flex direction="column" gap="1">
          <Progress
            value={clampPercent(usage.percent)}
            theme={exceeded ? 'danger' : 'default'}
            size="s"
            className={styles.budgetProgress}
            qa={`dashboard-budget-progress-${budget.id}`}
          />
          <Text variant="caption-1" color="secondary">
            {formatKopecks(usage.spent)} из {formatKopecks(usage.limit)} · {usage.percent}%
          </Text>
        </Flex>
      )}
    </div>
  );
}

function BudgetsSection({ className }: { className?: string }) {
  const budgetsGrant = useSectionGrant('budgets');
  const query = useBudgetsQuery(undefined, budgetsGrant);

  const groups = useMemo<BudgetGroup[]>(() => {
    const grouped = new Map<string, Budget[]>();
    for (const budget of query.data?.items ?? []) {
      const name = budget.categoryName ?? 'Все расходы';
      const list = grouped.get(name) ?? [];
      list.push(budget);
      grouped.set(name, list);
    }
    return Array.from(grouped.entries()).map(([name, items]) => ({
      name,
      items: [...items].sort((left, right) => left.periodStart.localeCompare(right.periodStart)),
    }));
  }, [query.data?.items]);

  if (!budgetsGrant) return null;

  if (query.isLoading) {
    return (
      <Card view="outlined" className={joinClassNames(styles.card, className)} qa="dashboard-budgets">
        <SectionLoader />
      </Card>
    );
  }

  if (query.isError) {
    return (
      <Card view="outlined" className={joinClassNames(styles.card, className)} qa="dashboard-budgets">
        <ErrorState
          message={query.error?.message}
          onRetry={() => {
            void query.refetch();
          }}
        />
      </Card>
    );
  }

  if (!query.data || groups.length === 0) return null;

  const visibleGroups = groups.slice(0, 5);

  return (
    <Card view="outlined" className={joinClassNames(styles.card, className)} qa="dashboard-budgets">
      <Flex direction="column" gap="3" className={styles.cardFill}>
        <SectionHeader
          title="Бюджеты"
          caption={groups.length > visibleGroups.length
            ? `Показаны ${visibleGroups.length} из ${groups.length}`
            : undefined}
        />
        <div className={styles.budgetList}>
          {visibleGroups.map((group) => {
            const [primary, ...rest] = group.items;
            return (
              <div key={group.name} className={styles.budgetGroup}>
                <BudgetLine budget={primary} />
                {rest.length > 0 ? (
                  <Disclosure
                    size="m"
                    summary={
                      <Text variant="caption-1" color="secondary">
                        Ещё периоды ({rest.length})
                      </Text>
                    }
                  >
                    <Flex direction="column" gap="2">
                      {rest.map((budget) => (
                        <BudgetLine key={budget.id} budget={budget} />
                      ))}
                    </Flex>
                  </Disclosure>
                ) : null}
              </div>
            );
          })}
        </div>
        <CardLink onClick={() => navigate('budgets')}>Все бюджеты</CardLink>
      </Flex>
    </Card>
  );
}

/* --- Ярус 3. Контроль сроков --- */

function OperationsWidgetsSection({ className }: { className?: string }) {
  const tasksGrant = useSectionGrant('tasks');
  const taxGrant = useSectionGrant('tax');
  const documentsGrant = useSectionGrant('documents');
  const employeeCalendarGrant = useSectionGrant('employee-calendar');
  const overdue = useOverdueTasksQuery(tasksGrant);
  const stale = useStaleTasksQuery(tasksGrant);
  const dueSoon = useDueSoonTasksQuery(tasksGrant);
  const upcomingTaxes = useUpcomingTaxesQuery(taxGrant);
  const incomplete = useIncompleteDocumentsQuery(documentsGrant);
  const staleDrafts = useStaleDraftsQuery(documentsGrant);
  const calendarFrom = today();
  const calendarTo = dateTime({ input: calendarFrom, format: API_DATE_FORMAT })
    .add(30, 'day')
    .format(API_DATE_FORMAT);
  const employeeCalendar = useEmployeeCalendarQuery(
    calendarFrom,
    calendarTo,
    undefined,
    employeeCalendarGrant,
  );

  if (!tasksGrant && !taxGrant && !documentsGrant && !employeeCalendarGrant) return null;

  const nextTax = upcomingTaxes.data?.obligations[0] ?? null;
  const overdueTotal = overdue.data?.total;
  const staleTotal = stale.data?.total;
  const dueSoonTotal = dueSoon.data?.total;
  const taxTotal = upcomingTaxes.data?.obligations.length;
  const incompleteTotal = incomplete.data?.total;
  const staleDraftsTotal = staleDrafts.data?.total;
  const calendarEvents = employeeCalendar.data ?? [];
  const nextCalendarEvent = calendarEvents[0] ?? null;
  const calendarTotal = employeeCalendarGrant ? calendarEvents.length : undefined;
  const calendarCaption = employeeCalendar.isError
    ? 'Не удалось загрузить события'
    : nextCalendarEvent
      ? `${formatDateRu(nextCalendarEvent.date)} · ${nextCalendarEvent.title}`
      : 'Нет событий в горизонте 30 дней';
  const taxCaption = nextTax
    ? `${formatDateRu(nextTax.dueDate)}${nextTax.amount === null ? '' : ` · ${formatKopecks(asKopecks(nextTax.amount))}`}`
    : 'Нет обязательств в горизонте 30 дней';

  return (
    <Card
      view="outlined"
      className={joinClassNames(styles.card, className)}
      qa="dashboard-controls"
    >
      <Flex direction="column" gap="3" className={styles.cardFill}>
        <SectionHeader title="Контроль сроков" caption="требует внимания сейчас" />
        <div className={styles.controlsGrid} data-qa="dashboard-operations">
          {tasksGrant ? (
            <ControlCard
              qa="dashboard-overdue-tasks"
              title="Просроченные задачи"
              value={widgetCount(overdue.isLoading, overdue.isError, overdueTotal)}
              caption={`Без движения: ${widgetCount(stale.isLoading, stale.isError, staleTotal)} · скоро срок: ${widgetCount(dueSoon.isLoading, dueSoon.isError, dueSoonTotal)}`}
              actionLabel="Открыть задачи"
              onAction={() => navigate('tasks')}
              muted={isZeroCount(overdue.isLoading, overdue.isError, overdueTotal)}
            />
          ) : null}
          {taxGrant ? (
            <ControlCard
              qa="dashboard-upcoming-taxes"
              title="Ближайшие налоги (30 дней)"
              value={widgetCount(upcomingTaxes.isLoading, upcomingTaxes.isError, taxTotal)}
              caption={taxCaption}
              actionLabel="Налоговый календарь"
              onAction={() => navigate('tax')}
              muted={isZeroCount(upcomingTaxes.isLoading, upcomingTaxes.isError, taxTotal)}
            />
          ) : null}
          {documentsGrant ? (
            <ControlCard
              qa="dashboard-incomplete-documents"
              title="Некомплектные документы"
              value={widgetCount(incomplete.isLoading, incomplete.isError, incompleteTotal)}
              caption="Не хватает обязательных полей или вложений"
              actionLabel="Открыть реестр"
              onAction={() => navigate('documents')}
              muted={isZeroCount(incomplete.isLoading, incomplete.isError, incompleteTotal)}
            />
          ) : null}
          {documentsGrant ? (
            <ControlCard
              qa="dashboard-stale-drafts"
              title="Черновики без движения"
              value={widgetCount(staleDrafts.isLoading, staleDrafts.isError, staleDraftsTotal)}
              caption="Черновики старше 7 дней"
              actionLabel="Открыть реестр"
              onAction={() => navigate('documents')}
              muted={isZeroCount(staleDrafts.isLoading, staleDrafts.isError, staleDraftsTotal)}
            />
          ) : null}
          {employeeCalendarGrant ? (
            <ControlCard
              qa="dashboard-employee-calendar"
              title="Кадровые события (30 дней)"
              value={widgetCount(
                employeeCalendar.isLoading,
                employeeCalendar.isError,
                calendarTotal,
              )}
              caption={calendarCaption}
              actionLabel="Календарь кадров"
              onAction={() => navigate('employee-calendar')}
              muted={
                isZeroCount(employeeCalendar.isLoading, employeeCalendar.isError, calendarTotal)
                && !employeeCalendar.isError
              }
            />
          ) : null}
        </div>
      </Flex>
    </Card>
  );
}

/* --- Ярус 3. Последние транзакции --- */

function AmountCell({ transaction }: { transaction: Transaction }) {
  return (
    <span
      className={
        transaction.type === 'income'
          ? styles.amountIncome
          : transaction.type === 'expense'
            ? styles.amountExpense
            : styles.amountTransfer
      }
    >
      {formatSignedKopecks(transaction.amount, transaction.type)}
    </span>
  );
}

function RecentTransactionsSection({ className }: { className?: string }) {
  const transactionsGrant = useSectionGrant('transactions');
  const query = useTransactionsQuery(
    { ...EMPTY_TRANSACTION_FILTERS, perPage: RECENT_TRANSACTIONS_LIMIT },
    transactionsGrant,
  );
  const recent = query.data?.items ?? null;

  if (!transactionsGrant) return null;

  if (query.isLoading) {
    return (
      <Card
        view="outlined"
        className={joinClassNames(styles.card, className)}
        qa="dashboard-recent-transactions"
      >
        <SectionLoader />
      </Card>
    );
  }

  if (query.isError) {
    return (
      <Card
        view="outlined"
        className={joinClassNames(styles.card, className)}
        qa="dashboard-recent-transactions"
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

  if (!recent) {
    return (
      <Card
        view="outlined"
        className={joinClassNames(styles.card, className)}
        qa="dashboard-recent-transactions"
      >
        <SectionLoader />
      </Card>
    );
  }

  if (recent.length === 0) {
    return (
      <div className={className} data-qa="dashboard-recent-transactions">
        <EmptyRow
          qa="dashboard-recent-transactions-empty"
          actionLabel="Все транзакции"
          onAction={() => navigate('transactions')}
        >
          Транзакций пока нет
        </EmptyRow>
      </div>
    );
  }

  const columns: TableColumnConfig<Transaction>[] = [
    {
      id: 'date',
      name: 'Дата',
      width: 110,
      template: (row) => <Text variant="body-1">{formatDateRu(row.date)}</Text>,
    },
    {
      id: 'type',
      name: 'Тип',
      width: 110,
      template: (row) => (
        <Label
          size="xs"
          theme={TYPE_LABEL_THEMES[row.type]}
          qa={`dashboard-transaction-type-${row.id}`}
        >
          {TYPE_LABELS[row.type]}
        </Label>
      ),
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (row) => <AmountCell transaction={row} />,
    },
    {
      id: 'category',
      name: 'Категория',
      template: (row) =>
        row.categoryName ? (
          <Text variant="body-1">{row.categoryName}</Text>
        ) : (
          <Text variant="body-1" color="secondary">
            Без категории
          </Text>
        ),
    },
    {
      id: 'counterparty',
      name: 'Контрагент',
      template: (row) =>
        row.counterpartyName ? (
          <Text variant="body-1">{row.counterpartyName}</Text>
        ) : (
          <Text variant="body-1" color="secondary">
            —
          </Text>
        ),
    },
  ];

  return (
    <Card
      view="outlined"
      className={joinClassNames(styles.card, className)}
      qa="dashboard-recent-transactions"
    >
      <Flex direction="column" gap="3" className={styles.cardFill}>
        <SectionHeader
          title="Последние транзакции"
          caption={`не более ${RECENT_TRANSACTIONS_LIMIT} операций`}
          action={<CardLink onClick={() => navigate('transactions')}>Все транзакции</CardLink>}
        />
        <div className={styles.tableWrapper}>
          <Table
            columns={columns}
            data={recent}
            getRowId={(row) => String(row.id)}
            width="max"
            qa="dashboard-recent-transactions-table"
            onRowClick={(item, _index, event) => {
              if (!isInteractiveRowClick(event)) navigateToTransaction(item.id);
            }}
          />
        </div>
      </Flex>
    </Card>
  );
}

/* --- Предупреждение о недостающих курсах --- */

function MissingRateNotice({ from, to }: { from: string; to: string }) {
  const reportsGrant = useSectionGrant('reports');
  const pnl = useIncomeStatementQuery(from, to, reportsGrant);
  const assets = useBalanceSheetQuery(today(), reportsGrant);
  const warnings = useMemo(
    () => mergeReportWarnings(pnl.data?.warnings ?? [], assets.data?.warnings ?? []),
    [pnl.data?.warnings, assets.data?.warnings],
  );
  const currencyWarnings = warnings.filter((warning) => reportWarningMessage(warning) === null);
  const rate = missingCurrencyRate(pnl.error) ?? missingCurrencyRate(assets.error);

  if (currencyWarnings.length > 0) {
    return <ReportWarnings warnings={currencyWarnings} qa="dashboard-missing-rate" />;
  }

  if (!rate) return null;

  return (
    <div className={styles.rateNotice} data-qa="dashboard-missing-rate">
      <Text variant="body-2" className={styles.rateNoticeText}>
        Показатели в базовой валюте недоступны: нет курса {rate.from} → {rate.to} на {rate.date}.
        Добавьте курс валюты в разделе «Настройки → Валюты».
      </Text>
      <Button
        view="outlined-info"
        size="s"
        onClick={() => navigate('settings')}
        qa="dashboard-missing-rate-fix"
      >
        Перейти к валютам
      </Button>
    </div>
  );
}

/* --- Страница --- */

export function DashboardPage() {
  const reportsGrant = useSectionGrant('reports');
  const [period, setPeriod] = useState<Period>('month');
  const range = useMemo(() => {
    if (period === 'quarter') return currentQuarterRange();
    if (period === 'year') return currentYearRange();
    return currentMonthRange();
  }, [period]);

  return (
    <div className={styles.page}>
      <PageHeader title="Дашборд" subtitle={`Сводка ${PERIOD_CAPTIONS[period]}`} />

      {reportsGrant ? (
        <>
          <div className={styles.summaryGrid}>
            <div className={joinClassNames(styles.gridSlot, styles.profitSlot)}>
              <ProfitCard
                period={period}
                onPeriodChange={setPeriod}
                from={range.from}
                to={range.to}
              />
            </div>
            <div className={joinClassNames(styles.gridSlot, styles.kpiSlot)}>
              <IncomeKpiCard
                from={range.from}
                to={range.to}
                caption={PERIOD_CAPTIONS[period]}
              />
            </div>
            <div className={joinClassNames(styles.gridSlot, styles.kpiSlot)}>
              <ExpenseKpiCard
                from={range.from}
                to={range.to}
                caption={PERIOD_CAPTIONS[period]}
              />
            </div>
            <div className={joinClassNames(styles.gridSlot, styles.kpiSlot)}>
              <AssetsKpiCard />
            </div>
          </div>
          <MethodologyWarning from={range.from} to={range.to} />
          <MissingRateNotice from={range.from} to={range.to} />
        </>
      ) : null}

      <AssistantSection />

      <div className={styles.moneyGrid}>
        <ArApSection className={styles.span6} />
        <ForecastSection className={styles.span6} />
      </div>

      <AnomaliesSection className={styles.span12} />

      <div className={styles.detailsGrid}>
        <ConsolidatedSection className={styles.span12} />
        <MonthlyChartSection className={styles.span8} />
        <BudgetsSection className={styles.span4} />
        <OperationsWidgetsSection className={styles.span12} />
        <RecentTransactionsSection className={styles.span12} />
      </div>
    </div>
  );
}
