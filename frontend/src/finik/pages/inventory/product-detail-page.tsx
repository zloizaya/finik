'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState, type ReactNode } from 'react';
import {
  Button,
  ClipboardButton,
  DropdownMenu,
  Label,
  Select,
  Table,
  Text,
  Tooltip,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem, SelectOption, TableColumnConfig } from '@gravity-ui/uikit';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { Box, Clock, EllipsisVertical, Pencil, TrashBin } from '@gravity-ui/icons';
import { currentProductId, navigate } from '../../app/router';
import {
  useDeleteProductMutation,
  useAllWarehousesQuery,
  useInventoryMovementsQuery,
  useInventoryStockQuery,
  useProductQuery,
} from '../../features/inventory/api/inventory-api';
import { ProductFormModal } from '../../features/inventory/ui/product-form-modal';
import { StockMovementFormModal } from '../../features/inventory/ui/stock-movement-form-modal';
import type { StockBalance, StockMovement, StockMovementType } from '../../entities/inventory';
import { formatDateRu, fromApiDate, toApiDate } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import type { SortOrder } from '../../shared/lib/use-hash-filters';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
} from '../../shared/ui';
import {
  DataCard,
  DataCardList,
  DataCardRow,
  NumberCell,
  SortableHeader,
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

type PeriodPreset = 'all' | 'today' | 'week' | 'month' | 'quarter' | 'custom';

const PERIOD_PRESETS: Array<{ value: PeriodPreset; label: string }> = [
  { value: 'today', label: 'Сегодня' },
  { value: 'week', label: 'Неделя' },
  { value: 'month', label: 'Месяц' },
  { value: 'quarter', label: 'Квартал' },
];

function formatLocalDate(value: Date): string {
  const year = value.getFullYear();
  const month = String(value.getMonth() + 1).padStart(2, '0');
  const day = String(value.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function addDays(value: Date, days: number): Date {
  const next = new Date(value);
  next.setDate(next.getDate() + days);
  return next;
}

function buildPeriodRange(preset: Exclude<PeriodPreset, 'all' | 'custom'>): { from: string; to: string } {
  const now = new Date();
  switch (preset) {
    case 'today':
      return { from: formatLocalDate(now), to: formatLocalDate(now) };
    case 'week':
      return { from: formatLocalDate(addDays(now, -6)), to: formatLocalDate(now) };
    case 'month':
      return { from: formatLocalDate(addDays(now, -29)), to: formatLocalDate(now) };
    case 'quarter': {
      const quarterStartMonth = Math.floor(now.getMonth() / 3) * 3;
      const start = new Date(now.getFullYear(), quarterStartMonth, 1);
      return { from: formatLocalDate(start), to: formatLocalDate(now) };
    }
  }
}

function CopyButton({ text, label, qa }: { text: string; label: string; qa?: string }) {
  return (
    <ClipboardButton
      text={text}
      size="s"
      view="flat"
      hasTooltip
      tooltipInitialText={label}
      tooltipSuccessText="Скопировано"
      aria-label={label}
      qa={qa}
    />
  );
}

function InfoField({
  label,
  value,
  copyText,
  onFill,
  qa,
}: {
  label: string;
  value: ReactNode;
  copyText?: string;
  onFill?: () => void;
  qa?: string;
}) {
  const blank =
    value === null ||
    value === undefined ||
    (typeof value === 'string' && value.trim() === '');

  return (
    <div className={styles.infoField}>
      <dt className={styles.infoLabel}>{label}</dt>
      <dd className={styles.infoValue} data-qa={qa}>
        {blank ? (
          <>
            <span className={styles.emptyValue}>Не заполнено</span>
            {onFill ? (
              <Button
                type="button"
                view="flat"
                size="s"
                onClick={onFill}
                qa={qa ? `${qa}-fill` : undefined}
              >
                Заполнить
              </Button>
            ) : null}
          </>
        ) : (
          <>
            <span className={styles.valueText} title={typeof value === 'string' ? value : undefined}>
              {value}
            </span>
            {copyText ? (
              <CopyButton
                text={copyText}
                label={`Скопировать поле «${label}»`}
                qa={qa ? `${qa}-copy` : undefined}
              />
            ) : null}
          </>
        )}
      </dd>
    </div>
  );
}

function KpiCard({
  label,
  value,
  unit,
  empty = false,
}: {
  label: string;
  value: string;
  unit?: string;
  empty?: boolean;
}) {
  return (
    <article className={styles.kpiCard} aria-label={label}>
      <span className={styles.kpiLabel}>{label}</span>
      <span className={empty ? styles.kpiValueEmpty : styles.kpiValue}>
        {value}
        {unit && !empty ? <span className={styles.kpiUnit}>{unit}</span> : null}
      </span>
    </article>
  );
}

function EmptyPanel({
  icon,
  title,
  description,
  actions,
  qa,
}: {
  icon: ReactNode;
  title: string;
  description: string;
  actions?: ReactNode;
  qa?: string;
}) {
  return (
    <div className={styles.emptyPanel} role="status" data-qa={qa}>
      <span className={styles.emptyIcon} aria-hidden>
        {icon}
      </span>
      <h3 className={styles.emptyTitle}>{title}</h3>
      <p className={styles.emptyDescription}>{description}</p>
      {actions ? <div className={styles.emptyActions}>{actions}</div> : null}
    </div>
  );
}

export function ProductDetailPage() {
  const productId = currentProductId();
  const canUpdate = usePermission(PERMISSIONS.productUpdate);
  const canDelete = usePermission(PERMISSIONS.productDelete);
  const canCreateMovement = usePermission(PERMISSIONS.inventoryMovementCreate);

  const [editOpen, setEditOpen] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [movementOpen, setMovementOpen] = useState(false);
  const [stockSort, setStockSort] = useState<{ field: string; order: SortOrder }>({
    field: 'warehouse',
    order: 'asc',
  });
  const [movementSort, setMovementSort] = useState<{ field: string; order: SortOrder }>({
    field: 'date',
    order: 'desc',
  });
  const [movementPage, setMovementPage] = useState(1);
  const [movementPerPage, setMovementPerPage] = useState(20);
  const [warehouseFilter, setWarehouseFilter] = useState('all');
  const [typeFilter, setTypeFilter] = useState('all');
  const [periodPreset, setPeriodPreset] = useState<PeriodPreset>('all');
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

  const sortedStocks = useMemo(() => {
    const factor = stockSort.order === 'asc' ? 1 : -1;
    return [...stocks].sort((left, right) => {
      let result = 0;
      switch (stockSort.field) {
        case 'quantity':
          result = left.quantity - right.quantity;
          break;
        case 'reserve':
          result = (left.reserve ?? 0) - (right.reserve ?? 0);
          break;
        case 'available':
          result = (left.available ?? left.quantity - (left.reserve ?? 0))
            - (right.available ?? right.quantity - (right.reserve ?? 0));
          break;
        case 'warehouse':
        default:
          result = left.warehouseName.localeCompare(right.warehouseName, 'ru');
      }
      return result === 0 ? left.warehouseId - right.warehouseId : result * factor;
    });
  }, [stocks, stockSort]);

  const movements = useMemo(() => {
    const items = movementsQuery.data?.items ?? [];
    const factor = movementSort.order === 'asc' ? 1 : -1;
    return [...items].sort((left, right) => {
      let result = 0;
      switch (movementSort.field) {
        case 'type':
          result = (MOVEMENT_TYPE_LABELS[left.type] ?? left.type).localeCompare(
            MOVEMENT_TYPE_LABELS[right.type] ?? right.type,
            'ru',
          );
          break;
        case 'warehouse':
          result = left.warehouseName.localeCompare(right.warehouseName, 'ru');
          break;
        case 'quantity':
          result = (left.signedQuantity ?? left.quantity) - (right.signedQuantity ?? right.quantity);
          break;
        case 'amount':
          result = (left.totalCost ?? 0) - (right.totalCost ?? 0);
          break;
        case 'date':
        default:
          result = left.date.localeCompare(right.date) || left.id - right.id;
      }
      return result === 0 ? left.id - right.id : result * factor;
    });
  }, [movementsQuery.data, movementSort]);

  const activeFilterCount =
    (warehouseFilter !== 'all' ? 1 : 0) +
    (typeFilter !== 'all' ? 1 : 0) +
    (fromDate || toDate ? 1 : 0);

  const rangeValue: RangeValue<DateTime> | null = useMemo(() => {
    const start = fromDate ? fromApiDate(fromDate) : null;
    const end = toDate ? fromApiDate(toDate) : null;
    return start && end ? { start, end } : null;
  }, [fromDate, toDate]);

  const scrollToSection = (id: string) => {
    document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  };

  const toggleStockSort = (field: string) => {
    setStockSort((current) =>
      current.field === field
        ? { field, order: current.order === 'asc' ? 'desc' : 'asc' }
        : { field, order: 'asc' },
    );
  };

  const toggleMovementSort = (field: string) => {
    setMovementSort((current) =>
      current.field === field
        ? { field, order: current.order === 'asc' ? 'desc' : 'asc' }
        : { field, order: 'desc' },
    );
  };

  const resetMovementFilters = () => {
    setWarehouseFilter('all');
    setTypeFilter('all');
    setPeriodPreset('all');
    setFromDate('');
    setToDate('');
    setMovementPage(1);
  };

  const applyPreset = (preset: Exclude<PeriodPreset, 'all' | 'custom'>) => {
    const range = buildPeriodRange(preset);
    setPeriodPreset(preset);
    setFromDate(range.from);
    setToDate(range.to);
    setMovementPage(1);
  };

  const updateRange = (next: RangeValue<DateTime> | null) => {
    if (!next) {
      setPeriodPreset('all');
      setFromDate('');
      setToDate('');
      setMovementPage(1);
      return;
    }
    setPeriodPreset('custom');
    setFromDate(toApiDate(next.start));
    setToDate(toApiDate(next.end));
    setMovementPage(1);
  };

  const stockColumns: TableColumnConfig<StockBalance>[] = [
    {
      id: 'warehouse',
      name: () => (<SortableHeader
          label="Склад"
          field="warehouse"
          sort={stockSort.field}
          order={stockSort.order}
          onSort={toggleStockSort}
        />
      ),
      template: (stock) => stock.warehouseName,
    },
    {
      id: 'quantity',
      name: () => (<SortableHeader
          label="Всего"
          field="quantity"
          sort={stockSort.field}
          order={stockSort.order}
          onSort={toggleStockSort}
          align="end"
        />
      ),
      align: 'end',
      template: (stock) => <NumberCell value={String(stock.quantity)} />,
    },
    {
      id: 'available',
      name: () => (<SortableHeader
          label="Доступно"
          field="available"
          sort={stockSort.field}
          order={stockSort.order}
          onSort={toggleStockSort}
          align="end"
        />
      ),
      align: 'end',
      template: (stock) => (
        <NumberCell value={String(stock.available ?? stock.quantity - (stock.reserve ?? 0))} />
      ),
    },
    {
      id: 'reserve',
      name: () => (<SortableHeader
          label="В резерве"
          field="reserve"
          sort={stockSort.field}
          order={stockSort.order}
          onSort={toggleStockSort}
          align="end"
        />
      ),
      align: 'end',
      template: (stock) => <NumberCell value={String(stock.reserve ?? 0)} />,
    },
    {
      id: 'unit',
      name: 'Единица',
      template: () => product?.unit ?? '—',
    },
    {
      id: 'stockActions',
      name: '',
      align: 'end',
      template: (stock) => (
        <Button
          type="button"
          view="flat"
          size="s"
          onClick={() => {
            setWarehouseFilter(String(stock.warehouseId));
            setMovementPage(1);
            scrollToSection('product-movements');
          }}
          qa={`product-stock-history-${stock.warehouseId}`}
        >
          История
        </Button>
      ),
    },
  ];

  const movementColumns: TableColumnConfig<StockMovement>[] = [
    {
      id: 'date',
      name: () => (<SortableHeader
          label="Дата"
          field="date"
          sort={movementSort.field}
          order={movementSort.order}
          onSort={toggleMovementSort}
        />
      ),
      template: (movement) => formatDateRu(movement.date),
    },
    {
      id: 'type',
      name: () => (<SortableHeader
          label="Тип"
          field="type"
          sort={movementSort.field}
          order={movementSort.order}
          onSort={toggleMovementSort}
        />
      ),
      template: (movement) => (
        <StatusLabel theme={MOVEMENT_TYPE_THEMES[movement.type] ?? 'info'}>
          {MOVEMENT_TYPE_LABELS[movement.type] ?? movement.type}
        </StatusLabel>
      ),
    },
    {
      id: 'warehouse',
      name: () => (<SortableHeader
          label="Склад"
          field="warehouse"
          sort={movementSort.field}
          order={movementSort.order}
          onSort={toggleMovementSort}
        />
      ),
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
      name: () => (<SortableHeader
          label="Количество"
          field="quantity"
          sort={movementSort.field}
          order={movementSort.order}
          onSort={toggleMovementSort}
          align="end"
        />
      ),
      align: 'end',
      template: (movement) => {
        const value = movement.signedQuantity ?? movement.quantity;
        return <NumberCell value={`${value > 0 ? '+' : ''}${value}`} />;
      },
    },
    {
      id: 'amount',
      name: () => (<SortableHeader
          label="Сумма"
          field="amount"
          sort={movementSort.field}
          order={movementSort.order}
          onSort={toggleMovementSort}
          align="end"
        />
      ),
      align: 'end',
      template: (movement) => <NumberCell value={formatKopecks(movement.totalCost ?? 0)} />,
    },
    {
      id: 'document',
      name: 'Документ / основание',
      template: (movement) =>
        movement.documentNumber || movement.comment ? (
          <span className={styles.movementNote}>
            {movement.documentNumber ? <strong>{movement.documentNumber}</strong> : null}
            {movement.comment ? <span>{movement.comment}</span> : null}
          </span>
        ) : (
          <Text color="secondary">Не указано</Text>
        ),
    },
  ];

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
          icon={<Box width={40} height={40} aria-hidden />}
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

  const hasMovements = (movementsQuery.data?.total ?? 0) > 0;
  const activeWarehouses = (warehousesQuery.data ?? []).filter((warehouse) => warehouse.isActive !== false);
  const defaultMovementWarehouseId =
    stocks.length === 1
      ? stocks[0]?.warehouseId ?? null
      : activeWarehouses.length === 1
        ? activeWarehouses[0].id
        : null;

  const warehouseOptions: SelectOption[] = [
    { value: 'all', content: 'Все склады' },
    ...activeWarehouses.map((warehouse) => ({
      value: String(warehouse.id),
      content: warehouse.name,
    })),
  ];
  for (const stock of stocks) {
    if (!warehouseOptions.some((option) => option.value === String(stock.warehouseId))) {
      warehouseOptions.push({
        value: String(stock.warehouseId),
        content: stock.warehouseName,
      });
    }
  }

  const editButton = (
    <Button
      type="button"
      view="action"
      onClick={() => setEditOpen(true)}
      disabled={!canUpdate}
      qa="product-detail-edit"
    >
      <Button.Icon>
        <Pencil width={16} height={16} aria-hidden />
      </Button.Icon>
      Редактировать
    </Button>
  );

  const deleteItems: DropdownMenuItem[] = [
    {
      text: 'Удалить',
      iconStart: <TrashBin />,
      theme: 'danger',
      action: () => setDeleteOpen(true),
      disabled: !canDelete,
    },
  ];

  const deleteMenu = (
    <DropdownMenu
      items={deleteItems}
      switcher={
        <Button
          type="button"
          view="flat"
          size="m"
          disabled={!canDelete}
          aria-label="Действия с товаром"
          qa="product-detail-actions"
        >
          <Button.Icon>
            <EllipsisVertical width={16} height={16} aria-hidden />
          </Button.Icon>
        </Button>
      }
    />
  );

  const renderCreateMovementButton = (label = 'Создать движение', qa = 'product-create-movement') => (
    <Button
      type="button"
      view="outlined"
      disabled={!canCreateMovement}
      onClick={() => setMovementOpen(true)}
      qa={qa}
    >
      {label}
    </Button>
  );

  return (
    <div className={styles.page} data-qa="product-detail-page">
      <header className={styles.header}>
        <nav className={styles.breadcrumbs} aria-label="Хлебные крошки" data-qa="product-breadcrumbs">
          <a href="#/products" className={styles.breadcrumbLink}>
            Товары
          </a>
          <span className={styles.breadcrumbSeparator} aria-hidden>
            /
          </span>
          <span className={styles.breadcrumbCurrent} aria-current="page">
            {product.name}
          </span>
        </nav>

        <div className={styles.headerMain}>
          <div className={styles.headerText}>
            <div className={styles.titleRow}>
              <h1 className={styles.title}>{product.name}</h1>
              <Label
                theme={product.isActive ? 'success' : 'unknown'}
                size="m"
                className={styles.statusBadge}
                data-qa="product-status-badge"
              >
                {product.isActive ? 'Активен' : 'Архив'}
              </Label>
            </div>
            <div className={styles.skuRow}>
              <span className={styles.sku}>Артикул: {product.sku}</span>
              <CopyButton text={product.sku} label="Скопировать артикул" qa="product-copy-sku" />
            </div>
          </div>

          <div className={styles.actions}>
            {canUpdate ? (
              editButton
            ) : (
              <Tooltip content="Недостаточно прав для редактирования товара" disablePortal>
                <span className={styles.disabledWrap}>{editButton}</span>
              </Tooltip>
            )}
            {canDelete ? (
              deleteMenu
            ) : (
              <Tooltip content="Недостаточно прав для удаления товара" disablePortal>
                <span className={styles.disabledWrap}>{deleteMenu}</span>
              </Tooltip>
            )}
          </div>
        </div>
      </header>

      <section className={styles.kpiGrid} aria-label="Сводка показателей" data-qa="product-kpi-grid">
        <KpiCard label="Всего на складах" value={String(totalQuantity)} unit={product.unit} />
        <KpiCard label="Доступно" value={String(totalAvailable)} unit={product.unit} />
        <KpiCard label="В резерве" value={String(totalReserve)} unit={product.unit} />
        <KpiCard label="Себестоимость" value={formatKopecks(product.costPrice)} />
        <KpiCard label="Цена продажи" value={formatKopecks(product.salePrice)} />
        <KpiCard
          label="НДС"
          value={product.vatRate === null ? 'Не указано' : `${product.vatRate}%`}
          empty={product.vatRate === null}
        />
        <KpiCard label="Единица измерения" value={product.unit} />
      </section>

      <div className={styles.sectionNavWrap}>
        <nav className={styles.sectionNav} aria-label="Разделы карточки товара">
          <button type="button" onClick={() => scrollToSection('product-identification')}>
            Идентификация
          </button>
          <button type="button" onClick={() => scrollToSection('product-units')}>
            Единицы и остатки
          </button>
          <button type="button" onClick={() => scrollToSection('product-pricing')}>
            Цены и налоги
          </button>
          <button type="button" onClick={() => scrollToSection('product-description')}>
            Описание
          </button>
          <button type="button" onClick={() => scrollToSection('product-stock')}>
            Остатки по складам
          </button>
          <button type="button" onClick={() => scrollToSection('product-movements')}>
            История движений
          </button>
        </nav>
      </div>

      <div className={styles.infoSectionsGrid} data-qa="product-info-sections">
        <section
          id="product-identification"
          className={styles.infoSection}
          aria-labelledby="product-identification-title"
        >
          <ContentCard>
            <h2 id="product-identification-title" className={styles.sectionTitle}>
              Идентификация
            </h2>
            <dl className={styles.infoList}>
              <InfoField
                label="Артикул"
                value={product.sku}
                copyText={product.sku}
                qa="product-field-sku"
              />
              <InfoField
                label="Код"
                value={product.code ?? ''}
                copyText={product.code ?? undefined}
                onFill={canUpdate ? () => setEditOpen(true) : undefined}
                qa="product-field-code"
              />
              <InfoField
                label="Артикул поставщика"
                value={product.article ?? ''}
                onFill={canUpdate ? () => setEditOpen(true) : undefined}
                qa="product-field-article"
              />
              <InfoField
                label="Тип маркировки"
                value={product.trackingType ?? ''}
                onFill={canUpdate ? () => setEditOpen(true) : undefined}
                qa="product-field-tracking"
              />
            </dl>
          </ContentCard>
        </section>

        <section id="product-units" className={styles.infoSection} aria-labelledby="product-units-title">
          <ContentCard>
            <h2 id="product-units-title" className={styles.sectionTitle}>
              Единицы и остатки
            </h2>
            <dl className={styles.infoList}>
              <InfoField label="Единица измерения" value={product.unit} qa="product-field-unit" />
              <InfoField
                label="Минимальный остаток"
                value={product.minStock === null || product.minStock === undefined ? '' : String(product.minStock)}
                onFill={canUpdate ? () => setEditOpen(true) : undefined}
                qa="product-field-min-stock"
              />
            </dl>
          </ContentCard>
        </section>

        <section id="product-pricing" className={styles.infoSection} aria-labelledby="product-pricing-title">
          <ContentCard>
            <h2 id="product-pricing-title" className={styles.sectionTitle}>
              Цены и налоги
            </h2>
            <dl className={styles.infoList}>
              <InfoField
                label="Себестоимость"
                value={formatKopecks(product.costPrice)}
                qa="product-field-cost"
              />
              <InfoField
                label="Цена продажи"
                value={formatKopecks(product.salePrice)}
                qa="product-field-sale"
              />
              <InfoField
                label="НДС"
                value={product.vatRate === null ? '' : `${product.vatRate}%`}
                onFill={canUpdate ? () => setEditOpen(true) : undefined}
                qa="product-field-vat"
              />
            </dl>
          </ContentCard>
        </section>

        <section
          id="product-description"
          className={styles.infoSection}
          aria-labelledby="product-description-title"
        >
          <ContentCard>
            <h2 id="product-description-title" className={styles.sectionTitle}>
              Описание
            </h2>
            <dl className={styles.infoList}>
              <InfoField
                label="Описание товара"
                value={product.description ?? ''}
                onFill={canUpdate ? () => setEditOpen(true) : undefined}
                qa="product-field-description"
              />
            </dl>
          </ContentCard>
        </section>
      </div>

      <section id="product-stock" className={styles.sectionCard} aria-labelledby="product-stock-title">
        <ContentCard>
          <div className={styles.sectionHeader}>
            <div>
              <h2 id="product-stock-title" className={styles.sectionTitle}>
                Остатки по складам
              </h2>
              <p className={styles.sectionSubtitle}>
                Распределение количества товара по складам
              </p>
            </div>
            <Button
              type="button"
              view="flat"
              onClick={() => scrollToSection('product-movements')}
              qa="product-goto-movements"
            >
              История движений
            </Button>
          </div>

          {stockQuery.isLoading ? (
            <TableSkeleton rows={3} columns={5} label="Загрузка остатков" />
          ) : stockQuery.isError ? (
            <ErrorState
              message="Не удалось загрузить остатки"
              onRetry={() => void stockQuery.refetch()}
            />
          ) : stocks.length === 0 ? (
            <EmptyPanel
              icon={<Box width={36} height={36} aria-hidden />}
              title="Остатков пока нет"
              description="Оприходуйте товар или создайте движение, чтобы увидеть остатки на складах."
              qa="product-stock-empty"
              actions={
                <>
                  {canCreateMovement ? (
                    renderCreateMovementButton('Оприходовать товар', 'product-receive-stock')
                  ) : (
                    <Tooltip content="Недостаточно прав для создания движения" disablePortal>
                      <span className={styles.disabledWrap}>
                        {renderCreateMovementButton('Оприходовать товар', 'product-receive-stock')}
                      </span>
                    </Tooltip>
                  )}
                  <Button
                    type="button"
                    view="flat"
                    onClick={() => scrollToSection('product-movements')}
                  >
                    История движений
                  </Button>
                </>
              }
            />
          ) : (
            <>
              <div className={styles.tableWrap}>
                <Table
                  columns={stockColumns}
                  data={sortedStocks}
                  getRowId={(stock) => String(stock.warehouseId)}
                  width="max"
                  qa="product-stock-table"
                  aria-label="Остатки по складам"
                />
              </div>
              <div className={styles.stockTotalRow} role="row" data-qa="product-stock-total">
                <span>Итого</span>
                <span>{totalQuantity}</span>
                <span>{totalAvailable}</span>
                <span>{totalReserve}</span>
                <span>{product.unit}</span>
                <span />
              </div>
            </>
          )}
        </ContentCard>
      </section>

      <section id="product-movements" className={styles.sectionCard} aria-labelledby="product-movements-title">
        <ContentCard>
          <div className={styles.sectionHeader}>
            <div>
              <h2 id="product-movements-title" className={styles.sectionTitle}>
                История движений
              </h2>
              <p className={styles.sectionSubtitle}>
                Все складские операции по товару
              </p>
            </div>
          </div>

          <div className={styles.filtersPanel} data-qa="product-movements-filters">
            <div className={styles.filterField}>
              <Select
                label="Склад"
                value={[warehouseFilter]}
                options={warehouseOptions}
                onUpdate={(values) => {
                  setWarehouseFilter(values[0] ?? 'all');
                  setMovementPage(1);
                }}
                width="max"
                qa="product-movements-warehouse"
              />
            </div>
            <div className={styles.filterField}>
              <Select
                label="Тип движения"
                value={[typeFilter]}
                options={MOVEMENT_TYPE_OPTIONS}
                onUpdate={(values) => {
                  setTypeFilter(values[0] ?? 'all');
                  setMovementPage(1);
                }}
                width="max"
                qa="product-movements-type"
              />
            </div>
            <div className={styles.periodField}>
              <span className={styles.filterLabel}>Период</span>
              <div className={styles.presetRow} role="group" aria-label="Пресеты периода">
                {PERIOD_PRESETS.map((preset) => (
                  <Button
                    key={preset.value}
                    type="button"
                    size="s"
                    view={periodPreset === preset.value ? 'normal' : 'flat'}
                    aria-pressed={periodPreset === preset.value}
                    onClick={() => applyPreset(preset.value as Exclude<PeriodPreset, 'all' | 'custom'>)}
                    qa={`product-movements-preset-${preset.value}`}
                  >
                    {preset.label}
                  </Button>
                ))}
              </div>
              <div data-qa="product-movements-range">
                <RangeDatePicker
                  label="Период"
                  format="DD.MM.YYYY"
                  value={rangeValue}
                  onUpdate={updateRange}
                  size="m"
                  aria-label="Период истории движений"
                />
              </div>
            </div>
            <div className={styles.filterFooter}>
              <span className={styles.filterCount} role="status" aria-live="polite">
                {activeFilterCount > 0
                  ? `Активных фильтров: ${activeFilterCount}`
                  : 'Фильтры не заданы'}
              </span>
              <Button
                type="button"
                view="outlined"
                disabled={activeFilterCount === 0}
                onClick={resetMovementFilters}
                qa="product-movements-reset"
              >
                Сбросить фильтры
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
          ) : movements.length === 0 ? (
            <EmptyPanel
              icon={<Clock width={36} height={36} aria-hidden />}
              title="Движений пока нет"
              description="Создайте движение товара или измените фильтры."
              qa="product-movements-empty"
              actions={
                <>
                  {canCreateMovement ? (
                    renderCreateMovementButton()
                  ) : (
                    <Tooltip content="Недостаточно прав для создания движения" disablePortal>
                      <span className={styles.disabledWrap}>{renderCreateMovementButton()}</span>
                    </Tooltip>
                  )}
                  {activeFilterCount > 0 ? (
                    <Button type="button" view="flat" onClick={resetMovementFilters}>
                      Сбросить фильтры
                    </Button>
                  ) : null}
                </>
              }
            />
          ) : (
            <>
              <div className={styles.tableWrap}>
                <Table
                  columns={movementColumns}
                  data={movements}
                  getRowId={(movement) => String(movement.id)}
                  width="max"
                  qa="product-movements-table"
                  aria-label="История движений товара"
                />
              </div>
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
      </section>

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

      <StockMovementFormModal
        open={movementOpen}
        defaultProductId={product.id}
        defaultWarehouseId={defaultMovementWarehouseId}
        onClose={() => setMovementOpen(false)}
      />

      <ConfirmDialog
        open={deleteOpen}
        title="Удалить товар?"
        message={
          <>
            Товар <b>{product.name}</b> будет удалён без возможности восстановления.
            {hasMovements
              ? ' По товару уже есть складские движения — удаление будет отклонено (409), история сохранится.'
              : ' Складская история по товару отсутствует.'}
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
