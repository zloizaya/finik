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
import { Button, DropdownMenu, Flex, Icon, Label, Select, Table, TextInput } from '@gravity-ui/uikit';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import type { TableColumnConfig as TableColumn } from '@gravity-ui/uikit';
import { ArrowRightArrowLeft, Magnifier, Minus, Pencil, Plus, Sparkles, Tag, TrashBin } from '@gravity-ui/icons';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { formatDateRu, fromApiDate, toApiDate } from '../../shared/lib/date';
import { formatKopecks, formatSignedKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import type { Transaction, TransactionType } from '../../entities/transaction';
import { EMPTY_TRANSACTION_FILTERS } from '../../entities/transaction-filters';
import type { TransactionKindFilter } from '../../entities/transaction-filters';
import {
  useDeleteTransactionMutation,
  useTransactionsQuery,
} from '../../features/transactions/api/transaction-api';
import { useWalletsQuery } from '../../features/wallets/api/wallet-api';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { useProjectNameMap } from '../../features/projects/api/projects-api';
import { TransactionFormModal } from '../../features/transactions/ui/transaction-form-modal';
import { TransactionCategoryModal } from '../../features/transactions/ui/transaction-category-modal';
import { TransferFormModal } from '../../features/transactions/ui/transfer-form-modal';
import { CategorizationDryRunModal } from '../../features/categorization/ui/categorization-dry-run-modal';
import styles from './transactions-page.module.css';

const TYPE_META: Record<TransactionType, { label: string; theme: 'success' | 'danger' | 'info' }> = {
  income: { label: 'Доход', theme: 'success' },
  expense: { label: 'Расход', theme: 'danger' },
  transfer: { label: 'Перевод', theme: 'info' },
};

function amountCellClass(type: TransactionType): string {
  if (type === 'income') return styles.amountIncome;
  if (type === 'expense') return styles.amountExpense;
  return styles.amountTransfer;
}

function RowActions({
  transaction,
  onEdit,
  onChangeCategory,
  onDelete,
}: {
  transaction: Transaction;
  onEdit: (transaction: Transaction) => void;
  onChangeCategory: (transaction: Transaction) => void;
  onDelete: (transaction: Transaction) => void;
}) {
  // Edit and category change are available for incomes/expenses only (transfers are immutable).
  const items: DropdownMenuItem[] = [];
  if (transaction.type !== 'transfer') {
    items.push(
      {
        action: () => onEdit(transaction),
        text: 'Изменить',
        iconStart: <Pencil width={16} height={16} />,
      },
      {
        action: () => onChangeCategory(transaction),
        text: 'Сменить категорию',
        iconStart: <Tag width={16} height={16} />,
      },
    );
  }
  items.push({
    action: () => onDelete(transaction),
    text: 'Удалить',
    theme: 'danger',
    iconStart: <TrashBin width={16} height={16} />,
  });

  return (
    <span className={styles.rowActions}>
      <DropdownMenu
        aria-label={`Действия с операцией №${transaction.id}`}
        items={items}
      />
    </span>
  );
}

/** Transactions page: filters (wallet/type/period/search), CRUD, transfers, category change. */
export function TransactionsPage() {
  const projectEnabled = useModuleEnabled('project');
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const walletsQuery = useWalletsQuery();
  const deleteMutation = useDeleteTransactionMutation();

  // Filters: walletId/type/from/to go to the API, search is client-side only.
  const [walletId, setWalletId] = useState<number | null>(null);
  const [kind, setKind] = useState<TransactionKindFilter>('all');
  const [period, setPeriod] = useState<{ from: string | null; to: string | null }>({
    from: null,
    to: null,
  });
  const [search, setSearch] = useState('');
  const paging = usePageState();
  const resetPaging = paging.reset;

  const [creating, setCreating] = useState<null | 'income' | 'expense'>(null);
  const [transferOpen, setTransferOpen] = useState(false);
  const [editing, setEditing] = useState<Transaction | null>(null);
  const [categoryTarget, setCategoryTarget] = useState<Transaction | null>(null);
  const [deleting, setDeleting] = useState<Transaction | null>(null);
  const [showAllColumns, setShowAllColumns] = useState(false);
  const [autoCategorizeOpen, setAutoCategorizeOpen] = useState(false);

  const apiFilters = useMemo(
    () => ({ ...EMPTY_TRANSACTION_FILTERS, walletId, type: kind, from: period.from, to: period.to }),
    [walletId, kind, period],
  );

  // Любой фильтр возвращает на первую страницу, иначе выдача может оказаться пустой.
  useEffect(() => {
    resetPaging();
  }, [walletId, kind, period.from, period.to, resetPaging]);

  const transactionsQuery = useTransactionsQuery({ ...apiFilters, ...paging.params });
  const projectNames = useProjectNameMap(
    (transactionsQuery.data?.items ?? [])
      .map((transaction) => transaction.projectId)
      .filter((id): id is number => id !== null),
    projectEnabled,
  );

  const walletOptions = useMemo(
    () => [
      { value: 'all', content: 'Все кошельки' },
      ...(walletsQuery.data?.items ?? []).map((wallet) => ({ value: String(wallet.id), content: wallet.name })),
    ],
    [walletsQuery.data],
  );

  const periodValue = useMemo<RangeValue<DateTime> | null>(() => {
    if (!period.from || !period.to) return null;
    const start = fromApiDate(period.from);
    const end = fromApiDate(period.to);
    return start && end ? { start, end } : null;
  }, [period]);

  const handlePeriodUpdate = (value: RangeValue<DateTime> | null) => {
    if (!value) {
      setPeriod({ from: null, to: null });
      return;
    }
    setPeriod({ from: toApiDate(value.start), to: toApiDate(value.end) });
  };

  /** Client-side search внутри текущей страницы: date desc, then id desc. */
  const visibleTransactions = useMemo(() => {
    const all = transactionsQuery.data?.items ?? [];
    const query = search.trim().toLowerCase();
    const filtered = query
      ? all.filter(
          (transaction) =>
            (transaction.description ?? '').toLowerCase().includes(query) ||
            (counterpartyEnabled && (transaction.counterpartyName ?? '').toLowerCase().includes(query)),
        )
      : all;
    return [...filtered].sort((a, b) => {
      if (a.date !== b.date) return a.date < b.date ? 1 : -1;
      return b.id - a.id;
    });
  }, [transactionsQuery.data, search, counterpartyEnabled]);

  const handleDelete = () => {
    if (!deleting) return;
    const target = deleting;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess(
          target.type === 'transfer' ? 'Перевод удалён' : 'Операция удалена',
          `#${target.id}`,
        );
        setDeleting(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить операцию', error.message);
        setDeleting(null);
      },
    });
  };

  const allColumns: TableColumn<Transaction>[] = [
    {
      id: 'date',
      name: 'Дата',
      template: (transaction) => (
        <span className={styles.nowrap}>{formatDateRu(transaction.date)}</span>
      ),
    },
    {
      id: 'type',
      name: 'Тип',
      template: (transaction) => (
        <Label size="xs"
          theme={TYPE_META[transaction.type].theme}
          qa={`transaction-type-${transaction.id}`}>{TYPE_META[transaction.type].label}</Label>
      ),
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (transaction) => (
        <span className={amountCellClass(transaction.type)}>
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
        transaction.categoryName !== null ? (
          transaction.categoryName
        ) : (
          <span className={styles.noCategory}>Без категории</span>
        ),
    },
    ...(counterpartyEnabled
      ? [{
          id: 'counterparty',
          name: 'Контрагент',
          template: (transaction: Transaction) =>
            transaction.counterpartyName ?? <span className={styles.muted}>—</span>,
        }]
      : []),
    {
      id: 'project',
      name: 'Проект',
      template: (transaction) =>
        transaction.projectId !== null
          ? (projectNames.get(transaction.projectId) ?? `#${transaction.projectId}`)
          : '—',
    },
    {
      id: 'article',
      name: 'Статья',
      template: (transaction) => transaction.articleName ?? '—',
    },
    {
      id: 'product',
      name: 'Товар',
      template: (transaction) => transaction.productName ?? '—',
    },
    {
      id: 'employee',
      name: 'Сотрудник',
      template: (transaction) => transaction.employeeName ?? '—',
    },

    {
      id: 'department',
      name: 'Подразделение',
      template: (transaction) => transaction.departmentName ?? '—',
    },
    {
      id: 'description',
      name: 'Описание',
      template: (transaction) => (
        <span className={styles.description}>{transaction.description ?? '—'}</span>
      ),
    },
    {
      id: 'vat',
      name: 'НДС',
      template: (transaction) =>
        transaction.vatRate !== null ? `${transaction.vatRate}%` : '—',
    },
    {
      id: 'transferGroup',
      name: 'Группа перевода',
      template: (transaction) =>
        transaction.transferGroupId !== null ? (
          <Label size="xs"
            theme="utility"
            qa={`transaction-group-${transaction.id}`}>{`#${transaction.transferGroupId}`}</Label>
        ) : (
          '—'
        ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      template: (transaction) => (
        <RowActions
          transaction={transaction}
          onEdit={setEditing}
          onChangeCategory={setCategoryTarget}
          onDelete={setDeleting}
        />
      ),
    },
  ];

  const secondaryColumnIds = new Set(['project', 'article', 'product', 'employee', 'department', 'vat', 'transferGroup']);
  const columns = allColumns.filter((column) => {
    if (!projectEnabled && column.id === 'project') {
      return false;
    }
    if (!counterpartyEnabled && column.id === 'counterparty') {
      return false;
    }
    return showAllColumns || !secondaryColumnIds.has(column.id ?? '');
  });

  const hasActiveFilters =
    walletId !== null || kind !== 'all' || period.from !== null || search.trim() !== '';

  let content: React.ReactNode;
  if (transactionsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (transactionsQuery.isError) {
    content = (
      <ErrorState
        message={transactionsQuery.error.message}
        onRetry={() => void transactionsQuery.refetch()}
      />
    );
  } else if (visibleTransactions.length === 0) {
    content = hasActiveFilters ? (
      <EmptyState
        title="Ничего не найдено"
        description="Попробуйте изменить фильтры или очистить поисковый запрос"
      />
    ) : (
      <EmptyState
        title="Операций пока нет"
        description="Создайте первую операцию или перевод между кошельками"
        action={
          <span className={styles.emptyActions}>
            <Button view="outlined-success" onClick={() => setCreating('income')}>
              <Plus width={16} height={16} aria-hidden />
              Доход
            </Button>
            <Button view="outlined-danger" onClick={() => setCreating('expense')}>
              <Plus width={16} height={16} aria-hidden />
              Расход
            </Button>
          </span>
        }
      />
    );
  } else {
    content = (
      <>
        <Table columns={columns} data={visibleTransactions} qa="transactions-table" width="max" />
        <div className={styles.paginationWrap}>
          <DataPagination page={transactionsQuery.data} onPageChange={paging.onPageChange} />
        </div>
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Транзакции"
        subtitle="Доходы, расходы и переводы между кошельками"
        actions={
          <>
            <Button
              view="action"
              className={styles.buttonIncome}
              onClick={() => setCreating('income')}
              qa="transaction-create-income"
            >
              <Plus width={16} height={16} aria-hidden />
              Доход
            </Button>
            <Button
              view="action"
              className={styles.buttonExpense}
              onClick={() => setCreating('expense')}
              qa="transaction-create-expense"
            >
              <Minus width={16} height={16} aria-hidden />
              Расход
            </Button>
            <Button
              view="outlined"
              onClick={() => setTransferOpen(true)}
              qa="transaction-create-transfer"
            >
              <ArrowRightArrowLeft width={16} height={16} aria-hidden />
              Перевод
            </Button>
            <Button
              view="outlined"
              onClick={() => setAutoCategorizeOpen(true)}
              qa="transaction-auto-categorize"
            >
              <Sparkles width={16} height={16} aria-hidden />
              Автораспознавание
            </Button>
          </>
        }
      />

      <Flex gap="3" wrap alignItems="center" className={styles.toolbar}>
        <div className={styles.walletField}>
          <Select
            label="Кошелёк"
            aria-label="Кошелёк"
            width="max"
            value={[walletId === null ? 'all' : String(walletId)]}
            options={walletOptions}
            loading={walletsQuery.isLoading}
            onUpdate={(value) => {
              const next = value[0] ?? 'all';
              setWalletId(next === 'all' ? null : Number(next));
            }}
            qa="transaction-wallet-select"
          />
        </div>
        <div className={styles.typeField}>
          <Select
            label="Тип"
            aria-label="Тип операции"
            width="max"
            value={[kind]}
            options={[
              { value: 'all', content: 'Все типы' },
              { value: 'income', content: 'Доходы' },
              { value: 'expense', content: 'Расходы' },
            ]}
            onUpdate={(value) => {
              const next = value[0];
              if (next === 'all' || next === 'income' || next === 'expense') setKind(next);
            }}
            qa="transaction-type-select"
          />
        </div>
        <div className={styles.periodField} data-qa="transaction-period-picker">
          <RangeDatePicker
            label="Период"
            format="DD.MM.YYYY"
            className={styles.stretch}
            value={periodValue}
            onUpdate={handlePeriodUpdate}
            aria-label="Период транзакций"
          />
        </div>
        <div className={styles.searchField}>
          <TextInput
            size="m"
            placeholder="Поиск по описанию или контрагенту"
            value={search}
            onUpdate={setSearch}
            hasClear
            startContent={<Icon data={Magnifier} size={16} />}
            qa="transaction-search"
          />
        </div>
        <Button
          view="flat"
          size="s"
          onClick={() => {
            setWalletId(null);
            setKind('all');
            setPeriod({ from: null, to: null });
            setSearch('');
          }}
          qa="transaction-reset-filters"
        >
          Сбросить фильтры
        </Button>
        <Button
          view="flat"
          size="s"
          onClick={() => setShowAllColumns((value) => !value)}
          qa="transaction-toggle-columns"
        >
          {showAllColumns ? 'Скрыть второстепенные' : 'Показать все колонки'}
        </Button>
      </Flex>

      <ContentCard className={styles.tableCard} ariaLabel="Список транзакций">
        {content}
      </ContentCard>

      <TransactionFormModal
        open={creating !== null}
        mode="create"
        type={creating ?? 'expense'}
        onClose={() => setCreating(null)}
      />

      <TransactionFormModal
        open={editing !== null}
        mode="edit"
        type={editing?.type === 'income' ? 'income' : 'expense'}
        transaction={editing}
        onClose={() => setEditing(null)}
      />

      <TransferFormModal open={transferOpen} onClose={() => setTransferOpen(false)} />

      <TransactionCategoryModal
        open={categoryTarget !== null}
        transaction={categoryTarget}
        onClose={() => setCategoryTarget(null)}
      />

      <CategorizationDryRunModal open={autoCategorizeOpen} onClose={() => setAutoCategorizeOpen(false)} />

      <ConfirmDialog
        open={deleting !== null}
        title={deleting?.type === 'transfer' ? 'Удалить перевод?' : 'Удалить операцию?'}
        message={
          deleting?.type === 'transfer' ? (
            'Удаление перевода удалит ОБЕ записи группы (деньги вернутся в исходный кошелёк).'
          ) : (
            <>
              Операция от {deleting ? formatDateRu(deleting.date) : ''} на сумму{' '}
              {deleting ? formatKopecks(deleting.amount) : ''} будет удалена безвозвратно.
            </>
          )
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
