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
import { Button, Card, Label, Select, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Tabs } from '@gravity-ui/uikit/legacy';
import type { TabsItemProps } from '@gravity-ui/uikit/legacy';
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
import { formatKopecks } from '../../shared/lib/money';
import {
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  ReportWarnings,
  SectionLoader,
  StatRow,
} from '../../shared/ui';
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
import {
  useArApQuery,
  useBalanceSheetQuery,
  useCashFlowQuery,
  useIncomeStatementQuery,
} from '../../features/reports/api/report-api';
import { useReportMethodStore } from '../../features/reports/model/report-method-store';
import { navigateToArAp } from '../../app/router';
import { VatRetroModal } from '../../features/vat/ui/vat-retro-modal';
import { useAllProjectsQuery } from '../../features/projects/api/projects-api';
import styles from './reports-page.module.css';

type ReportTab = 'pnl' | 'cash' | 'balance' | 'receivables' | 'payables';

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
  { id: 'receivables', title: 'Дебиторка' },
  { id: 'payables', title: 'Кредиторка' },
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
    value === 'receivables' ||
    value === 'payables'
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
        </div>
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

      <VatRetroModal open={vatRetroOpen} onClose={() => setVatRetroOpen(false)} />
    </div>
  );
}
