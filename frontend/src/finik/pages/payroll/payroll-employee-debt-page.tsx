'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowLeft } from '@gravity-ui/icons';
import { currentPayrollEmployeeDebtId, navigateToEmployee } from '../../app/router';
import { formatDateRu } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { triggerBlobDownload } from '../../shared/lib/download';
import { EmptyState, ErrorState, SectionLoader } from '../../shared/ui';
import {
  usePayrollDebtEmployeeQuery,
  type PayrollDebtEmployeeFilters,
} from '../../features/payroll/api/payroll-api';
import { usePayrollAmountDisplayMode } from '../../features/payroll/lib/amount-display';
import type {
  PayrollDebtEmployeeStatus,
  PayrollDebtItem,
  PayrollDebtPaymentHistoryItem,
} from '../../entities/payroll-debt';
import styles from './payroll-employee-debt-page.module.css';

const STATUS_LABEL: Record<string, string> = {
  has_debt: 'Есть задолженность',
  overdue: 'Просрочено',
  partially_paid: 'Частично выплачено',
};

const STATUS_THEME: Record<PayrollDebtEmployeeStatus, 'info' | 'warning' | 'danger'> = {
  has_debt: 'info',
  overdue: 'danger',
  partially_paid: 'warning',
};

const STATUS_OPTIONS = [
  { value: 'all', content: 'Все статусы' },
  { value: 'has_debt', content: 'Есть задолженность' },
  { value: 'overdue', content: 'Просрочено' },
  { value: 'partially_paid', content: 'Частично выплачено' },
];

const DOC_SORT_OPTIONS = [
  { value: 'date_desc', content: 'Сначала новые' },
  { value: 'date_asc', content: 'Сначала старые' },
  { value: 'remaining_desc', content: 'Больший остаток' },
];

const PAYMENT_SORT_OPTIONS = [
  { value: 'date_desc', content: 'Сначала новые' },
  { value: 'date_asc', content: 'Сначала старые' },
  { value: 'amount_desc', content: 'Большая сумма' },
];

function formatDate(value: string | null | undefined): string {
  if (!value) return '—';
  return formatDateRu(value.slice(0, 10));
}

function periodLabel(start: string | null, end: string | null): string {
  if (!start && !end) return '—';
  if (start && end) return `${formatDate(start)} — ${formatDate(end)}`;
  return formatDate(start ?? end);
}

function documentStatus(item: PayrollDebtItem): { label: string; theme: 'danger' | 'warning' | 'info' } {
  if (item.remainingAmount > 0 && (item.periodEnd ?? item.documentDate).slice(0, 10) < new Date().toISOString().slice(0, 10)) {
    return { label: 'Просрочено', theme: 'danger' };
  }
  if (item.paidAmount > 0) return { label: 'Частично выплачено', theme: 'warning' };
  return { label: 'Есть задолженность', theme: 'info' };
}

function goToDebts(): void {
  window.location.hash = '#/payroll?tab=debts';
}

function csvCell(value: unknown): string {
  const text = String(value ?? '');
  return /[";\n\r]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
}

export function PayrollEmployeeDebtPage() {
  const displayMode = usePayrollAmountDisplayMode();
  const isGross = displayMode === 'gross';
  const employeeId = currentPayrollEmployeeDebtId();
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [status, setStatus] = useState('all');
  const [docSort, setDocSort] = useState('date_desc');
  const [paymentSort, setPaymentSort] = useState('date_desc');
  const [docsPage, setDocsPage] = useState(1);
  const [paymentsPage, setPaymentsPage] = useState(1);
  const perPage = 10;

  const filters = useMemo<PayrollDebtEmployeeFilters>(
    () => ({
      display: displayMode,
      from: from || undefined,
      to: to || undefined,
      status: status === 'all' ? undefined : status,
    }),
    [displayMode, from, to, status],
  );
  const query = usePayrollDebtEmployeeQuery(employeeId, filters, employeeId !== null);
  const detail = query.data;

  const sortedDocuments = useMemo(() => {
    const docs = [...(detail?.documents ?? [])];
    docs.sort((left, right) => {
      if (docSort === 'remaining_desc') {
        return (isGross ? right.grossRemainingAmount : right.remainingAmount) - (isGross ? left.grossRemainingAmount : left.remainingAmount);
      }
      if (docSort === 'date_asc') return left.documentDate.localeCompare(right.documentDate);
      return right.documentDate.localeCompare(left.documentDate);
    });
    return docs;
  }, [detail?.documents, docSort, isGross]);

  const sortedPayments = useMemo(() => {
    const payments = [...(detail?.payments ?? [])];
    payments.sort((left, right) => {
      if (paymentSort === 'amount_desc') return right.amount - left.amount;
      if (paymentSort === 'date_asc') return left.paidAt.localeCompare(right.paidAt);
      return right.paidAt.localeCompare(left.paidAt);
    });
    return payments;
  }, [detail?.payments, paymentSort]);

  const docsPages = Math.max(1, Math.ceil(sortedDocuments.length / perPage));
  const paymentsPages = Math.max(1, Math.ceil(sortedPayments.length / perPage));
  const visibleDocs = sortedDocuments.slice((docsPage - 1) * perPage, docsPage * perPage);
  const visiblePayments = sortedPayments.slice((paymentsPage - 1) * perPage, paymentsPage * perPage);
  const currency = detail?.employee.currency ?? 'RUB';

  const exportCsv = () => {
    if (!detail) return;
    const rows = [
      ['Сотрудник', detail.employee.fullName],
      ['Период', `${from || 'весь период'} — ${to || 'весь период'}`],
      [],
      ['Документ', 'Период', 'Дата долга', `К выплате (${displayMode})`, 'Выплачено', 'Остаток', 'Статус'],
      ...sortedDocuments.map((item) => [
        `${item.sourceLabel} #${item.sourceId}`,
        periodLabel(item.periodStart, item.periodEnd),
        formatDate(item.documentDate),
        formatKopecks(isGross ? item.grossAmount : item.accruedAmount, item.currency),
        formatKopecks(isGross ? item.grossPaidAmount : item.paidAmount, item.currency),
        formatKopecks(isGross ? item.grossRemainingAmount : item.remainingAmount, item.currency),
        documentStatus(item).label,
      ]),
    ];
    const csv = rows.map((row) => row.map(csvCell).join(';')).join('\r\n');
    triggerBlobDownload(
      new Blob([`\uFEFF${csv}`], { type: 'text/csv;charset=utf-8' }),
      `payroll-debt-${detail.employee.id}.csv`,
    );
  };

  const documentColumns = useMemo<TableColumnConfig<PayrollDebtItem>[]>(
    () => [
      {
        id: 'document',
        name: 'Документ',
        template: (item) => (
          <div className={styles.cellStack}>
            <Text variant="body-1">{item.sourceLabel}</Text>
            <Text variant="caption-2" color="secondary">#{item.sourceId} · {periodLabel(item.periodStart, item.periodEnd)}</Text>
          </div>
        ),
      },
      { id: 'date', name: 'Дата долга', template: (item) => formatDate(item.documentDate) },
      { id: 'accrued', name: `К выплате (${displayMode})`, align: 'end', template: (item) => <span className={styles.moneyCell}>{formatKopecks(isGross ? item.grossAmount : item.accruedAmount, item.currency)}</span> },
      { id: 'paid', name: 'Выплачено', align: 'end', template: (item) => <span className={styles.moneyCell}>{formatKopecks(isGross ? item.grossPaidAmount : item.paidAmount, item.currency)}</span> },
      { id: 'remaining', name: 'Остаток', align: 'end', template: (item) => <span className={`${styles.moneyCell} ${styles.remaining}`}>{formatKopecks(isGross ? item.grossRemainingAmount : item.remainingAmount, item.currency)}</span> },
      {
        id: 'status',
        name: 'Статус',
        template: (item) => {
          const state = documentStatus(item);
          return <Label size="xs" theme={state.theme}>{state.label}</Label>;
        },
      },
    ],
    [displayMode, isGross],
  );

  const paymentColumns = useMemo<TableColumnConfig<PayrollDebtPaymentHistoryItem>[]>(
    () => [
      { id: 'date', name: 'Дата', template: (item) => formatDate(item.paidAt) },
      { id: 'amount', name: 'Сумма', align: 'end', template: (item) => <span className={styles.moneyCell}>{formatKopecks(item.amount, currency)}</span> },
      { id: 'document', name: 'Документ / основание', template: (item) => item.documentLabel || `${item.sourceLabel} #${item.sourceId}` },
      { id: 'method', name: 'Способ', template: (item) => item.walletName ?? (item.walletId ? `Кошелёк #${item.walletId}` : '—') },
      { id: 'author', name: 'Автор', template: (item) => item.authorName ?? '—' },
    ],
    [currency],
  );

  if (employeeId === null) {
    return <EmptyState title="Сотрудник не выбран" description="Откройте задолженность из списка." />;
  }
  if (query.isLoading) return <SectionLoader label="Загрузка задолженности сотрудника" />;
  if (query.isError || !detail) {
    return (
      <ErrorState
        message={query.error instanceof Error ? query.error.message : 'Не удалось загрузить задолженность'}
        onRetry={() => void query.refetch()}
      />
    );
  }

  const summary = detail.summary;
  const employeeStatus = summary.status as PayrollDebtEmployeeStatus;

  return (
    <div className={styles.page} data-qa="payroll-employee-debt-page">
      <div className={styles.header}>
        <div className={styles.headerMain}>
          <nav className={styles.breadcrumbs} aria-label="Навигация">
            <button type="button" className={styles.crumb} onClick={goToDebts}>Зарплата</button>
            <span className={styles.crumbSep}>→</span>
            <button type="button" className={styles.crumb} onClick={goToDebts}>Задолженности</button>
            <span className={styles.crumbSep}>→</span>
            <span className={styles.crumbCurrent}>{detail.employee.fullName}</span>
          </nav>
          <div className={styles.titleRow}>
            <Text variant="header-2" as="h1">{detail.employee.fullName}</Text>
            <Label size="m" theme={STATUS_THEME[employeeStatus] ?? 'info'}>{STATUS_LABEL[employeeStatus] ?? summary.status}</Label>
          </div>
          <Text className={styles.subtitle}>
            {detail.employee.position || 'Должность не указана'} · период: {from ? formatDate(from) : 'начало'} — {to ? formatDate(to) : 'сегодня'}
          </Text>
        </div>
        <div className={styles.headerActions}>
          <Button view="outlined" onClick={goToDebts} qa="payroll-debt-back">
            <Button.Icon><ArrowLeft width={16} height={16} aria-hidden /></Button.Icon>
            К задолженностям
          </Button>
          <Button view="outlined" onClick={exportCsv} qa="payroll-debt-export">Экспорт CSV</Button>
          <Button view="action" onClick={() => navigateToEmployee(detail.employee.id)} qa="payroll-debt-go-employee">Перейти к сотруднику</Button>
        </div>
      </div>

      <div className={styles.filtersBar}>
        <div className={styles.field}>
          <label className={styles.fieldLabel} htmlFor="debt-detail-from">Период с</label>
          <TextInput id="debt-detail-from" value={from} onUpdate={(value) => { setFrom(value); setDocsPage(1); setPaymentsPage(1); }} controlProps={{ type: 'date' }} />
        </div>
        <div className={styles.field}>
          <label className={styles.fieldLabel} htmlFor="debt-detail-to">Период по</label>
          <TextInput id="debt-detail-to" value={to} onUpdate={(value) => { setTo(value); setDocsPage(1); setPaymentsPage(1); }} controlProps={{ type: 'date' }} />
        </div>
        <div className={styles.field}>
          <label className={styles.fieldLabel}>Статус</label>
          <Select width="max" value={[status]} options={STATUS_OPTIONS} onUpdate={(values) => setStatus(values[0] ?? 'all')} qa="payroll-debt-status" />
        </div>
        <Button view="flat" onClick={() => { setFrom(''); setTo(''); setStatus('all'); }} disabled={!from && !to && status === 'all'}>Сбросить фильтры</Button>
      </div>

      <div className={styles.totals}>
        <div className={styles.totalCard}>
          <Text className={styles.totalLabel}>Общий остаток</Text>
          <Text className={styles.totalRemaining}>{formatKopecks(isGross ? summary.grossRemainingAmount : summary.remainingAmount, currency)}</Text>
        </div>
        <div className={styles.totalCard}>
          <Text className={styles.totalLabel}>К выплате ({displayMode})</Text>
          <Text className={styles.totalValue}>{formatKopecks(isGross ? summary.grossAccruedAmount : summary.accruedAmount, currency)}</Text>
        </div>
        <div className={styles.totalCard}>
          <Text className={styles.totalLabel}>Выплачено</Text>
          <Text className={styles.totalValue}>{formatKopecks(isGross ? summary.grossPaidAmount : summary.paidAmount, currency)}</Text>
        </div>
        <div className={styles.totalCard}>
          <Text className={styles.totalLabel}>Документов с долгом</Text>
          <Text className={styles.totalValue}>{summary.documentsCount}</Text>
        </div>
        <div className={styles.totalCard}>
          <Text className={styles.totalLabel}>Последняя выплата</Text>
          <Text className={styles.totalValue}>
            {summary.lastPaidAt ? `${formatDate(summary.lastPaidAt)} · ${formatKopecks(summary.lastPaymentAmount, currency)}` : '—'}
          </Text>
        </div>
      </div>

      <section className={styles.sectionCard}>
        <div className={styles.sectionHeader}>
          <div>
            <Text variant="subheader-1" as="h2">Документы с задолженностью</Text>
            <Text color="secondary">Начисления, отпускные, пособия и расчёты при увольнении с непогашенным остатком.</Text>
          </div>
          <Select width={220} value={[docSort]} options={DOC_SORT_OPTIONS} onUpdate={(values) => setDocSort(values[0] ?? 'date_desc')} qa="payroll-debt-docs-sort" />
        </div>
        {sortedDocuments.length === 0 ? (
          <EmptyState title="Документов с задолженностью нет" description="По выбранным фильтрам задолженность отсутствует." />
        ) : (
          <div className={styles.tableCard}>
            <Table width="max" data={visibleDocs} columns={documentColumns} getRowId={(item) => `${item.sourceType}-${item.sourceId}`} qa="payroll-debt-documents-table" />
          </div>
        )}
        {sortedDocuments.length > perPage ? (
          <div className={styles.pager}>
            <Button view="outlined" size="s" disabled={docsPage <= 1} onClick={() => setDocsPage((p) => Math.max(1, p - 1))}>Назад</Button>
            <Text color="secondary">Страница {docsPage} из {docsPages}</Text>
            <Button view="outlined" size="s" disabled={docsPage >= docsPages} onClick={() => setDocsPage((p) => Math.min(docsPages, p + 1))}>Вперёд</Button>
          </div>
        ) : null}
      </section>

      <section className={styles.sectionCard}>
        <div className={styles.sectionHeader}>
          <div>
            <Text variant="subheader-1" as="h2">История выплат</Text>
            <Text color="secondary">Все выплаты по документам сотрудника с задолженностью.</Text>
          </div>
          <Select width={220} value={[paymentSort]} options={PAYMENT_SORT_OPTIONS} onUpdate={(values) => setPaymentSort(values[0] ?? 'date_desc')} qa="payroll-debt-payments-sort" />
        </div>
        {sortedPayments.length === 0 ? (
          <EmptyState title="Выплат пока нет" description="По выбранным документам выплаты ещё не производились." />
        ) : (
          <div className={styles.tableCard}>
            <Table width="max" data={visiblePayments} columns={paymentColumns} getRowId={(item) => String(item.id)} qa="payroll-debt-payments-table" />
          </div>
        )}
        {sortedPayments.length > perPage ? (
          <div className={styles.pager}>
            <Button view="outlined" size="s" disabled={paymentsPage <= 1} onClick={() => setPaymentsPage((p) => Math.max(1, p - 1))}>Назад</Button>
            <Text color="secondary">Страница {paymentsPage} из {paymentsPages}</Text>
            <Button view="outlined" size="s" disabled={paymentsPage >= paymentsPages} onClick={() => setPaymentsPage((p) => Math.min(paymentsPages, p + 1))}>Вперёд</Button>
          </div>
        ) : null}
      </section>
    </div>
  );
}
