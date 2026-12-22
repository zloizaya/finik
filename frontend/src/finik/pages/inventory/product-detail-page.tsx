'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Select, Table, Text } from '@gravity-ui/uikit';
import type { SelectOption, TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowLeft, Pencil, TrashBin } from '@gravity-ui/icons';
import { currentProductId, navigate } from '../../app/router';
import {
  useDeleteProductMutation,
  useAllWarehousesQuery,
  useInventoryMovementsQuery,
  useInventoryStockQuery,
  useProductQuery,
} from '../../features/inventory/api/inventory-api';
import { ProductFormModal } from '../../features/inventory/ui/product-form-modal';
import type { StockMovement, StockMovementType } from '../../entities/inventory';
import { formatKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  PageHeader,
  StatRow,
} from '../../shared/ui';
import {
  DataCard,
  DataCardList,
  DataCardRow,
  NumberCell,
  StatusLabel,
  TableSkeleton,
} from '../../shared/ui/data-table';
import styles from './product-detail-page.module.css';

const MOVEMENT_TYPE_LABELS: Record<StockMovementType, string> = {
  in: 'Приход',
  out: 'Расход',
  adjustment: 'Инвентаризация',
  supply: 'Поставка',
  demand: 'Отгрузка',
  move: 'Перемещение',
  loss: 'Списание',
  enter: 'Ввод остатков',
  inventory: 'Инвентаризация',
  purchase_return: 'Возврат поставщику',
  sales_return: 'Возврат от покупателя',
};

const MOVEMENT_TYPE_THEMES: Record<string, 'success' | 'warning' | 'info'> = {
  in: 'success',
  supply: 'success',
  enter: 'success',
  sales_return: 'success',
  out: 'warning',
  demand: 'warning',
  loss: 'warning',
  purchase_return: 'warning',
  move: 'info',
  adjustment: 'info',
  inventory: 'info',
};

const MOVEMENT_TYPE_OPTIONS: SelectOption[] = [
  { value: 'all', content: 'Все типы' },
  ...Object.entries(MOVEMENT_TYPE_LABELS).map(([value, content]) => ({ value, content })),
];

function InfoField({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className={styles.infoField}>
      <span className={styles.infoLabel}>{label}</span>
      <span className={styles.infoValue}>{children}</span>
    </div>
  );
}

export function ProductDetailPage() {
  const productId = currentProductId();
  const [editOpen, setEditOpen] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [movementPage, setMovementPage] = useState(1);
  const [movementPerPage, setMovementPerPage] = useState(20);
  const [warehouseFilter, setWarehouseFilter] = useState('all');
  const [typeFilter, setTypeFilter] = useState('all');
  const [fromDate, setFromDate] = useState('');
  const [toDate, setToDate] = useState('');

  const productQuery = useProductQuery(productId, productId !== null);
  const stockQuery = useInventoryStockQuery({ productId }, productId !== null);
  const warehousesQuery = useAllWarehousesQuery(productId !== null);
  const movementsQuery = useInventoryMovementsQuery(
    {
      productId,
      warehouseId: warehouseFilter === 'all' ? null : Number(warehouseFilter),
      type: typeFilter === 'all' ? null : (typeFilter as StockMovementType),
      from: fromDate || null,
      to: toDate || null,
    },
    movementPage,
    movementPerPage,
    productId !== null,
  );
  const deleteMutation = useDeleteProductMutation();

  const product = productQuery.data;
  const stocks = useMemo(() => stockQuery.data ?? [], [stockQuery.data]);
  const warehousesById = useMemo(() => {
    const map = new Map<number, string>();
    for (const warehouse of warehousesQuery.data ?? []) {
      map.set(warehouse.id, warehouse.name);
    }
    for (const stock of stocks) {
      map.set(stock.warehouseId, stock.warehouseName);
    }
    return map;
  }, [warehousesQuery.data, stocks]);

  const totalQuantity = stocks.reduce((sum, stock) => sum + stock.quantity, 0);
  const totalReserve = stocks.reduce((sum, stock) => sum + (stock.reserve ?? 0), 0);
  const totalAvailable = stocks.reduce(
    (sum, stock) => sum + (stock.available ?? stock.quantity - (stock.reserve ?? 0)),
    0,
  );

  const stockColumns: TableColumnConfig<(typeof stocks)[number]>[] = [
    {
      id: 'warehouse',
      name: 'Склад',
      template: (stock) => stock.warehouseName,
    },
    {
      id: 'quantity',
      name: 'Количество',
      align: 'end',
      template: (stock) => <NumberCell value={String(stock.quantity)} />,
    },
    {
      id: 'reserve',
      name: 'Резерв',
      align: 'end',
      template: (stock) => <NumberCell value={String(stock.reserve ?? 0)} />,
    },
    {
      id: 'available',
      name: 'Доступно',
      align: 'end',
      template: (stock) => (
        <NumberCell value={String(stock.available ?? stock.quantity - (stock.reserve ?? 0))} />
      ),
    },
    {
      id: 'minStock',
      name: 'Мин. остаток',
      align: 'end',
      template: (stock) =>
        stock.minStock != null ? <NumberCell value={String(stock.minStock)} /> : <Text color="secondary">—</Text>,
    },
  ];

  const movementColumns: TableColumnConfig<StockMovement>[] = [
    {
      id: 'date',
      name: 'Дата',
      width: '12%',
      template: (movement) => movement.date,
    },
    {
      id: 'type',
      name: 'Тип',
      width: '17%',
      template: (movement) => (
        <StatusLabel theme={MOVEMENT_TYPE_THEMES[movement.type] ?? 'info'}>
          {MOVEMENT_TYPE_LABELS[movement.type] ?? movement.type}
        </StatusLabel>
      ),
    },
    {
      id: 'warehouse',
      name: 'Склад',
      width: '20%',
      template: (movement) => {
        if (movement.type === 'move' && movement.toWarehouseId) {
          const destination = warehousesById.get(movement.toWarehouseId) ?? `#${movement.toWarehouseId}`;
          return `${movement.warehouseName} → ${destination}`;
        }
        return movement.warehouseName;
      },
    },
    {
      id: 'quantity',
      name: 'Количество',
      align: 'end',
      width: '12%',
      template: (movement) => {
        const value = movement.signedQuantity ?? movement.quantity;
        return <NumberCell value={`${value > 0 ? '+' : ''}${value}`} />;
      },
    },
    {
      id: 'cost',
      name: 'Сумма',
      align: 'end',
      width: '13%',
      template: (movement) => (
        <NumberCell value={formatKopecks(movement.totalCost ?? 0)} />
      ),
    },
    {
      id: 'document',
      name: 'Документ / комментарий',
      template: (movement) =>
        movement.documentNumber || movement.comment ? (
          <span className={styles.movementNote}>
            {movement.documentNumber ? <strong>{movement.documentNumber}</strong> : null}
            {movement.comment ? <span>{movement.comment}</span> : null}
          </span>
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
  ];

  const resetMovementFilters = () => {
    setWarehouseFilter('all');
    setTypeFilter('all');
    setFromDate('');
    setToDate('');
    setMovementPage(1);
  };

  if (productId === null) {
    return null;
  }

  if (productQuery.isLoading) {
    return (
      <div className={styles.page}>
        <TableSkeleton rows={8} columns={4} label="Загрузка товара" />
      </div>
    );
  }

  if (productQuery.isError) {
    return (
      <div className={styles.page}>
        <ErrorState
          message="Не удалось загрузить товар. Проверьте соединение и повторите попытку."
          onRetry={() => void productQuery.refetch()}
        />
      </div>
    );
  }

  if (!product) {
    return (
      <div className={styles.page}>
        <EmptyState
          title="Товар не найден"
          description="Возможно, товар был удалён или ссылка устарела"
          action={
            <Button view="outlined" onClick={() => navigate('products')}>
              К списку товаров
            </Button>
          }
        />
      </div>
    );
  }

  const handleDelete = async () => {
    try {
      await deleteMutation.mutateAsync(product.id);
      notifySuccess('Товар удалён', product.sku);
      setDeleteOpen(false);
      navigate('products');
    } catch (error) {
      notifyError(
        'Не удалось удалить товар',
        error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.',
      );
    }
  };

  const unitOptions: SelectOption[] = [
    { value: 'all', content: 'Все склады' },
    ...stocks.map((stock) => ({ value: String(stock.warehouseId), content: stock.warehouseName })),
  ];

  return (
    <div className={styles.page} data-qa="product-detail-page">
      <Button view="flat" onClick={() => navigate('products')} className={styles.backButton}>
        <Button.Icon>
          <ArrowLeft width={16} height={16} aria-hidden />
        </Button.Icon>
        К товарам
      </Button>

      <PageHeader
        title={product.name}
        subtitle={`Артикул: ${product.sku}${product.article ? ` · Артикул поставщика: ${product.article}` : ''}`}
        actions={
          <div className={styles.actions}>
            <Button view="outlined" onClick={() => setEditOpen(true)} qa="product-detail-edit">
              <Button.Icon>
                <Pencil width={16} height={16} aria-hidden />
              </Button.Icon>
              Редактировать
            </Button>
            <Button
              view="outlined-danger"
              onClick={() => setDeleteOpen(true)}
              qa="product-detail-delete"
            >
              <Button.Icon>
                <TrashBin width={16} height={16} aria-hidden />
              </Button.Icon>
              Удалить
            </Button>
          </div>
        }
      />

      <div className={styles.summaryGrid}>
        <ContentCard className={styles.summaryCard} ariaLabel="Остатки товара">
          <StatRow label="Всего на складах" value={String(totalQuantity)} />
          <StatRow label="Доступно" value={String(totalAvailable)} />
          <StatRow label="В резерве" value={String(totalReserve)} />
        </ContentCard>
        <ContentCard className={styles.summaryCard} ariaLabel="Параметры товара">
          <StatRow label="Единица измерения" value={product.unit} />
          <StatRow label="Себестоимость" value={formatKopecks(product.costPrice)} />
          <StatRow label="Цена продажи" value={formatKopecks(product.salePrice)} />
          <StatRow
            label="НДС"
            value={product.vatRate === null ? '—' : `${product.vatRate}%`}
          />
        </ContentCard>
      </div>

      <ContentCard className={styles.sectionCard} ariaLabel="Карточка товара">
        <h2 className={styles.sectionTitle}>Карточка товара</h2>
        <div className={styles.infoGrid}>
          <InfoField label="Статус">
            <StatusLabel theme={product.isActive ? 'success' : 'unknown'}>
              {product.isActive ? 'Активен' : 'Неактивен'}
            </StatusLabel>
          </InfoField>
          <InfoField label="Артикул">{product.sku}</InfoField>
          <InfoField label="Артикул поставщика">{product.article ?? '—'}</InfoField>
          <InfoField label="Код">{product.code ?? '—'}</InfoField>
          <InfoField label="Единица измерения">{product.unit}</InfoField>
          <InfoField label="Минимальный остаток">
            {product.minStock != null ? product.minStock : '—'}
          </InfoField>
          <InfoField label="Тип маркировки">{product.trackingType ?? '—'}</InfoField>
          <InfoField label="НДС">{product.vatRate === null ? '—' : `${product.vatRate}%`}</InfoField>
          <InfoField label="Описание">{product.description ?? '—'}</InfoField>
        </div>
      </ContentCard>

      <ContentCard className={styles.sectionCard} ariaLabel="Остатки по складам">
        <h2 className={styles.sectionTitle}>Остатки по складам</h2>
        {stockQuery.isLoading ? (
          <TableSkeleton rows={3} columns={5} label="Загрузка остатков" />
        ) : stockQuery.isError ? (
          <ErrorState
            message="Не удалось загрузить остатки"
            onRetry={() => void stockQuery.refetch()}
          />
        ) : stocks.length === 0 ? (
          <Text color="secondary">Остатков на складах пока нет</Text>
        ) : (
          <Table
            columns={stockColumns}
            data={stocks}
            getRowId={(stock) => String(stock.warehouseId)}
            width="max"
            qa="product-stock-table"
            aria-label="Остатки по складам"
          />
        )}
      </ContentCard>

      <ContentCard className={styles.sectionCard} ariaLabel="История движений">
        <div className={styles.sectionHeader}>
          <h2 className={styles.sectionTitle}>История движений</h2>
          <div className={styles.filters} data-qa="product-movements-filters">
            <Select
              value={[warehouseFilter]}
              options={unitOptions}
              onUpdate={(values) => {
                setWarehouseFilter(values[0] ?? 'all');
                setMovementPage(1);
              }}
              width={200}
              qa="product-movements-warehouse"
              placeholder="Склад"
            />
            <Select
              value={[typeFilter]}
              options={MOVEMENT_TYPE_OPTIONS}
              onUpdate={(values) => {
                setTypeFilter(values[0] ?? 'all');
                setMovementPage(1);
              }}
              width={200}
              qa="product-movements-type"
            />
            <input
              type="date"
              className={styles.dateInput}
              value={fromDate}
              aria-label="С даты"
              onChange={(event) => {
                setFromDate(event.target.value);
                setMovementPage(1);
              }}
            />
            <input
              type="date"
              className={styles.dateInput}
              value={toDate}
              aria-label="По дату"
              onChange={(event) => {
                setToDate(event.target.value);
                setMovementPage(1);
              }}
            />
            <Button view="flat" onClick={resetMovementFilters}>
              Сбросить
            </Button>
          </div>
        </div>
        {movementsQuery.isLoading ? (
          <TableSkeleton rows={5} columns={6} label="Загрузка истории движений" />
        ) : movementsQuery.isError ? (
          <ErrorState
            message="Не удалось загрузить историю движений"
            onRetry={() => void movementsQuery.refetch()}
          />
        ) : !movementsQuery.data || movementsQuery.data.items.length === 0 ? (
          <EmptyState
            title="Движений пока нет"
            description="Создайте движение товара или измените фильтры"
          />
        ) : (
          <>
            <Table
              columns={movementColumns}
              data={movementsQuery.data.items}
              getRowId={(movement) => String(movement.id)}
              width="max"
              qa="product-movements-table"
              aria-label="История движений товара"
            />
            <DataPagination
              page={movementsQuery.data}
              onPageChange={(page, perPage) => {
                setMovementPage(page);
                setMovementPerPage(perPage);
              }}
            />
          </>
        )}
      </ContentCard>

      <DataCardList label="Товар" busy={false}>
        <DataCard title={product.name} subtitle={product.sku}>
          <DataCardRow label="Количество">{product.quantity ?? totalQuantity}</DataCardRow>
          <DataCardRow label="Ед. изм.">{product.unit}</DataCardRow>
        </DataCard>
      </DataCardList>

      <ProductFormModal
        open={editOpen}
        product={product}
        onClose={() => setEditOpen(false)}
        variant="offcanvas"
      />

      <ConfirmDialog
        open={deleteOpen}
        title="Удалить товар?"
        message={
          <>
            Товар <b>{product.name}</b> будет удалён. Движения по нему сохранятся, но потеряют
            связь с номенклатурой.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void handleDelete()}
        onClose={() => setDeleteOpen(false)}
      />
    </div>
  );
}
