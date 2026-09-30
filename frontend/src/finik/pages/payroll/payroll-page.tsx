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

import { useState } from 'react';
import { useRef } from 'react';
import { Button, Dialog, DropdownMenu, Label, Select, Table, TextInput } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Tabs } from '@gravity-ui/uikit/legacy';
import type { TabsItemProps } from '@gravity-ui/uikit/legacy';
import { DatePicker } from '@gravity-ui/date-components';
import { Calendar, Pencil, Plus, TrashBin, Wallet } from '@gravity-ui/icons';
import {
  useAllEmployeesQuery,
  useCalculatePayrollMutation,
  useCancelPayrollMutation,
  useDeletePayrollMutation,
  usePayrollPaymentsQuery,
} from '../../features/payroll/api/payroll-api';
import { PayrollFormModal } from '../../features/payroll/ui/payroll-form-modal';
import { PayrollPayModal } from '../../features/payroll/ui/payroll-pay-modal';
import { ConfirmDialog } from '../../shared/ui/confirm-dialog';
import { usePayrollReportQuery } from '../../features/reports/api/report-api';
import { formatDateRu } from '../../shared/lib/date';
import { UI_DATE_FORMAT, fromApiDate, isRangeValid, toApiDate } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ReportWarnings } from '../../shared/ui/report-warnings';
import {
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  SectionLoader,
  StatRow,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import {
  PAYROLL_STATUS_LABEL,
  type PayrollPayment,
  type PayrollPaymentStatus,
} from '../../entities/employee';
import styles from './payroll-page.module.css';

const TAB_ITEMS: TabsItemProps[] = [
  { id: 'payments', title: 'Начисления' },
  { id: 'report', title: 'Отчёт по ФОТ' },
];

const STATUS_THEMES: Record<PayrollPaymentStatus, 'info' | 'success' | 'unknown'> = {
  calculated: 'info',
  paid: 'success',
  cancelled: 'unknown',
};

type ReportRangeKey = 'current' | 'previous' | 'year';

const RANGE_OPTIONS = [
  { value: 'current', content: 'Текущий месяц' },
  { value: 'previous', content: 'Прошлый месяц' },
  { value: 'year', content: 'Текущий год' },
];

/** Payroll accruals (GET /payroll) and the payroll cost report (GET /reports/payroll). */
export function PayrollPage() {
  const [tab, setTab] = useState('payments');
  const [employeeFilter, setEmployeeFilter] = useState<string>('all');
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<PayrollPayment | null>(null);
  const [paying, setPaying] = useState<PayrollPayment | null>(null);
  const [cancelling, setCancelling] = useState<PayrollPayment | null>(null);
  const [deleting, setDeleting] = useState<PayrollPayment | null>(null);
  const [calculateOpen, setCalculateOpen] = useState(false);
  const paging = usePageState(25);

  const employeesQuery = useAllEmployeesQuery();
  const cancelMutation = useCancelPayrollMutation();
  const deleteMutation = useDeletePayrollMutation();
  const calculateMutation = useCalculatePayrollMutation();

  const [reportRangeKey, setReportRangeKey] = useState<ReportRangeKey>('current');
  const reportRange = reportRangeValues(reportRangeKey);
  const reportQuery = usePayrollReportQuery(reportRange.from, reportRange.to, tab === 'report');

  const employeeOptions = [
    { value: 'all', content: 'Все сотрудники' },
    ...(employeesQuery.data ?? []).map((employee) => ({
      value: String(employee.id),
      content: employee.fullName,
    })),
  ];

  const paymentsQuery = usePayrollPaymentsQuery(
    {
      employeeId: employeeFilter === 'all' ? null : Number(employeeFilter),
      status: statusFilter === 'all' ? null : (statusFilter as PayrollPaymentStatus),
    },
    paging.page,
    paging.perPage,
  );

  const runCancel = (payment: PayrollPayment): void => {
    cancelMutation
      .mutateAsync(payment.id)
      .then(() => {
        notifySuccess('Начисление аннулировано', payment.employeeName);
        setCancelling(null);
      })
      .catch((error: unknown) =>
        notifyError('Не удалось аннулировать начисление', error instanceof Error ? error.message : undefined),
      );
  };

  const runDelete = (payment: PayrollPayment): void => {
    deleteMutation
      .mutateAsync(payment.id)
      .then(() => {
        notifySuccess('Начисление удалено', payment.employeeName);
        setDeleting(null);
      })
      .catch((error: unknown) =>
        notifyError('Не удалось удалить начисление', error instanceof Error ? error.message : undefined),
      );
  };

  const rowActions = (payment: PayrollPayment): DropdownMenuItem[] => {
    const items: DropdownMenuItem[] = [];
    if (payment.status === 'calculated') {
      items.push(
        {
          action: () => setPaying(payment),
          text: 'Выплатить',
          iconStart: <Wallet width={16} height={16} />,
        },
        {
          action: () => setEditing(payment),
          text: 'Изменить период',
          iconStart: <Pencil width={16} height={16} />,
        },
        {
          action: () => setCancelling(payment),
          text: 'Аннулировать',
          theme: 'danger',
          iconStart: <TrashBin width={16} height={16} />,
        },
      );
    } else if (payment.status === 'cancelled') {
      items.push({
        action: () => setDeleting(payment),
        text: 'Удалить',
        theme: 'danger',
        iconStart: <TrashBin width={16} height={16} />,
      });
    }
    return items;
  };

  const paymentColumns: TableColumnConfig<PayrollPayment>[] = [
    {
      id: 'period',
      name: 'Период',
      template: (payment) => (
        <span className={styles.name}>
          {formatDateRu(payment.periodStart)} — {formatDateRu(payment.periodEnd)}
        </span>
      ),
    },
    { id: 'employee', name: 'Сотрудник', template: (payment) => payment.employeeName },
    {
      id: 'gross',
      name: 'Начислено',
      align: 'end',
      template: (payment) => formatKopecks(payment.grossAmount),
    },
    {
      id: 'ndfl',
      name: 'НДФЛ',
      align: 'end',
      template: (payment) => formatKopecks(payment.ndfl),
    },
    {
      id: 'contributions',
      name: 'Взносы',
      align: 'end',
      template: (payment) => formatKopecks(payment.contributions),
    },
    {
      id: 'net',
      name: 'К выплате',
      align: 'end',
      template: (payment) => (
        <span className={styles.name}>{formatKopecks(payment.netAmount)}</span>
      ),
    },
    {
      id: 'status',
      name: 'Статус',
      template: (payment) => (
        <Label size="s" theme={STATUS_THEMES[payment.status]}>
          {PAYROLL_STATUS_LABEL[payment.status]}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      template: (payment) => (
        <DropdownMenu
          aria-label={`Действия с начислением «${payment.employeeName}»`}
          items={rowActions(payment)}
        />
      ),
      width: 60,
    },
  ];

  let content: React.ReactNode;
  if (tab === 'payments') {
    if (paymentsQuery.isLoading) {
      content = <SectionLoader />;
    } else if (paymentsQuery.isError) {
      content = (
        <ErrorState message={paymentsQuery.error.message} onRetry={() => void paymentsQuery.refetch()} />
      );
    } else if (!paymentsQuery.data || paymentsQuery.data.items.length === 0) {
      content = (
        <EmptyState
          title="Начислений пока нет"
          description="Рассчитайте ФОТ за период или создайте начисление вручную"
        />
      );
    } else {
      content = (
        <>
          <Table
            columns={paymentColumns}
            data={paymentsQuery.data.items}
            getRowId={(payment) => String(payment.id)}
            width="max"
            qa="payroll-table"
          />
          <DataPagination page={paymentsQuery.data} onPageChange={paging.onPageChange} />
        </>
      );
    }
  } else if (reportQuery.isLoading) {
    content = <SectionLoader />;
  } else if (reportQuery.isError) {
    content = (
      <ErrorState message={reportQuery.error.message} onRetry={() => void reportQuery.refetch()} />
    );
  } else if (!reportQuery.data) {
    content = <EmptyState title="Нет данных" description="Выберите другой период" />;
  } else {
    content = (
      <>
        <div className={styles.stats}>
          <StatRow label="Начислений" value={String(reportQuery.data.paymentsCount)} />
          <StatRow label="Выплачено" value={String(reportQuery.data.paidCount)} />
          <StatRow label="В расчёте" value={String(reportQuery.data.calculatedCount)} />
          <StatRow label="Начислено (на руки)" value={formatKopecks(reportQuery.data.gross)} />
          <StatRow label="НДФЛ" value={formatKopecks(reportQuery.data.ndfl)} />
          <StatRow label="Страховые взносы" value={formatKopecks(reportQuery.data.contributions)} />
          <StatRow label="К выплате" value={formatKopecks(reportQuery.data.net)} />
          <StatRow
            label="Полная стоимость ФОТ"
            value={formatKopecks(reportQuery.data.totalCost)}
            tone="danger"
          />
        </div>
        <ReportWarnings warnings={reportQuery.data.warnings} />
        {reportQuery.data.byEmployee.length > 0 ? (
          <Table
            columns={[
              { id: 'employee', name: 'Сотрудник', template: (row) => row.employeeName },
              {
                id: 'gross',
                name: 'Начислено',
                align: 'end',
                template: (row) => formatKopecks(row.gross),
              },
              {
                id: 'ndfl',
                name: 'НДФЛ',
                align: 'end',
                template: (row) => formatKopecks(row.ndfl),
              },
              {
                id: 'contributions',
                name: 'Взносы',
                align: 'end',
                template: (row) => formatKopecks(row.contributions),
              },
              {
                id: 'net',
                name: 'К выплате',
                align: 'end',
                template: (row) => formatKopecks(row.net),
              },
              {
                id: 'payments',
                name: 'Начислений',
                align: 'end',
                template: (row) => String(row.payments),
              },
            ]}
            data={reportQuery.data.byEmployee}
            getRowId={(row) => String(row.employeeId)}
            width="max"
            qa="payroll-report-table"
          />
        ) : (
          <EmptyState title="Нет начислений за период" description="Выберите другой период" />
        )}
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Зарплата"
        subtitle="Начисления ФОТ, выплаты и стоимость отчислений"
        actions={
          tab === 'payments' ? (
            <>
              <Button view="outlined" onClick={() => setCalculateOpen(true)} qa="payroll-calculate-button">
                <Calendar width={16} height={16} aria-hidden />
                Рассчитать ФОТ
              </Button>
              <Button view="action" onClick={() => setCreateOpen(true)} qa="payroll-create-button">
                <Plus width={16} height={16} aria-hidden />
                Новое начисление
              </Button>
            </>
          ) : undefined
        }
      />

      <Tabs size="m" activeTab={tab} items={TAB_ITEMS} onSelectTab={setTab} qa="payroll-tabs" />

      {tab === 'payments' ? (
        <FilterBar>
          <Select
            label="Сотрудник"
            width="max"
            filterable
            value={[employeeFilter]}
            options={employeeOptions}
            onUpdate={(value) => setEmployeeFilter(value[0] ?? 'all')}
            qa="payroll-employee-filter"
          />
          <Select
            label="Статус"
            width="max"
            value={[statusFilter]}
            options={[
              { value: 'all', content: 'Все' },
              { value: 'calculated', content: 'Начислено' },
              { value: 'paid', content: 'Выплачено' },
              { value: 'cancelled', content: 'Аннулировано' },
            ]}
            onUpdate={(value) => setStatusFilter(value[0] ?? 'all')}
            qa="payroll-status-filter"
          />
        </FilterBar>
      ) : (
        <FilterBar>
          <Select
            label="Период"
            width="max"
            value={[reportRangeKey]}
            options={RANGE_OPTIONS}
            onUpdate={(value) => setReportRangeKey((value[0] ?? 'current') as ReportRangeKey)}
            qa="payroll-report-range"
          />
        </FilterBar>
      )}

      <ContentCard className={styles.tableCard} ariaLabel="Данные по ФОТ">
        {content}
      </ContentCard>

      <PayrollFormModal open={createOpen} onClose={() => setCreateOpen(false)} />
      <PayrollFormModal open={editing !== null} payment={editing} onClose={() => setEditing(null)} />
      <PayrollPayModal open={paying !== null} payment={paying} onClose={() => setPaying(null)} />

      <PayrollCalculateDialog
        open={calculateOpen}
        loading={calculateMutation.isPending}
        onClose={() => setCalculateOpen(false)}
        onSubmit={async (range) => {
          try {
            const result = await calculateMutation.mutateAsync({
              periodStart: range.from,
              periodEnd: range.to,
            });
            notifySuccess(
              'Расчёт выполнен',
              `Создано: ${result.created}, пропущено: ${result.skipped}, ошибок: ${result.failed}`,
            );
            setCalculateOpen(false);
          } catch (error) {
            notifyError(
              'Не удалось рассчитать ФОТ',
              error instanceof Error ? error.message : undefined,
            );
          }
        }}
      />

      <ConfirmDialog
        open={cancelling !== null}
        title="Аннулировать начисление?"
        message={
          <>
            Начисление для <b>{cancelling?.employeeName}</b> ({cancelling?.periodStart} —{' '}
            {cancelling?.periodEnd}) будет помечено как аннулированное и исключится из отчёта.
          </>
        }
        confirmLabel="Аннулировать"
        danger
        loading={cancelMutation.isPending}
        onConfirm={() => cancelling && void runCancel(cancelling)}
        onClose={() => setCancelling(null)}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить начисление?"
        message="Аннулированное начисление будет удалено безвозвратно."
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => deleting && void runDelete(deleting)}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}

/** Период отчёта по ФОТ: текущий месяц, прошлый месяц или весь текущий год. */
function reportRangeValues(key: ReportRangeKey): { from: string; to: string } {
  const now = new Date();
  const year = now.getFullYear();
  const pad = (value: number): string => String(value).padStart(2, '0');

  if (key === 'year') {
    return { from: `${year}-01-01`, to: `${year}-12-31` };
  }

  const offset = key === 'previous' ? -1 : 0;
  const monthStart = new Date(year, now.getMonth() + offset, 1);
  const monthIndex = monthStart.getMonth();
  const lastDay = new Date(monthStart.getFullYear(), monthIndex + 1, 0).getDate();
  return {
    from: `${monthStart.getFullYear()}-${pad(monthIndex + 1)}-01`,
    to: `${monthStart.getFullYear()}-${pad(monthIndex + 1)}-${pad(lastDay)}`,
  };
}

/** Диалог массового расчёта ФОТ за период (POST /payroll/calculate). */
function PayrollCalculateDialog({
  open,
  loading,
  onClose,
  onSubmit,
}: {
  open: boolean;
  loading: boolean;
  onClose: () => void;
  onSubmit: (range: { from: string; to: string }) => Promise<void>;
}) {
  const [range, setRange] = useState(() => reportRangeValues('current'));
  const [error, setError] = useState<string | null>(null);
  const formRef = useRef<HTMLFormElement>(null);

  return (
    <Dialog open={open} onClose={onClose} qa="payroll-calculate-dialog" size="m">
      <Dialog.Header caption="Рассчитать ФОТ за период" />
      <Dialog.Body>
        <form
          ref={formRef}
          onSubmit={(event) => {
            event.preventDefault();
            if (!isRangeValid(range.from, range.to)) {
              setError('Начало периода позже конца');
              return;
            }
            setError(null);
            void onSubmit(range);
          }}
          noValidate
        >
          <div className={styles.grid}>
            <div className={styles.field}>
              <span className={styles.label}>Начало периода</span>
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(range.from)}
                onUpdate={(value) => {
                  if (value) setRange((prev) => ({ ...prev, from: toApiDate(value) }));
                }}
                className={styles.dateControl}
              />
            </div>
            <div className={styles.field}>
              <span className={styles.label}>Конец периода</span>
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(range.to)}
                onUpdate={(value) => {
                  if (value) setRange((prev) => ({ ...prev, to: toApiDate(value) }));
                }}
                className={styles.dateControl}
              />
            </div>
          </div>
          {error ? <p className={styles.negative}>{error}</p> : null}
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => formRef.current?.requestSubmit()}
        textButtonCancel="Отмена"
        textButtonApply="Рассчитать"
        loading={loading}
        propsButtonApply={{ view: 'action', qa: 'payroll-calculate-submit' }}
      />
    </Dialog>
  );
}
