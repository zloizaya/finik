'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo } from 'react';
import { Button, Select } from '@gravity-ui/uikit';
import { Calendar } from '@gravity-ui/icons';
import { formatDateRu } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';

import { nextSortOrder, useHashFilters, type SortOrder } from '../../../shared/lib/use-hash-filters';
import { usePayrollReportQuery } from '../../reports/api/report-api';
import { usePayrollAmountDisplayMode, type PayrollAmountDisplayMode } from '../lib/amount-display';
import { LegalEntitySelect } from '../../legal-entity/ui/legal-entity-select';
import { DepartmentSelect } from '../../departments/ui/department-select';
import { useCurrencyCodesQuery } from '../../currency/api/currencies-api';
import type { PayrollReportRow } from '../../../entities/report';
import {
  DataPagination,
  ErrorState,
  ReportWarnings,
} from '../../../shared/ui';
import { ResponsiveFilters, TableSkeleton } from '../../../shared/ui/data-table';
import {
  MoneyOrEmpty,
  PayrollBadge,
  PayrollEmptyState,
  PayrollField,
  PayrollTable,
  PeriodPresets,
  type PayrollColumn,
} from './payroll-ui';
import styles from './payroll-ui.module.css';

type ReportRangeKey = 'current' | 'previous' | 'quarter' | 'year';

interface ReportFilters {
  reportRange: ReportRangeKey;
  reportLegalEntityId: string;
  reportDepartmentId: string;
  reportBaseCurrency: string;
  reportSort: string;
  reportOrder: SortOrder;
  reportPage: number;
  reportPerPage: number;
}

const REPORT_SORT_FIELDS = ['employee', 'net', 'ndfl', 'contributions', 'total', 'payable', 'payments'];
const REPORT_DEFAULT_ORDER: Record<string, SortOrder> = {
  employee: 'asc',
  net: 'desc',
  ndfl: 'desc',
  contributions: 'desc',
  total: 'desc',
  payable: 'desc',
  payments: 'desc',
};
const PER_PAGE_OPTIONS = [20, 50, 100, 200];

const DEFAULT_REPORT_FILTERS: ReportFilters = {
  reportRange: 'current',
  reportLegalEntityId: '',
  reportDepartmentId: '',
  reportBaseCurrency: '',
  reportSort: 'employee',
  reportOrder: 'asc',
  reportPage: 1,
  reportPerPage: 20,
};

const PERIOD_OPTIONS: Array<{ value: ReportRangeKey; label: string }> = [
  { value: 'current', label: 'Текущий месяц' },
  { value: 'previous', label: 'Прошлый месяц' },
  { value: 'quarter', label: 'Квартал' },
  { value: 'year', label: 'Год' },
];

function parseReportFilters(params: URLSearchParams): ReportFilters {
  const range = params.get('reportRange');
  const sortParam = params.get('reportSort') ?? DEFAULT_REPORT_FILTERS.reportSort;
  // Старые ссылки с сортировкой по гроссу сортируют «Начислено» (гросс).
  const sortRaw = sortParam === 'gross' ? 'net' : sortParam;
  const pageRaw = Number(params.get('reportPage'));
  const perPageRaw = Number(params.get('reportPerPage'));
  const legalEntityRaw = params.get('reportLegalEntityId') ?? '';
  const departmentRaw = params.get('reportDepartmentId') ?? '';
  return {
    reportRange:
      range === 'previous' || range === 'quarter' || range === 'year' ? range : 'current',
    reportLegalEntityId: /^\d+$/.test(legalEntityRaw) ? legalEntityRaw : '',
    reportDepartmentId: /^\d+$/.test(departmentRaw) ? departmentRaw : '',
    reportBaseCurrency: /^[A-Za-z]{3}$/.test(params.get('reportBaseCurrency') ?? '')
      ? (params.get('reportBaseCurrency') ?? '').toUpperCase()
      : '',
    reportSort: REPORT_SORT_FIELDS.includes(sortRaw) ? sortRaw : DEFAULT_REPORT_FILTERS.reportSort,
    reportOrder: params.get('reportOrder') === 'desc' ? 'desc' : 'asc',
    reportPage: Number.isFinite(pageRaw) && pageRaw > 0 ? Math.floor(pageRaw) : 1,
    reportPerPage: PER_PAGE_OPTIONS.includes(perPageRaw)
      ? perPageRaw
      : DEFAULT_REPORT_FILTERS.reportPerPage,
  };
}

/** Диапазон отчёта ФОТ: текущий месяц (по умолчанию), прошлый месяц, квартал или год. */
export function reportRangeValues(key: ReportRangeKey, now = new Date()): { from: string; to: string } {
  const year = now.getFullYear();
  const month = now.getMonth();
  const pad = (value: number): string => String(value).padStart(2, '0');
  const format = (date: Date): string =>
    `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

  if (key === 'year') {
    return { from: `${year}-01-01`, to: `${year}-12-31` };
  }
  if (key === 'quarter') {
    const quarterStart = Math.floor(month / 3) * 3;
    return {
      from: format(new Date(year, quarterStart, 1)),
      to: format(new Date(year, quarterStart + 3, 0)),
    };
  }
  const offset = key === 'previous' ? -1 : 0;
  const monthStart = new Date(year, month + offset, 1);
  const monthIndex = monthStart.getMonth();
  const lastDay = new Date(monthStart.getFullYear(), monthIndex + 1, 0).getDate();
  return {
    from: `${monthStart.getFullYear()}-${pad(monthIndex + 1)}-01`,
    to: `${monthStart.getFullYear()}-${pad(monthIndex + 1)}-${pad(lastDay)}`,
  };
}

function sortReportRows(
  rows: PayrollReportRow[],
  sort: string,
  order: SortOrder,
  displayMode: PayrollAmountDisplayMode,
): PayrollReportRow[] {
  const factor = order === 'asc' ? 1 : -1;
  return [...rows].sort((left, right) => {
    let result = 0;
    switch (sort) {
      case 'net':
        result = left.gross - right.gross;
        break;
      case 'ndfl':
        result = left.ndfl - right.ndfl;
        break;
      case 'contributions':
        result = left.contributions - right.contributions;
        break;
      case 'total':
        result = left.total - right.total;
        break;
      case 'payable':
        result = (displayMode === 'gross' ? left.gross : left.payable) - (displayMode === 'gross' ? right.gross : right.payable);
        break;
      case 'payments':
        result = left.payments - right.payments;
        break;
      default:
        result = left.employeeName.localeCompare(right.employeeName, 'ru');
    }
    return result === 0 ? left.employeeId - right.employeeId : result * factor;
  });
}

/** Отчёт по ФОТ: период, фильтры, KPI, сортируемая таблица с итогами и мобильные карточки. */
export function PayrollReportPanel({ onCalculate }: { onCalculate?: () => void }) {
  const [filters, update] = useHashFilters(DEFAULT_REPORT_FILTERS, parseReportFilters);
  const rangeValues = useMemo(() => reportRangeValues(filters.reportRange), [filters.reportRange]);
  const legalEntityId = filters.reportLegalEntityId === '' ? null : Number(filters.reportLegalEntityId);
  const departmentId = filters.reportDepartmentId === '' ? null : Number(filters.reportDepartmentId);
  const baseCurrency = filters.reportBaseCurrency === '' ? null : filters.reportBaseCurrency;

  const reportQuery = usePayrollReportQuery(rangeValues.from, rangeValues.to, true, {
    legalEntityId,
    departmentId,
    baseCurrency,
  });
  const currenciesQuery = useCurrencyCodesQuery();
  const displayMode = usePayrollAmountDisplayMode();
  const currencyOptions = [
    { value: '', content: 'Валюта по умолчанию' },
    ...(currenciesQuery.data ?? []).map((currency) => ({
      value: currency.code,
      content: `${currency.code} — ${currency.name}`,
    })),
  ];

  const rows = useMemo(
    () => sortReportRows(reportQuery.data?.byEmployee ?? [], filters.reportSort, filters.reportOrder, displayMode),
    [displayMode, filters.reportOrder, filters.reportSort, reportQuery.data?.byEmployee],
  );
  const total = rows.length;
  const pages = Math.max(1, Math.ceil(total / filters.reportPerPage));
  const page = Math.min(filters.reportPage, pages);
  const slice = rows.slice((page - 1) * filters.reportPerPage, page * filters.reportPerPage);
  const pageObject = {
    items: slice,
    total,
    page,
    perPage: filters.reportPerPage,
    pages,
  };

  const activeFilterCount =
    (filters.reportRange !== 'current' ? 1 : 0)
    + (filters.reportLegalEntityId !== '' ? 1 : 0)
    + (filters.reportDepartmentId !== '' ? 1 : 0)
    + (filters.reportBaseCurrency !== '' ? 1 : 0);

  const resetFilters = (): void =>
    update({
      reportRange: 'current',
      reportLegalEntityId: '',
      reportDepartmentId: '',
      reportBaseCurrency: '',
      reportPage: 1,
    });

  const changeSort = (field: string): void => {
    const next = nextSortOrder(
      filters.reportSort,
      filters.reportOrder,
      field,
      REPORT_DEFAULT_ORDER[field] ?? 'asc',
    );
    update({ reportSort: next.sort, reportOrder: next.order, reportPage: 1 });
  };

  const columns: Array<PayrollColumn<PayrollReportRow>> = [
    {
      key: 'employee',
      label: 'Сотрудник',
      sortField: 'employee',
      render: (row) => <span className={styles.strong}>{row.employeeName}</span>,
    },
    {
      key: 'net',
      label: 'Начислено',
      align: 'end',
      sortField: 'net',
      render: (row) => (
        <MoneyOrEmpty value={row.gross} currency={reportQuery.data?.baseCurrency} />
      ),
    },
    {
      key: 'ndfl',
      label: 'НДФЛ',
      align: 'end',
      sortField: 'ndfl',
      render: (row) => (
        <MoneyOrEmpty value={row.ndfl} currency={reportQuery.data?.baseCurrency} />
      ),
    },
    {
      key: 'contributions',
      label: 'Взносы',
      align: 'end',
      sortField: 'contributions',
      render: (row) => (
        <MoneyOrEmpty value={row.contributions} currency={reportQuery.data?.baseCurrency} />
      ),
    },
    {
      key: 'total',
      label: 'ИТОГО',
      align: 'end',
      sortField: 'total',
      render: (row) => (
        <MoneyOrEmpty value={row.total} currency={reportQuery.data?.baseCurrency} />
      ),
    },
    {
      key: 'payable',
      label: `К выплате (${displayMode})`,
      align: 'end',
      sortField: 'payable',
      render: (row) => (
        <MoneyOrEmpty
          value={displayMode === 'gross' ? row.gross : row.payable}
          currency={reportQuery.data?.baseCurrency}
        />
      ),
    },
    {
      key: 'payments',
      label: 'Начислений',
      align: 'end',
      sortField: 'payments',
      render: (row) => <span className={styles.numeric}>{row.payments}</span>,
    },
  ];

  const report = reportQuery.data;

  return (
    <div className={styles.panel} data-qa="payroll-report-panel">
      <div className={styles.card}>
        <ResponsiveFilters activeCount={activeFilterCount} onReset={resetFilters}>
          <div className={styles.field}>
            <span className={styles.fieldLabel}>Период</span>
            <PeriodPresets
              value={filters.reportRange}
              onChange={(value) => update({ reportRange: value, reportPage: 1 })}
              options={PERIOD_OPTIONS}
              ariaLabel="Период отчёта по ФОТ"
            />
          </div>
          <PayrollField label="Юридическое лицо" htmlFor="report-legal-entity">
            <LegalEntitySelect
              id="report-legal-entity"
              value={legalEntityId}
              onChange={(value) =>
                update({
                  reportLegalEntityId: value === null ? '' : String(value),
                  reportPage: 1,
                })
              }
              emptyLabel="Все юрлица"
              width={220}
              qa="payroll-report-legal-entity"
            />
          </PayrollField>
          <PayrollField label="Подразделение" htmlFor="report-department">
            <DepartmentSelect
              value={filters.reportDepartmentId}
              onUpdate={(value) => update({ reportDepartmentId: value, reportPage: 1 })}
              label=""
              placeholder="Все подразделения"
              qa="payroll-report-department"
            />
          </PayrollField>
          <PayrollField label="Базовая валюта" htmlFor="report-currency">
            <Select
              id="report-currency"
              width={200}
              value={[filters.reportBaseCurrency]}
              options={currencyOptions}
              onUpdate={(value) =>
                update({ reportBaseCurrency: (value[0] ?? '').toUpperCase(), reportPage: 1 })
              }
              qa="payroll-report-currency"
            />
          </PayrollField>
        </ResponsiveFilters>
        <div className={styles.meta}>
          <span>
            Период отчёта: {formatDateRu(rangeValues.from)} — {formatDateRu(rangeValues.to)}
          </span>
          {report ? <span>Базовая валюта: {report.baseCurrency}</span> : null}
        </div>
      </div>

      {reportQuery.isLoading ? (
        <>
          <TableSkeleton rows={2} columns={5} label="Загрузка сводки ФОТ" />
          <TableSkeleton rows={6} columns={7} label="Загрузка отчёта по ФОТ" />
        </>
      ) : reportQuery.isError ? (
        <ErrorState
          message="Не удалось загрузить отчёт по ФОТ. Проверьте соединение и повторите попытку."
          onRetry={() => void reportQuery.refetch()}
        />
      ) : !report || report.paymentsCount === 0 ? (
        <PayrollEmptyState
          title="Нет начислений за период"
          description="За выбранный период начисления не созданы. Рассчитайте ФОТ или измените период и фильтры."
          action={
            <>
              {onCalculate ? (
                <Button view="action" onClick={onCalculate} qa="payroll-report-empty-calculate">
                  <Button.Icon>
                    <Calendar width={16} height={16} aria-hidden />
                  </Button.Icon>
                  Рассчитать ФОТ
                </Button>
              ) : null}
              {activeFilterCount > 0 ? (
                <Button view="outlined" onClick={resetFilters}>
                  Сбросить фильтры
                </Button>
              ) : null}
            </>
          }
          qa="payroll-report-empty"
        />
      ) : (
        <>
          <div className={styles.kpiGrid} aria-label="Ключевые показатели ФОТ">
            <div className={styles.kpiCard} data-qa="payroll-report-kpi-gross">
              <span className={styles.kpiLabel}>Начислено</span>
              <span className={styles.kpiValue}>
                <MoneyOrEmpty value={report.gross} currency={report.baseCurrency} />
              </span>
              <span className={styles.kpiHint}>До удержания НДФЛ · начислений: {report.paymentsCount}</span>
            </div>
            <div className={styles.kpiCard} data-qa="payroll-report-kpi-ndfl">
              <span className={styles.kpiLabel}>НДФЛ</span>
              <span className={styles.kpiValue}>
                <MoneyOrEmpty value={report.ndfl} currency={report.baseCurrency} />
              </span>
              <span className={styles.kpiHint}>Удержано с сотрудников</span>
            </div>
            <div className={styles.kpiCard} data-qa="payroll-report-kpi-contributions">
              <span className={styles.kpiLabel}>Взносы</span>
              <span className={styles.kpiValue}>
                <MoneyOrEmpty value={report.contributions} currency={report.baseCurrency} />
              </span>
              <span className={styles.kpiHint}>Страховые взносы работодателя</span>
            </div>
            <div className={styles.kpiCard} data-qa="payroll-report-kpi-net">
              <span className={styles.kpiLabel}>К выплате ({displayMode})</span>
              <span className={`${styles.kpiValue} ${styles.kpiValueAccent}`}>
                <MoneyOrEmpty
                  value={displayMode === 'gross' ? report.gross : report.payable}
                  currency={report.baseCurrency}
                />
              </span>
              <span className={styles.kpiHint}>
                {displayMode === 'gross'
                  ? 'Сумма до удержания НДФЛ'
                  : 'С учётом НДФЛ и всех удержаний'}
              </span>
            </div>
            <div className={styles.kpiCard} data-qa="payroll-report-kpi-total-cost">
              <span className={styles.kpiLabel}>ИТОГО</span>
              <span className={styles.kpiValue}>
                <MoneyOrEmpty value={report.total} currency={report.baseCurrency} />
              </span>
              <span className={styles.kpiHint}>Начислено (гросс) + взносы</span>
            </div>
          </div>

          <div className={styles.card}>
            <div className={styles.cardHeader}>
              <div className={styles.stack} style={{ gap: 2 }}>
                <h3 className={styles.cardTitle}>Структура ФОТ</h3>
                <span className={styles.hint}>
                  Выплачено: {report.paidCount} · В расчёте: {report.calculatedCount}
                </span>
              </div>
              <div className={styles.cardActions}>
                <PayrollBadge tone="info">Валюта: {report.baseCurrency}</PayrollBadge>
              </div>
            </div>
            {report.warnings.length > 0 ? (
              <ReportWarnings warnings={report.warnings} qa="payroll-report-warnings" />
            ) : null}
          </div>

          {total === 0 ? (
            <PayrollEmptyState
              title="Нет данных по сотрудникам"
              description="За выбранный период нет начислений для разбивки по сотрудникам."
              qa="payroll-report-no-employees"
            />
          ) : (
            <>
              <PayrollTable
                ariaLabel="Отчёт по ФОТ по сотрудникам"
                qa="payroll-report-table"
                columns={columns}
                rows={slice}
                rowKey={(row) => row.employeeId}
                sort={filters.reportSort}
                order={filters.reportOrder}
                onSort={changeSort}
                footer={
                  <tr data-qa="payroll-report-totals-row">
                    <td>Итого</td>
                    <td className={styles.right}>
                      <MoneyOrEmpty value={report.gross} currency={report.baseCurrency} />
                    </td>
                    <td className={styles.right}>
                      <MoneyOrEmpty value={report.ndfl} currency={report.baseCurrency} />
                    </td>
                    <td className={styles.right}>
                      <MoneyOrEmpty value={report.contributions} currency={report.baseCurrency} />
                    </td>
                    <td className={styles.right}>
                      <MoneyOrEmpty value={report.total} currency={report.baseCurrency} />
                    </td>
                    <td className={styles.right}>
                      <MoneyOrEmpty
                        value={displayMode === 'gross' ? report.gross : report.payable}
                        currency={report.baseCurrency}
                      />
                    </td>
                    <td className={styles.right}>
                      <span className={styles.numeric}>{report.paymentsCount}</span>
                    </td>
                  </tr>
                }
                mobileCard={(row) => (
                  <div className={styles.card}>
                    <div className={styles.cardHeader}>
                      <span className={styles.strong}>{row.employeeName}</span>
                      <PayrollBadge tone="info">Начислений: {row.payments}</PayrollBadge>
                    </div>
                    <div className={styles.detailGrid}>
                      <div className={styles.metricBox}>
                        <span className={styles.metricLabel}>Начислено</span>
                        <span className={styles.metricValue}>
                          <MoneyOrEmpty value={row.gross} currency={report.baseCurrency} />
                        </span>
                      </div>
                      <div className={styles.metricBox}>
                        <span className={styles.metricLabel}>НДФЛ</span>
                        <span className={styles.metricValue}>
                          <MoneyOrEmpty value={row.ndfl} currency={report.baseCurrency} />
                        </span>
                      </div>
                      <div className={styles.metricBox}>
                        <span className={styles.metricLabel}>Взносы</span>
                        <span className={styles.metricValue}>
                          <MoneyOrEmpty value={row.contributions} currency={report.baseCurrency} />
                        </span>
                      </div>
                      <div className={styles.metricBox}>
                        <span className={styles.metricLabel}>ИТОГО</span>
                        <span className={styles.metricValue}>
                          <MoneyOrEmpty value={row.total} currency={report.baseCurrency} />
                        </span>
                      </div>
                      <div className={styles.metricBox}>
                        <span className={styles.metricLabel}>К выплате ({displayMode})</span>
                        <span className={styles.metricValue}>
                          <MoneyOrEmpty
                            value={displayMode === 'gross' ? row.gross : row.payable}
                            currency={report.baseCurrency}
                          />
                        </span>
                      </div>
                    </div>
                  </div>
                )}
              />
              <DataPagination
                page={pageObject}
                onPageChange={(nextPage, nextPerPage) =>
                  update({ reportPage: nextPage, reportPerPage: nextPerPage })
                }
              />
              <div className={styles.hint}>
                Итого по сотрудникам: {formatKopecks(report.gross)} начислено (гросс) ·{' '}
                {formatKopecks(report.total)} ИТОГО ·{' '}
                {formatKopecks(displayMode === 'gross' ? report.gross : report.payable)} к выплате ({displayMode})
              </div>
            </>
          )}
        </>
      )}
    </div>
  );
}
