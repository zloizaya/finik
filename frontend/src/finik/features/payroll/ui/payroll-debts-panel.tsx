/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { formatDateRu } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import { usePayrollDebtsQuery } from '../api/payroll-api';
import type { PayrollDebtItem } from '../../../entities/payroll-debt';
import styles from './payroll-debts-panel.module.css';

function formatDebtDate(value: string | null): string {
  if (!value) return '—';
  return formatDateRu(value.slice(0, 10));
}

function periodLabel(item: PayrollDebtItem): string {
  if (item.periodStart && item.periodEnd && item.periodStart !== item.periodEnd) {
    return `${formatDebtDate(item.periodStart)} — ${formatDebtDate(item.periodEnd)}`;
  }
  if (item.periodStart) return formatDebtDate(item.periodStart);
  return '—';
}

export function PayrollDebtsPanel() {
  const query = usePayrollDebtsQuery();
  const report = query.data;

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return (
      <ErrorState
        message={query.error instanceof Error ? query.error.message : 'Не удалось загрузить задолженности'}
        onRetry={() => void query.refetch()}
      />
    );
  }
  if (!report || report.items.length === 0) {
    return (
      <EmptyState
        title="Задолженностей нет"
        description="Все начисления сотрудникам выплачены полностью."
      />
    );
  }

  const columns: TableColumnConfig<PayrollDebtItem>[] = [
    {
      id: 'employee',
      name: 'Сотрудник',
      width: 220,
      template: (item) => (
        <div className={styles.cellStack}>
          <Text variant="body-1">{item.employeeName}</Text>
          {item.position ? (
            <Text variant="caption-2" color="secondary">
              {item.position}
            </Text>
          ) : null}
        </div>
      ),
    },
    {
      id: 'document',
      name: 'Документ',
      width: 220,
      template: (item) => (
        <div className={styles.cellStack}>
          <Text variant="body-1">
            {item.sourceLabel} #{item.sourceId}
          </Text>
          <Text variant="caption-2" color="secondary">
            {periodLabel(item)}
          </Text>
        </div>
      ),
    },
    {
      id: 'documentDate',
      name: 'Дата долга',
      width: 130,
      template: (item) => formatDebtDate(item.documentDate),
    },
    {
      id: 'accrued',
      name: 'Начислено',
      width: 140,
      template: (item) => formatKopecks(item.accruedAmount, item.currency),
    },
    {
      id: 'paid',
      name: 'Выплачено',
      width: 140,
      template: (item) => formatKopecks(item.paidAmount, item.currency),
    },
    {
      id: 'remaining',
      name: 'Остаток',
      width: 140,
      template: (item) => (
        <span className={styles.remaining}>{formatKopecks(item.remainingAmount, item.currency)}</span>
      ),
    },
    {
      id: 'payouts',
      name: 'Выплаты',
      width: 260,
      template: (item) =>
        item.payouts.length === 0 ? (
          <Text color="secondary">—</Text>
        ) : (
          <div className={styles.cellStack}>
            {item.payouts.map((payout) => (
              <Text key={payout.id} variant="caption-2">
                {formatDebtDate(payout.paidAt)} · {formatKopecks(payout.amount, item.currency)}
              </Text>
            ))}
          </div>
        ),
    },
  ];

  return (
    <div className={styles.root} data-qa="payroll-debts-panel">
      <div className={styles.header}>
        <div>
          <Text variant="header-2">Задолженности перед сотрудниками</Text>
          <Text variant="body-1" color="secondary">
            Невыплаченные остатки по начислениям, отпускным, пособиям и расчётам при увольнении.
          </Text>
        </div>
        <Text variant="body-1" color="secondary">
          Долгов: {report.total}
        </Text>
      </div>

      <div className={styles.totals}>
        {report.totalsByCurrency.map((total) => (
          <div key={total.currency} className={styles.totalCard} data-qa={`payroll-debt-total-${total.currency}`}>
            <Text variant="caption-2" color="secondary">
              {total.currency} · остаток
            </Text>
            <Text variant="subheader-2">{formatKopecks(total.remaining, total.currency)}</Text>
            <Text variant="caption-2" color="secondary">
              Начислено {formatKopecks(total.accrued, total.currency)} · выплачено{' '}
              {formatKopecks(total.paid, total.currency)}
            </Text>
          </div>
        ))}
      </div>

      <div className={styles.tableCard}>
        <Table
          width="max"
          data={report.items}
          columns={columns}
          getRowId={(item) => `${item.sourceType}-${item.sourceId}`}
          qa="payroll-debts-table"
        />
      </div>
    </div>
  );
}
