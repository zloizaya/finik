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

import { useMemo, useRef, useState } from 'react';
import { Button, Dialog, DropdownMenu, Select, Table } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Tabs } from '@gravity-ui/uikit/legacy';
import type { TabsItemProps } from '@gravity-ui/uikit/legacy';
import { DatePicker } from '@gravity-ui/date-components';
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
import {
  useAllEmployeesQuery,
  useCalculatePayrollMutation,
  useCancelPayrollMutation,
  useDeletePayrollMutation,
  usePayrollPaymentsQuery,
  useRecalculatePayrollMutation,
} from '../../features/payroll/api/payroll-api';
import { PayrollDetailsModal } from '../../features/payroll/ui/payroll-details-modal';
import { SickLeavesPanel } from '../../features/payroll/ui/sick-leaves-panel';
import {
  BenefitsPanel,
  EnforcementPanel,
  NdflReportsPanel,
  SeverancePanel,
  VacationsPanel,
} from '../../features/payroll/ui/stage8-panels';
import { PayrollFormModal } from '../../features/payroll/ui/payroll-form-modal';
import { PayrollPayModal } from '../../features/payroll/ui/payroll-pay-modal';
import {
  PayrollAdjustmentsPanel,
  PayrollCalendarPanel,
  PayrollPoliciesPanel,
  PayrollProfilesPanel,
} from '../../features/payroll/ui/payroll-settings-panels';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { ConfirmDialog } from '../../shared/ui/confirm-dialog';
import { usePayrollReportQuery } from '../../features/reports/api/report-api';
import {
  UI_DATE_FORMAT,
  formatDateRu,
  fromApiDate,
  isRangeValid,
  toApiDate,
} from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { nextSortOrder, useHashFilters, type SortOrder } from '../../shared/lib/use-hash-filters';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ReportWarnings } from '../../shared/ui/report-warnings';
import {
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  PageHeader,
} from '../../shared/ui';
import {
  DataCard,
  DataCardList,
  DataCardRow,
  NumberCell,
  ResponsiveFilters,
  SortableHeader,
  StatusLabel,
  TableSkeleton,
  TwoLineCell,
} from '../../shared/ui/data-table';
import tableStyles from '../../shared/ui/data-table.module.css';
import {
  PAYROLL_STATUS_LABEL,
  type PayrollPayment,
  type PayrollPaymentStatus,
} from '../../entities/employee';
import type { PayrollReportRow } from '../../entities/report';
import styles from './payroll-page.module.css';

const TAB_ITEMS: TabsItemProps[] = [
  { id: 'payments', title: 'Начисления' },
  { id: 'adjustments', title: 'Корректировки' },
  { id: 'policies', title: 'Политики' },
  { id: 'calendar', title: 'Календарь' },
  { id: 'profiles', title: 'Профили' },
  { id: 'sick-leaves', title: 'Больничные' },
  { id: 'vacations', title: 'Отпускные' },
  { id: 'benefits', title: 'Пособия' },
  { id: 'severance', title: 'Увольнение' },
  { id: 'enforcement', title: 'Удержания' },
  { id: 'tax-reports', title: 'Отчётность НДФЛ' },
  { id: 'report', title: 'Отчёт по ФОТ' },
];

const STATUS_THEMES: Record<PayrollPaymentStatus, 'info' | 'success' | 'unknown'> = {
  calculated: 'info',
  paid: 'success',
  cancelled: 'unknown',
};

type PayrollTab =
  | 'payments'
  | 'adjustments'
  | 'policies'
  | 'calendar'
  | 'profiles'
  | 'sick-leaves'
  | 'vacations'
  | 'benefits'
  | 'severance'
  | 'enforcement'
  | 'tax-reports'
  | 'report';
type ReportRangeKey = 'current' | 'previous' | 'year';
type PayrollStatusFilter = 'all' | PayrollPaymentStatus;

interface PayrollPageFilters {
  tab: PayrollTab;
  employee: string;
  status: PayrollStatusFilter;
  range: ReportRangeKey;
  sort: string;
  order: SortOrder;
  page: number;
  perPage: number;
  reportSort: string;
  reportOrder: SortOrder;
  reportPage: number;
  reportPerPage: number;
}

const DEFAULT_FILTERS: PayrollPageFilters = {
  tab: 'payments',
  employee: 'all',
  status: 'all',
  range: 'current',
  sort: 'period',
  order: 'desc',
  page: 1,
  perPage: 20,
  reportSort: 'employee',
  reportOrder: 'asc',
  reportPage: 1,
  reportPerPage: 20,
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
const REPORT_SORT_FIELDS = ['employee', 'gross', 'ndfl', 'contributions', 'net', 'payments'];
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
const REPORT_DEFAULT_ORDER: Record<string, SortOrder> = {
  employee: 'asc',
  gross: 'desc',
  ndfl: 'desc',
  contributions: 'desc',
  net: 'desc',
  payments: 'desc',
};
const PER_PAGE_OPTIONS = [20, 50, 100, 200];

const RANGE_OPTIONS = [
  { value: 'current', content: 'Текущий месяц' },
  { value: 'previous', content: 'Прошлый месяц' },
  { value: 'year', content: 'Текущий год' },
];

const STATUS_OPTIONS = [
  { value: 'all', content: 'Все статусы' },
  { value: 'calculated', content: 'Начислено' },
  { value: 'paid', content: 'Выплачено' },
  { value: 'cancelled', content: 'Отменено' },
];

const PAYROLL_TABS: PayrollTab[] = [
  'payments',
  'adjustments',
  'policies',
  'calendar',
  'profiles',
  'sick-leaves',
  'vacations',
  'benefits',
  'severance',
  'enforcement',
  'tax-reports',
  'report',
];

function parseFilters(params: URLSearchParams): PayrollPageFilters {
  const tabParam = params.get('tab');
  const tab = PAYROLL_TABS.includes(tabParam as PayrollTab) ? (tabParam as PayrollTab) : 'payments';
  const status = params.get('status');
  const range = params.get('range');
  const sortRaw = params.get('sort') ?? DEFAULT_FILTERS.sort;
  const reportSortRaw = params.get('reportSort') ?? DEFAULT_FILTERS.reportSort;
  const pageRaw = Number(params.get('page'));
  const perPageRaw = Number(params.get('perPage'));
  const reportPageRaw = Number(params.get('reportPage'));
  const reportPerPageRaw = Number(params.get('reportPerPage'));
  const employeeRaw = params.get('employee') ?? params.get('employeeId') ?? 'all';

  return {
    tab,
    employee: /^\d+$/.test(employeeRaw) ? employeeRaw : 'all',
    status:
      status === 'calculated' || status === 'paid' || status === 'cancelled'
        ? status
        : 'all',
    range: range === 'previous' || range === 'year' ? range : 'current',
    sort: PAYMENT_SORT_FIELDS.includes(sortRaw) ? sortRaw : DEFAULT_FILTERS.sort,
    order: params.get('order') === 'asc' ? 'asc' : 'desc',
    page: Number.isFinite(pageRaw) && pageRaw > 0 ? Math.floor(pageRaw) : 1,
    perPage: PER_PAGE_OPTIONS.includes(perPageRaw) ? perPageRaw : DEFAULT_FILTERS.perPage,
    reportSort: REPORT_SORT_FIELDS.includes(reportSortRaw)
      ? reportSortRaw
      : DEFAULT_FILTERS.reportSort,
    reportOrder: params.get('reportOrder') === 'desc' ? 'desc' : 'asc',
    reportPage:
      Number.isFinite(reportPageRaw) && reportPageRaw > 0 ? Math.floor(reportPageRaw) : 1,
    reportPerPage: PER_PAGE_OPTIONS.includes(reportPerPageRaw)
      ? reportPerPageRaw
      : DEFAULT_FILTERS.reportPerPage,
  };
}

function sortReportRows(rows: PayrollReportRow[], sort: string, order: SortOrder): PayrollReportRow[] {
  const factor = order === 'asc' ? 1 : -1;
  return [...rows].sort((a, b) => {
    let result = 0;
    switch (sort) {
      case 'gross':
        result = a.gross - b.gross;
        break;
      case 'ndfl':
        result = a.ndfl - b.ndfl;
        break;
      case 'contributions':
        result = a.contributions - b.contributions;
        break;
      case 'net':
        result = a.net - b.net;
        break;
      case 'payments':
        result = a.payments - b.payments;
        break;
      default:
        result = a.employeeName.localeCompare(b.employeeName, 'ru');
    }
    return result === 0 ? a.employeeId - b.employeeId : result * factor;
  });
}

function formatPeriodMonth(start: string): string {
  const [year, month] = start.split('-').map(Number);
  if (!Number.isFinite(year) || !Number.isFinite(month) || month < 1) return '';
  return new Intl.DateTimeFormat('ru-RU', { month: 'long', year: 'numeric' }).format(
    new Date(year, month - 1, 1),
  );
}

/** Payroll accruals (GET /payroll) and the payroll cost report (GET /reports/payroll). */
export function PayrollPage() {
  const [filters, update] = useHashFilters(DEFAULT_FILTERS, parseFilters);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<PayrollPayment | null>(null);
  const [paying, setPaying] = useState<PayrollPayment | null>(null);
  const [cancelling, setCancelling] = useState<PayrollPayment | null>(null);
  const [deleting, setDeleting] = useState<PayrollPayment | null>(null);
  const [detailPayment, setDetailPayment] = useState<PayrollPayment | null>(null);
  const [calculateOpen, setCalculateOpen] = useState(false);

  const employeesQuery = useAllEmployeesQuery();
  const cancelMutation = useCancelPayrollMutation();
  const deleteMutation = useDeletePayrollMutation();
  const recalculateMutation = useRecalculatePayrollMutation();
  const calculateMutation = useCalculatePayrollMutation();
  const canRecalculate = usePermission(PERMISSIONS.payrollRecalculate);

  const employeePositions = useMemo(() => {
    const map = new Map<number, string>();
    for (const employee of employeesQuery.data ?? []) {
      map.set(employee.id, employee.position);
    }
    return map;
  }, [employeesQuery.data]);

  const reportRange = reportRangeValues(filters.range);
  const reportQuery = usePayrollReportQuery(
    reportRange.from,
    reportRange.to,
    filters.tab === 'report',
  );

  const employeeOptions = [
    { value: 'all', content: 'Все сотрудники' },
    ...(employeesQuery.data ?? []).map((employee) => ({
      value: String(employee.id),
      content: `${employee.fullName} · ${employee.position}`,
    })),
  ];

  const paymentsQuery = usePayrollPaymentsQuery(
    {
      employeeId: filters.employee === 'all' ? null : Number(filters.employee),
      status: filters.status === 'all' ? null : filters.status,
      sort: filters.sort,
      order: filters.order,
    },
    filters.page,
    filters.perPage,
  );

  const changeSort = (field: string) => {
    const next = nextSortOrder(
      filters.sort,
      filters.order,
      field,
      PAYMENT_DEFAULT_ORDER[field] ?? 'asc',
    );
    update({ ...next, page: 1 });
  };

  const changeReportSort = (field: string) => {
    const next = nextSortOrder(
      filters.reportSort,
      filters.reportOrder,
      field,
      REPORT_DEFAULT_ORDER[field] ?? 'asc',
    );
    update({ reportSort: next.sort, reportOrder: next.order, reportPage: 1 });
  };

  const resetPaymentFilters = () =>
    update({ employee: 'all', status: 'all', page: 1 });

  const paymentFilterCount =
    (filters.employee !== 'all' ? 1 : 0) + (filters.status !== 'all' ? 1 : 0);
  const reportFilterCount = filters.range !== 'current' ? 1 : 0;

  const runCancel = (payment: PayrollPayment): void => {
    cancelMutation
      .mutateAsync(payment.id)
      .then(() => {
        notifySuccess('Начисление отменено', payment.employeeName);
        setCancelling(null);
      })
      .catch((error: unknown) =>
        notifyError(
          'Не удалось отменить начисление',
          error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.',
        ),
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
        notifyError(
          'Не удалось удалить начисление',
          error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.',
        ),
      );
  };

  const runRecalculate = (payment: PayrollPayment): void => {
    recalculateMutation
      .mutateAsync(payment.id)
      .then((updated) => {
        notifySuccess(
          'Начисление пересчитано',
          `${updated.employeeName}: начислено ${formatKopecks(updated.grossAmount, updated.currency)}`,
        );
      })
      .catch((error: unknown) =>
        notifyError(
          'Не удалось пересчитать начисление',
          error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.',
        ),
      );
  };

  const rowActions = (payment: PayrollPayment): DropdownMenuItem[] => {
    const items: DropdownMenuItem[] = [
      {
        action: () => setDetailPayment(payment),
        text: 'Детали расчёта',
        iconStart: <CircleInfo width={16} height={16} />,
      },
    ];
    if (payment.status === 'calculated') {
      if (canRecalculate) {
        items.push({
          action: () => runRecalculate(payment),
          text: 'Пересчитать',
          iconStart: <ClockArrowRotateLeft width={16} height={16} />,
        });
      }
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
          text: 'Отменить',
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
          <Button view="flat" size="s" aria-label={`Действия с начислением «${payment.employeeName}»`}>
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
      width: '16%',
      template: (payment) => (
        <TwoLineCell
          primary={
            <>
              {formatDateRu(payment.periodStart)} — {formatDateRu(payment.periodEnd)}
            </>
          }
          secondary={formatPeriodMonth(payment.periodStart)}
        />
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
      width: '22%',
      template: (payment) => (
        <TwoLineCell
          primary={payment.employeeName}
          secondary={employeePositions.get(payment.employeeId)}
        />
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
      width: '13%',
      template: (payment) => (
        <NumberCell value={formatKopecks(payment.grossAmount, payment.currency)} />
      ),
    },
    {
      id: 'ndfl',
      name: 'НДФЛ',
      align: 'end',
      width: '11%',
      template: (payment) => <NumberCell value={formatKopecks(payment.ndfl, payment.currency)} />,
    },
    {
      id: 'contributions',
      name: 'Взносы',
      align: 'end',
      width: '11%',
      template: (payment) => (
        <NumberCell value={formatKopecks(payment.contributions, payment.currency)} />
      ),
    },
    {
      id: 'net',
      name: () => (
        <SortableHeader
          label="К выплате"
          field="net"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
          align="end"
        />
      ),
      align: 'end',
      width: '12%',
      template: (payment) => (
        <span className={styles.net}>
          <NumberCell value={formatKopecks(payment.netAmount, payment.currency)} />
        </span>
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
      width: '10%',
      template: (payment) => (
        <StatusLabel theme={STATUS_THEMES[payment.status]}>
          {PAYROLL_STATUS_LABEL[payment.status]}
        </StatusLabel>
      ),
    },
    {
      id: 'actions',
      name: '',
      template: actionsSwitcher,
      width: 60,
      align: 'end',
      sticky: 'end',
    },
  ];

  const reportRows = useMemo(
    () => sortReportRows(reportQuery.data?.byEmployee ?? [], filters.reportSort, filters.reportOrder),
    [reportQuery.data?.byEmployee, filters.reportSort, filters.reportOrder],
  );
  const reportTotal = reportRows.length;
  const reportPages = Math.max(1, Math.ceil(reportTotal / filters.reportPerPage));
  const reportPage = Math.min(filters.reportPage, reportPages);
  const reportSlice = reportRows.slice(
    (reportPage - 1) * filters.reportPerPage,
    reportPage * filters.reportPerPage,
  );
  const reportPageObject = {
    items: reportSlice,
    total: reportTotal,
    page: reportPage,
    perPage: filters.reportPerPage,
    pages: reportPages,
  };

  const reportColumns: TableColumnConfig<PayrollReportRow>[] = [    {
      id: 'employee',
      name: () => (
        <SortableHeader
          label="Сотрудник"
          field="employee"
          sort={filters.reportSort}
          order={filters.reportOrder}
          onSort={changeReportSort}
        />
      ),
      template: (row) => (
        <TwoLineCell
          primary={row.employeeName}
          secondary={employeePositions.get(row.employeeId)}
        />
      ),
    },
    {
      id: 'gross',
      name: () => (
        <SortableHeader
          label="Начислено"
          field="gross"
          sort={filters.reportSort}
          order={filters.reportOrder}
          onSort={changeReportSort}
          align="end"
        />
      ),
      align: 'end',
      template: (row) => (
        <NumberCell value={formatKopecks(row.gross, reportQuery.data?.baseCurrency)} />
      ),
    },
    {
      id: 'ndfl',
      name: 'НДФЛ',
      align: 'end',
      template: (row) => (
        <NumberCell value={formatKopecks(row.ndfl, reportQuery.data?.baseCurrency)} />
      ),
    },
    {
      id: 'contributions',
      name: 'Взносы',
      align: 'end',
      template: (row) => (
        <NumberCell value={formatKopecks(row.contributions, reportQuery.data?.baseCurrency)} />
      ),
    },
    {
      id: 'net',
      name: () => (
        <SortableHeader
          label="К выплате"
          field="net"
          sort={filters.reportSort}
          order={filters.reportOrder}
          onSort={changeReportSort}
          align="end"
        />
      ),
      align: 'end',
      template: (row) => (
        <span className={styles.net}>
          <NumberCell value={formatKopecks(row.net, reportQuery.data?.baseCurrency)} />
        </span>
      ),
    },
    {
      id: 'payments',
      name: () => (
        <SortableHeader
          label="Начислений"
          field="payments"
          sort={filters.reportSort}
          order={filters.reportOrder}
          onSort={changeReportSort}
          align="end"
        />
      ),
      align: 'end',
      template: (row) => <NumberCell value={String(row.payments)} />,
    },
  ];

  const reportFilters = (
    <div className={styles.reportToolbar}>
      <ResponsiveFilters
        activeCount={reportFilterCount}
        onReset={() => update({ range: 'current', reportPage: 1 })}
      >
        <Select
          label="Период"
          width={220}
          value={[filters.range]}
          options={RANGE_OPTIONS}
          onUpdate={(value) =>
            update({ range: (value[0] ?? 'current') as ReportRangeKey, reportPage: 1 })
          }
          qa="payroll-report-range"
        />
        <span className={styles.rangeHint}>
          {formatDateRu(reportRange.from)} — {formatDateRu(reportRange.to)}
        </span>
      </ResponsiveFilters>
    </div>
  );

  let content: React.ReactNode;
  if (filters.tab === 'sick-leaves') {
    content = <SickLeavesPanel />;
  } else if (filters.tab === 'vacations') {
    content = <VacationsPanel />;
  } else if (filters.tab === 'benefits') {
    content = <BenefitsPanel />;
  } else if (filters.tab === 'severance') {
    content = <SeverancePanel />;
  } else if (filters.tab === 'enforcement') {
    content = <EnforcementPanel />;
  } else if (filters.tab === 'tax-reports') {
    content = <NdflReportsPanel />;
  } else if (filters.tab === 'adjustments') {
    content = <PayrollAdjustmentsPanel />;
  } else if (filters.tab === 'policies') {
    content = <PayrollPoliciesPanel />;
  } else if (filters.tab === 'calendar') {
    content = <PayrollCalendarPanel />;
  } else if (filters.tab === 'profiles') {
    content = <PayrollProfilesPanel />;
  } else if (filters.tab === 'payments') {
    if (paymentsQuery.isLoading) {
      content = <TableSkeleton rows={8} columns={8} label="Загрузка начислений" />;
    } else if (paymentsQuery.isError) {
      content = (
        <ErrorState
          message="Не удалось загрузить начисления. Проверьте соединение и повторите попытку."
          onRetry={() => void paymentsQuery.refetch()}
        />
      );
    } else if (!paymentsQuery.data || paymentsQuery.data.items.length === 0) {
      content = (
        <EmptyState
          title={paymentFilterCount > 0 ? 'Ничего не найдено' : 'Начислений пока нет'}
          description={
            paymentFilterCount > 0
              ? 'Измените фильтры или сбросьте их, чтобы увидеть все начисления'
              : 'Рассчитайте ФОТ за период или создайте начисление вручную'
          }
          action={
            paymentFilterCount > 0 ? (
              <Button view="outlined" onClick={resetPaymentFilters}>
                Сбросить фильтры
              </Button>
            ) : (
              <Button view="action" onClick={() => setCalculateOpen(true)}>
                <Button.Icon>
                  <Calendar />
                </Button.Icon>
                Рассчитать ФОТ
              </Button>
            )
          }
        />
      );
    } else {
      content = (
        <>
          <div className={tableStyles.tableOnly}>
            <Table
              columns={paymentColumns}
              data={paymentsQuery.data.items}
              getRowId={(payment) => String(payment.id)}
              width="max"
              className={tableStyles.table}
              qa="payroll-table"
              aria-label="Начисления ФОТ"
            />
          </div>
          <DataCardList label="Начисления ФОТ" busy={paymentsQuery.isFetching}>
            {paymentsQuery.data.items.map((payment) => (
              <DataCard
                key={payment.id}
                title={payment.employeeName}
                subtitle={`${formatDateRu(payment.periodStart)} — ${formatDateRu(payment.periodEnd)} · ${formatPeriodMonth(payment.periodStart)}`}
                badge={
                  <StatusLabel theme={STATUS_THEMES[payment.status]}>
                    {PAYROLL_STATUS_LABEL[payment.status]}
                  </StatusLabel>
                }
                actions={actionsSwitcher(payment)}
              >
                <DataCardRow label="Начислено">
                  <NumberCell value={formatKopecks(payment.grossAmount, payment.currency)} />
                </DataCardRow>
                <DataCardRow label="НДФЛ">
                  <NumberCell value={formatKopecks(payment.ndfl, payment.currency)} />
                </DataCardRow>
                <DataCardRow label="Взносы">
                  <NumberCell value={formatKopecks(payment.contributions, payment.currency)} />
                </DataCardRow>
                <DataCardRow label="К выплате">
                  <span className={styles.net}>
                    <NumberCell value={formatKopecks(payment.netAmount, payment.currency)} />
                  </span>
                </DataCardRow>
              </DataCard>
            ))}
          </DataCardList>
          <DataPagination
            page={paymentsQuery.data}
            onPageChange={(page, perPage) => update({ page, perPage })}
          />
        </>
      );
    }
  } else if (reportQuery.isLoading) {
    content = (
      <>
        {reportFilters}
        <TableSkeleton rows={2} columns={3} label="Загрузка сводки ФОТ" />
        <TableSkeleton rows={6} columns={6} label="Загрузка отчёта по ФОТ" />
      </>
    );
  } else if (reportQuery.isError) {
    content = (
      <>
        {reportFilters}
        <ErrorState
          message="Не удалось загрузить отчёт по ФОТ. Проверьте соединение и повторите попытку."
          onRetry={() => void reportQuery.refetch()}
        />
      </>
    );
  } else if (!reportQuery.data || reportQuery.data.paymentsCount === 0) {
    content = (
      <>
        {reportFilters}
        <EmptyState
          title="Нет начислений за период"
          description="За выбранный период начисления не созданы. Рассчитайте ФОТ или выберите другой период."
          icon={<CircleInfo width={40} height={40} aria-hidden />}
          action={
            <>
              <Button view="action" onClick={() => setCalculateOpen(true)}>
                <Button.Icon>
                  <Calendar />
                </Button.Icon>
                Рассчитать ФОТ
              </Button>
              {filters.range !== 'current' ? (
                <Button view="outlined" onClick={() => update({ range: 'current', reportPage: 1 })}>
                  Текущий месяц
                </Button>
              ) : null}
            </>
          }
        />
      </>
    );
  } else {
    const report = reportQuery.data;
    content = (
      <>
        {reportFilters}
        <section className={styles.reportSummary} aria-label="Сводка по ФОТ">
          <div className={styles.summaryPrimary}>
            <div className={styles.summaryMetric}>
              <span className={styles.summaryLabel}>Начислено</span>
              <span className={styles.summaryValue}>
                <NumberCell value={formatKopecks(report.gross, report.baseCurrency)} />
              </span>
            </div>
            <div className={styles.summaryMetric}>
              <span className={styles.summaryLabel}>К выплате</span>
              <span className={`${styles.summaryValue} ${styles.summaryAccent}`}>
                <NumberCell value={formatKopecks(report.net, report.baseCurrency)} />
              </span>
            </div>
            <div className={styles.summaryMetric}>
              <span className={styles.summaryLabel}>Полная стоимость ФОТ</span>
              <span className={styles.summaryValue}>
                <NumberCell value={formatKopecks(report.totalCost, report.baseCurrency)} />
              </span>
            </div>
          </div>
          <div className={styles.summarySecondary}>
            <div className={styles.summarySmall}>
              <span>Начислений</span>
              <NumberCell value={String(report.paymentsCount)} />
            </div>
            <div className={styles.summarySmall}>
              <span>Выплачено</span>
              <NumberCell value={String(report.paidCount)} />
            </div>
            <div className={styles.summarySmall}>
              <span>В расчёте</span>
              <NumberCell value={String(report.calculatedCount)} />
            </div>
            <div className={styles.summarySmall}>
              <span>НДФЛ</span>
              <NumberCell value={formatKopecks(report.ndfl, report.baseCurrency)} />
            </div>
            <div className={styles.summarySmall}>
              <span>Страховые взносы</span>
              <NumberCell value={formatKopecks(report.contributions, report.baseCurrency)} />
            </div>
          </div>
        </section>

        <ReportWarnings warnings={report.warnings} />

        {reportTotal === 0 ? (
          <EmptyState
            title="Нет данных по сотрудникам"
            description="За выбранный период нет начислений для разбивки по сотрудникам."
          />
        ) : (
          <>
            <div className={tableStyles.tableOnly}>
              <Table
                columns={reportColumns}
                data={reportSlice}
                getRowId={(row) => String(row.employeeId)}
                width="max"
                className={tableStyles.table}
                qa="payroll-report-table"
                aria-label="Отчёт по ФОТ по сотрудникам"
              />
            </div>
            <DataCardList label="Отчёт по ФОТ по сотрудникам" busy={reportQuery.isFetching}>
              {reportSlice.map((row) => (
                <DataCard
                  key={row.employeeId}
                  title={row.employeeName}
                  subtitle={employeePositions.get(row.employeeId)}
                  badge={<StatusLabel theme="info">Начислений: {row.payments}</StatusLabel>}
                >
                  <DataCardRow label="Начислено">
                    <NumberCell value={formatKopecks(row.gross, report.baseCurrency)} />
                  </DataCardRow>
                  <DataCardRow label="НДФЛ">
                    <NumberCell value={formatKopecks(row.ndfl, report.baseCurrency)} />
                  </DataCardRow>
                  <DataCardRow label="Взносы">
                    <NumberCell value={formatKopecks(row.contributions, report.baseCurrency)} />
                  </DataCardRow>
                  <DataCardRow label="К выплате">
                    <span className={styles.net}>
                      <NumberCell value={formatKopecks(row.net, report.baseCurrency)} />
                    </span>
                  </DataCardRow>
                </DataCard>
              ))}
            </DataCardList>
            <DataPagination
              page={reportPageObject}
              onPageChange={(page, perPage) =>
                update({ reportPage: page, reportPerPage: perPage })
              }
            />
          </>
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
          <>
            <Button
              view={filters.tab === 'report' ? 'action' : 'outlined'}
              onClick={() => setCalculateOpen(true)}
              qa="payroll-calculate-button"
              disabled={calculateMutation.isPending}
            >
              <Button.Icon>
                <Calendar />
              </Button.Icon>
              Рассчитать ФОТ
            </Button>
            {filters.tab === 'payments' ? (
              <Button view="action" onClick={() => setCreateOpen(true)} qa="payroll-create-button">
                <Button.Icon>
                  <Plus />
                </Button.Icon>
                Новое начисление
              </Button>
            ) : null}
          </>
        }
      />

      <Tabs
        size="m"
        activeTab={filters.tab}
        items={TAB_ITEMS}
        onSelectTab={(value) =>
          update({
            tab: PAYROLL_TABS.includes(value as PayrollTab) ? (value as PayrollTab) : 'payments',
            page: 1,
          })
        }
        qa="payroll-tabs"
      />

      {filters.tab === 'payments' ? (
        <ResponsiveFilters activeCount={paymentFilterCount} onReset={resetPaymentFilters}>
          <Select
            label="Сотрудник"
            width={260}
            filterable
            value={[filters.employee]}
            options={employeeOptions}
            onUpdate={(value) => update({ employee: value[0] ?? 'all', page: 1 })}
            qa="payroll-employee-filter"
          />
          <Select
            label="Статус"
            width={220}
            value={[filters.status]}
            options={STATUS_OPTIONS}
            onUpdate={(value) =>
              update({ status: (value[0] ?? 'all') as PayrollStatusFilter, page: 1 })
            }
            qa="payroll-status-filter"
          />
        </ResponsiveFilters>
      ) : null}

      <ContentCard
        className={styles.tableCard}
        ariaLabel={
          filters.tab === 'payments'
            ? 'Начисления ФОТ'
            : filters.tab === 'report'
              ? 'Отчёт по ФОТ'
              : filters.tab === 'adjustments'
                ? 'Корректировки ФОТ'
                : filters.tab === 'policies'
                  ? 'Политики ФОТ'
                  : filters.tab === 'calendar'
                    ? 'Производственный календарь'
                    : filters.tab === 'sick-leaves'
                      ? 'Больничные'
                      : filters.tab === 'vacations'
                        ? 'Отпускные'
                        : filters.tab === 'benefits'
                          ? 'Пособия'
                          : filters.tab === 'severance'
                            ? 'Расчёт при увольнении'
                            : filters.tab === 'enforcement'
                              ? 'Удержания по исполнительным документам'
                              : filters.tab === 'tax-reports'
                                ? 'Отчётность НДФЛ'
                                : 'Профили сотрудников'
        }
      >
        {content}
      </ContentCard>

      <PayrollFormModal open={createOpen} onClose={() => setCreateOpen(false)} />
      <PayrollFormModal open={editing !== null} payment={editing} onClose={() => setEditing(null)} />
      <PayrollPayModal open={paying !== null} payment={paying} onClose={() => setPaying(null)} />
      <PayrollDetailsModal
        open={detailPayment !== null}
        payment={detailPayment}
        onClose={() => setDetailPayment(null)}
      />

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
              `Создано: ${result.created}, пропущено: ${result.skipped}`,
            );
            setCalculateOpen(false);
          } catch (error) {
            notifyError(
              'Не удалось рассчитать ФОТ',
              error instanceof Error
                ? error.message
                : 'Не удалось выполнить операцию. Повторите попытку.',
            );
          }
        }}
      />

      <ConfirmDialog
        open={cancelling !== null}
        title="Отменить начисление?"
        message={
          <>
            Начисление для <b>{cancelling?.employeeName}</b> ({cancelling?.periodStart} —{' '}
            {cancelling?.periodEnd}) будет отменено и исключится из отчёта.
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
        message="Отменённое начисление будет удалено безвозвратно."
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
            if (range.from.slice(0, 7) !== range.to.slice(0, 7)) {
              setError('Период начисления должен лежать в пределах одного календарного месяца');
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
          {error ? (
            <p className={styles.negative} role="alert">
              {error}
            </p>
          ) : null}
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
