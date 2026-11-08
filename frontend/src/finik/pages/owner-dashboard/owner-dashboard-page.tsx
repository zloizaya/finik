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

'use client';

import { useMemo, useState } from 'react';
import { Button, Card, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Chart } from '@gravity-ui/charts';
import type { ChartData } from '@gravity-ui/charts';
import { DatePicker } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import {
  API_DATE_FORMAT,
  UI_DATE_FORMAT,
  fromApiDate,
  toApiDate,
  today,
} from '../../shared/lib/date';
import { formatKopecks, kopecksToRubles, type Kopecks } from '../../shared/lib/money';
import {
  EmptyState,
  ErrorState,
  PageHeader,
  ReportWarnings,
  SectionLoader,
  StatRow,
} from '../../shared/ui';
import type { OwnerDashboard, OwnerWalletBalance } from '../../entities/owner-dashboard';
import { useOwnerDashboardQuery } from '../../features/owner-dashboard/api/owner-dashboard-api';
import { useFundFreeCashQuery } from '../../features/funds/api/fund-api';
import { useSectionGrant } from '../dashboard/use-section-grant';
import { useDownloadPdfMutation } from '../../features/pdf/api/pdf-api';
import styles from './owner-dashboard-page.module.css';

interface WalletRow {
  key: string;
  name: string;
  currency: string;
  balance: string;
  balanceBase: string;
}

interface ReserveRow {
  key: string;
  label: string;
  amount: string;
}

const CASH_COLOR = '#24a148';
const RESERVED_COLOR = '#ff9500';

function toWalletRows(wallets: OwnerWalletBalance[]): WalletRow[] {
  return wallets.map((wallet) => ({
    key: String(wallet.walletId),
    name: wallet.name,
    currency: wallet.currency,
    balance: formatKopecks(wallet.balance),
    balanceBase: formatKopecks(wallet.balanceBase),
  }));
}

const WALLET_COLUMNS: TableColumnConfig<WalletRow>[] = [
  { id: 'name', name: 'Кошелёк' },
  { id: 'currency', name: 'Валюта', width: 80 },
  { id: 'balance', name: 'Остаток', align: 'end' },
  { id: 'balanceBase', name: 'В базовой валюте', align: 'end' },
];

const RESERVE_LABELS: ReadonlyArray<{ key: keyof OwnerDashboard['cash']['reserved']; label: string }> = [
  { key: 'vat', label: 'НДС к уплате' },
  { key: 'payroll', label: 'НДФЛ/взносы ФОТ' },
  { key: 'payrollPayable', label: 'ФОТ к выплате' },
  { key: 'scheduled', label: 'Плановые платежи' },
  { key: 'approvals', label: 'Одобренные заявки' },
  { key: 'payables', label: 'Кредиторка по счетам' },
];

const RESERVE_COLUMNS: TableColumnConfig<ReserveRow>[] = [
  { id: 'label', name: 'Статья резерва' },
  { id: 'amount', name: 'Сумма', align: 'end' },
];

function toReserveRows(reserved: OwnerDashboard['cash']['reserved']): ReserveRow[] {
  return RESERVE_LABELS.map(({ key, label }) => ({
    key,
    label,
    amount: formatKopecks(reserved[key]),
  }));
}

function CardTitle({ children }: { children: React.ReactNode }) {
  return (
    <Text variant="subheader-1" className={styles.cardTitle}>
      {children}
    </Text>
  );
}

function CardCaption({ children }: { children: React.ReactNode }) {
  return (
    <Text variant="body-2" className={styles.cardCaption}>
      {children}
    </Text>
  );
}

/** Столбики «свободные деньги vs зарезервировано» (stacked bar, §P4 TZ). */
function CashReservedChart({ freeCash, reserved }: { freeCash: Kopecks; reserved: Kopecks }) {
  const chartData = useMemo<ChartData>(
    () => ({
      xAxis: { type: 'category', categories: ['Кэш'] },
      legend: { enabled: true },
      series: {
        data: [
          {
            type: 'bar-x',
            name: 'Свободные деньги',
            color: CASH_COLOR,
            data: [{ x: 'Кэш', y: kopecksToRubles(freeCash) }],
          },
          {
            type: 'bar-x',
            name: 'Зарезервировано',
            color: RESERVED_COLOR,
            data: [{ x: 'Кэш', y: kopecksToRubles(reserved) }],
          },
        ],
      },
    }),
    [freeCash, reserved],
  );

  return (
    <div className={styles.chartContainer} data-qa="owner-dashboard-chart">
      <Chart data={chartData} lang="ru" />
    </div>
  );
}

export function OwnerDashboardPage() {
  const [asOf, setAsOf] = useState<string>(today());
  const asOfValue = useMemo(() => fromApiDate(asOf), [asOf]);

  const query = useOwnerDashboardQuery(asOf);
  const fundsGrant = useSectionGrant('funds');
  const fundCashQuery = useFundFreeCashQuery(asOf, undefined, fundsGrant);
  const pdf = useDownloadPdfMutation();

  const handleAsOfUpdate = (value: DateTime | null): void => {
    if (value) {
      setAsOf(toApiDate(value));
    }
  };

  const handlePdf = (): void => {
    pdf.mutate({ kind: 'dividend-decision', asOf });
  };

  let content;
  if (query.isLoading) {
    content = <SectionLoader />;
  } else if (query.isError) {
    content = (
      <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />
    );
  } else if (!query.data) {
    content = <EmptyState title="Нет данных" description="Дашборд собственника пуст" />;
  } else {
    const data = query.data;
    const potentialTone = data.dividends.potential > 0 ? 'success' : 'default';
    const freeCashTone = data.freeCash >= 0 ? undefined : 'danger';
    const rows = toWalletRows(data.cash.byWallet);
    const reserveRows = toReserveRows(data.cash.reserved);

    content = (
      <div className={styles.section}>
        <ReportWarnings warnings={data.warnings} qa="owner-dashboard-warnings" />

        <Card view="raised" className={styles.paddedCard}>
          <CardTitle>Можно вывести</CardTitle>
          <CardCaption>
            На {data.asOf}, базовая валюта {data.baseCurrency}. Методология:{' '}
            {data.methodology}.
          </CardCaption>
          <div className={styles.statList} data-qa="owner-dashboard-totals">
            <StatRow
              label="Рекомендуемая выплата"
              value={formatKopecks(data.dividends.potential)}
              tone={potentialTone}
            />
            <StatRow
              label="Свободные деньги"
              value={formatKopecks(data.freeCash)}
              tone={freeCashTone}
            />
            <StatRow label="Остатки всех кошельков" value={formatKopecks(data.cash.total)} />
            <StatRow
              label="Зарезервировано"
              value={formatKopecks(data.cash.reserved.totalReserved)}
            />
            <StatRow
              label="Закреплено за фондами"
              value={formatKopecks(data.fundsAllocated)}
            />
            <StatRow
              label="Свободные деньги после фондов"
              value={formatKopecks(data.freeCashAfterFunds)}
              tone={data.freeCashAfterFunds >= 0 ? 'success' : 'danger'}
            />
          </div>
          <CardCaption>
            «Свободные деньги» — остатки минус резервы. «После фондов» дополнительно вычитает
            закреплённые за фондами суммы; фонды не переводят деньги между кошельками.
          </CardCaption>
          <CashReservedChart
            freeCash={data.freeCash}
            reserved={data.cash.reserved.totalReserved}
          />
        </Card>

        <div className={styles.tablesGrid}>
          <Card view="raised" className={styles.paddedCard}>
            <CardTitle>Прибыль</CardTitle>
            <div className={styles.statList}>
              <StatRow
                label="С начала года"
                value={formatKopecks(data.profit.ytdNetProfit)}
                tone={data.profit.ytdNetProfit >= 0 ? 'success' : 'danger'}
              />
              <StatRow
                label="За окно (3 мес.)"
                value={formatKopecks(data.profit.netProfit)}
              />
              <StatRow
                label="Безопасная доля кэша"
                value={`${Math.round(data.dividends.safeRatio * 100)} %`}
              />
              <StatRow
                label="Запас прочности"
                value={data.safetyMonths === null ? '—' : `${data.safetyMonths} мес.`}
              />
            </div>
          </Card>

          <Card view="raised" className={styles.paddedCard}>
            <CardTitle>Дивиденды</CardTitle>
            <div className={styles.statList}>
              <StatRow
                label="Выплачено с начала года"
                value={formatKopecks(data.dividends.paid)}
              />
              <StatRow
                label="Объявлено к выплате"
                value={formatKopecks(data.dividends.declared)}
              />
            </div>
          </Card>
        </div>

        {fundCashQuery.data ? (
          <Card view="raised" className={styles.paddedCard}>
            <CardTitle>Свободные деньги с учётом фондов</CardTitle>
            <CardCaption>
              Кошельки − активные фонды, без резервов дашборда. Это отдельная метрика от
              «Свободных денег» выше — фонды не двигают деньги.
            </CardCaption>
            <div className={styles.statList}>
              <StatRow
                label="Всего на кошельках"
                value={formatKopecks(fundCashQuery.data.total)}
              />
              <StatRow
                label="Закреплено за фондами"
                value={formatKopecks(fundCashQuery.data.allocated)}
              />
              <StatRow
                label="Свободно после фондов"
                value={formatKopecks(fundCashQuery.data.free)}
                tone={fundCashQuery.data.free >= 0 ? 'success' : 'danger'}
              />
            </div>
            <ReportWarnings warnings={fundCashQuery.data.warnings} qa="owner-dashboard-fund-warnings" />
          </Card>
        ) : null}

        <Card view="raised" className={styles.tableCard}>
          <div className={styles.tableCardHeader}>
            <CardTitle>Остатки по кошелькам</CardTitle>
          </div>
          {rows.length === 0 ? (
            <div className={styles.paddedCard}>
              <EmptyState
                title="Нет кошельков"
                description="Создайте кошелёк, чтобы увидеть остатки"
              />
            </div>
          ) : (
            <Table
              columns={WALLET_COLUMNS}
              data={rows}
              qa="owner-dashboard-wallets"
              width="max"
            />
          )}
        </Card>

        <Card view="raised" className={styles.tableCard}>
          <div className={styles.tableCardHeader}>
            <CardTitle>Из чего состоит резерв</CardTitle>
          </div>
          <Table
            columns={RESERVE_COLUMNS}
            data={reserveRows}
            qa="owner-dashboard-reserve"
            width="max"
          />
        </Card>
      </div>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Дашборд собственника"
        subtitle="Сколько денег можно безопасно вывести из бизнеса"
        actions={
          <Button
            view="outlined"
            onClick={handlePdf}
            loading={pdf.isPending}
            qa="owner-dashboard-pdf"
          >
            Решение о дивидендах (PDF)
          </Button>
        }
      />
      <div className={styles.toolbar} data-qa="owner-dashboard-toolbar">
        <div data-qa="owner-dashboard-date-picker">
          <DatePicker
            value={asOfValue}
            onUpdate={handleAsOfUpdate}
            format={UI_DATE_FORMAT}
            label="На дату"
          />
        </div>
      </div>
      {content}
    </div>
  );
}
