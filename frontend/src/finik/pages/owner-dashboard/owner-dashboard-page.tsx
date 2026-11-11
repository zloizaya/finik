/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useMemo, useState } from 'react';
import { Button, Card, Flex, Icon, Table, Text, Tooltip } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Chart } from '@gravity-ui/charts';
import type { ChartData } from '@gravity-ui/charts';
import { DatePicker } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { CircleInfo } from '@gravity-ui/icons';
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
} from '../../shared/ui';
import type { OwnerDashboard, OwnerWalletBalance } from '../../entities/owner-dashboard';
import { useOwnerDashboardQuery } from '../../features/owner-dashboard/api/owner-dashboard-api';
import { useFundFreeCashQuery } from '../../features/funds/api/fund-api';
import { useSectionGrant } from '../dashboard/use-section-grant';
import { useDownloadPdfMutation } from '../../features/pdf/api/pdf-api';
import { navigate } from '../../app/router';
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
  amount: Kopecks;
  total?: boolean;
}

const CASH_COLOR = '#24a148';
const RESERVED_COLOR = '#ff9500';

const RESERVE_LABELS: ReadonlyArray<{ key: keyof OwnerDashboard['cash']['reserved']; label: string }> = [
  { key: 'vat', label: 'НДС к уплате' },
  { key: 'payroll', label: 'НДФЛ/взносы ФОТ' },
  { key: 'payrollPayable', label: 'ФОТ к выплате' },
  { key: 'scheduled', label: 'Плановые платежи' },
  { key: 'approvals', label: 'Одобренные заявки' },
  { key: 'payables', label: 'Кредиторка по счетам' },
];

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
  { id: 'balance', name: 'Остаток', align: 'end', className: styles.numeric },
  { id: 'balanceBase', name: 'В базовой валюте', align: 'end', className: styles.numeric },
];

const RESERVE_COLUMNS: TableColumnConfig<ReserveRow>[] = [
  { id: 'label', name: 'Статья резерва' },
  {
    id: 'amount',
    name: 'Сумма',
    align: 'end',
    template: (row) => (
      <span className={row.total ? styles.reserveTotal : row.amount === 0 ? styles.zero : styles.numeric}>
        {formatKopecks(row.amount)}
      </span>
    ),
  },
];

function toReserveRows(reserved: OwnerDashboard['cash']['reserved']): ReserveRow[] {
  const rows = RESERVE_LABELS.map(({ key, label }) => ({
    key,
    label,
    amount: reserved[key],
  }));
  return [...rows, { key: 'total', label: 'Итого резерв', amount: reserved.totalReserved, total: true }];
}

function CardTitle({ children, hint }: { children: React.ReactNode; hint?: string }) {
  return (
    <Flex alignItems="center" gap="1" className={styles.cardTitle}>
      <Text variant="subheader-2">{children}</Text>
      {hint ? (
        <Tooltip content={hint}>
          <button type="button" className={styles.infoButton} aria-label="Методология">
            <Icon data={CircleInfo} size={16} />
          </button>
        </Tooltip>
      ) : null}
    </Flex>
  );
}

function MetricRow({
  label,
  value,
  tone,
}: {
  label: string;
  value: string;
  tone?: 'positive' | 'danger';
}) {
  return (
    <div className={styles.metricRow}>
      <Text variant="body-1" color="secondary">
        {label}
      </Text>
      <span
        className={[
          styles.metricValue,
          tone === 'positive' ? styles.positive : '',
          tone === 'danger' ? styles.negative : '',
        ]
          .filter(Boolean)
          .join(' ')}
      >
        {value}
      </span>
    </div>
  );
}

function KpiItem({ label, value, danger }: { label: string; value: string; danger?: boolean }) {
  return (
    <div className={styles.kpiItem}>
      <Text variant="caption-1" color="secondary">
        {label}
      </Text>
      <span className={danger ? styles.kpiValueDanger : styles.kpiValue}>{value}</span>
    </div>
  );
}

/** Столбики «свободные деньги vs зарезервировано». */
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
    if (value) setAsOf(toApiDate(value));
  };

  let content;
  if (query.isLoading) {
    content = <SectionLoader />;
  } else if (query.isError) {
    content = <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  } else if (!query.data) {
    content = <EmptyState title="Нет данных" description="Дашборд собственника пуст" />;
  } else {
    const data = query.data;
    const walletRows = toWalletRows(data.cash.byWallet);
    const visibleWallets = walletRows.slice(0, 5);
    const reserveRows = toReserveRows(data.cash.reserved);

    content = (
      <div className={styles.section}>
        <ReportWarnings warnings={data.warnings} qa="owner-dashboard-warnings" />

        <Card view="outlined" className={styles.hero}>
          <div className={styles.heroGrid} data-qa="owner-dashboard-hero">
            <div className={styles.heroMain}>
              <CardTitle hint={data.methodology}>Рекомендуемая выплата</CardTitle>
              <div className={styles.heroValue}>
                {formatKopecks(data.dividends.potential, data.baseCurrency)}
              </div>
              <Text variant="caption-1" color="secondary">
                На {data.asOf}, базовая валюта {data.baseCurrency}
              </Text>
            </div>
            <div className={styles.heroMetrics}>
              <MetricRow label="Свободные деньги" value={formatKopecks(data.freeCash)} />
              <MetricRow
                label="Зарезервировано"
                value={formatKopecks(data.cash.reserved.totalReserved)}
              />
              <MetricRow label="Остатки кошельков" value={formatKopecks(data.cash.total)} />
            </div>
          </div>
          <CashReservedChart freeCash={data.freeCash} reserved={data.cash.reserved.totalReserved} />
        </Card>

        <div className={styles.kpiGrid} data-qa="owner-dashboard-profit-dividends">
          <Card view="outlined" className={styles.kpiCard}>
            <CardTitle>Прибыль</CardTitle>
            <div className={styles.kpiItems}>
              <KpiItem
                label="С начала года"
                value={formatKopecks(data.profit.ytdNetProfit)}
                danger={data.profit.ytdNetProfit < 0}
              />
              <KpiItem label="За 3 месяца" value={formatKopecks(data.profit.netProfit)} />
              <KpiItem
                label="Безопасная доля кэша"
                value={`${Math.round(data.dividends.safeRatio * 100)} %`}
              />
              <KpiItem
                label="Запас прочности"
                value={data.safetyMonths === null ? '—' : `${data.safetyMonths} мес.`}
              />
            </div>
          </Card>

          <Card view="outlined" className={styles.kpiCard}>
            <CardTitle>Дивиденды</CardTitle>
            <div className={styles.kpiItems}>
              <KpiItem label="Выплачено с начала года" value={formatKopecks(data.dividends.paid)} />
              <KpiItem label="Объявлено к выплате" value={formatKopecks(data.dividends.declared)} />
            </div>
          </Card>
        </div>

        {fundCashQuery.data ? (
          <Card view="outlined" className={styles.card} qa="owner-dashboard-funds">
            <CardTitle hint="Кошельки минус активные фонды, без резервов дашборда. Фонды не переводят деньги между кошельками.">
              Свободные деньги с учётом фондов
            </CardTitle>
            <div className={styles.metricList}>
              <MetricRow label="Всего на кошельках" value={formatKopecks(fundCashQuery.data.total)} />
              <MetricRow label="Закреплено за фондами" value={formatKopecks(fundCashQuery.data.allocated)} />
              <MetricRow
                label="Свободно после фондов"
                value={formatKopecks(fundCashQuery.data.free)}
                tone={fundCashQuery.data.free >= 0 ? 'positive' : 'danger'}
              />
            </div>
            <ReportWarnings warnings={fundCashQuery.data.warnings} qa="owner-dashboard-fund-warnings" />
          </Card>
        ) : null}

        <Card view="outlined" className={styles.tableCard} qa="owner-dashboard-wallets">
          <div className={styles.tableCardHeader}>
            <CardTitle>Остатки по кошелькам</CardTitle>
          </div>
          {visibleWallets.length === 0 ? (
            <div className={styles.card}>
              <EmptyState title="Нет кошельков" description="Создайте кошелёк, чтобы увидеть остатки" />
            </div>
          ) : (
            <>
              <Table
                columns={WALLET_COLUMNS}
                data={visibleWallets}
                qa="owner-dashboard-wallets-table"
                width="max"
              />
              {walletRows.length > 5 ? (
                <div className={styles.tableFooter}>
                  <Button view="flat" onClick={() => navigate('wallets')}>
                    Все кошельки
                  </Button>
                </div>
              ) : null}
            </>
          )}
        </Card>

        <Card view="outlined" className={styles.tableCard} qa="owner-dashboard-reserves">
          <div className={styles.tableCardHeader}>
            <CardTitle>Из чего состоит резерв</CardTitle>
          </div>
          <Table columns={RESERVE_COLUMNS} data={reserveRows} qa="owner-dashboard-reserve" width="max" />
        </Card>
      </div>
    );
  }

  return (
    <div className={styles.page}>
      <div data-qa="owner-dashboard-header">
        <PageHeader
          title="Дашборд собственника"
          subtitle="Сколько денег можно безопасно вывести из бизнеса"
          actions={
            <Flex gap="2" alignItems="flex-end" wrap>
              <div data-qa="owner-dashboard-date-picker">
                <DatePicker
                  value={asOfValue}
                  onUpdate={handleAsOfUpdate}
                  format={UI_DATE_FORMAT}
                  label="На дату"
                />
              </div>
              <Button
                view="action"
                onClick={() => pdf.mutate({ kind: 'dividend-decision', asOf })}
                loading={pdf.isPending}
                qa="owner-dashboard-pdf"
              >
                Решение о дивидендах (PDF)
              </Button>
            </Flex>
          }
        />
      </div>
      {content}
    </div>
  );
}
