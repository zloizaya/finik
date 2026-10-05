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

import { useMemo, useState } from 'react';
import { Button, DropdownMenu, Label, Select, Table } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Tabs } from '@gravity-ui/uikit/legacy';
import type { TabsItemProps } from '@gravity-ui/uikit/legacy';
import { DatePicker } from '@gravity-ui/date-components';
import { Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import {
  useAllWarehousesQuery,
  useDeleteStockMovementMutation,
  useInventoryValuationQuery,
  useStockBalancesQuery,
  useStockMovementsQuery,
} from '../../features/inventory/api/inventory-api';
import { StockMovementFormModal } from '../../features/inventory/ui/stock-movement-form-modal';
import { ConfirmDialog } from '../../shared/ui/confirm-dialog';
import { isInteractiveRowClick } from '../../shared/lib/table';
import { formatKopecks } from '../../shared/lib/money';
import { UI_DATE_FORMAT, fromApiDate, toApiDate, today } from '../../shared/lib/date';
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
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import type {
  InventoryValuationItem,
  StockBalance,
  StockMovement,
  StockMovementType,
} from '../../entities/inventory';
import styles from './stock-page.module.css';

const TAB_ITEMS: TabsItemProps[] = [
  { id: 'movements', title: 'Движения' },
  { id: 'balances', title: 'Остатки' },
  { id: 'valuation', title: 'Оценка запасов' },
];

const TYPE_LABELS: Record<StockMovementType, string> = {
  in: 'Приход',
  out: 'Расход',
  adjustment: 'Инвентаризация',
};

const TYPE_THEMES: Record<StockMovementType, 'success' | 'warning' | 'info'> = {
  in: 'success',
  out: 'warning',
  adjustment: 'info',
};

/** Stock movements, balances and moving-average valuation. */
export function StockPage() {
  const [tab, setTab] = useState('movements');
  const [warehouseFilter, setWarehouseFilter] = useState<string>('all');
  const [typeFilter, setTypeFilter] = useState<string>('all');
  const [asOf, setAsOf] = useState(today());
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<StockMovement | null>(null);
  const [deleting, setDeleting] = useState<StockMovement | null>(null);
  const paging = usePageState(25);

  const warehousesQuery = useAllWarehousesQuery();
  const deleteMutation = useDeleteStockMovementMutation();

  const warehouseId = warehouseFilter === 'all' ? null : Number(warehouseFilter);

  const warehouseOptions = useMemo(
    () => [
      { value: 'all', content: 'Все склады' },
      ...(warehousesQuery.data ?? []).map((warehouse) => ({
        value: String(warehouse.id),
        content: warehouse.name,
      })),
    ],
    [warehousesQuery.data],
  );

  const movementQuery = useStockMovementsQuery(
    {
      warehouseId,
      type: typeFilter === 'all' ? null : (typeFilter as StockMovementType),
    },
    paging.page,
    paging.perPage,
  );

  const balancesQuery = useStockBalancesQuery(warehouseId, tab === 'balances' ? asOf : null, tab === 'balances');
  const valuationQuery = useInventoryValuationQuery(
    asOf,
    warehouseId,
    tab === 'valuation',
  );

  const confirmDelete = (): void => {
    if (!deleting) return;
    deleteMutation
      .mutateAsync(deleting.id)
      .then(() => {
        notifySuccess('Движение удалено');
        setDeleting(null);
      })
      .catch((error: unknown) => {
        notifyError('Не удалось удалить движение', error instanceof Error ? error.message : undefined);
      });
  };

  const rowActions = (movement: StockMovement): DropdownMenuItem[] => [
    {
      action: () => setEditing(movement),
      text: 'Изменить',
      iconStart: <Pencil width={16} height={16} />,
    },
    {
      action: () => setDeleting(movement),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} />,
    },
  ];

  const movementColumns: TableColumnConfig<StockMovement>[] = [
    {
      id: 'date',
      name: 'Дата',
      template: (movement) => movement.date,
    },
    {
      id: 'type',
      name: 'Тип',
      template: (movement) => (
        <Label size="s" theme={TYPE_THEMES[movement.type]}>
          {TYPE_LABELS[movement.type]}
        </Label>
      ),
    },
    {
      id: 'product',
      name: 'Товар',
      template: (movement) => (
        <div>
          <span className={styles.name}>{movement.productName}</span>
          <span className={styles.sub}>
            {movement.productSku} · {movement.warehouseName}
          </span>
        </div>
      ),
    },
    {
      id: 'quantity',
      name: 'Количество',
      align: 'end',
      template: (movement) => (
        <span className={movement.signedQuantity < 0 ? styles.negative : undefined}>
          {movement.signedQuantity > 0 ? '+' : ''}
          {movement.signedQuantity} {movement.unit}
        </span>
      ),
    },
    {
      id: 'totalCost',
      name: 'Сумма',
      align: 'end',
      template: (movement) => formatKopecks(movement.totalCost),
    },
    {
      id: 'actions',
      name: '',
      template: (movement) => (
        <DropdownMenu
          aria-label="Действия с движением"
          items={rowActions(movement)}
        />
      ),
      width: 60,
    },
  ];

  const balanceColumns: TableColumnConfig<StockBalance>[] = [
    {
      id: 'product',
      name: 'Товар',
      template: (balance) => (
        <div>
          <span className={styles.name}>{balance.productName}</span>
          <span className={styles.sub}>{balance.productSku}</span>
        </div>
      ),
    },
    { id: 'warehouse', name: 'Склад', template: (balance) => balance.warehouseName },
    {
      id: 'quantity',
      name: 'Остаток',
      align: 'end',
      template: (balance) => (
        <span className={balance.quantity < 0 ? styles.negative : undefined}>
          {balance.quantity} {balance.unit}
        </span>
      ),
    },
  ];

  const valuationColumns: TableColumnConfig<InventoryValuationItem>[] = [
    {
      id: 'product',
      name: 'Товар',
      template: (item) => (
        <div>
          <span className={styles.name}>{item.name}</span>
          <span className={styles.sub}>
            {item.sku}
            {item.warehouseName ? ` · ${item.warehouseName}` : ''}
          </span>
        </div>
      ),
    },
    {
      id: 'quantity',
      name: 'Остаток',
      align: 'end',
      template: (item) => `${item.quantity} ${item.unit}`,
    },
    {
      id: 'averageUnitCost',
      name: 'Средняя',
      align: 'end',
      template: (item) => formatKopecks(item.averageUnitCost),
    },
    {
      id: 'totalValue',
      name: 'Стоимость',
      align: 'end',
      template: (item) => formatKopecks(item.totalValue),
    },
  ];

  let content: React.ReactNode;
  if (tab === 'movements') {
    if (movementQuery.isLoading) {
      content = <SectionLoader />;
    } else if (movementQuery.isError) {
      content = (
        <ErrorState
          message={movementQuery.error.message}
          onRetry={() => void movementQuery.refetch()}
        />
      );
    } else if (!movementQuery.data || movementQuery.data.items.length === 0) {
      content = (
        <EmptyState
          title="Движений пока нет"
          description="Оприходуйте первый товар, чтобы увидеть движения"
        />
      );
    } else {
      content = (
        <>
          <Table
            columns={movementColumns}
            data={movementQuery.data.items}
            getRowId={(movement) => String(movement.id)}
            onRowClick={(movement, _index, event) => {
              // Клик по «…» всплывает до строки — иначе модалка перекроет меню.
              if (!isInteractiveRowClick(event)) setEditing(movement);
            }}
            width="max"
            qa="stock-movements-table"
          />
          <DataPagination page={movementQuery.data} onPageChange={paging.onPageChange} />
        </>
      );
    }
  } else if (tab === 'balances') {
    if (balancesQuery.isLoading) {
      content = <SectionLoader />;
    } else if (balancesQuery.isError) {
      content = (
        <ErrorState
          message={balancesQuery.error.message}
          onRetry={() => void balancesQuery.refetch()}
        />
      );
    } else if (!balancesQuery.data || balancesQuery.data.length === 0) {
      content = <EmptyState title="Остатков нет" description="Добавьте движения, чтобы увидеть остатки" />;
    } else {
      content = (
        <Table
          columns={balanceColumns}
          data={balancesQuery.data}
          getRowId={(balance) => `${balance.productId}-${balance.warehouseId}`}
          width="max"
          qa="stock-balances-table"
        />
      );
    }
  } else if (valuationQuery.isLoading) {
    content = <SectionLoader />;
  } else if (valuationQuery.isError) {
    content = (
      <ErrorState
        message={valuationQuery.error.message}
        onRetry={() => void valuationQuery.refetch()}
      />
    );
  } else if (!valuationQuery.data || valuationQuery.data.items.length === 0) {
    content = <EmptyState title="Нет данных для оценки" description="Нет приходов на выбранную дату" />;
  } else {
    content = (
      <>
        <div className={styles.stats}>
          <StatRow label="Стоимость запасов" value={formatKopecks(valuationQuery.data.totalValue)} />
          <StatRow label="Позиций" value={String(valuationQuery.data.productCount)} />
          <StatRow label="Всего единиц" value={String(valuationQuery.data.totalQuantity)} />
        </div>
        <Table
          columns={valuationColumns}
          data={valuationQuery.data.items}
          getRowId={(item) => `${item.productId}-${item.warehouseId ?? 0}`}
          width="max"
          qa="inventory-valuation-table"
        />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Складские остатки"
        subtitle="Движения, остатки и оценка запасов по средней себестоимости"
        actions={
          tab === 'movements' ? (
            <Button view="action" onClick={() => setCreateOpen(true)} qa="movement-create-button">
              <Plus width={16} height={16} aria-hidden />
              Новое движение
            </Button>
          ) : undefined
        }
      />

      <Tabs size="m" activeTab={tab} items={TAB_ITEMS} onSelectTab={setTab} qa="stock-tabs" />

      <FilterBar>
        <Select
          label="Склад"
          width="max"
          value={[warehouseFilter]}
          options={warehouseOptions}
          onUpdate={(value) => setWarehouseFilter(value[0] ?? 'all')}
          qa="stock-warehouse-filter"
        />
        {tab === 'movements' ? (
          <Select
            label="Тип"
            width="max"
            value={[typeFilter]}
            options={[
              { value: 'all', content: 'Все' },
              { value: 'in', content: 'Приход' },
              { value: 'out', content: 'Расход' },
              { value: 'adjustment', content: 'Инвентаризация' },
            ]}
            onUpdate={(value) => setTypeFilter(value[0] ?? 'all')}
            qa="stock-type-filter"
          />
        ) : null}
        {tab === 'balances' || tab === 'valuation' ? (
          <div className={styles.field}>
            <span className={styles.label}>На дату</span>
            <DatePicker
              format={UI_DATE_FORMAT}
              value={fromApiDate(asOf)}
              onUpdate={(value) => {
                if (value) setAsOf(toApiDate(value));
              }}
              className={styles.dateControl}
            />
          </div>
        ) : null}
      </FilterBar>

      <ContentCard className={styles.tableCard} ariaLabel={tab === 'movements' ? 'Складские движения' : 'Складские данные'}>
        {content}
      </ContentCard>

      <StockMovementFormModal open={createOpen} onClose={() => setCreateOpen(false)} />
      <StockMovementFormModal
        open={editing !== null}
        movement={editing}
        onClose={() => setEditing(null)}
      />
      <ConfirmDialog
        open={deleting !== null}
        title="Удалить движение?"
        message="Движение будет удалено, остаток пересчитается. Если движение покрывало расход, расход может быть отклонён."
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={confirmDelete}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
