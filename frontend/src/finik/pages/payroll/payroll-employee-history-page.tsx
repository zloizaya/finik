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
import { Button, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowLeft } from '@gravity-ui/icons';
import {
  currentPayrollEmployeeHistoryId,
  navigate,
  navigateToEmployee,
} from '../../app/router';
import { formatDateRu } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { DataPagination, EmptyState, ErrorState, SectionLoader } from '../../shared/ui';
import { useEmployeePayrollHistoryQuery } from '../../features/payroll/api/payroll-api';
import { usePayrollAmountDisplayMode } from '../../features/payroll/lib/amount-display';
import { PayrollBadge } from '../../features/payroll/ui/payroll-ui';
import type {
  PayrollHistoryItem,
  PayrollHistoryItemType,
} from '../../entities/payroll-history';
import styles from './payroll-employee-history-page.module.css';

const STATUS_LABEL: Record<string, string> = {
  draft: 'Черновик',
  calculated: 'Начислено',
  approved: 'Утверждено',
  partially_paid: 'Частично выплачено',
  paid: 'Выплачено',
  cancelled: 'Отменено',
};

function statusLabel(status: string): string {
  return STATUS_LABEL[status] ?? (status || '—');
}

function statusTone(status: string, type: PayrollHistoryItemType): 'info' | 'success' | 'warning' | 'danger' | 'neutral' {
  if (type === 'payment' || status === 'paid') return 'success';
  if (status === 'partially_paid') return 'warning';
  if (status === 'cancelled') return 'danger';
  if (status === 'calculated' || status === 'approved') return 'info';
  return 'neutral';
}

function formatHistoryDate(value: string): string {
  if (!value) return '—';
  return formatDateRu(value.slice(0, 10));
}

function typeLabel(type: PayrollHistoryItemType): string {
  return type === 'payment' ? 'Выплата' : 'Начисление';
}

export function PayrollEmployeeHistoryPage() {
  const displayMode = usePayrollAmountDisplayMode();
  const isGross = displayMode === 'gross';
  const employeeId = currentPayrollEmployeeHistoryId();
  const [pagination, setPagination] = useState({ page: 1, perPage: 20 });
  const query = useEmployeePayrollHistoryQuery(
    employeeId,
    pagination.page,
    pagination.perPage,
    employeeId !== null,
  );
  const history = query.data;

  const columns = useMemo<TableColumnConfig<PayrollHistoryItem>[]>(
    () => [
      {
        id: 'date',
        name: 'Дата',
        width: '12%',
        template: (item) => (
          <span className={styles.dateCell}>{formatHistoryDate(item.date)}</span>
        ),
      },
      {
        id: 'type',
        name: 'Тип',
        width: '13%',
        template: (item) => (
          <PayrollBadge tone={item.type === 'payment' ? 'success' : 'info'}>
            {typeLabel(item.type)}
          </PayrollBadge>
        ),
      },
      {
        id: 'document',
        name: 'Основание / документ',
        width: '40%',
        template: (item) => (
          <div className={styles.cellStack}>
            <Text variant="body-1">{item.document || '—'}</Text>
            <Text variant="caption-2" color="secondary">
              {item.sourceLabel}
              {item.sourceId > 0 ? ` #${item.sourceId}` : ''}
              {item.periodStart && item.periodEnd
                ? ` · ${formatHistoryDate(item.periodStart)} — ${formatHistoryDate(item.periodEnd)}`
                : ''}
            </Text>
          </div>
        ),
      },
      {
        id: 'amount',
        name: 'Сумма',
        align: 'end',
        width: '20%',
        template: (item) => (
          <span className={styles.amountCell}>
            {formatKopecks(isGross && item.type === 'accrual' ? item.grossAmount : item.amount, item.currency)}
          </span>
        ),
      },
      {
        id: 'status',
        name: 'Статус',
        width: '15%',
        template: (item) => (
          <PayrollBadge tone={statusTone(item.status, item.type)}>
            {statusLabel(item.status)}
          </PayrollBadge>
        ),
      },
    ],
    [isGross],
  );

  if (employeeId === null) {
    return (
      <div className={styles.page} data-qa="payroll-employee-history-page">
        <EmptyState
          title="Сотрудник не найден"
          description="Не указан идентификатор сотрудника для просмотра истории начислений и выплат."
          action={
            <Button view="outlined" onClick={() => navigate('payroll')} qa="payroll-history-back">
              К начислениям
            </Button>
          }
        />
      </div>
    );
  }

  return (
    <div className={styles.page} data-qa="payroll-employee-history-page">
      <header className={styles.header}>
        <div className={styles.headerMain}>
          <nav className={styles.breadcrumbs} aria-label="Хлебные крошки">
            <button type="button" className={styles.crumb} onClick={() => navigate('payroll')}>
              Зарплата
            </button>
            <span className={styles.crumbSep} aria-hidden>
              →
            </span>
            <button
              type="button"
              className={styles.crumb}
              onClick={() => navigateToEmployee(employeeId)}
            >
              Сотрудник
            </button>
            <span className={styles.crumbSep} aria-hidden>
              →
            </span>
            <span className={styles.crumbCurrent} aria-current="page">
              История начислений и выплат
            </span>
          </nav>
          <h1 className={styles.title}>
            {history ? history.employee.fullName : 'История начислений и выплат'}
          </h1>
          {history ? (
            <p className={styles.subtitle}>
              {[history.employee.position, history.employee.status]
                .filter(Boolean)
                .join(' · ') || 'История начислений и выплат сотрудника'}
            </p>
          ) : null}
        </div>
        <div className={styles.headerActions}>
          <Button
            view="flat"
            onClick={() => navigateToEmployee(employeeId)}
            qa="payroll-history-employee"
          >
            Карточка сотрудника
          </Button>
          <Button
            view="outlined"
            onClick={() => navigate('payroll')}
            qa="payroll-history-back"
          >
            <Button.Icon>
              <ArrowLeft width={16} height={16} aria-hidden />
            </Button.Icon>
            К начислениям
          </Button>
        </div>
      </header>

      {query.isLoading ? (
        <SectionLoader />
      ) : query.isError ? (
        <ErrorState
          message={
            query.error instanceof Error
              ? query.error.message
              : 'Не удалось загрузить историю начислений и выплат'
          }
          onRetry={() => void query.refetch()}
        />
      ) : !history || history.items.length === 0 ? (
        <EmptyState
          title="История пуста"
          description="У сотрудника пока нет начислений и выплат."
        />
      ) : (
        <>
          {history.totalsByCurrency.length > 0 ? (
            <div className={styles.totals} data-qa="payroll-history-totals">
              {history.totalsByCurrency.map((total) => (
                <div
                  key={total.currency}
                  className={styles.totalCard}
                  data-qa={`payroll-history-total-${total.currency}`}
                >
                  <Text variant="caption-2" color="secondary">
                    {total.currency} · к выплате ({displayMode})
                  </Text>
                  <Text variant="subheader-2">
                    {formatKopecks(isGross ? total.grossAccrued : total.accrued, total.currency)}
                  </Text>
                  <Text variant="caption-2" color="secondary">
                    Выплачено {formatKopecks(isGross ? total.grossPaid : total.paid, total.currency)}
                  </Text>
                  <Text
                    variant="body-1"
                    className={(isGross ? total.grossRemaining : total.remaining) > 0 ? styles.totalRemaining : undefined}
                  >
                    Остаток к выплате {formatKopecks(isGross ? total.grossRemaining : total.remaining, total.currency)}
                  </Text>
                </div>
              ))}
            </div>
          ) : null}

          <div className={styles.tableCard}>
            <Table
              width="max"
              wordWrap
              columns={columns}
              data={history.items}
              getRowId={(item) => item.id}
              qa="payroll-history-table"
              aria-label="История начислений и выплат"
            />
          </div>
          <DataPagination
            page={history}
            onPageChange={(page, perPage) => setPagination({ page, perPage })}
          />
        </>
      )}
    </div>
  );
}
