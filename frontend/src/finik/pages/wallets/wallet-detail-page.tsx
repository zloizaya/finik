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

import { useEffect, useMemo, useState, type ReactNode } from 'react';
import {
  Button,
  Card,
  Flex,
  Icon,
  Label,
  Pagination,
  Select,
  Table,
  Text,
  TextInput,
} from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import {
  ArrowLeft,
  Briefcase,
  CircleDollar,
  Plus,
  Wallet as WalletIcon,
} from '@gravity-ui/icons';
import {
  currentWalletId,
  navigate,
  navigateToTransaction,
} from '../../app/router';
import { ContentCard, EmptyState, ErrorState, FilterBar, LegalEntityName, PageHeader, SectionLoader } from '../../shared/ui';
import { useLegalEntityNameMap } from '../../features/legal-entity/api/legal-entity-api';
import { formatDateRu, fromApiDate, toApiDate } from '../../shared/lib/date';
import { formatKopecks, parseRublesInput } from '../../shared/lib/money';
import { usePageState } from '../../shared/lib/use-pagination';
import type { Transaction, TransactionType } from '../../entities/transaction';
import { EMPTY_TRANSACTION_FILTERS } from '../../entities/transaction-filters';
import type { TransactionFilters, TransactionKindFilter } from '../../entities/transaction-filters';
import {
  useWalletBalanceQuery,
  useWalletQuery,
} from '../../features/wallets/api/wallet-api';
import { useTransactionsQuery } from '../../features/transactions/api/transaction-api';
import { TransactionFormModal } from '../../features/transactions/ui/transaction-form-modal';
import { useAllCategoriesQuery } from '../../features/categories/api/category-api';
import { useCounterpartiesQuery } from '../../features/counterparties/api/counterparties-api';
import { useAllEmployeesQuery } from '../../features/payroll/api/payroll-api';
import styles from './wallet-detail-page.module.css';

const PAGE_SIZE_OPTIONS = [20, 50, 100, 200];

const TYPE_FILTER_OPTIONS = [
  { value: 'all', content: 'Все типы' },
  { value: 'income', content: 'Доход' },
  { value: 'expense', content: 'Расход' },
  { value: 'transfer', content: 'Перевод' },
];

const TYPE_META: Record<
  TransactionType,
  { label: string; theme: 'success' | 'danger' | 'info'; className: string }
> = {
  income: { label: 'Доход', theme: 'success', className: styles.income },
  expense: { label: 'Расход', theme: 'danger', className: styles.expense },
  transfer: { label: 'Перевод', theme: 'info', className: styles.transfer },
};

function formatSignedAmount(transaction: Transaction, currency: string): string {
  const formatted = formatKopecks(transaction.amount, currency);
  if (transaction.type === 'income') return `+${formatted}`;
  if (transaction.type === 'expense') return `−${formatted}`;
  return formatted;
}

/** Wallet detail page (`#/wallets/{id}`): balance, wallet info and its transactions. */
export function WalletDetailPage() {
  const id = currentWalletId();

  if (id === null) {
    return (
      <ErrorState
        message="Некорректный идентификатор кошелька"
        onRetry={() => navigate('wallets')}
      />
    );
  }

  // key сбрасывает фильтры и пагинацию при переходе между кошельками.
  return <WalletDetailContent key={id} id={id} />;
}

function WalletDetailContent({ id }: { id: number }) {
  const paging = usePageState();
  const resetPaging = paging.reset;
  const walletQuery = useWalletQuery(id);
  const legalEntityNames = useLegalEntityNameMap(
    walletQuery.data?.legalEntityId ? [walletQuery.data.legalEntityId] : [],
  );
  const balanceQuery = useWalletBalanceQuery(id);

  const [kind, setKind] = useState<TransactionKindFilter>('all');
  const [transactionOpen, setTransactionOpen] = useState(false);
  const [period, setPeriod] = useState<{ from: string | null; to: string | null }>({ from: null, to: null });
  const [amountFrom, setAmountFrom] = useState('');
  const [amountTo, setAmountTo] = useState('');
  const [categoryId, setCategoryId] = useState<number | null>(null);
  const [counterpartyId, setCounterpartyId] = useState<number | null>(null);
  const [employeeId, setEmployeeId] = useState<number | null>(null);

  const categoriesQuery = useAllCategoriesQuery();
  const counterpartiesQuery = useCounterpartiesQuery();
  const employeesQuery = useAllEmployeesQuery();

  const filters = useMemo<TransactionFilters>(
    () => ({
      ...EMPTY_TRANSACTION_FILTERS,
      walletId: id,
      type: kind,
      from: period.from,
      to: period.to,
      amountFrom: parseRublesInput(amountFrom),
      amountTo: parseRublesInput(amountTo),
      categoryId,
      counterpartyId,
      employeeId,
    }),
    [id, kind, period.from, period.to, amountFrom, amountTo, categoryId, counterpartyId, employeeId],
  );

  const transactionsQuery = useTransactionsQuery({ ...filters, ...paging.params });

  useEffect(() => {
    resetPaging();
  }, [filters, resetPaging]);

  const periodValue = useMemo<RangeValue<DateTime> | null>(() => {
    if (!period.from || !period.to) return null;
    const start = fromApiDate(period.from);
    const end = fromApiDate(period.to);
    return start && end ? { start, end } : null;
  }, [period.from, period.to]);

  const handlePeriodUpdate = (value: RangeValue<DateTime> | null) => {
    if (!value) {
      setPeriod({ from: null, to: null });
      return;
    }
    setPeriod({ from: toApiDate(value.start), to: toApiDate(value.end) });
  };

  const categoryOptions = useMemo(
    () => [
      { value: 'all', content: 'Все категории' },
      ...(categoriesQuery.data ?? []).map((category) => ({
        value: String(category.id),
        content: category.name,
      })),
    ],
    [categoriesQuery.data],
  );

  const counterpartyOptions = useMemo(
    () => [
      { value: 'all', content: 'Все контрагенты' },
      ...(counterpartiesQuery.data?.items ?? []).map((counterparty) => ({
        value: String(counterparty.id),
        content: counterparty.name,
      })),
    ],
    [counterpartiesQuery.data],
  );

  const employeeOptions = useMemo(
    () => [
      { value: 'all', content: 'Все сотрудники' },
      ...(employeesQuery.data ?? []).map((employee) => ({
        value: String(employee.id),
        content: employee.fullName,
      })),
    ],
    [employeesQuery.data],
  );

  if (walletQuery.isLoading) {
    return <SectionLoader />;
  }

  if (walletQuery.isError || !walletQuery.data) {
    return (
      <ErrorState
        message={walletQuery.error?.message ?? 'Кошелёк не найден'}
        onRetry={() => void walletQuery.refetch()}
      />
    );
  }

  const wallet = walletQuery.data;
  const balanceLabel = balanceQuery.isLoading
    ? '…'
    : balanceQuery.data
      ? formatKopecks(balanceQuery.data.balance, wallet.currency)
      : '—';

  const columns: TableColumnConfig<Transaction>[] = [
    {
      id: 'date',
      name: 'Дата',
      template: (transaction) => <span className={styles.nowrap}>{formatDateRu(transaction.date)}</span>,
    },
    {
      id: 'type',
      name: 'Тип',
      template: (transaction) => (
        <Label
          size="xs"
          theme={TYPE_META[transaction.type].theme}
          qa={`wallet-transaction-type-${transaction.id}`}
        >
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
          className={`${styles.amount} ${TYPE_META[transaction.type].className}`}
          data-qa={`wallet-transaction-amount-${transaction.id}`}
        >
          {formatSignedAmount(transaction, wallet.currency)}
        </span>
      ),
    },
    {
      id: 'category',
      name: 'Категория',
      template: (transaction) =>
        transaction.categoryName ?? <Text color="secondary">—</Text>,
    },
    {
      id: 'counterparty',
      name: 'Контрагент',
      template: (transaction) => (
        <span data-qa={`wallet-transaction-counterparty-${transaction.id}`}>
          {transaction.counterpartyName ?? <Text color="secondary">—</Text>}
        </span>
      ),
    },
    {
      id: 'employee',
      name: 'Сотрудник',
      template: (transaction) =>
        transaction.employeeName ?? <Text color="secondary">—</Text>,
    },
    {
      id: 'createdBy',
      name: 'Кто создал',
      template: (transaction) => (
        <span
          className={styles.createdBy}
          data-qa={`wallet-transaction-created-by-${transaction.id}`}
          title={transaction.createdByName ?? undefined}
        >
          {transaction.createdByName ?? <Text color="secondary">—</Text>}
        </span>
      ),
    },
    {
      id: 'description',
      name: 'Описание',
      template: (transaction) => (
        <span className={styles.description}>{transaction.description ?? '—'}</span>
      ),
    },
  ];

  let transactionsContent: ReactNode;
  if (transactionsQuery.isLoading) {
    transactionsContent = <SectionLoader />;
  } else if (transactionsQuery.isError) {
    transactionsContent = (
      <ErrorState
        message={transactionsQuery.error.message}
        onRetry={() => void transactionsQuery.refetch()}
      />
    );
  } else if (!transactionsQuery.data || transactionsQuery.data.items.length === 0) {
    transactionsContent = (
      <EmptyState
        title="Операций пока нет"
        description="По этому кошельку ещё не было доходов, расходов или переводов"
      />
    );
  } else {
    transactionsContent = (
      <>
        <div className={styles.tableScroll}>
          <Table
            columns={columns}
            data={transactionsQuery.data.items}
            qa="wallet-transactions-table"
            width="max"
            wordWrap
            className={styles.table}
            onRowClick={(transaction) => navigateToTransaction(transaction.id)}
            getRowDescriptor={(transaction) => ({
              id: String(transaction.id),
              interactive: true,
            })}
          />
        </div>
        <Flex
          className={styles.footer}
          justifyContent="space-between"
          alignItems="center"
          gap="4"
          wrap
        >
          <Text color="secondary">Найдено: {transactionsQuery.data.total}</Text>
          <Pagination
            page={paging.page}
            pageSize={paging.perPage}
            total={transactionsQuery.data.total}
            pageSizeOptions={PAGE_SIZE_OPTIONS}
            onUpdate={paging.onPageChange}
            size="m"
          />
        </Flex>
      </>
    );
  }

  return (
    <div className={styles.page} data-qa="wallet-detail">
      <PageHeader
        title={wallet.name.trim() !== '' ? wallet.name : 'Без названия'}
        subtitle={`Кошелёк #${wallet.id} · ${wallet.currency}`}
        actions={
          <Flex alignItems="center" gap="2" wrap>
            <Button
              view="action"
              onClick={() => setTransactionOpen(true)}
              qa="wallet-create-transaction"
            >
              <Plus width={16} height={16} />
              Создать операцию
            </Button>
            <Label
              size="s"
              theme={wallet.isActive ? 'success' : 'normal'}
              qa="wallet-detail-status"
            >
              {wallet.isActive ? 'Активен' : 'Архив'}
            </Label>
            <Button view="flat" onClick={() => navigate('wallets')} qa="wallet-detail-back">
              <ArrowLeft width={16} height={16} aria-hidden />
              К кошелькам
            </Button>
          </Flex>
        }
      />

      <div className={styles.cards}>
        <Card view="outlined" className={styles.card}>
          <Flex alignItems="center" gap="3">
            <Icon data={WalletIcon} size={22} className={styles.iconBalance} />
            <Flex direction="column" gap="1">
              <Text color="secondary" variant="caption-1">
                Баланс
              </Text>
              <Text variant="header-2" className={styles.value} qa="wallet-detail-balance">
                {balanceLabel}
              </Text>
            </Flex>
          </Flex>
        </Card>

        <Card view="outlined" className={styles.card}>
          <Flex alignItems="center" gap="3">
            <Icon data={CircleDollar} size={22} className={styles.iconCurrency} />
            <Flex direction="column" gap="1">
              <Text color="secondary" variant="caption-1">
                Валюта
              </Text>
              <Text variant="header-2" qa="wallet-detail-currency">
                {wallet.currency}
              </Text>
            </Flex>
          </Flex>
        </Card>

        <Card view="outlined" className={styles.card}>
          <Flex alignItems="center" gap="3">
            <Icon data={Briefcase} size={22} className={styles.iconLegalEntity} />
            <Flex direction="column" gap="1">
              <Text color="secondary" variant="caption-1">
                Юрлицо
              </Text>
              <Text variant="body-1" qa="wallet-detail-legal-entity">
                <LegalEntityName
                  legalEntityId={wallet.legalEntityId}
                  name={
                    wallet.legalEntityId === null
                      ? null
                      : legalEntityNames.get(wallet.legalEntityId)
                  }
                />
              </Text>
            </Flex>
          </Flex>
        </Card>
      </div>

      <ContentCard className={styles.tableCard} ariaLabel="Операции по кошельку">
        <Flex
          className={styles.tableHeader}
          justifyContent="space-between"
          alignItems="center"
          gap="4"
          wrap
        >
          <Flex direction="column" gap="1">
            <Text as="h2" variant="subheader-2">
              Операции
            </Text>
            <Text color="secondary" variant="body-1">
              Доходы, расходы и переводы по этому кошельку
            </Text>
          </Flex>
          {transactionsQuery.data ? (
            <Text color="secondary" variant="body-1">
              Всего: {transactionsQuery.data.total}
            </Text>
          ) : null}
        </Flex>
        <div className={styles.filters} data-qa="wallet-transactions-filters">
          <FilterBar>
            <div className={styles.periodField} data-qa="wallet-filter-period-picker">
              <RangeDatePicker
                label="Период"
                format="DD.MM.YYYY"
                className={styles.stretch}
                value={periodValue}
                onUpdate={handlePeriodUpdate}
                aria-label="Период операций"
              />
            </div>
            <div className={styles.selectField}>
              <Select
                label="Тип"
                width="max"
                value={[kind]}
                options={TYPE_FILTER_OPTIONS}
                onUpdate={(value) => setKind((value[0] as TransactionKindFilter | undefined) ?? 'all')}
                qa="wallet-filter-type"
              />
            </div>
            <div className={styles.amountField}>
              <TextInput
                label="Сумма от"
                placeholder="0"
                value={amountFrom}
                onUpdate={setAmountFrom}
                hasClear
                qa="wallet-filter-amount-from"
              />
            </div>
            <div className={styles.amountField}>
              <TextInput
                label="Сумма до"
                placeholder="0"
                value={amountTo}
                onUpdate={setAmountTo}
                hasClear
                qa="wallet-filter-amount-to"
              />
            </div>
            <div className={styles.selectField}>
              <Select
                label="Категория"
                width="max"
                filterable
                value={[categoryId === null ? 'all' : String(categoryId)]}
                options={categoryOptions}
                loading={categoriesQuery.isLoading}
                onUpdate={(value) => {
                  const next = value[0];
                  setCategoryId(next && next !== 'all' ? Number(next) : null);
                }}
                qa="wallet-filter-category"
              />
            </div>
            <div className={styles.selectField}>
              <Select
                label="Контрагент"
                width="max"
                filterable
                value={[counterpartyId === null ? 'all' : String(counterpartyId)]}
                options={counterpartyOptions}
                loading={counterpartiesQuery.isLoading}
                onUpdate={(value) => {
                  const next = value[0];
                  setCounterpartyId(next && next !== 'all' ? Number(next) : null);
                }}
                qa="wallet-filter-counterparty"
              />
            </div>
            <div className={styles.selectField}>
              <Select
                label="Сотрудник"
                width="max"
                filterable
                value={[employeeId === null ? 'all' : String(employeeId)]}
                options={employeeOptions}
                loading={employeesQuery.isLoading}
                onUpdate={(value) => {
                  const next = value[0];
                  setEmployeeId(next && next !== 'all' ? Number(next) : null);
                }}
                qa="wallet-filter-employee"
              />
            </div>
          </FilterBar>
        </div>
        {transactionsContent}
      </ContentCard>
      <TransactionFormModal
        open={transactionOpen}
        mode="create"
        type="expense"
        initialWalletId={wallet.id}
        onClose={() => {
          setTransactionOpen(false);
          void transactionsQuery.refetch();
          void walletQuery.refetch();
        }}
      />
    </div>
  );
}
