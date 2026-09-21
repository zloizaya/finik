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
import { ContentCard, EmptyState, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import {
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
import { navigate } from '../../app/router';
import { useBalanceSheetQuery, useIncomeStatementQuery } from '../../features/reports/api/report-api';
import { useBudgetsQuery, useBudgetUsageQuery } from '../../features/budgets/api/budget-api';
import { useTransactionsQuery } from '../../features/transactions/api/transaction-api';
import { useWalletBalanceQuery, useWalletsQuery } from '../../features/wallets/api/wallet-api';
import { EMPTY_TRANSACTION_FILTERS } from '../../entities/transaction-filters';
import type { Budget } from '../../entities/budget';
import type { Transaction, TransactionType } from '../../entities/transaction';
import type { Wallet } from '../../entities/wallet';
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
 * dateTime({input, format}) (см. worklog, задача 4-e).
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
  const { from, to } = currentMonthRange();
  const query = useIncomeStatementQuery(from, to);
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
  const { from, to } = currentMonthRange();
  const query = useIncomeStatementQuery(from, to);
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
  const { from, to } = currentMonthRange();
  const query = useIncomeStatementQuery(from, to);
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
  const query = useBalanceSheetQuery(today());
  return (
    <StatCard
      qa="dashboard-stat-assets"
      title="Активы"
      state={toStatCardState(query.isLoading, query.isError, query.data ? formatKopecks(query.data.assets) : null, 'success')}
    />
  );
}

/* --- 2. График «Доходы и расходы по месяцам» --- */

function MonthlyChartSection() {
  const transactionsQuery = useTransactionsQuery(EMPTY_TRANSACTION_FILTERS);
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

  return (
    <ContentCard className={styles.sectionCard}>
      <div className={styles.sectionBody}>
        <Text variant="subheader-3">Доходы и расходы по месяцам</Text>
        {content}
      </div>
    </ContentCard>
  );
}

/* --- 3. Кошельки --- */

function WalletRow({ wallet }: { wallet: Wallet }) {
  const balanceQuery = useWalletBalanceQuery(wallet.id);
  return (
    <div className={styles.walletRow}>
      <div className={styles.walletMeta}>
        <Text variant="body-2" className={styles.walletName} ellipsis>
          {wallet.name}
        </Text>
        <Label size="xs" theme="info" qa={`dashboard-wallet-currency-${wallet.id}`}>{wallet.currency}</Label>
        {!wallet.isActive ? (
          <Label size="xs" theme="clear" qa={`dashboard-wallet-inactive-${wallet.id}`}>Неактивен</Label>
        ) : null}
      </div>
      {balanceQuery.isLoading ? (
        <Text variant="body-2" color="secondary">
          Загрузка…
        </Text>
      ) : balanceQuery.isError || !balanceQuery.data ? (
        <Text variant="body-2" color="secondary">
          —
        </Text>
      ) : (
        <Text variant="body-2" className={styles.walletBalance}>
          {formatKopecks(balanceQuery.data.balance)}
        </Text>
      )}
    </div>
  );
}

function WalletsSection() {
  const walletsQuery = useWalletsQuery();

  let content: ReactNode;
  if (walletsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (walletsQuery.isError) {
    content = (
      <ErrorState message={walletsQuery.error.message} onRetry={() => void walletsQuery.refetch()} />
    );
  } else if (!walletsQuery.data || walletsQuery.data.length === 0) {
    content = (
      <EmptyState
        title="Кошельков пока нет"
        description="Создайте кошелёк на странице «Кошельки», чтобы видеть остатки здесь"
      />
    );
  } else {
    content = (
      <div className={styles.walletList}>
        {walletsQuery.data.map((wallet) => (
          <WalletRow key={wallet.id} wallet={wallet} />
        ))}
      </div>
    );
  }

  return (
    <ContentCard className={styles.sectionCard}>
      <div className={styles.sectionBody} data-qa="dashboard-wallets">
        <Text variant="subheader-3">Кошельки</Text>
        {content}
      </div>
    </ContentCard>
  );
}

/* --- 4. Последние транзакции --- */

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
  const transactionsQuery = useTransactionsQuery(EMPTY_TRANSACTION_FILTERS);

  const recent = useMemo<Transaction[] | null>(() => {
    const all = transactionsQuery.data;
    if (!all) return null;
    return [...all]
      .sort((a, b) => (a.date === b.date ? b.id - a.id : a.date < b.date ? 1 : -1))
      .slice(0, RECENT_TRANSACTIONS_LIMIT);
  }, [transactionsQuery.data]);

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
      template: (transaction) => transaction.counterparty ?? '—',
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

/* --- 5. Бюджеты --- */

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
  const budgetsQuery = useBudgetsQuery();

  // Блок самодостаточен: без бюджетов или при ошибке списка страница не ломается.
  if (budgetsQuery.isSuccess && (!budgetsQuery.data || budgetsQuery.data.length === 0)) {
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
        {budgetsQuery.data.map((budget) => (
          <BudgetCard key={budget.id} budget={budget} />
        ))}
      </div>
    );
  } else {
    content = null;
  }

  return (
    <ContentCard className={styles.sectionCard}>
      <div className={styles.sectionBody} data-qa="dashboard-budgets">
        <Text variant="subheader-3">Бюджеты</Text>
        {content}
      </div>
    </ContentCard>
  );
}

/* --- Страница --- */

/** Dashboard: месячные показатели, график доходов/расходов, кошельки, последние транзакции, бюджеты. */
export function DashboardPage() {
  return (
    <div className={styles.page}>
      <PageHeader title="Дашборд" subtitle="Сводка за текущий месяц" />
      <div className={styles.statGrid}>
        <IncomeStatCard />
        <ExpenseStatCard />
        <ProfitStatCard />
        <AssetsStatCard />
      </div>
      <MonthlyChartSection />
      <WalletsSection />
      <RecentTransactionsSection />
      <BudgetsSection />
    </div>
  );
}
