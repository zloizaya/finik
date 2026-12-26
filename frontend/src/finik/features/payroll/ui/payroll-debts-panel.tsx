/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { navigateToPayrollEmployeeHistory } from '../../../app/router';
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
      width: '18%',
      template: (item) => (
        <div className={styles.cellStack}>
          <button
            type="button"
            className={styles.linkButton}
            onClick={() => navigateToPayrollEmployeeHistory(item.employeeId)}
            title="Открыть историю начислений и выплат"
          >
            {item.employeeName}
          </button>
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
      width: '20%',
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
      width: '11%',
      template: (item) => <span className={styles.nowrapCell}>{formatDebtDate(item.documentDate)}</span>,
    },
    {
      id: 'accrued',
      name: 'К выплате (net)',
      align: 'end',
      width: '13%',
      template: (item) => (
        <span className={styles.moneyCell}>{formatKopecks(item.accruedAmount, item.currency)}</span>
      ),
    },
    {
      id: 'paid',
      name: 'Выплачено',
      align: 'end',
      width: '13%',
      template: (item) => (
        <span className={styles.moneyCell}>{formatKopecks(item.paidAmount, item.currency)}</span>
      ),
    },
    {
      id: 'remaining',
      name: 'Остаток',
      align: 'end',
      width: '13%',
      template: (item) => (
        <span className={`${styles.moneyCell} ${styles.remaining}`}>
          {formatKopecks(item.remainingAmount, item.currency)}
        </span>
      ),
    },
    {
      id: 'payouts',
      name: 'Выплаты',
      width: '12%',
      template: (item) =>
        item.payouts.length === 0 ? (
          <Text color="secondary">—</Text>
        ) : (
          <div className={styles.cellStack}>
            {item.payouts.map((payout) => (
              <Text key={payout.id} variant="caption-2" className={styles.nowrapCell}>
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
            Невыплаченные остатки (после НДФЛ и удержаний) по начислениям, отпускным, пособиям и расчётам при увольнении.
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
              К выплате {formatKopecks(total.accrued, total.currency)} · выплачено{' '}
              {formatKopecks(total.paid, total.currency)}
            </Text>
          </div>
        ))}
      </div>

      <div className={styles.tableCard}>
        <Table
          width="max"
          wordWrap
          data={report.items}
          columns={columns}
          getRowId={(item) => `${item.sourceType}-${item.sourceId}`}
          qa="payroll-debts-table"
        />
      </div>
    </div>
  );
}
