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

import { useEffect, useMemo, useState } from 'react';
import { Button, Card, DropdownMenu, Flex, Icon, Label, Table, Text } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { AppTabs as Tabs } from '@/finik/shared/ui/app-tabs';
import type { AppTabItem as TabsItemProps } from '@/finik/shared/ui/app-tabs';
import {
  Archive,
  ArrowLeft,
  ArrowsRotateLeft,
  EllipsisVertical,
  FileText,
  Pencil,
  Receipt,
  Sparkles,
} from '@gravity-ui/icons';
import {
  reconciliationStatementUrl,
  useCounterpartyQuery,
  useCounterpartyTransactionsQuery,
  useEnrichCounterpartyMutation,
} from '../../features/counterparties/api/counterparties-api';
import { useContractsQuery } from '../../features/contracts/api/contracts-api';
import { useInvoicesQuery } from '../../features/invoices/api/invoices-api';
import { useArApQuery } from '../../features/reports/api/report-api';
import {
  CONTRACT_STATUS_LABELS,
  CONTRACT_STATUS_THEMES,
  type Contract,
} from '../../entities/contract';
import {
  INVOICE_STATUS_LABELS,
  INVOICE_STATUS_THEMES,
  type Invoice,
} from '../../entities/invoice';
import type { ArApReport } from '../../entities/report';
import {
  currentCounterpartyId,
  navigate,
  navigateToContract,
  navigateToInvoice,
  navigateToTransaction,
} from '../../app/router';
import { ApiError } from '../../shared/api/http-client';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { today, formatDateRu, lastMonthsRanges } from '../../shared/lib/date';
import { MEDIA_MOBILE, useMediaQuery } from '../../shared/lib/use-media-query';
import { useHashFilters, nextSortOrder, type SortOrder } from '../../shared/lib/use-hash-filters';
import { usePermission, PERMISSIONS } from '../../shared/lib/permissions';
import { SortableHeader } from '../../shared/ui/data-table';
import { asKopecks, formatKopecks, formatSignedKopecks, type Kopecks } from '../../shared/lib/money';
import {
  ConfirmDialog,
  DataPagination,
  EmptyState,
  ErrorState,
  SectionLoader,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { isCustomFieldVisible, type CustomField } from '../../entities/custom-field';
import { useCustomFieldsQuery } from '../../features/custom-fields/api/custom-fields-api';
import { useCustomReferenceData } from '../../features/custom-fields/lib/use-custom-reference-data';
import { CustomFieldsCard } from '../../features/custom-fields/ui/custom-fields-card';
import { AuditHistoryTab } from '../../features/audit/ui/audit-history-tab';
import { RoleAwareAttachmentsPanel } from '../../features/attachments/ui/attachments-panel';
import { ModuleSlot } from '../../app/module-slot';
import {
  CounterpartyContacts,
  CounterpartyEditDialog,
  CounterpartyProfitability,
  CounterpartyRequisites,
  useDeleteCounterpartyMutation,
} from '../../features/counterparties/ui';
import type { Counterparty } from '../../entities/counterparty';
import type { Transaction, TransactionType } from '../../entities/transaction';
import type { PaginatedResponse } from '../../shared/api/pagination';
import styles from './counterparty-detail-page.module.css';

type TabId = 'transactions' | 'contacts' | 'contracts' | 'invoices' | 'debt' | 'crm' | 'salebot' | 'bizon365' | 'imbox' | 'calls' | 'profitability' | 'attachments' | 'history';

const TAB_ITEMS: TabsItemProps[] = [
  { id: 'transactions', title: 'Операции' },
  { id: 'contacts', title: 'Контакты' },
  { id: 'contracts', title: 'Договоры' },
  { id: 'invoices', title: 'Счета' },
  { id: 'debt', title: 'Задолженность' },
  { id: 'crm', title: 'Сделки из CRM' },
  { id: 'salebot', title: 'Salebot' },
  { id: 'bizon365', title: 'Bizon365' },
  { id: 'imbox', title: 'Диалоги' },
  { id: 'calls', title: 'Звонки' },
  { id: 'profitability', title: 'Рентабельность' },
  { id: 'attachments', title: 'Вложения' },
];

const HISTORY_TAB_ITEM: TabsItemProps = { id: 'history', title: 'История' };

function isTabId(value: string): value is TabId {
  return (
    value === 'transactions' ||
    value === 'contacts' ||
    value === 'contracts' ||
    value === 'invoices' ||
    value === 'debt' ||
    value === 'crm' ||
    value === 'salebot' ||
    value === 'bizon365' ||
    value === 'imbox' ||
    value === 'calls' ||
    value === 'profitability' ||
    value === 'attachments' ||
    value === 'history'
  );
}

const TYPE_META: Record<TransactionType, { label: string; theme: 'success' | 'danger' | 'info' }> = {
  income: { label: 'Доход', theme: 'success' },
  expense: { label: 'Расход', theme: 'danger' },
  transfer: { label: 'Перевод', theme: 'info' },
};

const STATUS_META: Record<
  Counterparty['status'],
  { label: string; theme: 'success' | 'warning' | 'danger' }
> = {
  active: { label: 'Активен', theme: 'success' },
  liquidating: { label: 'Ликвидируется', theme: 'warning' },
  liquidated: { label: 'Ликвидирован', theme: 'danger' },
  bankrupt: { label: 'Банкрот', theme: 'danger' },
};

function DebtView({ counterpartyId }: { counterpartyId: number }) {
  const asOf = today();
  const receivableQuery = useArApQuery('receivable', asOf, true);
  const payableQuery = useArApQuery('payable', asOf, true);

  const receivableRow = (receivableQuery.data?.byCounterparty ?? []).find(
    (row) => row.counterpartyId === counterpartyId,
  );
  const payableRow = (payableQuery.data?.byCounterparty ?? []).find(
    (row) => row.counterpartyId === counterpartyId,
  );

  const rows = useArApRows(receivableRow, payableRow);
  const total = rows.reduce<number>((sum, [, value]) => sum + value, 0);

  if (receivableQuery.isLoading || payableQuery.isLoading) return <SectionLoader />;
  if (receivableQuery.isError || payableQuery.isError) {
    const message =
      (receivableQuery.error as Error | null)?.message ??
      (payableQuery.error as Error | null)?.message ??
      'Не удалось загрузить задолженность';
    return (
      <ErrorState
        message={message}
        onRetry={() => {
          void receivableQuery.refetch();
          void payableQuery.refetch();
        }}
      />
    );
  }
  if (total <= 0) {
    return <EmptyState title="Задолженности нет" description="По состоянию на текущую дату" />;
  }

  return (
    <div className={styles.debtGrid}>
      {rows.map(([label, value]) => (
        <div key={label} className={value > 0 ? styles.debtCardPositive : styles.debtCard}>
          <Text variant="caption-1" color="secondary">
            {label}
          </Text>
          <Text variant="subheader-3" className={styles.amount}>
            {value > 0 ? formatKopecks(value) : '—'}
          </Text>
        </div>
      ))}
      <div className={styles.debtCard}>
        <Text variant="caption-1" color="secondary">
          Итого
        </Text>
        <Text variant="subheader-3" className={styles.amount}>
          {formatKopecks(asKopecks(total))}
        </Text>
      </div>
    </div>
  );
}

function useArApRows(
  receivable: NonNullable<ArApReport['byCounterparty']>[number] | undefined,
  payable: NonNullable<ArApReport['byCounterparty']>[number] | undefined,
): [string, Kopecks][] {
  return [
    ['Дебиторка (нам должны)', receivable?.amount ?? asKopecks(0)],
    ['Кредиторка (мы должны)', payable?.amount ?? asKopecks(0)],
  ];
}

const DEFAULT_TAB_FILTERS = { tab: 'transactions' };

function parseTabFilters(params: URLSearchParams): { tab: string } {
  return { tab: params.get('tab') ?? 'transactions' };
}

function csvCell(value: string): string {
  return `"${value.replaceAll('"', '""')}"`;
}

function downloadTransactionsCsv(counterpartyId: number, rows: Transaction[]) {
  const header = ['Дата', 'Тип', 'Сумма', 'Кошелёк', 'Категория', 'Описание'];
  const lines = rows.map((transaction) =>
    [
      formatDateRu(transaction.date),
      TYPE_META[transaction.type].label,
      formatSignedKopecks(transaction.amount, transaction.type),
      transaction.walletName,
      transaction.categoryName ?? '',
      transaction.description ?? '',
    ]
      .map(csvCell)
      .join(';'),
  );
  const blob = new Blob([`\uFEFF${[header.map(csvCell).join(';'), ...lines].join('\n')}`], {
    type: 'text/csv;charset=utf-8',
  });
  const url = URL.createObjectURL(blob);
  const anchor = document.createElement('a');
  anchor.href = url;
  anchor.download = `counterparty-${counterpartyId}-transactions.csv`;
  document.body.append(anchor);
  anchor.click();
  anchor.remove();
  URL.revokeObjectURL(url);
}

type TransactionSortField = 'date' | 'type' | 'amount';

function CounterpartyTransactionsTab({ counterpartyId }: { counterpartyId: number }) {
  const query = useCounterpartyTransactionsQuery(counterpartyId);
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const paging = usePageState();
  const [sort, setSort] = useState<TransactionSortField>('date');
  const [order, setOrder] = useState<SortOrder>('desc');

  const handleSort = (field: string) => {
    const next = nextSortOrder(sort, order, field as TransactionSortField, field === 'type' ? 'asc' : 'desc');
    setSort(next.sort as TransactionSortField);
    setOrder(next.order);
    paging.reset();
  };

  const sortedRows = useMemo(() => {
    const rows = [...(query.data ?? [])];
    rows.sort((a, b) => {
      let result = 0;
      if (sort === 'date') result = a.date.localeCompare(b.date);
      else if (sort === 'type') result = a.type.localeCompare(b.type);
      else result = a.amount - b.amount;
      if (result === 0) result = a.id - b.id;
      return order === 'asc' ? result : -result;
    });
    return rows;
  }, [query.data, sort, order]);

  const totals = useMemo(() => {
    let income = 0;
    let expense = 0;
    for (const transaction of query.data ?? []) {
      if (transaction.type === 'income') income += transaction.amount;
      if (transaction.type === 'expense') expense += transaction.amount;
    }
    return {
      income: asKopecks(income),
      expense: asKopecks(expense),
      balance: asKopecks(income - expense),
    };
  }, [query.data]);

  const columns: TableColumnConfig<Transaction>[] = [
    {
      id: 'date',
      name: () => (
        <SortableHeader
          label="Дата"
          field="date"
          sort={sort}
          order={order}
          onSort={handleSort}
        />
      ),
      template: (transaction) => <span className={styles.date}>{formatDateRu(transaction.date)}</span>,
    },
    {
      id: 'type',
      name: () => (
        <SortableHeader
          label="Тип"
          field="type"
          sort={sort}
          order={order}
          onSort={handleSort}
        />
      ),
      template: (transaction) => (
        <Label size="xs" theme={TYPE_META[transaction.type].theme}>
          {TYPE_META[transaction.type].label}
        </Label>
      ),
    },
    {
      id: 'amount',
      name: () => (
        <SortableHeader
          label="Сумма"
          field="amount"
          sort={sort}
          order={order}
          onSort={handleSort}
          align="end"
        />
      ),
      align: 'end',
      template: (transaction) => (
        <span
          className={
            transaction.type === 'income'
              ? styles.amountIncome
              : transaction.type === 'expense'
                ? styles.amountDanger
                : styles.amount
          }
        >
          {formatSignedKopecks(transaction.amount, transaction.type)}
        </span>
      ),
    },
    {
      id: 'wallet',
      name: 'Кошелёк',
      template: (transaction) => transaction.walletName,
    },
    {
      id: 'category',
      name: 'Категория',
      template: (transaction) =>
        transaction.categoryName ?? <Text color="secondary">Без категории</Text>,
    },
    {
      id: 'description',
      name: 'Описание',
      template: (transaction) => transaction.description ?? '',
    },
  ];

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  }
  if (!query.data || query.data.length === 0) {
    return (
      <div className={styles.emptyState}>
        <Icon data={Receipt} size={32} />
        <Text variant="subheader-2">Операций нет</Text>
        <Text variant="body-1" color="secondary">
          По контрагенту пока не было операций
        </Text>
      </div>
    );
  }

  const pageCount = Math.max(1, Math.ceil(sortedRows.length / paging.perPage));
  const safePage = Math.min(paging.page, pageCount);
  const pageItems = sortedRows.slice(
    (safePage - 1) * paging.perPage,
    safePage * paging.perPage,
  );
  const pageData: PaginatedResponse<Transaction> = {
    items: pageItems,
    total: sortedRows.length,
    page: safePage,
    perPage: paging.perPage,
    pages: pageCount,
  };

  return (
    <div className={styles.transactionsTab}>
      <div className={styles.transactionsToolbar}>
        <div className={styles.totalsGrid} data-qa="counterparty-transactions-totals">
          <div className={styles.totalCard}>
            <Text variant="caption-1" color="secondary">Поступления</Text>
            <Text variant="subheader-2" className={styles.amountIncome}>
              {formatKopecks(totals.income)}
            </Text>
          </div>
          <div className={styles.totalCard}>
            <Text variant="caption-1" color="secondary">Списания</Text>
            <Text variant="subheader-2" className={styles.amountDanger}>
              {formatKopecks(totals.expense)}
            </Text>
          </div>
          <div className={styles.totalCard}>
            <Text variant="caption-1" color="secondary">Сальдо</Text>
            <Text variant="subheader-2" className={styles.amount}>
              {formatKopecks(totals.balance)}
            </Text>
          </div>
        </div>
        <Button
          view="outlined"
          size="s"
          onClick={() => downloadTransactionsCsv(counterpartyId, sortedRows)}
          qa="counterparty-transactions-export"
        >
          <Icon data={FileText} size={16} aria-hidden />
          Экспорт CSV
        </Button>
      </div>

      {isMobile ? (
        <div className={styles.mobileTransactions} data-qa="counterparty-transactions-cards">
          {pageItems.map((transaction) => (
            <button
              key={transaction.id}
              type="button"
              className={styles.mobileTransaction}
              onClick={() => navigateToTransaction(transaction.id)}
              data-qa={`counterparty-transaction-card-${transaction.id}`}
            >
              <span className={styles.mobileTransactionTop}>
                <span className={styles.date}>{formatDateRu(transaction.date)}</span>
                <Label size="xs" theme={TYPE_META[transaction.type].theme}>
                  {TYPE_META[transaction.type].label}
                </Label>
              </span>
              <span
                className={
                  transaction.type === 'income'
                    ? styles.amountIncome
                    : transaction.type === 'expense'
                      ? styles.amountDanger
                      : styles.amount
                }
              >
                {formatSignedKopecks(transaction.amount, transaction.type)}
              </span>
              <span className={styles.mobileTransactionMeta}>
                {transaction.walletName}
                {transaction.categoryName ? ` · ${transaction.categoryName}` : ''}
              </span>
              {transaction.description ? (
                <span className={styles.mobileTransactionDescription}>{transaction.description}</span>
              ) : null}
            </button>
          ))}
        </div>
      ) : (
        <div className={styles.tableScroll}>
          <Table
            columns={columns}
            data={pageItems}
            onRowClick={(transaction) => navigateToTransaction(transaction.id)}
            getRowId={(transaction) => String(transaction.id)}
            width="max"
            qa="counterparty-transactions-table"
          />
        </div>
      )}

      <div className={styles.tableFooter}>
        <DataPagination page={pageData} onPageChange={paging.onPageChange} showRange />
      </div>
    </div>
  );
}

/** Детальный просмотр контрагента: реквизиты + вкладки операций, договоров, счетов и задолженности. */
export function CounterpartyDetailPage() {
  // re-render on every hash change so the id follows the current address bar
  const [, setTick] = useState(0);
  useEffect(() => {
    const onChange = () => setTick((value) => value + 1);
    window.addEventListener('hashchange', onChange);
    return () => window.removeEventListener('hashchange', onChange);
  }, []);

  const id = currentCounterpartyId();

  const counterpartyQuery = useCounterpartyQuery(id);
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const contactEnabled = useModuleEnabled('contact');
  const contractEnabled = useModuleEnabled('contract');
  const invoiceEnabled = useModuleEnabled('invoice');
  const crmEnabled = useModuleEnabled('crm');
  const salebotEnabled = useModuleEnabled('salebot');
  const bizon365Enabled = useModuleEnabled('bizon365');
  const imboxEnabled = useModuleEnabled('imbox');
  const uisEnabled = useModuleEnabled('uis');
  const customFieldsQuery = useCustomFieldsQuery('counterparty', {
    enabled: counterpartyEnabled,
  });
  const customCardFields = useMemo<CustomField[]>(
    () =>
      (customFieldsQuery.data ?? []).filter((field) => isCustomFieldVisible(field, 'card')),
    [customFieldsQuery.data],
  );
  const customReferenceData = useCustomReferenceData(
    customCardFields,
    counterpartyQuery.data?.customFields,
  );
  const contractsPaging = usePageState();
  const invoicesPaging = usePageState();
  const contractsQuery = useContractsQuery(
    {
      counterpartyId: id,
      status: null,
      expiringDays: null,
      ...contractsPaging.params,
    },
    contractEnabled,
  );
  const invoicesQuery = useInvoicesQuery(
    {
      kind: null,
      status: null,
      counterpartyId: id,
      contractId: null,
      ...invoicesPaging.params,
    },
    { enabled: invoiceEnabled },
  );

  const [tabFilters, updateTabFilters] = useHashFilters(DEFAULT_TAB_FILTERS, parseTabFilters);
  const [editOpen, setEditOpen] = useState(false);
  const [archiveOpen, setArchiveOpen] = useState(false);
  const canViewHistory = useAuthStore((s) => s.grants.settings === true);
  const canManage = useAuthStore((s) => s.grants.settings === true);
  const canUpdate = usePermission(PERMISSIONS.counterpartyUpdate);
  const canDelete = usePermission(PERMISSIONS.counterpartyDelete);
  const canEnrich = usePermission(PERMISSIONS.counterpartyEnrich);
  const canReconcile = usePermission(PERMISSIONS.counterpartyReconciliationStatement);
  const enrichMutation = useEnrichCounterpartyMutation(id);
  const deleteMutation = useDeleteCounterpartyMutation();

  const removeCounterparty = () => {
    if (id === null) return;
    deleteMutation.mutate(id, {
      onSuccess: () => {
        notifySuccess('Контрагент убран в архив');
        setArchiveOpen(false);
        navigate('counterparties');
      },
      onError: (error) => notifyError('Не удалось убрать контрагента в архив', error.message),
    });
  };

  const enrich = (force: boolean) => {
    enrichMutation.mutate(force, {
      onSuccess: (result) => {
        if (!result.enriched) {
          notifySuccess('Обогащение не требуется', result.reason === 'fresh' ? 'Данные обновлялись менее 24 часов назад' : 'Нет данных в DaData');
          return;
        }
        notifySuccess('Контрагент обогащён', `Изменено полей: ${result.changes.length}`);
      },
      onError: (error) => notifyError('Не удалось обогатить контрагента', error.message),
    });
  };
  const tabItems = TAB_ITEMS.filter((item) => {
    if (item.id === 'contacts') return contactEnabled;
    if (item.id === 'contracts') return contractEnabled;
    if (item.id === 'invoices' || item.id === 'debt') return invoiceEnabled;
    if (item.id === 'crm') return crmEnabled;
    if (item.id === 'salebot') return salebotEnabled;
    if (item.id === 'bizon365') return bizon365Enabled;
    if (item.id === 'calls') return uisEnabled;
    if (item.id === 'imbox') return imboxEnabled;
    return true;
  });
  const visibleTabs = canViewHistory ? [...tabItems, HISTORY_TAB_ITEM] : tabItems;
  const requestedTab = tabFilters.tab;
  const currentTab = visibleTabs.some((item) => item.id === requestedTab)
    ? (requestedTab as TabId)
    : 'transactions';

  useEffect(() => {
    if (id !== null && requestedTab !== currentTab) {
      updateTabFilters({ tab: currentTab }, 'replace');
    }
  }, [id, requestedTab, currentTab, updateTabFilters]);

  const counterparty = counterpartyQuery.data;

  const contractColumns: TableColumnConfig<Contract>[] = [
    {
      id: 'number',
      name: 'Номер',
      template: (contract) => <span className={styles.number}>{contract.number}</span>,
    },
    { id: 'subject', name: 'Предмет', template: (contract) => contract.subject },
    {
      id: 'validFrom',
      name: 'Действует с',
      template: (contract) => formatDateRu(contract.validFrom),
    },
    {
      id: 'status',
      name: 'Статус',
      template: (contract) => (
        <Label size="xs" theme={CONTRACT_STATUS_THEMES[contract.status]}>
          {CONTRACT_STATUS_LABELS[contract.status]}
        </Label>
      ),
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (contract) =>
        contract.amount === null ? <Text color="secondary">—</Text> : <span className={styles.amount}>{formatKopecks(contract.amount)}</span>,
    },
  ];

  const invoiceColumns: TableColumnConfig<Invoice>[] = [
    {
      id: 'number',
      name: 'Номер',
      template: (invoice) => <span className={styles.number}>{invoice.number}</span>,
    },
    {
      id: 'issuedAt',
      name: 'Дата',
      template: (invoice) => <span className={styles.date}>{formatDateRu(invoice.issuedAt)}</span>,
    },
    {
      id: 'status',
      name: 'Статус',
      template: (invoice) => (
        <Label size="xs" theme={INVOICE_STATUS_THEMES[invoice.status]}>
          {INVOICE_STATUS_LABELS[invoice.status]}
        </Label>
      ),
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (invoice) => <span className={styles.amount}>{formatKopecks(invoice.amount)}</span>,
    },
    {
      id: 'outstanding',
      name: 'Остаток',
      align: 'end',
      template: (invoice) =>
        invoice.outstanding > 0 ? <span className={styles.amount}>{formatKopecks(invoice.outstanding)}</span> : <Text color="secondary">—</Text>,
    },
  ];

  function tabCard(title: string, qa: string, content: React.ReactNode): React.ReactNode {
    return (
      <Card view="outlined" className={styles.tableCard} aria-label={title} qa={qa}>
        {content}
      </Card>
    );
  }

  let tabsContent: React.ReactNode;
  if (currentTab === 'debt') {
    tabsContent = id !== null ? (
      <DebtView counterpartyId={id} />
    ) : (
      <EmptyState title="Нет данных" description="Некорректный контрагент" />
    );
  } else if (currentTab === 'transactions') {
    tabsContent = tabCard(
      'Операции',
      'counterparty-transactions',
      id !== null ? (
        <CounterpartyTransactionsTab counterpartyId={id} />
      ) : (
        <EmptyState title="Нет данных" description="Некорректный контрагент" />
      ),
    );
  } else if (currentTab === 'contacts') {
    tabsContent = tabCard(
      'Контакты',
      'counterparty-contacts',
      id !== null ? (
        <CounterpartyContacts counterpartyId={id} />
      ) : (
        <EmptyState title="Нет данных" description="Некорректный контрагент" />
      ),
    );
  } else if (currentTab === 'contracts') {
    let content: React.ReactNode;
    if (contractsQuery.isLoading) {
      content = <SectionLoader />;
    } else if (contractsQuery.isError) {
      content = (
        <ErrorState message={contractsQuery.error.message} onRetry={() => void contractsQuery.refetch()} />
      );
    } else if (!contractsQuery.data || contractsQuery.data.items.length === 0) {
      content = <EmptyState title="Договоров пока нет" description="С контрагентом не заключено договоров" />;
    } else {
      content = (
        <>
          <Table
            columns={contractColumns}
            data={contractsQuery.data.items}
            onRowClick={(contract) => navigateToContract(contract.id)}
            getRowId={(contract) => String(contract.id)}
            width="max"
            qa="counterparty-contracts-table"
          />
          <div className={styles.tableFooter}>
            <DataPagination
              page={contractsQuery.data}
              onPageChange={contractsPaging.onPageChange}
            />
          </div>
        </>
      );
    }
    tabsContent = tabCard('Договоры', 'counterparty-contracts', content);
  } else if (currentTab === 'invoices') {
    let content: React.ReactNode;
    if (invoicesQuery.isLoading) {
      content = <SectionLoader />;
    } else if (invoicesQuery.isError) {
      content = (
        <ErrorState message={invoicesQuery.error.message} onRetry={() => void invoicesQuery.refetch()} />
      );
    } else if (!invoicesQuery.data || invoicesQuery.data.items.length === 0) {
      content = <EmptyState title="Счетов пока нет" description="По контрагенту счета не выставлялись" />;
    } else {
      content = (
        <>
          <Table
            columns={invoiceColumns}
            data={invoicesQuery.data.items}
            onRowClick={(invoice) => navigateToInvoice(invoice.id)}
            getRowId={(invoice) => String(invoice.id)}
            width="max"
            qa="counterparty-invoices-table"
          />
          <div className={styles.tableFooter}>
            <DataPagination
              page={invoicesQuery.data}
              onPageChange={invoicesPaging.onPageChange}
            />
          </div>
        </>
      );
    }
    tabsContent = tabCard('Счета', 'counterparty-invoices', content);
  } else if (currentTab === 'crm') {
    tabsContent = id !== null ? (
      <ModuleSlot
        module="crm"
        exportName="CounterpartyCrmEventsTab"
        props={{ counterpartyId: id }}
      />
    ) : (
      <EmptyState title="Нет данных" description="Некорректный контрагент" />
    );
  } else if (currentTab === 'salebot') {
    tabsContent = id !== null ? (
      <ModuleSlot
        module="salebot"
        exportName="SalebotCounterpartyTab"
        props={{ counterpartyId: id }}
      />
    ) : (
      <EmptyState title="Нет данных" description="Некорректный контрагент" />
    );
  } else if (currentTab === 'bizon365') {
    tabsContent = id !== null ? (
      <ModuleSlot
        module="bizon365"
        exportName="Bizon365CounterpartyTab"
        props={{ counterpartyId: id }}
      />
    ) : (
      <EmptyState title="Нет данных" description="Некорректный контрагент" />
    );
  } else if (currentTab === 'imbox') {
    tabsContent = id !== null ? (
      <ModuleSlot
        module="imbox"
        exportName="ImboxRecentConversations"
        props={{ counterpartyId: id, title: 'Диалоги', limit: 10 }}
      />
    ) : (
      <EmptyState title="Нет данных" description="Некорректный контрагент" />
    );
  } else if (currentTab === 'calls') {
    tabsContent = id !== null ? (
      <ModuleSlot
        module="uis"
        exportName="UisCounterpartyCallsTab"
        props={{ counterpartyId: id, phone: null }}
      />
    ) : (
      <EmptyState title="Нет данных" description="Некорректный контрагент" />
    );
  } else if (currentTab === 'attachments') {
    tabsContent = tabCard(
      'Вложения',
      'counterparty-attachments',
      <RoleAwareAttachmentsPanel entityType="counterparty" entityId={id} />,
    );
  } else if (currentTab === 'profitability') {
    tabsContent = id !== null ? (
      <CounterpartyProfitability counterpartyId={id} />
    ) : (
      <EmptyState title="Нет данных" description="Некорректный контрагент" />
    );
  } else if (currentTab === 'history' && id !== null) {
    tabsContent = tabCard(
      'История',
      'counterparty-history',
      <AuditHistoryTab entityType="counterparty" entityId={String(id)} />,
    );
  }

  let body: React.ReactNode;
  if (id === null) {
    body = (
      <ErrorState message="Некорректный идентификатор контрагента" onRetry={() => navigate('counterparties')} />
    );
  } else if (counterpartyQuery.isLoading) {
    body = <SectionLoader />;
  } else if (counterpartyQuery.isError) {
    body = (
      <ErrorState
        message={
          counterpartyQuery.error instanceof ApiError && counterpartyQuery.error.status === 404
            ? 'Контрагент не найден в справочнике'
            : counterpartyQuery.error.message
        }
        onRetry={() => void counterpartyQuery.refetch()}
      />
    );
  } else if (!counterparty) {
    body = <SectionLoader />;
  } else {
    body = (
      <div className={styles.details}>
        <CounterpartyRequisites counterparty={counterparty} />

        {customCardFields.length > 0 ? (
          <CustomFieldsCard
            entityType="counterparty"
            fields={customCardFields}
            values={counterparty.customFields ?? {}}
            referenceData={customReferenceData}
            currency="RUB"
            standalone
          />
        ) : null}

        <Tabs
          size="m"
          activeTab={currentTab}
          items={visibleTabs}
          onSelectTab={(tabId) => {
            if (!isTabId(tabId) || !visibleTabs.some((item) => item.id === tabId)) return;
            updateTabFilters({ tab: tabId }, 'push');
          }}
          className={styles.tabs}
          qa="counterparty-tabs"
        />

        <div className={styles.tabContent}>{tabsContent}</div>
      </div>
    );
  }

  const openReconciliation = () => {
    if (id === null) return;
    const range = lastMonthsRanges(12)[0];
    window.open(
      reconciliationStatementUrl(id, range.from, today(), 'pdf'),
      '_blank',
      'noopener',
    );
  };

  const actionMenuItems: DropdownMenuItem[] = [];
  if (id !== null) {
    if (canReconcile && canUpdate) {
      actionMenuItems.push({
        text: 'Акт сверки',
        iconStart: <FileText width={16} height={16} aria-hidden />,
        action: openReconciliation,
      });
    }
    if (canEnrich) {
      actionMenuItems.push({
        text: 'Обогатить из DaData',
        iconStart: <Sparkles width={16} height={16} aria-hidden />,
        action: () => enrich(false),
        disabled: enrichMutation.isPending,
      });
      if (canManage) {
        actionMenuItems.push({
          text: 'Перезаписать из DaData',
          iconStart: <ArrowsRotateLeft width={16} height={16} aria-hidden />,
          action: () => enrich(true),
          disabled: enrichMutation.isPending,
        });
      }
    }
    if (canDelete) {
      actionMenuItems.push({
        text: 'В архив',
        iconStart: <Archive width={16} height={16} aria-hidden />,
        action: () => setArchiveOpen(true),
      });
    }
  }
  actionMenuItems.push({
    text: 'К списку',
    iconStart: <ArrowLeft width={16} height={16} aria-hidden />,
    action: () => navigate('counterparties'),
  });

  return (
    <div className={styles.page}>
      <nav className={styles.breadcrumbs} aria-label="Хлебные крошки">
        <button
          type="button"
          className={styles.crumbLink}
          onClick={() => navigate('counterparties')}
        >
          Контрагенты
        </button>
        <span className={styles.crumbSeparator}>/</span>
        <span className={styles.crumbCurrent}>{counterparty?.name ?? 'Контрагент'}</span>
      </nav>

      <header className={styles.header}>
        <div className={styles.titleBlock}>
          <h1 className={styles.title}>{counterparty?.name ?? 'Контрагент'}</h1>
          <Flex gap="2" wrap alignItems="center" className={styles.meta}>
            <Text variant="body-1" color="secondary">
              ИНН {counterparty?.inn ?? '—'}
            </Text>
            {counterparty ? (
              <Label
                size="s"
                theme={STATUS_META[counterparty.status].theme}
                qa="counterparty-status"
              >
                {STATUS_META[counterparty.status].label}
              </Label>
            ) : null}
          </Flex>
        </div>

        <div className={styles.actions}>
          {id !== null && canUpdate ? (
            <Button
              view="action"
              size="m"
              onClick={() => setEditOpen(true)}
              qa="counterparty-edit"
            >
              <Icon data={Pencil} size={16} aria-hidden />
              Редактировать
            </Button>
          ) : id !== null && canReconcile ? (
            <Button
              view="action"
              size="m"
              onClick={openReconciliation}
              qa="counterparty-reconciliation"
            >
              <Icon data={FileText} size={16} aria-hidden />
              Акт сверки
            </Button>
          ) : null}
          <DropdownMenu
            aria-label="Действия с контрагентом"
            icon={<EllipsisVertical width={16} height={16} aria-hidden />}
            size="m"
            items={actionMenuItems}
          />
        </div>
      </header>

      {body}

      {counterparty ? (
        <>
          <CounterpartyEditDialog
            open={editOpen}
            counterparty={counterparty}
            onClose={() => setEditOpen(false)}
          />
          <ConfirmDialog
            open={archiveOpen}
            title="Убрать контрагента в архив?"
            message="Контрагент будет скрыт из справочника. Данные сохранятся, восстановить можно позже."
            confirmLabel="В архив"
            loading={deleteMutation.isPending}
            onConfirm={removeCounterparty}
            onClose={() => setArchiveOpen(false)}
          />
        </>
      ) : null}
    </div>
  );
}