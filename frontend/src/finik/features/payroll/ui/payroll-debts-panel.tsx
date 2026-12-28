import { useEffect, useMemo, useState } from 'react';
import { Button, DropdownMenu, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowLeft } from '@gravity-ui/icons';
import { EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { formatDateRu } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import { notifySuccess } from '../../../shared/lib/toasts';
import { triggerBlobDownload } from '../../../shared/lib/download';
import { navigateToEmployee, navigateToPayrollEmployeeDebt } from '../../../app/router';
import {
  useAllEmployeesQuery,
  usePayrollDebtEmployeesQuery,
  type PayrollDebtEmployeeFilters,
} from '../api/payroll-api';
import type { PayrollDebtEmployeeSummary } from '../../../entities/payroll-debt';
import { usePayrollAmountDisplayMode } from '../lib/amount-display';
import styles from './payroll-debts-panel.module.css';

const STATUS_OPTIONS = [
  { value: 'has_debt', content: 'Есть задолженность' },
  { value: 'overdue', content: 'Просрочено' },
  { value: 'partially_paid', content: 'Частично выплачено' },
];
const SORT_OPTIONS = [
  { value: 'employeeName', content: 'Сотрудник' },
  { value: 'documents', content: 'Документов' },
  { value: 'accrued', content: 'К выплате' },
  { value: 'paid', content: 'Выплачено' },
  { value: 'remaining', content: 'Остаток' },
  { value: 'lastPayment', content: 'Последняя выплата' },
];

function formatDebtDate(value: string | null): string {
  if (!value) return '—';
  return formatDateRu(value.slice(0, 10));
}

function isoDate(date: Date): string {
  return date.toISOString().slice(0, 10);
}

function presets(): { month: [string, string]; quarter: [string, string]; year: [string, string] } {
  const now = new Date();
  const year = now.getFullYear();
  const monthStart = new Date(year, now.getMonth(), 1);
  const monthEnd = new Date(year, now.getMonth() + 1, 0);
  const quarter = Math.floor(now.getMonth() / 3);
  const quarterStart = new Date(year, quarter * 3, 1);
  const quarterEnd = new Date(year, quarter * 3 + 3, 0);
  const yearStart = new Date(year, 0, 1);
  const yearEnd = new Date(year, 11, 31);
  return {
    month: [isoDate(monthStart), isoDate(monthEnd)],
    quarter: [isoDate(quarterStart), isoDate(quarterEnd)],
    year: [isoDate(yearStart), isoDate(yearEnd)],
  };
}

function readHashParams(): {
  from: string;
  to: string;
  employeeId: string;
  currency: string;
  status: string;
  search: string;
  sort: string;
  order: 'asc' | 'desc';
  page: number;
} {
  if (typeof window === 'undefined') {
    return { from: '', to: '', employeeId: '', currency: '', status: '', search: '', sort: 'employeeName', order: 'asc', page: 1 };
  }
  const hash = window.location.hash;
  const queryIndex = hash.indexOf('?');
  const params = new URLSearchParams(queryIndex === -1 ? '' : hash.slice(queryIndex + 1));
  return {
    from: params.get('from') ?? '',
    to: params.get('to') ?? '',
    employeeId: params.get('employeeId') ?? '',
    currency: params.get('currency') ?? '',
    status: params.get('status') ?? '',
    search: params.get('search') ?? '',
    sort: params.get('sort') ?? 'employeeName',
    order: params.get('order') === 'desc' ? 'desc' : 'asc',
    page: Math.max(1, Number(params.get('page') ?? 1) || 1),
  };
}

function persistHash(state: {
  from: string;
  to: string;
  employeeId: string;
  currency: string;
  status: string;
  search: string;
  sort: string;
  order: 'asc' | 'desc';
  page: number;
}): void {
  if (typeof window === 'undefined') return;
  const params = new URLSearchParams();
  params.set('tab', 'debts');
  if (state.from) params.set('from', state.from);
  if (state.to) params.set('to', state.to);
  if (state.employeeId) params.set('employeeId', state.employeeId);
  if (state.currency) params.set('currency', state.currency);
  if (state.status) params.set('status', state.status);
  if (state.search.trim()) params.set('search', state.search.trim());
  if (state.sort !== 'employeeName') params.set('sort', state.sort);
  if (state.order !== 'asc') params.set('order', state.order);
  if (state.page > 1) params.set('page', String(state.page));
  window.history.replaceState(null, '', `#/payroll?${params.toString()}`);
}

function statusLabel(item: PayrollDebtEmployeeSummary): { text: string; theme: 'danger' | 'warning' | 'info' } {
  if (item.hasOverdue) return { text: 'Просрочено', theme: 'danger' };
  if (item.hasPartial) return { text: 'Частично выплачено', theme: 'warning' };
  return { text: 'Есть задолженность', theme: 'info' };
}

function csvCell(value: string): string {
  return `"${value.replace(/"/g, '""')}"`;
}

/** Задолженности перед сотрудниками: агрегация по сотруднику и переход к детализации. */
export function PayrollDebtsPanel() {
  const displayMode = usePayrollAmountDisplayMode();
  const isGross = displayMode === 'gross';
  const initial = useMemo(() => readHashParams(), []);
  const [from, setFrom] = useState(initial.from);
  const [to, setTo] = useState(initial.to);
  const [employeeId, setEmployeeId] = useState(initial.employeeId);
  const [currency, setCurrency] = useState(initial.currency);
  const [status, setStatus] = useState(initial.status);
  const [search, setSearch] = useState(initial.search);
  const [sort, setSort] = useState(initial.sort);
  const [order, setOrder] = useState<'asc' | 'desc'>(initial.order);
  const [page, setPage] = useState(initial.page);
  const [periodPreset, setPeriodPreset] = useState<'month' | 'quarter' | 'year' | null>(null);

  const employeesQuery = useAllEmployeesQuery(true);
  const filters: PayrollDebtEmployeeFilters = useMemo(
    () => ({
      display: displayMode,
      from: from || undefined,
      to: to || undefined,
      employeeId: employeeId === '' ? undefined : Number(employeeId),
      currency: currency || undefined,
      status: status || undefined,
      search: search.trim() || undefined,
      sort,
      order,
      page,
      perPage: 20,
    }),
    [displayMode, from, to, employeeId, currency, status, search, sort, order, page],
  );
  const query = usePayrollDebtEmployeesQuery(filters);

  useEffect(() => {
    persistHash({ from, to, employeeId, currency, status, search, sort, order, page });
  }, [from, to, employeeId, currency, status, search, sort, order, page]);

  const report = query.data;
  const employees = report?.items ?? [];
  const totals = useMemo(() => report?.totalsByCurrency ?? [], [report?.totalsByCurrency]);
  const activeFilterCount = [from, to, employeeId, currency, status, search.trim()].filter(Boolean).length;
  const periodOptions = presets();

  const resetFilters = () => {
    setFrom('');
    setTo('');
    setEmployeeId('');
    setCurrency('');
    setStatus('');
    setSearch('');
    setSort('employeeName');
    setOrder('asc');
    setPage(1);
    setPeriodPreset(null);
  };

  const applyPreset = (preset: 'month' | 'quarter' | 'year') => {
    setFrom(periodOptions[preset][0]);
    setTo(periodOptions[preset][1]);
    setPeriodPreset(preset);
    setPage(1);
  };

  const exportCsv = () => {
    const header = ['Сотрудник', 'Должность', 'Документов', `К выплате (${displayMode})`, 'Выплачено', 'Остаток', 'Последняя выплата', 'Валюта'];
    const rows = employees.map((item) => [
      item.employeeName,
      item.position ?? '',
      String(item.documentsCount),
      formatKopecks(isGross ? item.grossAccruedAmount : item.accruedAmount, item.currency),
      formatKopecks(isGross ? item.grossPaidAmount : item.paidAmount, item.currency),
      formatKopecks(isGross ? item.grossRemainingAmount : item.remainingAmount, item.currency),
      item.lastPaidAt ? `${formatDebtDate(item.lastPaidAt)} ${formatKopecks(item.lastPaymentAmount, item.currency)}` : '',
      item.currency,
    ]);
    const info = [
      `Период: ${from || '—'} — ${to || '—'}`,
      `Фильтры: ${status || 'все'}, ${currency || 'все валюты'}, ${employeeId ? `сотрудник #${employeeId}` : 'все сотрудники'}`,
    ];
    const csv = [info.map(csvCell).join(';'), header.map(csvCell).join(';'), ...rows.map((row) => row.map(csvCell).join(';'))].join('\r\n');
    triggerBlobDownload(new Blob([`\uFEFF${csv}`], { type: 'text/csv;charset=utf-8' }), 'payroll-debts.csv');
    notifySuccess('Экспорт задолженностей', `Выгружено сотрудников: ${employees.length}`);
  };

  const currencyOptions = useMemo(() => {
    const codes = new Set<string>();
    for (const total of totals) codes.add(total.currency);
    if (currency) codes.add(currency);
    return [...codes].map((code) => ({ value: code, content: code }));
  }, [totals, currency]);

  const columns: TableColumnConfig<PayrollDebtEmployeeSummary>[] = [
    {
      id: 'employee',
      name: 'Сотрудник',
      template: (item) => (
        <div className={styles.cellStack}>
          <Button
            view="flat"
            size="s"
            className={styles.linkButton}
            title={item.employeeName}
            onClick={() => navigateToPayrollEmployeeDebt(item.employeeId)}
          >
            <span className={styles.employeeName}>{item.employeeName}</span>
          </Button>
          <Text color="secondary" className={styles.positionText} title={item.position ?? undefined}>
            {item.position ?? '—'}
          </Text>
        </div>
      ),
    },
    {
      id: 'documents',
      name: 'Документов',
      width: 96,
      template: (item) => (
        <Button view="flat" size="s" className={styles.linkButton} onClick={() => navigateToPayrollEmployeeDebt(item.employeeId)}>
          {item.documentsCount}
        </Button>
      ),
    },
    {
      id: 'accrued',
      name: `К выплате (${displayMode})`,
      width: 132,
      align: 'end',
      template: (item) => <span className={styles.moneyCell}>{formatKopecks(isGross ? item.grossAccruedAmount : item.accruedAmount, item.currency)}</span>,
    },
    {
      id: 'paid',
      name: 'Выплачено',
      width: 124,
      align: 'end',
      template: (item) => <span className={styles.moneyCell}>{formatKopecks(isGross ? item.grossPaidAmount : item.paidAmount, item.currency)}</span>,
    },
    {
      id: 'remaining',
      name: 'Остаток',
      width: 124,
      align: 'end',
      template: (item) => (
        <span className={`${styles.moneyCell} ${styles.remaining}`} title={`Остаток долга: ${formatKopecks(isGross ? item.grossRemainingAmount : item.remainingAmount, item.currency)}`}>
          {formatKopecks(isGross ? item.grossRemainingAmount : item.remainingAmount, item.currency)}
        </span>
      ),
    },
    {
      id: 'lastPayment',
      name: 'Последняя выплата',
      width: 148,
      template: (item) => (
        <div className={styles.cellStack}>
          {item.lastPaidAt ? (
            <>
              <span className={styles.nowrapCell}>{formatDebtDate(item.lastPaidAt)}</span>
              <span className={styles.nowrapCell}>{formatKopecks(item.lastPaymentAmount, item.currency)}</span>
            </>
          ) : (
            <span className={styles.nowrapCell}>—</span>
          )}
        </div>
      ),
    },
    {
      id: 'status',
      name: 'Статус',
      width: 156,
      template: (item) => {
        const state = statusLabel(item);
        return (
          <span
            className={styles.statusBadge}
            data-qa={`payroll-debt-status-desktop-${item.employeeId}`}
            title={state.text}
          >
            <Label theme={state.theme} size="s">
              {state.text}
            </Label>
          </span>
        );
      },
    },
    {
      id: 'actions',
      name: '',
      width: 40,
      align: 'center',
      template: (item) => {
        const items: DropdownMenuItem[] = [
          { text: 'Подробнее', action: () => navigateToPayrollEmployeeDebt(item.employeeId) },
          { text: 'Перейти к сотруднику', action: () => navigateToEmployee(item.employeeId) },
        ];
        return (
          <DropdownMenu
            aria-label={`Действия: ${item.employeeName}`}
            items={items}
            switcher={
              <Button
                view="outlined"
                size="s"
                className={styles.actionButton}
                aria-label={`Действия: ${item.employeeName}`}
                title="Действия"
                qa={`payroll-debt-actions-${item.employeeId}`}
              >
                …
              </Button>
            }
          />
        );
      },
    },
  ];

  const totalValue = (field: 'accrued' | 'paid' | 'remaining'): string => {
    if (totals.length === 0) return '—';
    return totals
      .map((item) => {
        const grossField = field === 'accrued' ? 'grossAccrued' : field === 'paid' ? 'grossPaid' : 'grossRemaining';
        return formatKopecks(isGross ? item[grossField] : item[field], item.currency);
      })
      .join(' · ');
  };

  return (
    <div className={styles.root} data-qa="payroll-debts-panel">
      <div className={styles.header}>
        <div className={styles.cellStack}>
          <Text variant="header-2">Задолженности перед сотрудниками</Text>
          <Text color="secondary">
            Задолженность по невыплаченным остаткам начислений ФОТ: оклад, отпускные, пособия и расчёт при увольнении.
          </Text>
        </div>
        <div className={styles.headerActions}>
          <Button view="outlined" onClick={exportCsv} disabled={employees.length === 0} qa="payroll-debts-export">
            Экспорт CSV
          </Button>
        </div>
      </div>

      <div className={styles.filtersCard}>
        <div className={styles.filtersHeader}>
          <Text variant="subheader-2">Фильтры</Text>
          {activeFilterCount > 0 ? <Label size="xs" theme="warning">Активных фильтров: {activeFilterCount}</Label> : null}
        </div>
        <div className={styles.filtersGrid}>
          <div className={styles.field}>
            <label className={styles.fieldLabel}>Период</label>
            <div className={styles.periodRow}>
              <TextInput controlProps={{ type: 'date' }} value={from} onUpdate={(value) => { setFrom(value); setPage(1); }} qa="payroll-debts-from" aria-label="Период с" />
              <TextInput controlProps={{ type: 'date' }} value={to} onUpdate={(value) => { setTo(value); setPage(1); }} qa="payroll-debts-to" aria-label="Период по" />
            </div>
            <div className={styles.presetRow}>
              <Button view={periodPreset === 'month' ? 'action' : 'outlined'} size="s" onClick={() => applyPreset('month')}>Месяц</Button>
              <Button view={periodPreset === 'quarter' ? 'action' : 'outlined'} size="s" onClick={() => applyPreset('quarter')}>Квартал</Button>
              <Button view={periodPreset === 'year' ? 'action' : 'outlined'} size="s" onClick={() => applyPreset('year')}>Год</Button>
            </div>
          </div>
          <div className={styles.field}>
            <label className={styles.fieldLabel}>Сотрудник</label>
            <Select
              width="max"
              filterable
              hasClear
              placeholder="Все сотрудники"
              loading={employeesQuery.isLoading}
              value={employeeId === '' ? [] : [employeeId]}
              onUpdate={(values) => { setEmployeeId(values[0] ?? ''); setPage(1); }}
              qa="payroll-debts-employee"
            >
              {(employeesQuery.data ?? []).map((employee) => (
                <Select.Option key={employee.id} value={String(employee.id)}>{employee.fullName}</Select.Option>
              ))}
            </Select>
          </div>
          <div className={styles.field}>
            <label className={styles.fieldLabel}>Валюта</label>
            <Select
              width="max"
              hasClear
              placeholder="Все валюты"
              value={currency === '' ? [] : [currency]}
              options={currencyOptions}
              onUpdate={(values) => { setCurrency(values[0] ?? ''); setPage(1); }}
              qa="payroll-debts-currency"
            />
          </div>
          <div className={styles.field}>
            <label className={styles.fieldLabel}>Статус</label>
            <Select
              width="max"
              hasClear
              placeholder="Все статусы"
              value={status === '' ? [] : [status]}
              options={STATUS_OPTIONS}
              onUpdate={(values) => { setStatus(values[0] ?? ''); setPage(1); }}
              qa="payroll-debts-status"
            />
          </div>
          <div className={styles.field}>
            <label className={styles.fieldLabel}>Поиск</label>
            <TextInput
              value={search}
              onUpdate={(value) => { setSearch(value); setPage(1); }}
              placeholder="ФИО или должность"
              qa="payroll-debts-search"
            />
          </div>
          <div className={styles.field}>
            <label className={styles.fieldLabel}>Сортировка</label>
            <div className={styles.periodRow}>
              <Select
                width="max"
                value={[sort]}
                options={SORT_OPTIONS.map((option) =>
                  option.value === 'accrued' ? { ...option, content: `К выплате (${displayMode})` } : option,
                )}
                onUpdate={(values) => { setSort(values[0] ?? 'employeeName'); setPage(1); }}
                qa="payroll-debts-sort"
              />
              <Button view="outlined" size="m" onClick={() => setOrder((value) => (value === 'asc' ? 'desc' : 'asc'))} aria-label="Изменить направление сортировки">
                {order === 'asc' ? '↑' : '↓'}
              </Button>
            </div>
          </div>
        </div>
        <div className={styles.filterActions}>
          <Button view="outlined" onClick={resetFilters} disabled={activeFilterCount === 0} qa="payroll-debts-reset">
            Сбросить фильтры
          </Button>
        </div>
      </div>

      {query.isLoading ? (
        <SectionLoader label="Загрузка задолженностей" />
      ) : query.isError ? (
        <ErrorState message="Не удалось загрузить задолженности" onRetry={() => void query.refetch()} />
      ) : !report || employees.length === 0 ? (
        <EmptyState
          title="Задолженностей нет"
          description="По выбранным фильтрам задолженностей перед сотрудниками не найдено."
        />
      ) : (
        <>
          <div className={styles.kpiGrid}>
            <div className={styles.kpiCard}>
              <Text color="secondary">Общий остаток</Text>
              <Text variant="subheader-1">{totalValue('remaining')}</Text>
            </div>
            <div className={styles.kpiCard}>
              <Text color="secondary">К выплате ({displayMode})</Text>
              <Text variant="subheader-1">{totalValue('accrued')}</Text>
            </div>
            <div className={styles.kpiCard}>
              <Text color="secondary">Выплачено</Text>
              <Text variant="subheader-1">{totalValue('paid')}</Text>
            </div>
            <div className={styles.kpiCard}>
              <Text color="secondary">Сотрудников с долгом</Text>
              <Text variant="subheader-1">{report.total}</Text>
              <Text color="secondary">Документов: {report.documentsTotal}</Text>
            </div>
          </div>

          <div className={styles.totals}>
            {totals.map((total) => (
              <div key={total.currency} className={styles.totalCard} data-qa={`payroll-debt-total-${total.currency}`}>
                <Text color="secondary">{total.currency}</Text>
                <Text variant="subheader-2">Остаток: {formatKopecks(isGross ? total.grossRemaining : total.remaining, total.currency)}</Text>
                <Text color="secondary">
                  К выплате ({displayMode}): {formatKopecks(isGross ? total.grossAccrued : total.accrued, total.currency)} · Выплачено: {formatKopecks(isGross ? total.grossPaid : total.paid, total.currency)}
                </Text>
                <Text color="secondary">Сотрудников: {total.employeesCount} · Документов: {total.documentsCount}</Text>
              </div>
            ))}
          </div>

          <Text variant="subheader-2">Сотрудников с долгом: {report.total}</Text>

                <div className={styles.tableCard}>
        <div className={styles.tableScroll} data-qa="payroll-debts-table-scroll">
          <Table
            width="max"
            data={employees}
            columns={columns}
            qa="payroll-debts-table"
          />
        </div>
      </div>

          <div className={styles.mobileCards} data-qa="payroll-debts-mobile-cards">
            {employees.map((item) => (
              <article key={`${item.employeeId}-${item.currency}`} className={styles.mobileCard} data-qa={`payroll-debts-mobile-card-${item.employeeId}`}>
                              <div className={styles.mobileCardHeader}>
                <Text variant="subheader-2" className={styles.mobileName}>{item.employeeName}</Text>
                <span
                  className={styles.statusBadge}
                  data-qa={`payroll-debt-status-mobile-${item.employeeId}`}
                >
                  <Label theme={statusLabel(item).theme} size="s">
                    {statusLabel(item).text}
                  </Label>
                </span>
              </div>
                <Text color="secondary">{item.position ?? '—'} · {item.currency}</Text>
                <div className={styles.mobileRow}><Text color="secondary">Документов</Text><Text>{item.documentsCount}</Text></div>
                <div className={styles.mobileRow}><Text color="secondary">К выплате ({displayMode})</Text><Text>{formatKopecks(isGross ? item.grossAccruedAmount : item.accruedAmount, item.currency)}</Text></div>
                <div className={styles.mobileRow}><Text color="secondary">Выплачено</Text><Text>{formatKopecks(isGross ? item.grossPaidAmount : item.paidAmount, item.currency)}</Text></div>
                <div className={styles.mobileRow}><Text color="secondary">Остаток</Text><Text className={styles.remaining}>{formatKopecks(isGross ? item.grossRemainingAmount : item.remainingAmount, item.currency)}</Text></div>
                <div className={styles.mobileRow}>
                  <Text color="secondary">Последняя выплата</Text>
                  <Text className={styles.mobileValue}>
                    {item.lastPaidAt ? (
                      <>
                        {formatDebtDate(item.lastPaidAt)}
                        <br />
                        {formatKopecks(item.lastPaymentAmount, item.currency)}
                      </>
                    ) : (
                      '—'
                    )}
                  </Text>
                </div>
                <DropdownMenu
                  aria-label={`Действия: ${item.employeeName}`}
                  items={[
                    { text: 'Подробнее', action: () => navigateToPayrollEmployeeDebt(item.employeeId) },
                    { text: 'Перейти к сотруднику', action: () => navigateToEmployee(item.employeeId) },
                  ]}
                  switcher={
                    <Button
                      view="outlined"
                      size="s"
                      className={styles.mobileAction}
                      aria-label={`Действия: ${item.employeeName}`}
                      title="Действия"
                      qa={`payroll-debt-mobile-actions-${item.employeeId}`}
                    >
                      Действия
                    </Button>
                  }
                />
              </article>
            ))}
          </div>

          <div className={styles.exportRow}>
            <Text color="secondary">Показано {employees.length} из {report.total}</Text>
            {report.pages > 1 ? (
              <div className={styles.pagination}>
                <Button view="outlined" size="s" disabled={report.page <= 1} onClick={() => setPage((p) => Math.max(1, p - 1))}><ArrowLeft width={16} height={16} /></Button>
                <Text>Страница {report.page} из {report.pages}</Text>
                <Button view="outlined" size="s" disabled={report.page >= report.pages} onClick={() => setPage((p) => p + 1)}>→</Button>
              </div>
            ) : null}
          </div>
        </>
      )}
    </div>
  );
}
