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
import { Button, DropdownMenu, Label, Select, Sheet, Table, Text } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Calendar, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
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
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  SectionLoader,
  StatRow,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import { isInteractiveRowClick } from '../../shared/lib/table';
import {
  DEPRECIATION_METHOD_LABEL,
  FIXED_ASSET_STATUS_LABEL,
  type FixedAsset,
} from '../../entities/fixed-asset';
import styles from './fixed-assets-page.module.css';

/** Fixed assets: cards, depreciation schedule, write-off (GET /fixed-assets). */
export function FixedAssetsPage() {
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [methodFilter, setMethodFilter] = useState<string>('all');
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<FixedAsset | null>(null);
  const [depreciating, setDepreciating] = useState<FixedAsset | null>(null);
  const [depreciatingAll, setDepreciatingAll] = useState(false);
  const [disposing, setDisposing] = useState<FixedAsset | null>(null);
  const [deleting, setDeleting] = useState<FixedAsset | null>(null);
  const [details, setDetails] = useState<FixedAsset | null>(null);
  const paging = usePageState(25);

  const deleteMutation = useDeleteFixedAssetMutation();
  const disposeMutation = useDisposeFixedAssetMutation();
  const restoreMutation = useRestoreFixedAssetMutation();
  const depreciateMutation = useDepreciateFixedAssetMutation();
  const depreciateAllMutation = useDepreciateAllAssetsMutation();
  const depreciationQuery = useAssetDepreciationQuery(depreciating?.id ?? null, depreciating !== null);

  useEffect(() => {
    paging.reset();
  }, [statusFilter, methodFilter, paging.reset]);

  const assetsQuery = useFixedAssetsQuery(
    {
      status: statusFilter === 'all' ? null : (statusFilter as FixedAsset['status']),
      method: methodFilter === 'all' ? null : (methodFilter as FixedAsset['depreciationMethod']),
    },
    paging.page,
    paging.perPage,
  );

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
        notifyError('Не удалось начислить амортизацию', error instanceof Error ? error.message : undefined),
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
        notifyError('Не удалось начислить амортизацию', error instanceof Error ? error.message : undefined),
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
        notifyError('Не удалось списать основное средство', error instanceof Error ? error.message : undefined),
      );
  };

  const runRestore = (asset: FixedAsset): void => {
    restoreMutation
      .mutateAsync(asset.id)
      .then(() => notifySuccess('Карточка восстановлена', asset.inventoryNumber))
      .catch((error: unknown) =>
        notifyError('Не удалось восстановить карточку', error instanceof Error ? error.message : undefined),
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
        notifyError('Не удалось удалить карточку', error instanceof Error ? error.message : undefined),
      );
  };

  const rowActions = (asset: FixedAsset): DropdownMenuItem[] => {
    const items: DropdownMenuItem[] = [];
    if (asset.status === 'active') {
      items.push(
        { action: () => setEditing(asset), text: 'Изменить', iconStart: <Pencil width={16} height={16} /> },
        {
          action: () => setDepreciating(asset),
          text: 'Амортизация и график',
          iconStart: <Calendar width={16} height={16} />,
        },
        {
          action: () => setDisposing(asset),
          text: 'Списать',
          theme: 'danger',
          iconStart: <TrashBin width={16} height={16} />,
        },
      );
    } else {
      items.push({
        action: () => runRestore(asset),
        text: 'Восстановить',
        iconStart: <Calendar width={16} height={16} />,
      });
    }
    items.push({
      action: () => setDeleting(asset),
      text: 'Удалить карточку',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} />,
    });
    return items;
  };

  const columns: TableColumnConfig<FixedAsset>[] = [
    {
      id: 'name',
      name: 'Наименование',
      template: (asset) => (
        <div>
          <span className={styles.name}>{asset.name}</span>
          <span className={styles.sub}>{asset.inventoryNumber}</span>
        </div>
      ),
    },
    { id: 'acquiredAt', name: 'Постановка', template: (asset) => formatDateRu(asset.acquiredAt) },
    {
      id: 'initialCost',
      name: 'Первоначальная',
      align: 'end',
      template: (asset) => formatKopecks(asset.initialCost),
    },
    {
      id: 'accumulatedDepreciation',
      name: 'Амортизация',
      align: 'end',
      template: (asset) => formatKopecks(asset.accumulatedDepreciation),
    },
    {
      id: 'bookValue',
      name: 'Остаточная',
      align: 'end',
      template: (asset) => formatKopecks(asset.bookValue),
    },
    {
      id: 'method',
      name: 'Метод',
      template: (asset) => DEPRECIATION_METHOD_LABEL[asset.depreciationMethod],
    },
    {
      id: 'status',
      name: 'Статус',
      template: (asset) => (
        <Label size="s" theme={asset.status === 'active' ? 'success' : 'unknown'}>
          {FIXED_ASSET_STATUS_LABEL[asset.status]}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      template: (asset) => (
        <DropdownMenu
          aria-label={`Действия с карточкой «${asset.name}»`}
          items={rowActions(asset)}
        />
      ),
      width: 60,
    },
  ];

  let content: React.ReactNode;
  if (assetsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (assetsQuery.isError) {
    content = <ErrorState message={assetsQuery.error.message} onRetry={() => void assetsQuery.refetch()} />;
  } else if (!assetsQuery.data || assetsQuery.data.items.length === 0) {
    content = (
      <EmptyState
        title="Основных средств пока нет"
        description="Добавьте карточку: компьютер, мебель, транспорт"
      />
    );
  } else {
    content = (
      <>
        <Table
          columns={columns}
          data={assetsQuery.data.items}
          getRowId={(asset) => String(asset.id)}
          onRowClick={(asset, _index, event) => {
            // Клик по «…» всплывает до строки — иначе карточка перекроет меню.
            if (!isInteractiveRowClick(event)) setDetails(asset);
          }}
          width="max"
          qa="fixed-assets-table"
        />
        <DataPagination page={assetsQuery.data} onPageChange={paging.onPageChange} />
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
            <Button view="outlined" onClick={() => setDepreciatingAll(true)} qa="asset-depreciate-all-button">
              <Calendar width={16} height={16} aria-hidden />
              Начислить всё
            </Button>
            <Button view="action" onClick={() => setCreateOpen(true)} qa="asset-create-button">
              <Plus width={16} height={16} aria-hidden />
              Новое средство
            </Button>
          </>
        }
      />

      <FilterBar>
        <Select
          label="Статус"
          width="max"
          value={[statusFilter]}
          options={[
            { value: 'all', content: 'Все' },
            { value: 'active', content: 'На балансе' },
            { value: 'disposed', content: 'Списано' },
          ]}
          onUpdate={(value) => setStatusFilter(value[0] ?? 'all')}
          qa="asset-status-filter"
        />
        <Select
          label="Метод амортизации"
          width="max"
          value={[methodFilter]}
          options={[
            { value: 'all', content: 'Любой' },
            { value: 'linear', content: 'Линейный' },
            { value: 'reducing_balance', content: 'Уменьшаемого остатка' },
          ]}
          onUpdate={(value) => setMethodFilter(value[0] ?? 'all')}
          qa="asset-method-filter"
        />
      </FilterBar>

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
              onClick={() => void runDepreciate(depreciating)}
              qa="asset-depreciate-button"
            >
              <Calendar width={16} height={16} aria-hidden />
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
                    qa="asset-depreciation-entries"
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
                    qa="asset-depreciation-schedule"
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
              <StatRow label="Накопленная амортизация" value={formatKopecks(details.accumulatedDepreciation)} />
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
