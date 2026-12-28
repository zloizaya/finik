'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Checkbox, DropdownMenu, Select } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Table } from '@gravity-ui/uikit';
import {
  Calendar,
  CircleInfo,
  ClockArrowRotateLeft,
  EllipsisVertical,
  Pencil,
  Plus,
  TrashBin,
  Wallet,
} from '@gravity-ui/icons';
import { navigateToPayrollEmployeeHistory } from '../../../app/router';
import { formatDateRu } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { nextSortOrder, useHashFilters, type SortOrder } from '../../../shared/lib/use-hash-filters';
import {
  useAllEmployeesQuery,
  useCancelPayrollMutation,
  useDeletePayrollMutation,
  usePayrollPaymentsQuery,
  useRecalculatePayrollMutation,
} from '../api/payroll-api';
import {
  PAYROLL_STATUS_LABEL,
  type PayrollPayment,
  type PayrollPaymentStatus,
} from '../../../entities/employee';
import { ConfirmDialog, DataPagination, ErrorState } from '../../../shared/ui';
import {
  DataCard,
  DataCardList,
  DataCardRow,
  NumberCell,
  ResponsiveFilters,
  SortableHeader,
  TableSkeleton,
} from '../../../shared/ui/data-table';
import { useSettingsQuery, useUpdateSettingMutation } from '../../settings/api/settings-api';
import {
  PAYROLL_AMOUNT_DISPLAY_KEY,
  payrollDisplayPaidAmount,
  payrollDisplayPayableAmount,
  payrollDisplayRemainingAmount,
  resolvePayrollAmountDisplayMode,
} from '../lib/amount-display';
import { PayrollDetailsModal } from './payroll-details-modal';
import { PayrollFormModal } from './payroll-form-modal';
import { PayrollPayModal } from './payroll-pay-modal';
import { humanizePayrollError, type PayrollSetupTab } from '../lib/payroll-errors';
import {
  EmployeeSearchSelect,
  GravityTableFrame,
  PayrollBadge,
  PayrollDisabledHint,
  PayrollEmptyState,
  PayrollField,
  PayrollNotice,
  PeriodPresets,
} from './payroll-ui';
import styles from './payroll-ui.module.css';

type PaymentPeriod = 'all' | 'current' | 'previous' | 'quarter' | 'year';
type PayrollStatusFilter = 'all' | PayrollPaymentStatus;

interface AccrualFilters {
  employee: string;
  employeeId: string;
  status: PayrollStatusFilter;
  period: PaymentPeriod;
  sort: string;
  order: SortOrder;
  page: number;
  perPage: number;
}

const DEFAULT_FILTERS: AccrualFilters = {
  employee: 'all',
  employeeId: '',
  status: 'all',
  period: 'all',
  sort: 'period',
  order: 'desc',
  page: 1,
  perPage: 20,
};

const PAYMENT_SORT_FIELDS = [
  'period',
  'employee',
  'gross',
  'ndfl',
  'contributions',
  'net',
  'status',
  'createdAt',
];

const PAYMENT_DEFAULT_ORDER: Record<string, SortOrder> = {
  period: 'desc',
  employee: 'asc',
  gross: 'desc',
  ndfl: 'desc',
  contributions: 'desc',
  net: 'desc',
  status: 'asc',
  createdAt: 'desc',
};

const PER_PAGE_OPTIONS = [20, 50, 100, 200];

const PERIOD_OPTIONS: Array<{ value: PaymentPeriod; label: string }> = [
  { value: 'all', label: 'Весь период' },
  { value: 'current', label: 'Текущий месяц' },
  { value: 'previous', label: 'Прошлый месяц' },
  { value: 'quarter', label: 'Квартал' },
  { value: 'year', label: 'Год' },
];

const STATUS_OPTIONS = [
  { value: 'all', content: 'Все статусы' },
  { value: 'calculated', content: 'Начислено' },
      { value: 'partially_paid', content: 'Частично выплачено' },
  { value: 'paid', content: 'Выплачено' },
  { value: 'cancelled', content: 'Отменено' },
];

function parseFilters(params: URLSearchParams): AccrualFilters {
  const status = params.get('status');
  const period = params.get('period');
  const sortRaw = params.get('sort') ?? DEFAULT_FILTERS.sort;
  const pageRaw = Number(params.get('page'));
  const perPageRaw = Number(params.get('perPage'));
  const employeeRaw = params.get('employee') ?? params.get('employeeId') ?? 'all';
  return {
    employee: /^\d+$/.test(employeeRaw) ? employeeRaw : 'all',
    // Алиас employeeId нормализуется при обновлении, чтобы фильтр сбрасывался корректно.
    employeeId: '',
    status:
      status === 'calculated' || status === 'paid' || status === 'partially_paid' || status === 'cancelled'
        ? status
        : 'all',
    period:
      period === 'current' || period === 'previous' || period === 'quarter' || period === 'year'
        ? period
        : 'all',
    sort: PAYMENT_SORT_FIELDS.includes(sortRaw) ? sortRaw : DEFAULT_FILTERS.sort,
    order: params.get('order') === 'asc' ? 'asc' : 'desc',
    page: Number.isFinite(pageRaw) && pageRaw > 0 ? Math.floor(pageRaw) : 1,
    perPage: PER_PAGE_OPTIONS.includes(perPageRaw) ? perPageRaw : DEFAULT_FILTERS.perPage,
  };
}

function pad(value: number): string {
  return String(value).padStart(2, '0');
}

function paymentRangeValues(period: PaymentPeriod, now = new Date()): { from: string | null; to: string | null } {
  if (period === 'all') return { from: null, to: null };
  const year = now.getFullYear();
  const month = now.getMonth();
  const format = (date: Date): string =>
    `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
  if (period === 'year') return { from: `${year}-01-01`, to: `${year}-12-31` };
  if (period === 'quarter') {
    const start = Math.floor(month / 3) * 3;
    return { from: format(new Date(year, start, 1)), to: format(new Date(year, start + 3, 0)) };
  }
  const offset = period === 'previous' ? -1 : 0;
  const startDate = new Date(year, month + offset, 1);
  return {
    from: format(new Date(startDate.getFullYear(), startDate.getMonth(), 1)),
    to: format(new Date(startDate.getFullYear(), startDate.getMonth() + 1, 0)),
  };
}

function formatPeriodMonth(start: string): string {
  const [year, month] = start.split('-').map(Number);
  if (!Number.isFinite(year) || !Number.isFinite(month) || month < 1) return '';
  const raw = new Intl.DateTimeFormat('ru-RU', { month: 'long', year: 'numeric' }).format(
    new Date(year, month - 1, 1),
  );
  return raw.charAt(0).toUpperCase() + raw.slice(1);
}

function statusTone(status: PayrollPaymentStatus): 'info' | 'success' | 'neutral' {
  if (status === 'paid') return 'success';
  if (status === 'cancelled') return 'neutral';
  return 'info';
}

/** Начисления ФОТ: фильтры, таблица/карточки, действия и диалоги. */
export function PayrollAccrualsPanel({
  onCalculate,
  onNavigateTab,
}: {
  onCalculate: () => void;
  onNavigateTab: (tab: string, setupTab?: PayrollSetupTab) => void;
}) {
  const [filters, update] = useHashFilters(DEFAULT_FILTERS, parseFilters);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<PayrollPayment | null>(null);
  const [paying, setPaying] = useState<PayrollPayment | null>(null);
  const [cancelling, setCancelling] = useState<PayrollPayment | null>(null);
  const [deleting, setDeleting] = useState<PayrollPayment | null>(null);
  const [recalculating, setRecalculating] = useState<PayrollPayment | null>(null);
  const [detailPayment, setDetailPayment] = useState<PayrollPayment | null>(null);
  const [setupError, setSetupError] = useState<{ message: string; setupTab?: PayrollSetupTab } | null>(null);

  const employeesQuery = useAllEmployeesQuery();
  const cancelMutation = useCancelPayrollMutation();
  const deleteMutation = useDeletePayrollMutation();
  const recalculateMutation = useRecalculatePayrollMutation();
  const settingsQuery = useSettingsQuery();
  const updateSettingMutation = useUpdateSettingMutation();
  const amountDisplay = settingsQuery.data?.find((item) => item.key === PAYROLL_AMOUNT_DISPLAY_KEY)?.value;
  const displayMode = resolvePayrollAmountDisplayMode(amountDisplay);
  const canCreate = usePermission(PERMISSIONS.payrollCreate);
  const canRecalculate = usePermission(PERMISSIONS.payrollRecalculate);
  const canPay = usePermission(PERMISSIONS.payrollPay);
  const canCancel = usePermission(PERMISSIONS.payrollCancel);
  const canDelete = usePermission(PERMISSIONS.payrollDelete);
  const canUpdate = usePermission(PERMISSIONS.payrollUpdate);

  const employeePositions = useMemo(() => {
    const map = new Map<number, string>();
    for (const employee of employeesQuery.data ?? []) {
      map.set(employee.id, employee.position);
    }
    return map;
  }, [employeesQuery.data]);

  const range = useMemo(() => paymentRangeValues(filters.period), [filters.period]);
  const paymentsQuery = usePayrollPaymentsQuery(
    {
      employeeId: filters.employee === 'all' ? null : Number(filters.employee),
      status: filters.status === 'all' ? null : filters.status,
      from: range.from,
      to: range.to,
      sort: filters.sort,
      order: filters.order,
    },
    filters.page,
    filters.perPage,
  );

  const changeSort = (field: string): void => {
    const next = nextSortOrder(
      filters.sort,
      filters.order,
      field,
      PAYMENT_DEFAULT_ORDER[field] ?? 'asc',
    );
    update({ sort: next.sort, order: next.order, page: 1 });
  };

  const resetPaymentFilters = (): void =>
    update({ employee: 'all', status: 'all', period: 'all', page: 1 });

  const paymentFilterCount =
    (filters.employee !== 'all' ? 1 : 0)
    + (filters.status !== 'all' ? 1 : 0)
    + (filters.period !== 'all' ? 1 : 0);

  const handleActionError = (error: unknown, title: string): void => {
    const human = humanizePayrollError(error, title);
    setSetupError({ message: human.message, setupTab: human.setupTab });
    notifyError(human.title, human.message);
  };

  const runCancel = (payment: PayrollPayment): void => {
    cancelMutation
      .mutateAsync(payment.id)
      .then(() => {
        notifySuccess('Начисление отменено', payment.employeeName);
        setCancelling(null);
      })
      .catch((error: unknown) => {
        handleActionError(error, 'Не удалось отменить начисление');
      });
  };

  const runDelete = (payment: PayrollPayment): void => {
    deleteMutation
      .mutateAsync(payment.id)
      .then(() => {
        notifySuccess('Начисление удалено', payment.employeeName);
        setDeleting(null);
      })
      .catch((error: unknown) => handleActionError(error, 'Не удалось удалить начисление'));
  };

  const runRecalculate = (payment: PayrollPayment): void => {
    recalculateMutation
      .mutateAsync(payment.id)
      .then((updated) => {
        notifySuccess(
          'Начисление пересчитано',
          `${updated.employeeName}: начислено ${formatKopecks(updated.grossAmount, updated.currency)}, к выплате (${displayMode}) ${formatKopecks(payrollDisplayPayableAmount(updated, displayMode), updated.currency)}`,
        );
        setRecalculating(null);
      })
      .catch((error: unknown) => {
        handleActionError(error, 'Не удалось пересчитать начисление');
        setRecalculating(null);
      });
  };

  const rowActions = (payment: PayrollPayment): DropdownMenuItem[] => {
    const items: DropdownMenuItem[] = [
      {
        action: () => navigateToPayrollEmployeeHistory(payment.employeeId),
        text: 'История начислений и выплат',
      },
      {
        action: () => setDetailPayment(payment),
        text: 'Детали расчёта',
        iconStart: <CircleInfo width={16} height={16} aria-hidden />,
      },
    ];
    if (payment.status === 'calculated') {
      if (canRecalculate) {
        items.push({
          action: () => setRecalculating(payment),
          text: 'Пересчитать',
          iconStart: <ClockArrowRotateLeft width={16} height={16} aria-hidden />,
        });
      }
      if (canPay) {
        items.push({
          action: () => setPaying(payment),
          text: 'Выплатить',
          iconStart: <Wallet width={16} height={16} aria-hidden />,
        });
      }
      if (canUpdate) {
        items.push({
          action: () => setEditing(payment),
          text: 'Изменить период',
          iconStart: <Pencil width={16} height={16} aria-hidden />,
        });
      }
      if (canCancel) {
        items.push({
          action: () => setCancelling(payment),
          text: 'Отменить',
          theme: 'danger',
          iconStart: <TrashBin width={16} height={16} aria-hidden />,
        });
      }
      if (canDelete) {
        items.push({
          action: () => setDeleting(payment),
          text: 'Удалить',
          theme: 'danger',
          iconStart: <TrashBin width={16} height={16} aria-hidden />,
        });
      }
    } else if (payment.status === 'partially_paid') {
      if (canPay) {
        items.push({
          action: () => setPaying(payment),
          text: 'Выплатить',
          iconStart: <Wallet width={16} height={16} aria-hidden />,
        });
      }
    } else if (payment.status === 'cancelled' && canDelete) {
      items.push({
        action: () => setDeleting(payment),
        text: 'Удалить',
        theme: 'danger',
        iconStart: <TrashBin width={16} height={16} aria-hidden />,
      });
    }
    return items;
  };

  const actionsSwitcher = (payment: PayrollPayment) => {
    const items = rowActions(payment);
    if (items.length === 0) {
      return <span className={styles.muted}>—</span>;
    }
    return (
      <DropdownMenu
        items={items}
        size="s"
        switcher={
          <Button
            view="flat"
            size="s"
            aria-label={`Действия с начислением «${payment.employeeName}»`}
            qa={`payroll-row-actions-${payment.id}`}
          >
            <Button.Icon>
              <EllipsisVertical width={16} height={16} aria-hidden />
            </Button.Icon>
          </Button>
        }
      />
    );
  };

  const paymentColumns: TableColumnConfig<PayrollPayment>[] = [
    {
      id: 'period',
      name: () => (
        <SortableHeader
          label="Период"
          field="period"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: 'calc((100% - 44px) * 0.16)',
      template: (payment) => (
        <div className={styles.stackCell}>
          <span className={styles.periodRange}>
            {formatDateRu(payment.periodStart)} — {formatDateRu(payment.periodEnd)}
          </span>
          <span className={styles.subLine}>{formatPeriodMonth(payment.periodStart)}</span>
        </div>
      ),
    },
    {
      id: 'employee',
      name: () => (
        <SortableHeader
          label="Сотрудник"
          field="employee"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: 'calc((100% - 44px) * 0.20)',
      template: (payment) => (
        <div className={styles.stackCell}>
          <button
            type="button"
            className={styles.linkButton}
            onClick={() => navigateToPayrollEmployeeHistory(payment.employeeId)}
            title="Открыть историю начислений и выплат"
          >
            {payment.employeeName}
          </button>
          <span className={styles.subLine}>{employeePositions.get(payment.employeeId) ?? '—'}</span>
        </div>
      ),
    },
    {
      id: 'gross',
      name: () => (
        <SortableHeader
          label="Начислено"
          field="gross"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
          align="end"
        />
      ),
      align: 'end',
      width: 'calc((100% - 44px) * 0.19)',
      template: (payment) => (
        <div className={styles.moneyStack}>
          <span className={styles.strong}>
            <NumberCell value={formatKopecks(payment.grossAmount, payment.currency)} />
          </span>
          <span className={styles.moneySubLine}>
            НДФЛ: {formatKopecks(payment.ndfl, payment.currency)}
          </span>
          <span className={styles.moneySubLine}>
            Взносы: {formatKopecks(payment.contributions, payment.currency)}
          </span>
        </div>
      ),
    },
    {
      id: 'net',
      name: () => (
        <SortableHeader
          label={`К выплате (${displayMode})`}
          field="net"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
          align="end"
        />
      ),
      align: 'end',
      width: 'calc((100% - 44px) * 0.28)',
      template: (payment) => (
        <div className={styles.moneyStack}>
          <span className={styles.strong}>
            <NumberCell
              value={formatKopecks(payrollDisplayPayableAmount(payment, displayMode), payment.currency)}
            />
          </span>
          <span className={styles.moneySubLine}>
            Выплачено: {formatKopecks(payrollDisplayPaidAmount(payment, displayMode), payment.currency)}
          </span>
          <span className={styles.moneySubLine}>
            Остаток: {formatKopecks(payrollDisplayRemainingAmount(payment, displayMode), payment.currency)}
          </span>
        </div>
      ),
    },
    {
      id: 'status',
      name: () => (
        <SortableHeader
          label="Статус"
          field="status"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: 'calc((100% - 44px) * 0.17)',
      template: (payment) => (
        <div className={styles.statusCell}>
          <PayrollBadge tone={statusTone(payment.status)}>
            {PAYROLL_STATUS_LABEL[payment.status]}
          </PayrollBadge>
          {payment.status === 'calculated' && payment.salaryStale ? (
            <span data-qa={`payroll-stale-badge-${payment.id}`}>
              <PayrollBadge tone="warning">Оклад изменён — требуется пересчёт</PayrollBadge>
            </span>
          ) : null}
        </div>
      ),
    },
    {
      id: 'actions',
      name: '',
      template: actionsSwitcher,
      width: 44,
      align: 'end',
    },
  ];
  return (
    <div className={styles.panel} data-qa="payroll-accruals-panel">
      <div className={styles.sectionHeader}>
        <div className={styles.stack} style={{ gap: 2 }}>
          <h2 className={styles.sectionTitle}>Начисления</h2>
          <span className={styles.hint}>
            Начисления ФОТ по сотрудникам за выбранный период. Один расчёт — один календарный месяц.
          </span>
        </div>
        <div className={styles.cardActions}>
          <PayrollDisabledHint
            disabled={!canCreate}
            reason="Недостаточно прав для создания начисления"
          >
            <Button
              view="outlined"
              disabled={!canCreate}
              onClick={() => setCreateOpen(true)}
              qa="payroll-create-button"
            >
              <Button.Icon>
                <Plus width={16} height={16} aria-hidden />
              </Button.Icon>
              Новое начисление
            </Button>
          </PayrollDisabledHint>
        </div>
      </div>

      <div className={styles.card}>
        <ResponsiveFilters activeCount={paymentFilterCount} onReset={resetPaymentFilters}>
          <PayrollField label="Сотрудник" htmlFor="payroll-employee-filter">
            <EmployeeSearchSelect
              id="payroll-employee-filter"
              employees={employeesQuery.data ?? []}
              value={filters.employee}
              onChange={(value) => update({ employee: value || 'all', page: 1 })}
              includeAll
              label={undefined}
              width={280}
              qa="payroll-employee-filter"
            />
          </PayrollField>
          <PayrollField label="Статус" htmlFor="payroll-status-filter">
            <Select
              id="payroll-status-filter"
              width={200}
              value={[filters.status]}
              options={STATUS_OPTIONS}
              onUpdate={(value) =>
                update({ status: (value[0] ?? 'all') as PayrollStatusFilter, page: 1 })
              }
              qa="payroll-status-filter"
            />
          </PayrollField>
          <div className={styles.field}>
            <span className={styles.fieldLabel}>Период</span>
            <PeriodPresets
              value={filters.period}
              onChange={(value) => update({ period: value, page: 1 })}
              options={PERIOD_OPTIONS}
              ariaLabel="Период начислений"
            />
          </div>
          <div className={styles.field}>
            <span className={styles.fieldLabel}>Суммы</span>
            <Checkbox
              checked={displayMode === 'gross'}
              disabled={updateSettingMutation.isPending}
              onUpdate={(checked) => {
                updateSettingMutation.mutate(
                  { key: PAYROLL_AMOUNT_DISPLAY_KEY, value: checked ? 'gross' : 'net' },
                  {
                    onError: (error) => notifyError('Не удалось сохранить настройку', error.message),
                  },
                );
              }}
              qa="payroll-amount-display-toggle"
            >
              «К выплате» до НДФЛ (gross); иначе — на руки (net)
            </Checkbox>
          </div>
        </ResponsiveFilters>
      </div>

      {setupError ? (
        <PayrollNotice tone="warning" role="alert">
          <div className={styles.stack} style={{ gap: 8 }}>
            <span>{setupError.message}</span>
            {setupError.setupTab ? (
              <div>
                <Button
                  view="outlined"
                  size="s"
                  onClick={() => onNavigateTab(setupError.setupTab === 'policies' ? 'policies' : 'calendar')}
                >
                  {setupError.setupTab === 'policies' ? 'Открыть политики' : 'Открыть календарь'}
                </Button>
              </div>
            ) : null}
          </div>
        </PayrollNotice>
      ) : null}

      {paymentsQuery.isLoading ? (
        <TableSkeleton rows={8} columns={8} label="Загрузка начислений" />
      ) : paymentsQuery.isError ? (
        <ErrorState
          message="Не удалось загрузить начисления. Проверьте соединение и повторите попытку."
          onRetry={() => void paymentsQuery.refetch()}
        />
      ) : !paymentsQuery.data || paymentsQuery.data.items.length === 0 ? (
        <PayrollEmptyState
          title={paymentFilterCount > 0 ? 'Ничего не найдено' : 'Начислений пока нет'}
          description={
            paymentFilterCount > 0
              ? 'Измените фильтры или сбросьте их, чтобы увидеть все начисления.'
              : 'Рассчитайте ФОТ за месяц или создайте начисление вручную одному сотруднику.'
          }
          action={
            paymentFilterCount > 0 ? (
              <Button view="outlined" onClick={resetPaymentFilters}>
                Сбросить фильтры
              </Button>
            ) : (
              <>
                <Button view="action" onClick={onCalculate} qa="payroll-empty-calculate">
                  <Button.Icon>
                    <Calendar width={16} height={16} aria-hidden />
                  </Button.Icon>
                  Рассчитать ФОТ
                </Button>
                {canCreate ? (
                  <Button view="outlined" onClick={() => setCreateOpen(true)}>
                    Новое начисление
                  </Button>
                ) : null}
              </>
            )
          }
          qa="payroll-accruals-empty"
        />
      ) : (
        <>
          <div className={styles.sectionHeader}>
            <span className={styles.hint}>
              Показано {paymentsQuery.data.items.length} из {paymentsQuery.data.total} начислений
            </span>
          </div>
          <GravityTableFrame>
            <Table
              columns={paymentColumns}
              data={paymentsQuery.data.items}
              getRowId={(payment) => String(payment.id)}
              width="max"
              wordWrap
              qa="payroll-table"
              aria-label="Начисления ФОТ"
            />
          </GravityTableFrame>
          <DataCardList label="Начисления ФОТ" busy={paymentsQuery.isFetching}>
            {paymentsQuery.data.items.map((payment) => (
              <DataCard
                key={payment.id}
                title={payment.employeeName}
                subtitle={`${formatDateRu(payment.periodStart)} — ${formatDateRu(payment.periodEnd)} · ${formatPeriodMonth(payment.periodStart)}`}
                badge={
                  <>
                    <PayrollBadge tone={statusTone(payment.status)}>
                      {PAYROLL_STATUS_LABEL[payment.status]}
                    </PayrollBadge>
                    {payment.status === 'calculated' && payment.salaryStale ? (
                      <span data-qa={`payroll-stale-badge-mobile-${payment.id}`}>
                        <PayrollBadge tone="warning">Оклад изменён — требуется пересчёт</PayrollBadge>
                      </span>
                    ) : null}
                  </>
                }
                actions={actionsSwitcher(payment)}
              >
                <DataCardRow label="Должность">
                  {employeePositions.get(payment.employeeId) ?? '—'}
                </DataCardRow>
                <DataCardRow label="Начислено">
                  <NumberCell value={formatKopecks(payment.grossAmount, payment.currency)} />
                </DataCardRow>
                <DataCardRow label="НДФЛ">
                  <NumberCell value={formatKopecks(payment.ndfl, payment.currency)} />
                </DataCardRow>
                <DataCardRow label="Взносы">
                  <NumberCell value={formatKopecks(payment.contributions, payment.currency)} />
                </DataCardRow>
                <DataCardRow label={`К выплате (${displayMode})`}>
                  <span className={styles.strong}>
                    <NumberCell
                      value={formatKopecks(
                        payrollDisplayPayableAmount(payment, displayMode),
                        payment.currency,
                      )}
                    />
                  </span>
                </DataCardRow>
                <DataCardRow label="Выплачено">
                  <NumberCell
                    value={formatKopecks(
                      payrollDisplayPaidAmount(payment, displayMode),
                      payment.currency,
                    )}
                  />
                </DataCardRow>
                <DataCardRow label="Остаток">
                  <NumberCell
                    value={formatKopecks(
                      payrollDisplayRemainingAmount(payment, displayMode),
                      payment.currency,
                    )}
                  />
                </DataCardRow>
              </DataCard>
            ))}
          </DataCardList>
          <DataPagination
            page={paymentsQuery.data}
            onPageChange={(page, perPage) => update({ page, perPage })}
          />
        </>
      )}

      <PayrollFormModal
        open={createOpen}
        onClose={() => setCreateOpen(false)}
        onOpenSetupTab={(tab) => {
          setCreateOpen(false);
          onNavigateTab(tab === 'policies' ? 'policies' : 'calendar', tab);
        }}
      />
      <PayrollFormModal
        open={editing !== null}
        payment={editing}
        onClose={() => setEditing(null)}
        onOpenSetupTab={(tab) => {
          setEditing(null);
          onNavigateTab(tab === 'policies' ? 'policies' : 'calendar', tab);
        }}
      />
      <PayrollPayModal open={paying !== null} payment={paying} onClose={() => setPaying(null)} />
      <PayrollDetailsModal
        open={detailPayment !== null}
        payment={detailPayment}
        onClose={() => setDetailPayment(null)}
      />

      <ConfirmDialog
        open={recalculating !== null}
        title="Пересчитать начисление?"
        message={
          <>
            Начисление для <b>{recalculating?.employeeName}</b> будет пересчитано по актуальной политике ФОТ
            и производственному календарю. Ранее введённые ручные корректировки будут учтены заново.
          </>
        }
        confirmLabel="Пересчитать"
        loading={recalculateMutation.isPending}
        onConfirm={() => recalculating && void runRecalculate(recalculating)}
        onClose={() => setRecalculating(null)}
      />

      <ConfirmDialog
        open={cancelling !== null}
        title="Отменить начисление?"
        message={
          <>
            Начисление для <b>{cancelling?.employeeName}</b> ({cancelling ? formatDateRu(cancelling.periodStart) : ''}{' '}
            — {cancelling ? formatDateRu(cancelling.periodEnd) : ''}) будет отменено и исключится из отчёта.
          </>
        }
        confirmLabel="Отменить"
        danger
        loading={cancelMutation.isPending}
        onConfirm={() => cancelling && void runCancel(cancelling)}
        onClose={() => setCancelling(null)}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить начисление?"
        message={
          <>
            Начисление для <b>{deleting?.employeeName}</b> будет удалено безвозвратно. Если оно уже выплачено,
            удаление невозможно — сначала проверьте статус.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => deleting && void runDelete(deleting)}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}


