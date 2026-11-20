'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState, type ReactNode } from 'react';
import { Button, DropdownMenu, Select, Sheet, Table, Text } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Calendar, EllipsisVertical, Eye, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import {
  useAssetDepreciationQuery,
  useDeleteFixedAssetMutation,
  useDepreciateAllAssetsMutation,
  useDepreciateFixedAssetMutation,
  useDisposeFixedAssetMutation,
  useFixedAssetsQuery,
  useRestoreFixedAssetMutation,
} from '../../features/fixed-asset/api/fixed-asset-api';
import { FixedAssetFormModal } from '../../features/fixed-asset/ui/fixed-asset-form-modal';
import { ConfirmDialog } from '../../shared/ui/confirm-dialog';
import { formatDateRu } from '../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../shared/lib/money';
import { nextSortOrder, useHashFilters, type SortOrder } from '../../shared/lib/use-hash-filters';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  PageHeader,
  SectionLoader,
  StatRow,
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
import { isInteractiveRowClick } from '../../shared/lib/table';
import {
  DEPRECIATION_METHOD_LABEL,
  FIXED_ASSET_STATUS_LABEL,
  type FixedAsset,
} from '../../entities/fixed-asset';
import styles from './fixed-assets-page.module.css';

type AssetStatus = 'all' | FixedAsset['status'];
type AssetMethod = 'all' | FixedAsset['depreciationMethod'];

interface AssetsFilters {
  status: AssetStatus;
  method: AssetMethod;
  sort: string;
  order: SortOrder;
  page: number;
  perPage: number;
}

const DEFAULT_FILTERS: AssetsFilters = {
  status: 'all',
  method: 'all',
  sort: 'name',
  order: 'asc',
  page: 1,
  perPage: 20,
};

const SORT_FIELDS = [
  'name',
  'acquiredAt',
  'initialCost',
  'accumulatedDepreciation',
  'bookValue',
  'status',
  'method',
  'createdAt',
];
const DEFAULT_ORDER: Record<string, SortOrder> = {
  name: 'asc',
  acquiredAt: 'desc',
  initialCost: 'desc',
  accumulatedDepreciation: 'desc',
  bookValue: 'desc',
  status: 'asc',
  method: 'asc',
  createdAt: 'desc',
};

function parseFilters(params: URLSearchParams): AssetsFilters {
  const statusRaw = params.get('status');
  const methodRaw = params.get('method');
  const sortRaw = params.get('sort') ?? DEFAULT_FILTERS.sort;
  const pageRaw = Number(params.get('page'));
  const perPageRaw = Number(params.get('perPage'));
  return {
    status: statusRaw === 'active' || statusRaw === 'disposed' ? statusRaw : 'all',
    method:
      methodRaw === 'linear' || methodRaw === 'reducing_balance' ? methodRaw : 'all',
    sort: SORT_FIELDS.includes(sortRaw) ? sortRaw : DEFAULT_FILTERS.sort,
    order: params.get('order') === 'desc' ? 'desc' : 'asc',
    page: Number.isFinite(pageRaw) && pageRaw > 0 ? Math.floor(pageRaw) : 1,
    perPage: [20, 50, 100, 200].includes(perPageRaw) ? perPageRaw : DEFAULT_FILTERS.perPage,
  };
}

function sortAssets(items: FixedAsset[], sort: string, order: SortOrder): FixedAsset[] {
  const factor = order === 'asc' ? 1 : -1;
  return [...items].sort((a, b) => {
    let result = 0;
    switch (sort) {
      case 'acquiredAt':
        result = a.acquiredAt.localeCompare(b.acquiredAt);
        break;
      case 'initialCost':
        result = a.initialCost - b.initialCost;
        break;
      case 'accumulatedDepreciation':
        result = a.accumulatedDepreciation - b.accumulatedDepreciation;
        break;
      case 'bookValue':
        result = a.bookValue - b.bookValue;
        break;
      case 'status':
        result = a.status.localeCompare(b.status);
        break;
      case 'method':
        result = a.depreciationMethod.localeCompare(b.depreciationMethod);
        break;
      case 'createdAt':
        result = a.createdAt.localeCompare(b.createdAt);
        break;
      default:
        result = a.name.localeCompare(b.name, 'ru');
    }
    return result === 0 ? a.id - b.id : result * factor;
  });
}

export function FixedAssetsPage() {
  const [filters, update] = useHashFilters(DEFAULT_FILTERS, parseFilters);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<FixedAsset | null>(null);
  const [depreciating, setDepreciating] = useState<FixedAsset | null>(null);
  const [depreciatingAll, setDepreciatingAll] = useState(false);
  const [disposing, setDisposing] = useState<FixedAsset | null>(null);
  const [deleting, setDeleting] = useState<FixedAsset | null>(null);
  const [details, setDetails] = useState<FixedAsset | null>(null);

  const deleteMutation = useDeleteFixedAssetMutation();
  const disposeMutation = useDisposeFixedAssetMutation();
  const restoreMutation = useRestoreFixedAssetMutation();
  const depreciateMutation = useDepreciateFixedAssetMutation();
  const depreciateAllMutation = useDepreciateAllAssetsMutation();
  const depreciationQuery = useAssetDepreciationQuery(
    depreciating?.id ?? null,
    depreciating !== null,
  );

  const assetsQuery = useFixedAssetsQuery(
    {
      status: filters.status === 'all' ? null : filters.status,
      method: filters.method === 'all' ? null : filters.method,
    },
    filters.page,
    filters.perPage,
  );

  const sortedItems = useMemo(
    () => sortAssets(assetsQuery.data?.items ?? [], filters.sort, filters.order),
    [assetsQuery.data?.items, filters.sort, filters.order],
  );

  const activeFilterCount =
    (filters.status !== 'all' ? 1 : 0) + (filters.method !== 'all' ? 1 : 0);

  const changeSort = (field: string) => {
    const next = nextSortOrder(
      filters.sort,
      filters.order,
      field,
      DEFAULT_ORDER[field] ?? 'asc',
    );
    update({ ...next, page: 1 });
  };

  const resetFilters = () => update(DEFAULT_FILTERS);
  const actionPending =
    disposeMutation.isPending || deleteMutation.isPending || restoreMutation.isPending;

  const runDepreciate = (asset: FixedAsset): void => {
    depreciateMutation
      .mutateAsync({ id: asset.id })
      .then((result) => {
        notifySuccess(
          result.entriesCreated > 0 ? 'Амортизация начислена' : 'Амортизация уже начислена',
          `${result.entriesCreated} проводок на ${formatKopecks(result.amount)}`,
        );
        setDepreciating(null);
      })
      .catch((error: unknown) =>
        notifyError(
          'Не удалось начислить амортизацию',
          error instanceof Error
            ? error.message
            : 'Не удалось выполнить операцию. Повторите попытку.',
        ),
      );
  };

  const runDepreciateAll = (): void => {
    depreciateAllMutation
      .mutateAsync()
      .then((result) => {
        notifySuccess(
          'Амортизация начислена',
          `Карточек: ${result.assetsProcessed}, проводок: ${result.entriesCreated}`,
        );
        setDepreciatingAll(false);
      })
      .catch((error: unknown) =>
        notifyError(
          'Не удалось начислить амортизацию',
          error instanceof Error
            ? error.message
            : 'Не удалось выполнить операцию. Повторите попытку.',
        ),
      );
  };

  const runDispose = (asset: FixedAsset): void => {
    disposeMutation
      .mutateAsync({ id: asset.id })
      .then(() => {
        notifySuccess('Основное средство списано', asset.inventoryNumber);
        setDisposing(null);
      })
      .catch((error: unknown) =>
        notifyError(
          'Не удалось списать основное средство',
          error instanceof Error
            ? error.message
            : 'Не удалось выполнить операцию. Повторите попытку.',
        ),
      );
  };

  const runRestore = (asset: FixedAsset): void => {
    restoreMutation
      .mutateAsync(asset.id)
      .then(() => notifySuccess('Карточка восстановлена', asset.inventoryNumber))
      .catch((error: unknown) =>
        notifyError(
          'Не удалось восстановить карточку',
          error instanceof Error
            ? error.message
            : 'Не удалось выполнить операцию. Повторите попытку.',
        ),
      );
  };

  const runDelete = (asset: FixedAsset): void => {
    deleteMutation
      .mutateAsync(asset.id)
      .then(() => {
        notifySuccess('Карточка удалена', asset.inventoryNumber);
        setDeleting(null);
      })
      .catch((error: unknown) =>
        notifyError(
          'Не удалось удалить карточку',
          error instanceof Error
            ? error.message
            : 'Не удалось выполнить операцию. Повторите попытку.',
        ),
      );
  };

  const rowActions = (asset: FixedAsset): DropdownMenuItem[] => {
    const items: DropdownMenuItem[] = [
      {
        action: () => setDetails(asset),
        text: 'Открыть карточку',
        iconStart: <Eye width={16} height={16} aria-hidden />,
      },
    ];
    if (asset.status === 'active') {
      items.push(
        {
          action: () => setEditing(asset),
          text: 'Изменить',
          iconStart: <Pencil width={16} height={16} aria-hidden />,
          disabled: actionPending,
        },
        {
          action: () => setDepreciating(asset),
          text: 'Амортизация и график',
          iconStart: <Calendar width={16} height={16} aria-hidden />,
          disabled: actionPending,
        },
        {
          action: () => setDisposing(asset),
          text: 'Списать',
          theme: 'danger',
          iconStart: <TrashBin width={16} height={16} aria-hidden />,
          disabled: actionPending,
        },
      );
    } else {
      items.push({
        action: () => runRestore(asset),
        text: 'Восстановить',
        iconStart: <Calendar width={16} height={16} aria-hidden />,
        disabled: actionPending,
      });
    }
    items.push({
      action: () => setDeleting(asset),
      text: 'Удалить карточку',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} aria-hidden />,
      disabled: actionPending,
    });
    return items;
  };

  const actionSwitcher = (asset: FixedAsset) => (
    <Button
      view="flat"
      size="s"
      aria-label={`Действия с карточкой «${asset.name}»`}
      disabled={actionPending}
    >
      <Button.Icon>
        <EllipsisVertical width={16} height={16} aria-hidden />
      </Button.Icon>
    </Button>
  );

  const columns: TableColumnConfig<FixedAsset>[] = [
    {
      id: 'name',
      name: () => (
        <SortableHeader
          label="Наименование"
          field="name"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: '26%',
      template: (asset) => <TwoLineCell primary={asset.name} secondary={asset.inventoryNumber} />,
    },
    {
      id: 'acquiredAt',
      name: () => (
        <SortableHeader
          label="Постановка"
          field="acquiredAt"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: '11%',
      template: (asset) => formatDateRu(asset.acquiredAt),
    },
    {
      id: 'initialCost',
      name: () => (
        <SortableHeader
          label="Первоначальная"
          field="initialCost"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
          align="end"
        />
      ),
      align: 'end',
      width: '14%',
      template: (asset) => <NumberCell value={formatKopecks(asset.initialCost)} />,
    },
    {
      id: 'accumulatedDepreciation',
      name: () => (
        <SortableHeader
          label="Амортизация"
          field="accumulatedDepreciation"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
          align="end"
        />
      ),
      align: 'end',
      width: '14%',
      template: (asset) => <NumberCell value={formatKopecks(asset.accumulatedDepreciation)} />,
    },
    {
      id: 'bookValue',
      name: () => (
        <SortableHeader
          label="Остаточная"
          field="bookValue"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
          align="end"
        />
      ),
      align: 'end',
      width: '13%',
      template: (asset) => <NumberCell value={formatKopecks(asset.bookValue)} />,
    },
    {
      id: 'method',
      name: () => (
        <SortableHeader
          label="Метод"
          field="method"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: '12%',
      template: (asset) => DEPRECIATION_METHOD_LABEL[asset.depreciationMethod],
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
      template: (asset) => (
        <StatusLabel theme={asset.status === 'active' ? 'success' : 'unknown'}>
          {FIXED_ASSET_STATUS_LABEL[asset.status]}
        </StatusLabel>
      ),
    },
    {
      id: 'actions',
      name: '',
      template: (asset) => (
        <DropdownMenu
          items={rowActions(asset)}
          size="s"
          switcher={actionSwitcher(asset)}
        />
      ),
      width: 60,
      align: 'end',
      sticky: 'end',
    },
  ];

  let content: ReactNode;
  if (assetsQuery.isLoading) {
    content = <TableSkeleton rows={8} columns={8} label="Загрузка основных средств" />;
  } else if (assetsQuery.isError) {
    content = (
      <ErrorState
        message="Не удалось загрузить основные средства. Проверьте соединение и повторите попытку."
        onRetry={() => void assetsQuery.refetch()}
      />
    );
  } else if (sortedItems.length === 0) {
    content = (
      <EmptyState
        title={activeFilterCount > 0 ? 'Ничего не найдено' : 'Основных средств пока нет'}
        description={
          activeFilterCount > 0
            ? 'Измените фильтры или сбросьте их'
            : 'Добавьте карточку: компьютер, мебель, транспорт'
        }
        action={
          activeFilterCount > 0 ? (
            <Button view="outlined" onClick={resetFilters}>
              Сбросить фильтры
            </Button>
          ) : (
            <Button view="action" onClick={() => setCreateOpen(true)}>
              Новое средство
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
            columns={columns}
            data={sortedItems}
            getRowId={(asset) => String(asset.id)}
            onRowClick={(asset, _index, event) => {
              // Клик по «…» всплывает до строки — иначе карточка перекроет меню.
              if (!isInteractiveRowClick(event)) setDetails(asset);
            }}
            width="max"
            qa="fixed-assets-table"
            aria-label="Основные средства"
          />
        </div>
        <DataCardList label="Основные средства" busy={assetsQuery.isFetching}>
          {sortedItems.map((asset) => (
            <DataCard
              key={asset.id}
              title={asset.name}
              subtitle={asset.inventoryNumber}
              badge={
                <StatusLabel theme={asset.status === 'active' ? 'success' : 'unknown'}>
                  {FIXED_ASSET_STATUS_LABEL[asset.status]}
                </StatusLabel>
              }
              actions={
                <DropdownMenu
                  items={rowActions(asset)}
                  size="s"
                  switcher={actionSwitcher(asset)}
                />
              }
              ariaLabel={`Карточка основного средства «${asset.name}»`}
            >
              <DataCardRow label="Постановка">{formatDateRu(asset.acquiredAt)}</DataCardRow>
              <DataCardRow label="Первоначальная">
                <NumberCell value={formatKopecks(asset.initialCost)} />
              </DataCardRow>
              <DataCardRow label="Амортизация">
                <NumberCell value={formatKopecks(asset.accumulatedDepreciation)} />
              </DataCardRow>
              <DataCardRow label="Остаточная">
                <NumberCell value={formatKopecks(asset.bookValue)} />
              </DataCardRow>
              <DataCardRow label="Метод">
                {DEPRECIATION_METHOD_LABEL[asset.depreciationMethod]}
              </DataCardRow>
            </DataCard>
          ))}
        </DataCardList>
        <DataPagination
          page={assetsQuery.data}
          onPageChange={(page, perPage) => update({ page, perPage })}
        />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Основные средства"
        subtitle="Карточки активов, амортизация и списание"
        actions={
          <>
            <Button
              view="outlined"
              onClick={() => setDepreciatingAll(true)}
              qa="asset-depreciate-all-button"
              loading={depreciateAllMutation.isPending}
              disabled={depreciateAllMutation.isPending}
            >
              <Button.Icon>
                <Calendar width={16} height={16} aria-hidden />
              </Button.Icon>
              Начислить всё
            </Button>
            <Button view="action" onClick={() => setCreateOpen(true)} qa="asset-create-button">
              <Button.Icon>
                <Plus width={16} height={16} aria-hidden />
              </Button.Icon>
              Новое средство
            </Button>
          </>
        }
      />

      <ResponsiveFilters activeCount={activeFilterCount} onReset={resetFilters}>
        <Select
          label="Статус"
          width={220}
          value={[filters.status]}
          options={[
            { value: 'all', content: 'Все' },
            { value: 'active', content: 'На балансе' },
            { value: 'disposed', content: 'Списано' },
          ]}
          onUpdate={(value) =>
            update({ status: (value[0] as AssetStatus) ?? 'all', page: 1 })
          }
          qa="asset-status-filter"
        />
        <Select
          label="Метод амортизации"
          width={260}
          value={[filters.method]}
          options={[
            { value: 'all', content: 'Любой' },
            { value: 'linear', content: 'Линейный' },
            { value: 'reducing_balance', content: 'Уменьшаемого остатка' },
          ]}
          onUpdate={(value) =>
            update({ method: (value[0] as AssetMethod) ?? 'all', page: 1 })
          }
          qa="asset-method-filter"
        />
      </ResponsiveFilters>

      <ContentCard className={styles.tableCard} ariaLabel="Список основных средств">
        {content}
      </ContentCard>

      <FixedAssetFormModal open={createOpen} onClose={() => setCreateOpen(false)} />
      <FixedAssetFormModal open={editing !== null} asset={editing} onClose={() => setEditing(null)} />

      <ConfirmDialog
        open={depreciatingAll}
        title="Начислить амортизацию по всем карточкам?"
        message="Будут созданы проводки за все месяцы до сегодняшнего дня. Операция идемпотентна: уже начисленные месяцы не повторяются."
        confirmLabel="Начислить"
        loading={depreciateAllMutation.isPending}
        onConfirm={() => void runDepreciateAll()}
        onClose={() => setDepreciatingAll(false)}
      />

      <ConfirmDialog
        open={disposing !== null}
        title="Списать основное средство?"
        message={
          <>
            Карточка <b>{disposing?.inventoryNumber}</b> будет списана, амортизация начислена
            только до даты списания. Изменить списанную карточку будет нельзя.
          </>
        }
        confirmLabel="Списать"
        danger
        loading={disposeMutation.isPending}
        onConfirm={() => disposing && void runDispose(disposing)}
        onClose={() => setDisposing(null)}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить карточку?"
        message={
          <>
            Карточка <b>{deleting?.inventoryNumber}</b> будет удалена (soft delete). Если по ней
            есть проводки амортизации, удаление будет отклонено.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => deleting && void runDelete(deleting)}
        onClose={() => setDeleting(null)}
      />

      <Sheet
        visible={depreciating !== null}
        onClose={() => setDepreciating(null)}
        id="fixed-asset-depreciation"
        aria-label="Амортизация основного средства"
      >
        {depreciating ? (
          <div className={styles.drawer}>
            <h3 className={styles.drawerTitle}>Амортизация · {depreciating.name}</h3>
            <div className={styles.stats}>
              <StatRow
                label="Накоплено"
                value={formatKopecks(depreciationQuery.data?.totalAccrued ?? asKopecks(0))}
              />
              <StatRow
                label="Проводок"
                value={String(depreciationQuery.data?.entries.length ?? 0)}
              />
              <StatRow
                label="Плановых месяцев"
                value={String(depreciationQuery.data?.schedule.length ?? 0)}
              />
            </div>
            <Button
              view="action"
              loading={depreciateMutation.isPending}
              disabled={depreciateMutation.isPending}
              onClick={() => void runDepreciate(depreciating)}
            >
              <Button.Icon>
                <Calendar width={16} height={16} aria-hidden />
              </Button.Icon>
              Начислить до текущей даты
            </Button>
            {depreciationQuery.isLoading ? (
              <SectionLoader />
            ) : depreciationQuery.isError ? (
              <ErrorState
                message={depreciationQuery.error.message}
                onRetry={() => void depreciationQuery.refetch()}
              />
            ) : (
              <>
                <h4 className={styles.drawerTitle}>Проводки</h4>
                {depreciationQuery.data && depreciationQuery.data.entries.length > 0 ? (
                  <Table
                    columns={[
                      {
                        id: 'period',
                        name: 'Период',
                        template: (entry) => `${entry.periodStart} — ${entry.periodEnd}`,
                      },
                      {
                        id: 'amount',
                        name: 'Сумма',
                        align: 'end',
                        template: (entry) => formatKopecks(entry.amount),
                      },
                    ]}
                    data={depreciationQuery.data.entries}
                    getRowId={(entry) => String(entry.id)}
                    width="max"
                  />
                ) : (
                  <Text color="secondary">Проводок пока нет</Text>
                )}
                <h4 className={styles.drawerTitle}>План начислений</h4>
                {depreciationQuery.data && depreciationQuery.data.schedule.length > 0 ? (
                  <Table
                    columns={[
                      {
                        id: 'period',
                        name: 'Период',
                        template: (row) => `${row.periodStart} — ${row.periodEnd}`,
                      },
                      {
                        id: 'amount',
                        name: 'Сумма',
                        align: 'end',
                        template: (row) => formatKopecks(row.amount),
                      },
                    ]}
                    data={depreciationQuery.data.schedule}
                    getRowId={(row) => `${row.periodStart}-${row.periodEnd}`}
                    width="max"
                  />
                ) : (
                  <Text color="secondary">Плана нет (карточка списана)</Text>
                )}
              </>
            )}
          </div>
        ) : null}
      </Sheet>

      <Sheet
        visible={details !== null}
        onClose={() => setDetails(null)}
        id="fixed-asset-details"
        aria-label="Карточка основного средства"
      >
        {details ? (
          <div className={styles.drawer}>
            <h3 className={styles.drawerTitle}>{details.name}</h3>
            <div className={styles.stats}>
              <StatRow label="Инвентарный номер" value={details.inventoryNumber} />
              <StatRow label="Дата постановки" value={formatDateRu(details.acquiredAt)} />
              <StatRow label="Первоначальная стоимость" value={formatKopecks(details.initialCost)} />
              <StatRow label="Остаточная стоимость" value={formatKopecks(details.residualValue)} />
              <StatRow
                label="Накопленная амортизация"
                value={formatKopecks(details.accumulatedDepreciation)}
              />
              <StatRow label="Балансовая стоимость" value={formatKopecks(details.bookValue)} />
              <StatRow label="Срок использования" value={`${details.usefulLifeMonths} мес.`} />
              <StatRow label="Метод" value={DEPRECIATION_METHOD_LABEL[details.depreciationMethod]} />
              <StatRow label="Кошелёк" value={details.walletName ?? '—'} />
              <StatRow label="Категория" value={details.categoryName ?? '—'} />
              {details.disposedAt ? (
                <StatRow label="Дата списания" value={formatDateRu(details.disposedAt)} tone="danger" />
              ) : null}
            </div>
          </div>
        ) : (
          <Text>—</Text>
        )}
      </Sheet>
    </div>
  );
}
