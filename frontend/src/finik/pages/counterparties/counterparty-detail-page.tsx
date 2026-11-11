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

import { useEffect, useState } from 'react';
import { Button, Flex, Icon, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Tabs } from '@gravity-ui/uikit/legacy';
import type { TabsItemProps } from '@gravity-ui/uikit/legacy';
import { ArrowLeft, ArrowsRotateLeft, FileText, Receipt, Sparkles } from '@gravity-ui/icons';
import {
  reconciliationStatementUrl,
  useCounterpartyQuery,
  useCounterpartyTransactionsQuery,
  useEnrichCounterpartyMutation,
} from '../../features/counterparties/api/counterparties-api';
import { useContractsQuery } from '../../features/contracts/api/contracts-api';
import { useInvoicesQuery } from '../../features/invoices/api/invoices-api';
import { useArApQuery } from '../../features/reports/api/report-api';
import { useCustomerProfitabilityQuery } from '../../features/customer-analytics/api/customer-analytics-api';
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
import { asKopecks, formatKopecks, formatSignedKopecks, type Kopecks } from '../../shared/lib/money';
import {
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  ReportWarnings,
  SectionLoader,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { AuditHistoryTab } from '../../features/audit/ui/audit-history-tab';
import { RoleAwareAttachmentsPanel } from '../../features/attachments/ui/attachments-panel';
import { CounterpartyCrmEventsTab } from '../../features/crm/ui/counterparty-crm-events';
import { CounterpartyContacts } from '../../features/counterparties/ui/counterparty-contacts';
import type { Counterparty } from '../../entities/counterparty';
import type { Transaction, TransactionType } from '../../entities/transaction';
import styles from './counterparty-detail-page.module.css';

type TabId = 'transactions' | 'contacts' | 'contracts' | 'invoices' | 'debt' | 'crm' | 'profitability' | 'attachments' | 'history';

const TAB_ITEMS: TabsItemProps[] = [
  { id: 'transactions', title: 'Операции' },
  { id: 'contacts', title: 'Контакты' },
  { id: 'contracts', title: 'Договоры' },
  { id: 'invoices', title: 'Счета' },
  { id: 'debt', title: 'Задолженность' },
  { id: 'crm', title: 'Сделки из CRM' },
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

function hasDetailValue(value: React.ReactNode): boolean {
  return value !== null && value !== undefined && value !== '' && value !== '—';
}

function DetailGroup({
  title,
  items,
}: {
  title: string;
  items: Array<{ label: string; value: React.ReactNode }>;
}) {
  const visible = items.filter((item) => hasDetailValue(item.value));
  if (visible.length === 0) return null;

  return (
    <section className={styles.detailGroup}>
      <Text as="h3" variant="subheader-3" className={styles.detailGroupTitle}>
        {title}
      </Text>
      <div className={styles.detailsGrid}>
        {visible.map((item) => (
          <div key={item.label} className={styles.field}>
            <span className={styles.fieldLabel}>{item.label}</span>
            <span className={styles.fieldValue}>{item.value}</span>
          </div>
        ))}
      </div>
    </section>
  );
}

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

/** Мини-виджет «Рентабельность» (этап P1): маржа контрагента за 12 месяцев. */
function ProfitabilityView({ counterpartyId }: { counterpartyId: number }) {
  const from = lastMonthsRanges(12)[0].from;
  const to = today();
  const query = useCustomerProfitabilityQuery(from, to, true, { counterpartyId, perPage: 1 });

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return (
      <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />
    );
  }

  const data = query.data;
  const row = data?.byCounterparty[0];
  if (!data || !row) {
    return (
      <EmptyState
        title="Нет данных"
        description="За последние 12 месяцев по контрагенту не было поступлений"
      />
    );
  }

  const marginTone: 'success' | 'danger' = row.margin >= 0 ? 'success' : 'danger';

  return (
    <>
      <div className={styles.debtGrid} data-qa="counterparty-profitability">
      <div className={styles.debtCard}>
        <Text variant="caption-1" color="secondary">
          Доход
        </Text>
        <Text variant="subheader-3" className={styles.amount}>
          {formatKopecks(row.income)}
        </Text>
      </div>
      <div className={styles.debtCard}>
        <Text variant="caption-1" color="secondary">
          Прямые расходы
        </Text>
        <Text variant="subheader-3" className={styles.amount}>
          {formatKopecks(row.directExpense)}
        </Text>
      </div>
      <div className={marginTone === 'success' ? styles.debtCardPositive : styles.debtCard}>
        <Text variant="caption-1" color="secondary">
          Маржа
        </Text>
        <Text variant="subheader-3" className={row.margin < 0 ? styles.amountDanger : styles.amount}>
          {formatKopecks(row.margin)}
        </Text>
      </div>
      <div className={styles.debtCard}>
        <Text variant="caption-1" color="secondary">
          Маржа, %
        </Text>
        <Text variant="subheader-3" className={styles.amount}>
          {row.marginPercent === null ? '—' : `${row.marginPercent}%`}
        </Text>
      </div>
      <div className={styles.debtCard}>
        <Text variant="caption-1" color="secondary">
          Оплат
        </Text>
        <Text variant="subheader-3" className={styles.amount}>
          {row.invoiceCount}
        </Text>
      </div>
      <div className={styles.debtCard}>
        <Text variant="caption-1" color="secondary">
          Средний чек
        </Text>
        <Text variant="subheader-3" className={styles.amount}>
          {formatKopecks(row.avgInvoiceAmount)}
        </Text>
      </div>
      <div className={styles.debtCard}>
        <Text variant="caption-1" color="secondary">
          Первая оплата
        </Text>
        <Text variant="subheader-3">
          {row.firstIncomeAt ? formatDateRu(row.firstIncomeAt) : '—'}
        </Text>
      </div>
      <div className={styles.debtCard}>
        <Text variant="caption-1" color="secondary">
          Последняя оплата
        </Text>
        <Text variant="subheader-3">
          {row.lastIncomeAt ? formatDateRu(row.lastIncomeAt) : '—'}
        </Text>
      </div>
      <div className={styles.debtCard}>
        <Text variant="caption-1" color="secondary">
          Жизнь, дн.
        </Text>
        <Text variant="subheader-3">{row.lifetimeDays ?? '—'}</Text>
      </div>
      <div className={styles.debtCard}>
        <Text variant="caption-1" color="secondary">
          Период
        </Text>
        <Text variant="subheader-3">
          {formatDateRu(from)} — {formatDateRu(to)}
        </Text>
      </div>
      </div>
      <ReportWarnings warnings={data.warnings} qa="counterparty-profitability-warnings" />
    </>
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
  const transactionsQuery = useCounterpartyTransactionsQuery(id);
  const contractsPaging = usePageState();
  const invoicesPaging = usePageState();
  const contractsQuery = useContractsQuery({
    counterpartyId: id,
    status: null,
    expiringDays: null,
    ...contractsPaging.params,
  });
  const invoicesQuery = useInvoicesQuery({
    kind: null,
    status: null,
    counterpartyId: id,
    contractId: null,
    ...invoicesPaging.params,
  });

  const [activeTab, setActiveTab] = useState<TabId>('transactions');
  const canViewHistory = useAuthStore((s) => s.grants.settings === true);
  const canManage = useAuthStore((s) => s.grants.settings === true);
  const enrichMutation = useEnrichCounterpartyMutation(id);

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
  const visibleTabs = canViewHistory ? [...TAB_ITEMS, HISTORY_TAB_ITEM] : TAB_ITEMS;

  const counterparty = counterpartyQuery.data;

  const transactionsColumns: TableColumnConfig<Transaction>[] = [
    {
      id: 'date',
      name: 'Дата',
      template: (transaction) => <span className={styles.date}>{formatDateRu(transaction.date)}</span>,
    },
    {
      id: 'type',
      name: 'Тип',
      template: (transaction) => (
        <Label size="xs" theme={TYPE_META[transaction.type].theme}>
          {TYPE_META[transaction.type].label}
        </Label>
      ),
    },
    {
      id: 'amount',
      name: 'Сумма',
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
      <ContentCard className={styles.tableCard} ariaLabel={title}>
        {content}
      </ContentCard>
    );
  }

  let tabsContent: React.ReactNode;
  if (activeTab === 'debt') {
    tabsContent = id !== null ? (
      <DebtView counterpartyId={id} />
    ) : (
      <EmptyState title="Нет данных" description="Некорректный контрагент" />
    );
  } else if (activeTab === 'transactions') {
    let content: React.ReactNode;
    if (transactionsQuery.isLoading) {
      content = <SectionLoader />;
    } else if (transactionsQuery.isError) {
      content = (
        <ErrorState message={transactionsQuery.error.message} onRetry={() => void transactionsQuery.refetch()} />
      );
    } else if (!transactionsQuery.data || transactionsQuery.data.length === 0) {
      content = (
        <div className={styles.emptyState}>
          <Icon data={Receipt} size={32} />
          <Text variant="subheader-2">Операций нет</Text>
          <Text variant="body-1" color="secondary">
            По контрагенту пока не было операций
          </Text>
        </div>
      );
    } else {
      content = (
        <Table
          columns={transactionsColumns}
          data={transactionsQuery.data}
          onRowClick={(transaction) => navigateToTransaction(transaction.id)}
          getRowId={(transaction) => String(transaction.id)}
          width="max"
          qa="counterparty-transactions-table"
        />
      );
    }
    tabsContent = tabCard('Операции', 'counterparty-transactions', content);
  } else if (activeTab === 'contacts') {
    tabsContent = tabCard(
      'Контакты',
      'counterparty-contacts',
      id !== null ? (
        <CounterpartyContacts counterpartyId={id} />
      ) : (
        <EmptyState title="Нет данных" description="Некорректный контрагент" />
      ),
    );
  } else if (activeTab === 'contracts') {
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
          <DataPagination page={contractsQuery.data} onPageChange={contractsPaging.onPageChange} />
        </>
      );
    }
    tabsContent = tabCard('Договоры', 'counterparty-contracts', content);
  } else if (activeTab === 'invoices') {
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
          <DataPagination page={invoicesQuery.data} onPageChange={invoicesPaging.onPageChange} />
        </>
      );
    }
    tabsContent = tabCard('Счета', 'counterparty-invoices', content);
  } else if (activeTab === 'crm') {
    tabsContent = id !== null ? (
      <CounterpartyCrmEventsTab counterpartyId={id} />
    ) : (
      <EmptyState title="Нет данных" description="Некорректный контрагент" />
    );
  } else if (activeTab === 'attachments') {
    tabsContent = tabCard(
      'Вложения',
      'counterparty-attachments',
      <RoleAwareAttachmentsPanel entityType="counterparty" entityId={id} />,
    );
  } else if (activeTab === 'profitability') {
    tabsContent = id !== null ? (
      <ProfitabilityView counterpartyId={id} />
    ) : (
      <EmptyState title="Нет данных" description="Некорректный контрагент" />
    );
  } else if (activeTab === 'history' && id !== null) {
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
        <ContentCard className={styles.fieldsCard} ariaLabel="Реквизиты контрагента">
          <DetailGroup
            title="Основные"
            items={[
              { label: 'КПП', value: counterparty.kpp ?? '—' },
              { label: 'ОГРН', value: counterparty.ogrn ?? '—' },
              { label: 'ОКВЭД', value: counterparty.okved ?? '—' },
            ]}
          />
          <DetailGroup
            title="Банк"
            items={[
              { label: 'Расчётный счёт', value: counterparty.accountNumber ?? '—' },
              { label: 'Банк', value: counterparty.bankName ?? '—' },
              { label: 'БИК', value: counterparty.bik ?? '—' },
              { label: 'Корр. счёт банка', value: counterparty.correspondentAccount ?? '—' },
            ]}
          />
          <DetailGroup
            title="Адреса и контакты"
            items={[
              { label: 'Юридический адрес', value: counterparty.legalAddress ?? '—' },
              { label: 'Фактический адрес', value: counterparty.actualAddress ?? '—' },
              { label: 'Руководитель', value: counterparty.directorName ?? '—' },
            ]}
          />
          <DetailGroup
            title="DaData"
            items={[
              {
                label: 'Обновлено',
                value: counterparty.dadataSyncedAt
                  ? formatDateRu(counterparty.dadataSyncedAt.slice(0, 10))
                  : '—',
              },
              { label: 'Внешний ID', value: counterparty.externalId ?? '—' },
              {
                label: 'Синхронизировано',
                value: counterparty.syncedAt
                  ? formatDateRu(counterparty.syncedAt.slice(0, 10))
                  : '—',
              },
            ]}
          />
        </ContentCard>

        <Tabs
          size="m"
          activeTab={activeTab}
          items={visibleTabs}
          onSelectTab={(tabId) => {
            if (!isTabId(tabId)) return;
            setActiveTab(tabId);
          }}
          className={styles.tabs}
          qa="counterparty-tabs"
        />

        {tabsContent}
      </div>
    );
  }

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
          {id !== null ? (
            <>
              <Button
                view="outlined"
                size="m"
                loading={enrichMutation.isPending}
                onClick={() => enrich(false)}
                qa="counterparty-enrich"
              >
                <Icon data={Sparkles} size={16} />
                Обогатить из DaData
              </Button>
              {canManage ? (
                <Button
                  view="outlined"
                  size="m"
                  onClick={() => enrich(true)}
                  qa="counterparty-enrich-force"
                >
                  <Icon data={ArrowsRotateLeft} size={16} />
                  Перезаписать
                </Button>
              ) : null}
              <Button
                view="action"
                size="m"
                onClick={() => {
                  const range = lastMonthsRanges(12)[0];
                  window.open(
                    reconciliationStatementUrl(id, range.from, today(), 'pdf'),
                    '_blank',
                    'noopener',
                  );
                }}
                qa="counterparty-reconciliation"
              >
                <Icon data={FileText} size={16} />
                Акт сверки
              </Button>
            </>
          ) : null}
          <Button
            view="flat"
            size="m"
            onClick={() => navigate('counterparties')}
            qa="counterparty-back"
          >
            <Icon data={ArrowLeft} size={16} />
            К списку
          </Button>
        </div>
      </header>

      {body}
    </div>
  );
}