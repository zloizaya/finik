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

import {useEffect, useId, useMemo, useState, useCallback } from 'react';
import {
  Button,
  Card,
  DropdownMenu,
  Icon,
  Label,
  Select,
  Skeleton,
  Table,
  Text,
  TextInput,
  Tooltip,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import type { TableColumnConfig as TableColumn } from '@gravity-ui/uikit';
import {
  ArrowRightArrowLeft,
  EllipsisVertical,
  FileText,
  Magnifier,
  Minus,
  Pencil,
  Plus,
  Sparkles,
  Tag,
  TrashBin,
  Xmark,
} from '@gravity-ui/icons';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { formatDateRu, fromApiDate, toApiDate } from '../../shared/lib/date';
import { formatKopecks, formatSignedKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { MEDIA_MOBILE, useMediaQuery } from '../../shared/lib/use-media-query';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  PageHeader,
} from '../../shared/ui';
import { TableSkeleton } from '../../shared/ui/data-table';
import { DEFAULT_PER_PAGE } from '../../shared/api/pagination';
import type { PaginatedResponse } from '../../shared/api/pagination';
import type { Transaction, TransactionType } from '../../entities/transaction';
import { EMPTY_TRANSACTION_FILTERS } from '../../entities/transaction-filters';
import type { TransactionKindFilter } from '../../entities/transaction-filters';
import {
  useDeleteTransactionMutation,
  useTransactionsQuery,
} from '../../features/transactions/api/transaction-api';
import {
  buildTransactionFilterChips,
  formatPaginationRange,
  isLongTransactionText,
  transactionCategoryLabel,
  transactionSecondaryFields,
} from '../../features/transactions/model/transactions-view';
import { useWalletsQuery } from '../../features/wallets/api/wallet-api';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { useProjectNameMap } from '../../features/projects/api/projects-api';
import { TransactionFormModal } from '../../features/transactions/ui/transaction-form-modal';
import { TransactionCategoryModal } from '../../features/transactions/ui/transaction-category-modal';
import { TransferFormModal } from '../../features/transactions/ui/transfer-form-modal';
import { CategorizationDryRunModal } from '../../features/categorization/ui/categorization-dry-run-modal';
import styles from './transactions-page.module.css';

const MEDIA_DESKTOP = '(min-width: 1280px)';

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

function EllipsisCell({
  text,
  className,
  tooltipText,
}: {
  text: string | null | undefined;
  className?: string;
  tooltipText?: string;
}) {
  if (text === null || text === undefined || text === '') {
    return <span className={styles.muted}>—</span>;
  }
  return (
    <Tooltip content={tooltipText ?? text}>
      <span
        className={className ? `${styles.ellipsis} ${className}` : styles.ellipsis}
        title={tooltipText ?? text}
        tabIndex={0}
      >
        {text}
      </span>
    </Tooltip>
  );
}

function CategoryCell({ name }: { name: string | null }) {
  const category = transactionCategoryLabel(name);
  return (
    <EllipsisCell
      text={category.text}
      className={category.isUncategorized ? styles.noCategory : undefined}
      tooltipText={category.isUncategorized ? 'Операции без категории' : category.text}
    />
  );
}

function TypeBadge({ transaction }: { transaction: Transaction }) {
  const meta = TYPE_META[transaction.type];
  return (
    <span className={styles.badgeWrap}>
      <Label
        size="xs"
        theme={meta.theme}
        qa={`transaction-type-${transaction.id}`}
      >
        {meta.label}
      </Label>
    </span>
  );
}

function ExpandableText({ text }: { text: string }) {
  const [expanded, setExpanded] = useState(false);
  const long = isLongTransactionText(text);
  return (
    <div className={styles.expandable}>
      <span
        className={expanded ? styles.expandableTextOpen : styles.expandableTextClamped}
        title={text}
      >
        {text}
      </span>
      {long ? (
        <Button
          view="flat"
          size="s"
          className={styles.expandButton}
          onClick={() => setExpanded((value) => !value)}
          aria-expanded={expanded}
        >
          {expanded ? 'Свернуть' : 'Показать полностью'}
        </Button>
      ) : null}
    </div>
  );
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
        switcher={
          <Button
            view="flat"
            size="s"
            qa={`transaction-actions-${transaction.id}`}
            aria-label={`Действия с операцией №${transaction.id}`}
          >
            <Button.Icon>
              <EllipsisVertical width={16} height={16} aria-hidden />
            </Button.Icon>
          </Button>
        }
      />
    </span>
  );
}

function TransactionSkeleton({ isMobile }: { isMobile: boolean }) {
  if (isMobile) {
    return (
      <div className={styles.cards} role="status" aria-busy="true" aria-label="Загрузка транзакций">
        {[0, 1, 2].map((item) => (
          <div key={item} className={styles.cardSkeleton}>
            <div className={styles.cardSkeletonTop}>
              <Skeleton width={110} height={16} />
              <Skeleton width={70} height={24} />
            </div>
            <Skeleton width={160} height={26} />
            <Skeleton width="80%" height={14} />
            <Skeleton width="65%" height={14} />
          </div>
        ))}
      </div>
    );
  }
  return <TableSkeleton rows={6} columns={5} label="Загрузка транзакций" />;
}

function TransactionsPagination({
  page,
  shownCount,
  isMobile,
  onPageChange,
}: {
  page: PaginatedResponse<Transaction>;
  shownCount: number;
  isMobile: boolean;
  onPageChange: (page: number, perPage: number) => void;
}) {
  if (page.total === 0) return null;
  if (!isMobile) {
    return (
      <div className={styles.paginationWrap}>
        <DataPagination page={page} onPageChange={onPageChange} />
      </div>
    );
  }

  const currentPage = page.page || 1;
  const perPage = page.perPage || 50;
  const pages = Math.max(1, page.pages || Math.ceil(page.total / perPage));
  return (
    <nav className={styles.mobilePagination} aria-label="Постраничная навигация">
      <div className={styles.mobilePaginationMeta}>
        <span role="status" aria-live="polite" data-qa="transactions-total">
          Найдено: {page.total}
        </span>
        <span data-qa="transactions-range">
          {formatPaginationRange(currentPage, perPage, page.total, shownCount)}
        </span>
      </div>
      <div className={styles.mobilePaginationControls}>
        <Button
          view="outlined"
          size="s"
          disabled={currentPage <= 1}
          onClick={() => onPageChange(currentPage - 1, perPage)}
          qa="transactions-page-prev"
        >
          Назад
        </Button>
        <span className={styles.pageIndicator} data-qa="transactions-page-current">
          Стр. {currentPage} из {pages}
        </span>
        <Button
          view="outlined"
          size="s"
          disabled={currentPage >= pages}
          onClick={() => onPageChange(currentPage + 1, perPage)}
          qa="transactions-page-next"
        >
          Вперёд
        </Button>
      </div>
      <div className={styles.mobilePerPage}>
        <span className={styles.mobilePerPageLabel}>На странице</span>
        <Select
          size="s"
          width={100}
          value={[String(perPage)]}
          options={[20, 50, 100, 200].map((value) => ({
            value: String(value),
            content: String(value),
          }))}
          onUpdate={(values) => {
            const next = Number(values[0]);
            if (next === 20 || next === 50 || next === 100 || next === 200) {
              onPageChange(1, next);
            }
          }}
          aria-label="Записей на странице"
          qa="transactions-page-size"
        />
      </div>
    </nav>
  );
}

interface PersistedTransactionsViewState {
  walletId: number | null;
  kind: TransactionKindFilter;
  from: string | null;
  to: string | null;
  search: string;
  page: number;
  perPage: number;
  showAllColumns: boolean;
}

/** Переживает remount страницы при смене mobile/desktop ветки AppShell. */
let persistedTransactionsViewState: PersistedTransactionsViewState | null = null;

/** Transactions page: filters (wallet/type/period/search), CRUD, transfers, category change. */
export function TransactionsPage() {
  const projectEnabled = useModuleEnabled('project');
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const walletsQuery = useWalletsQuery();
  const deleteMutation = useDeleteTransactionMutation();
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const isDesktop = useMediaQuery(MEDIA_DESKTOP);
  const filtersGridId = useId();

  // Filters: walletId/type/from/to go to the API, search is client-side only.
  const persisted = persistedTransactionsViewState;
  const [walletId, setWalletId] = useState<number | null>(persisted?.walletId ?? null);
  const [kind, setKind] = useState<TransactionKindFilter>(persisted?.kind ?? 'all');
  const [period, setPeriod] = useState<{ from: string | null; to: string | null }>({
    from: persisted?.from ?? null,
    to: persisted?.to ?? null,
  });
  const [search, setSearch] = useState(persisted?.search ?? '');
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [page, setPage] = useState(persisted?.page ?? 1);
  const [perPage, setPerPage] = useState(persisted?.perPage ?? DEFAULT_PER_PAGE);
  const onPageChange = useCallback(
    (nextPage: number, nextPerPage: number) => {
      if (nextPerPage !== perPage) {
        setPerPage(nextPerPage);
        setPage(1);
        return;
      }
      setPage(nextPage);
    },
    [perPage],
  );
  const resetPaging = useCallback(() => setPage(1), []);
  const paging = useMemo(
    () => ({
      page,
      perPage,
      params: { page, perPage },
      setPage,
      onPageChange,
      reset: resetPaging,
    }),
    [page, perPage, onPageChange, resetPaging],
  );

  const [creating, setCreating] = useState<null | 'income' | 'expense'>(null);
  const [transferOpen, setTransferOpen] = useState(false);
  const [editing, setEditing] = useState<Transaction | null>(null);
  const [categoryTarget, setCategoryTarget] = useState<Transaction | null>(null);
  const [deleting, setDeleting] = useState<Transaction | null>(null);
  const [showAllColumns, setShowAllColumns] = useState(persisted?.showAllColumns ?? false);
  const [autoCategorizeOpen, setAutoCategorizeOpen] = useState(false);

  useEffect(() => {
    persistedTransactionsViewState = {
      walletId,
      kind,
      from: period.from,
      to: period.to,
      search,
      page,
      perPage,
      showAllColumns,
    };
  }, [walletId, kind, period.from, period.to, search, page, perPage, showAllColumns]);

  const apiFilters = useMemo(
    () => ({ ...EMPTY_TRANSACTION_FILTERS, walletId, type: kind, from: period.from, to: period.to }),
    [walletId, kind, period],
  );

  // Любой фильтр возвращает на первую страницу, иначе выдача может оказаться пустой.
  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- any filter change returns to page 1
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
      ...(walletsQuery.data?.items ?? []).map((wallet) => ({
        value: String(wallet.id),
        content: wallet.name,
      })),
    ],
    [walletsQuery.data],
  );

  const walletName =
    walletId === null
      ? null
      : walletOptions.find((option) => option.value === String(walletId))?.content ?? null;

  const filterState = useMemo(
    () => ({ walletId, kind, from: period.from, to: period.to, search }),
    [walletId, kind, period, search],
  );
  const filterChips = useMemo(
    () => buildTransactionFilterChips(filterState, walletName),
    [filterState, walletName],
  );
  const hasActiveFilters = filterChips.length > 0;

  const patchFilters = (patch: Partial<typeof filterState>) => {
    if ('walletId' in patch) setWalletId(patch.walletId ?? null);
    if ('kind' in patch) setKind(patch.kind ?? 'all');
    if ('from' in patch || 'to' in patch) {
      setPeriod((previous) => ({
        from: 'from' in patch ? (patch.from ?? null) : previous.from,
        to: 'to' in patch ? (patch.to ?? null) : previous.to,
      }));
    }
    if ('search' in patch) setSearch(patch.search ?? '');
  };

  const resetAllFilters = () => {
    setWalletId(null);
    setKind('all');
    setPeriod({ from: null, to: null });
    setSearch('');
    resetPaging();
  };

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
            (counterpartyEnabled && (transaction.counterpartyName ?? transaction.contactName ?? '').toLowerCase().includes(query)),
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

  const renderProject = (transaction: Transaction) =>
    transaction.projectId !== null
      ? (projectNames.get(transaction.projectId) ?? `#${transaction.projectId}`)
      : null;

  const renderSecondaryFields = (transaction: Transaction) =>
    transactionSecondaryFields(transaction, renderProject(transaction), { projectEnabled });

  const desktopColumns: TableColumn<Transaction>[] = [
    {
      id: 'date',
      name: 'Дата',
      width: 104,
      template: (transaction) => (
        <span className={styles.nowrap}>{formatDateRu(transaction.date)}</span>
      ),
    },
    {
      id: 'type',
      name: 'Тип',
      width: 88,
      template: (transaction) => <TypeBadge transaction={transaction} />,
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      width: 156,
      template: (transaction) => (
        <span className={amountCellClass(transaction.type)}>
          {formatSignedKopecks(transaction.amount, transaction.type)}
        </span>
      ),
    },
    {
      id: 'wallet',
      name: 'Кошелёк',
      width: 140,
      template: (transaction) => <EllipsisCell text={transaction.walletName} />,
    },
    {
      id: 'category',
      name: 'Категория',
      width: 150,
      template: (transaction) => <CategoryCell name={transaction.categoryName} />,
    },
    ...(counterpartyEnabled
      ? [
          {
            id: 'counterparty',
            name: 'Контрагент',
            template: (transaction: Transaction) =>
              <EllipsisCell text={transaction.counterpartyName ?? transaction.contactName} />,
          },
        ]
      : []),
    ...(showAllColumns
      ? [
          {
            id: 'project',
            name: 'Проект',
            template: (transaction: Transaction) =>
              projectEnabled ? (
                <EllipsisCell text={renderProject(transaction)} />
              ) : (
                <span className={styles.muted}>—</span>
              ),
          },
          {
            id: 'product',
            name: 'Товар',
            template: (transaction: Transaction) => (
              <EllipsisCell text={transaction.productName} />
            ),
          },
          {
            id: 'employee',
            name: 'Сотрудник',
            template: (transaction: Transaction) => (
              <EllipsisCell text={transaction.employeeName} />
            ),
          },
          {
            id: 'department',
            name: 'Подразделение',
            template: (transaction: Transaction) => (
              <EllipsisCell text={transaction.departmentName} />
            ),
          },
          {
            id: 'description',
            name: 'Описание',
            template: (transaction: Transaction) => (
              <EllipsisCell text={transaction.description} />
            ),
          },
          {
            id: 'vat',
            name: 'НДС',
            template: (transaction: Transaction) =>
              transaction.vatRate !== null ? (
                <span className={styles.nowrap}>{transaction.vatRate}%</span>
              ) : (
                <span className={styles.muted}>—</span>
              ),
          },
          {
            id: 'transferGroup',
            name: 'Группа перевода',
            template: (transaction: Transaction) =>
              transaction.transferGroupId !== null ? (
                <Label size="xs" theme="utility" qa={`transaction-group-${transaction.id}`}>
                  #{transaction.transferGroupId}
                </Label>
              ) : (
                <span className={styles.muted}>—</span>
              ),
          },
        ]
      : []),
    {
      id: 'actions',
      name: 'Действия',
      align: 'end',
      width: 84,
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

  const tabletColumns: TableColumn<Transaction>[] = [
    {
      id: 'date',
      name: 'Дата',
      width: 100,
      template: (transaction) => (
        <span className={styles.nowrap}>{formatDateRu(transaction.date)}</span>
      ),
    },
    {
      id: 'type',
      name: 'Тип',
      width: 84,
      template: (transaction) => <TypeBadge transaction={transaction} />,
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      width: 144,
      template: (transaction) => (
        <span className={amountCellClass(transaction.type)}>
          {formatSignedKopecks(transaction.amount, transaction.type)}
        </span>
      ),
    },
    {
      id: 'operation',
      name: counterpartyEnabled ? 'Контрагент' : 'Операция',
      template: (transaction) => {
        const category = transactionCategoryLabel(transaction.categoryName);
        const secondaryFields = showAllColumns ? renderSecondaryFields(transaction) : [];
        return (
          <div className={styles.operationCell}>
            {counterpartyEnabled ? (
              <EllipsisCell text={transaction.counterpartyName ?? transaction.contactName} />
            ) : (
              <EllipsisCell text={transaction.description} />
            )}
            <EllipsisCell
              text={`${transaction.walletName} · ${category.text}`}
              className={category.isUncategorized ? styles.muted : styles.operationSecondary}
              tooltipText={`Кошелёк: ${transaction.walletName} · Категория: ${category.text}`}
            />
            {counterpartyEnabled && transaction.description ? (
              <EllipsisCell
                text={transaction.description}
                className={styles.operationDescription}
              />
            ) : null}
            {secondaryFields.length > 0 ? (
              <div className={styles.extraFields}>
                {secondaryFields.map((field) => (
                  <span key={field.key} className={styles.extraField} title={`${field.label}: ${field.value}`}>
                    {field.label}: {field.value}
                  </span>
                ))}
              </div>
            ) : null}
          </div>
        );
      },
    },
    {
      id: 'actions',
      name: 'Действия',
      align: 'end',
      width: 84,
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

  const columns = isDesktop ? desktopColumns : tabletColumns;
  const content = (() => {
    if (transactionsQuery.isLoading) {
      return <TransactionSkeleton isMobile={isMobile} />;
    }
    if (transactionsQuery.isError) {
      return (
        <ErrorState
          message={transactionsQuery.error.message}
          onRetry={() => void transactionsQuery.refetch()}
        />
      );
    }
    if (visibleTransactions.length === 0) {
      return hasActiveFilters ? (
        <EmptyState
          icon={<Icon data={FileText} size={40} />}
          title="Ничего не найдено"
          description="Попробуйте изменить фильтры или очистить поисковый запрос"
          action={
            <Button view="outlined" onClick={resetAllFilters} qa="transactions-empty-reset">
              Сбросить фильтры
            </Button>
          }
        />
      ) : (
        <EmptyState
          icon={<Icon data={FileText} size={40} />}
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
    }

    if (isMobile) {
      return (
        <>
          <ul className={styles.cards} data-qa="transactions-cards">
            {visibleTransactions.map((transaction) => {
              const category = transactionCategoryLabel(transaction.categoryName);
              const secondaryFields = showAllColumns ? renderSecondaryFields(transaction) : [];
              return (
                <li key={transaction.id}>
                  <article
                    className={styles.card}
                    data-qa={`transaction-card-${transaction.id}`}
                    aria-label={`Операция №${transaction.id}`}
                  >
                    <div className={styles.cardHeader}>
                      <div className={styles.cardHeaderMain}>
                        <time className={styles.cardDate} dateTime={transaction.date}>
                          {formatDateRu(transaction.date)}
                        </time>
                        <TypeBadge transaction={transaction} />
                      </div>
                      <RowActions
                        transaction={transaction}
                        onEdit={setEditing}
                        onChangeCategory={setCategoryTarget}
                        onDelete={setDeleting}
                      />
                    </div>
                    <div className={`${styles.cardAmount} ${amountCellClass(transaction.type)}`}>
                      {formatSignedKopecks(transaction.amount, transaction.type)}
                    </div>
                    <dl className={styles.cardMeta}>
                      <div className={styles.cardMetaRow}>
                        <dt>Кошелёк</dt>
                        <dd>
                          <span className={styles.cardBreak} title={transaction.walletName}>
                            {transaction.walletName}
                          </span>
                        </dd>
                      </div>
                      <div className={styles.cardMetaRow}>
                        <dt>Категория</dt>
                        <dd>
                          <span
                            className={
                              category.isUncategorized
                                ? `${styles.cardBreak} ${styles.noCategory}`
                                : styles.cardBreak
                            }
                            title={category.isUncategorized ? 'Операции без категории' : category.text}
                          >
                            {category.text}
                          </span>
                        </dd>
                      </div>
                      <div className={styles.cardMetaRow}>
                        <dt>Контрагент</dt>
                        <dd>
                          {transaction.counterpartyName ?? transaction.contactName ? (
                            <ExpandableText text={(transaction.counterpartyName ?? transaction.contactName) ?? ''} />
                          ) : (
                            <span className={styles.muted}>—</span>
                          )}
                        </dd>
                      </div>
                      {transaction.description ? (
                        <div className={styles.cardMetaRow}>
                          <dt>Описание</dt>
                          <dd>
                            <ExpandableText text={transaction.description} />
                          </dd>
                        </div>
                      ) : null}
                      {showAllColumns
                        ? secondaryFields.map((field) => (
                            <div key={field.key} className={styles.cardMetaRow}>
                              <dt>{field.label}</dt>
                              <dd>
                                <span className={styles.cardBreak} title={field.value}>
                                  {field.value}
                                </span>
                              </dd>
                            </div>
                          ))
                        : null}
                    </dl>
                  </article>
                </li>
              );
            })}
          </ul>
          {transactionsQuery.data ? (
            <TransactionsPagination
              page={transactionsQuery.data}
              shownCount={visibleTransactions.length}
              isMobile
              onPageChange={paging.onPageChange}
            />
          ) : null}
        </>
      );
    }

    return (
      <>
        <div className={styles.tableWrap}>
          <Table
            className={styles.transactionsTable}
            columns={columns}
            data={visibleTransactions}
            qa="transactions-table"
            width="max"
          />
        </div>
        {transactionsQuery.data ? (
          <TransactionsPagination
            page={transactionsQuery.data}
            shownCount={visibleTransactions.length}
            isMobile={false}
            onPageChange={paging.onPageChange}
          />
        ) : null}
      </>
    );
  })();

  const filtersHidden = isMobile && !filtersOpen;

  return (
    <div className={styles.page}>
      <PageHeader
        title="Транзакции"
        subtitle="Доходы, расходы и переводы между кошельками"
        actions={
          <div className={styles.headerActions}>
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
          </div>
        }
      />

      <Card view="raised" className={styles.filtersCard} qa="transactions-filters-card">
        <div className={styles.filtersHeader}>
          <div className={styles.filtersTitleRow}>
            <Text as="h2" variant="subheader-2">
              Фильтры
            </Text>
            <Label
              theme={hasActiveFilters ? 'info' : 'normal'}
              size="s"
              qa="transactions-active-filters-count"
              aria-label={`Активно фильтров: ${filterChips.length}`}
            >
              Активно: {filterChips.length}
            </Label>
          </div>
          <div className={styles.filtersHeaderActions}>
            {isMobile ? (
              <Button
                view="flat"
                size="s"
                onClick={() => setFiltersOpen((value) => !value)}
                aria-expanded={filtersOpen}
                aria-controls={filtersGridId}
                qa="transactions-filters-toggle"
              >
                {filtersOpen ? 'Скрыть фильтры' : 'Показать фильтры'}
              </Button>
            ) : null}
            <Tooltip
              content={
                hasActiveFilters
                  ? 'Сбросить все фильтры и поиск'
                  : 'Фильтры уже пусты'
              }
            >
              <span className={styles.resetAnchor} tabIndex={hasActiveFilters ? undefined : 0}>
                <Button
                  view="flat"
                  size="s"
                  onClick={resetAllFilters}
                  disabled={!hasActiveFilters}
                  qa="transaction-reset-filters"
                >
                  Сбросить фильтры
                </Button>
              </span>
            </Tooltip>
            <Button
              view="flat"
              size="s"
              onClick={() => setShowAllColumns((value) => !value)}
              qa="transaction-toggle-columns"
            >
              {showAllColumns ? 'Скрыть второстепенные' : 'Показать все колонки'}
            </Button>
          </div>
        </div>

        {filterChips.length > 0 ? (
          <div className={styles.chips} data-qa="transactions-filter-chips">
            {filterChips.map((chip) => (
              <Button
                key={chip.key}
                view="flat"
                size="s"
                className={styles.chip}
                onClick={() => patchFilters(chip.patch)}
                aria-label={`Убрать фильтр: ${chip.label}`}
                qa={`transaction-filter-chip-${chip.key}`}
              >
                <span className={styles.chipLabel}>{chip.label}</span>
                <Icon data={Xmark} size={12} aria-hidden />
              </Button>
            ))}
          </div>
        ) : null}

        <div
          id={filtersGridId}
          className={filtersHidden ? `${styles.filtersGrid} ${styles.filtersGridHidden}` : styles.filtersGrid}
          data-qa="transactions-filters-grid"
        >
          <div className={styles.field}>
            <span className={styles.fieldLabel}>Кошелёк</span>
            <Select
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
          <div className={styles.field}>
            <span className={styles.fieldLabel}>Тип</span>
            <Select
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
          <div className={styles.field} data-qa="transaction-period-picker">
            <span className={styles.fieldLabel}>Период</span>
            <RangeDatePicker
              format="DD.MM.YYYY"
              className={styles.stretch}
              value={periodValue}
              onUpdate={handlePeriodUpdate}
              aria-label="Период транзакций"
            />
          </div>
          <div className={styles.field}>
            <span className={styles.fieldLabel}>Поиск</span>
            <TextInput
              size="m"
              placeholder="Поиск по описанию или контрагенту"
              value={search}
              onUpdate={setSearch}
              hasClear
              startContent={<Icon data={Magnifier} size={16} />}
              aria-label="Поиск по описанию или контрагенту"
              qa="transaction-search"
            />
          </div>
        </div>
      </Card>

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

      <CategorizationDryRunModal
        open={autoCategorizeOpen}
        onClose={() => setAutoCategorizeOpen(false)}
      />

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
