'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState, type ReactNode } from 'react';
import { Button, DropdownMenu, Select, Table, Text, Tooltip } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { AppTabs as Tabs } from '@/finik/shared/ui/app-tabs';
import type { AppTabItem as TabsItemProps } from '@/finik/shared/ui/app-tabs';
import { DatePicker } from '@gravity-ui/date-components';
import { EllipsisVertical, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import type {
  InventoryValuationItem,
  StockBalance,
  StockMovement,
  StockTurnoverItem,
} from '../../entities/inventory';
import {
  useAllWarehousesQuery,
  useDeleteStockMovementMutation,
  useInventoryTurnoverQuery,
  useInventoryValuationQuery,
  useRecalculateValuationMutation,
  useStockBalancesQuery,
  useStockMovementsQuery,
} from '../../features/inventory/api/inventory-api';
import { StockMovementFormModal } from '../../features/inventory/ui/stock-movement-form-modal';
import { formatDateRu, fromApiDate, toApiDate, today, UI_DATE_FORMAT } from '../../shared/lib/date';
import { isInteractiveRowClick } from '../../shared/lib/table';
import { formatKopecks } from '../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { nextSortOrder, useHashFilters, type SortOrder } from '../../shared/lib/use-hash-filters';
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
  ResponsiveFilters,
  SortableHeader,
  StatusLabel,
  TableSkeleton,
  TwoLineCell,
} from '../../shared/ui/data-table';
import tableStyles from '../../shared/ui/data-table.module.css';
import styles from './stock-page.module.css';

type StockTab = 'movements' | 'balances' | 'valuation' | 'turnover';
type TypeFilter = 'all' | 'in' | 'out' | 'adjustment';

interface StockFilters {
  tab: StockTab;
  warehouse: string;
  type: TypeFilter;
  asOf: string;
  from: string;
  sort: string;
  order: SortOrder;
  page: number;
  perPage: number;
}

const DEFAULT_TAB: StockTab = 'movements';
const DEFAULT_SORT: Record<StockTab, string> = {
  movements: 'date',
  balances: 'name',
  valuation: 'totalValue',
  turnover: 'name',
};
const DEFAULT_ORDER: Record<StockTab, SortOrder> = {
  movements: 'desc',
  balances: 'asc',
  valuation: 'desc',
  turnover: 'asc',
};
const SORT_FIELDS: Record<StockTab, string[]> = {
  movements: ['date', 'type', 'name', 'quantity', 'totalCost'],
  balances: ['name', 'warehouse', 'quantity', 'averageUnitCost', 'totalValue'],
  valuation: ['name', 'warehouse', 'quantity', 'averageUnitCost', 'totalValue'],
  turnover: ['name', 'warehouse', 'incomingQuantity', 'outgoingQuantity', 'closingQuantity'],
};

const DEFAULT_FILTERS: StockFilters = {
  tab: DEFAULT_TAB,
  warehouse: 'all',
  type: 'all',
  asOf: today(),
  from: '',
  sort: DEFAULT_SORT[DEFAULT_TAB],
  order: DEFAULT_ORDER[DEFAULT_TAB],
  page: 1,
  perPage: 20,
};

const TAB_ITEMS: TabsItemProps[] = [
  { id: 'movements', title: 'Движения' },
  { id: 'balances', title: 'Остатки' },
  { id: 'valuation', title: 'Оценка запасов' },
  { id: 'turnover', title: 'Обороты' },
];

const TYPE_LABELS: Record<string, string> = {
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

const TYPE_THEMES: Record<string, 'success' | 'warning' | 'info'> = {
  in: 'success',
  out: 'warning',
  adjustment: 'info',
  supply: 'success',
  demand: 'warning',
  move: 'info',
  loss: 'warning',
  enter: 'success',
  inventory: 'info',
  purchase_return: 'warning',
  sales_return: 'success',
};

function parseFilters(params: URLSearchParams): StockFilters {
  const tabRaw = params.get('tab');
  const tab: StockTab =
    tabRaw === 'balances' || tabRaw === 'valuation' || tabRaw === 'turnover' ? tabRaw : DEFAULT_TAB;
  const typeRaw = params.get('type');
  const sortRaw = params.get('sort') ?? DEFAULT_SORT[tab];
  const sort = SORT_FIELDS[tab].includes(sortRaw) ? sortRaw : DEFAULT_SORT[tab];
  const pageRaw = Number(params.get('page'));
  const perPageRaw = Number(params.get('perPage'));
  const asOfRaw = params.get('asOf') ?? '';
  return {
    tab,
    warehouse: params.get('warehouse') ?? 'all',
    type: typeRaw === 'in' || typeRaw === 'out' || typeRaw === 'adjustment' ? typeRaw : 'all',
    asOf: /^\d{4}-\d{2}-\d{2}$/.test(asOfRaw) ? asOfRaw : today(),
    from: /^\d{4}-\d{2}-\d{2}$/.test(params.get('from') ?? '') ? (params.get('from') ?? '') : '',
    sort,
    order:
      params.get('order') === 'asc'
        ? 'asc'
        : params.get('order') === 'desc'
          ? 'desc'
          : DEFAULT_ORDER[tab],
    page: Number.isFinite(pageRaw) && pageRaw > 0 ? Math.floor(pageRaw) : 1,
    perPage: [20, 50, 100, 200].includes(perPageRaw) ? perPageRaw : DEFAULT_FILTERS.perPage,
  };
}

function formatQuantity(value: number): string {
  return new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 3 }).format(value);
}

function formatSignedQuantity(value: number): string {
  const formatted = formatQuantity(value);
  return value > 0 ? `+${formatted}` : formatted;
}

function compareText(a: string, b: string): number {
  return a.localeCompare(b, 'ru');
}

function sortMovements(items: StockMovement[], sort: string, order: SortOrder): StockMovement[] {
  const factor = order === 'asc' ? 1 : -1;
  return [...items].sort((a, b) => {
    let result = 0;
    switch (sort) {
      case 'type':
        result = compareText(TYPE_LABELS[a.type] ?? a.type, TYPE_LABELS[b.type] ?? b.type);
        break;
      case 'name':
        result = compareText(a.productName, b.productName);
        break;
      case 'quantity':
        result = a.quantity - b.quantity;
        break;
      case 'totalCost':
        result = a.totalCost - b.totalCost;
        break;
      default:
        result = a.date.localeCompare(b.date);
    }
    return result === 0 ? b.id - a.id : result * factor;
  });
}

function sortBalances(items: StockBalance[], sort: string, order: SortOrder): StockBalance[] {
  const factor = order === 'asc' ? 1 : -1;
  return [...items].sort((a, b) => {
    let result = 0;
    switch (sort) {
      case 'warehouse':
        result = compareText(a.warehouseName, b.warehouseName);
        break;
      case 'quantity':
        result = a.quantity - b.quantity;
        break;
      case 'averageUnitCost':
        result = a.averageUnitCost - b.averageUnitCost;
        break;
      case 'totalValue':
        result = a.totalValue - b.totalValue;
        break;
      default:
        result = compareText(a.productName, b.productName);
    }
    return result === 0 ? a.productId - b.productId : result * factor;
  });
}

function sortTurnover(
  items: StockTurnoverItem[],
  sort: string,
  order: SortOrder,
): StockTurnoverItem[] {
  const factor = order === 'asc' ? 1 : -1;
  return [...items].sort((a, b) => {
    let result = 0;
    switch (sort) {
      case 'warehouse':
        result = compareText(a.warehouseName, b.warehouseName);
        break;
      case 'incomingQuantity':
        result = a.incomingQuantity - b.incomingQuantity;
        break;
      case 'outgoingQuantity':
        result = a.outgoingQuantity - b.outgoingQuantity;
        break;
      case 'closingQuantity':
        result = a.closingQuantity - b.closingQuantity;
        break;
      default:
        result = compareText(a.productName, b.productName);
    }
    return result === 0 ? a.productId - b.productId : result * factor;
  });
}

function sortValuation(
  items: InventoryValuationItem[],
  sort: string,
  order: SortOrder,
): InventoryValuationItem[] {
  const factor = order === 'asc' ? 1 : -1;
  return [...items].sort((a, b) => {
    let result = 0;
    switch (sort) {
      case 'warehouse':
        result = compareText(a.warehouseName ?? '', b.warehouseName ?? '');
        break;
      case 'quantity':
        result = a.quantity - b.quantity;
        break;
      case 'averageUnitCost':
        result = a.averageUnitCost - b.averageUnitCost;
        break;
      case 'totalValue':
        result = a.totalValue - b.totalValue;
        break;
      default:
        result = compareText(a.name, b.name);
    }
    return result === 0 ? a.productId - b.productId : result * factor;
  });
}

function clientPage<T>(items: T[], page: number, perPage: number) {
  const total = items.length;
  const pages = Math.max(1, Math.ceil(total / perPage));
  const currentPage = Math.min(Math.max(1, page), pages);
  const start = (currentPage - 1) * perPage;
  return {
    items: items.slice(start, start + perPage),
    total,
    page: currentPage,
    perPage,
    pages,
  };
}

export function StockPage() {
  const [filters, update] = useHashFilters(DEFAULT_FILTERS, parseFilters);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<StockMovement | null>(null);
  const [deleting, setDeleting] = useState<StockMovement | null>(null);
  const [recalcPlan, setRecalcPlan] = useState<{
    affectedPositions: number;
    affectedMovements: number;
  } | null>(null);
  const canRecalc = usePermission(PERMISSIONS.inventoryMovementCreate);
  const canReceive = usePermission(PERMISSIONS.inventoryMovementCreate);

  const warehousesQuery = useAllWarehousesQuery(true);
  const warehouseId = filters.warehouse === 'all' ? null : Number(filters.warehouse);
  const movementsQuery = useStockMovementsQuery(
    {
      warehouseId,
      type: filters.type === 'all' ? undefined : filters.type,
    },
    filters.page,
    filters.perPage,
  );
  const balancesQuery = useStockBalancesQuery(
    warehouseId,
    filters.asOf,
    filters.tab === 'balances',
  );
  const valuationQuery = useInventoryValuationQuery(
    filters.asOf,
    warehouseId,
    filters.tab === 'valuation',
  );
  const turnoverQuery = useInventoryTurnoverQuery(
    {
      warehouseId,
      from: filters.from || undefined,
      to: filters.asOf || undefined,
    },
    filters.tab === 'turnover',
  );
  const deleteMutation = useDeleteStockMovementMutation();
  const recalcMutation = useRecalculateValuationMutation();

  const warehouseOptions = [
    { value: 'all', content: 'Все склады' },
    ...(warehousesQuery.data ?? []).map((warehouse) => ({
      value: String(warehouse.id),
      content: warehouse.name,
    })),
  ];

  const switchTab = (tab: StockTab) => {
    update({
      tab,
      sort: DEFAULT_SORT[tab],
      order: DEFAULT_ORDER[tab],
      page: 1,
    });
  };

  const changeSort = (field: string) => {
    const next = nextSortOrder(
      filters.sort,
      filters.order,
      field,
      filters.sort === field ? DEFAULT_ORDER[filters.tab] : 'asc',
    );
    update({ ...next, page: 1 });
  };

  const resetFilters = () => {
    update({
      warehouse: 'all',
      type: 'all',
      asOf: today(),
      from: '',
      sort: DEFAULT_SORT[filters.tab],
      order: DEFAULT_ORDER[filters.tab],
      page: 1,
    });
  };

  const activeFilterCount =
    (filters.warehouse !== 'all' ? 1 : 0) +
    (filters.tab === 'movements' && filters.type !== 'all' ? 1 : 0) +
    (filters.tab !== 'movements' && filters.asOf !== today() ? 1 : 0);

  const sortedMovements = useMemo(
    () => sortMovements(movementsQuery.data?.items ?? [], filters.sort, filters.order),
    [movementsQuery.data?.items, filters.sort, filters.order],
  );
  const sortedBalances = useMemo(
    () => sortBalances(balancesQuery.data ?? [], filters.sort, filters.order),
    [balancesQuery.data, filters.sort, filters.order],
  );
  const sortedValuation = useMemo(
    () => sortValuation(valuationQuery.data?.items ?? [], filters.sort, filters.order),
    [valuationQuery.data?.items, filters.sort, filters.order],
  );
  const sortedTurnover = useMemo(
    () => sortTurnover(turnoverQuery.data ?? [], filters.sort, filters.order),
    [turnoverQuery.data, filters.sort, filters.order],
  );
  const turnoverPage = useMemo(
    () => clientPage(sortedTurnover, filters.page, filters.perPage),
    [sortedTurnover, filters.page, filters.perPage],
  );
  const balancePage = useMemo(
    () => clientPage(sortedBalances, filters.page, filters.perPage),
    [sortedBalances, filters.page, filters.perPage],
  );
  const valuationPage = useMemo(
    () => clientPage(sortedValuation, filters.page, filters.perPage),
    [sortedValuation, filters.page, filters.perPage],
  );

  const startRecalc = async () => {
    try {
      const plan = await recalcMutation.mutateAsync({ warehouseId: warehouseId ?? null, dryRun: true });
      if (plan.affectedPositions === 0) {
        notifySuccess('Пересчёт не требуется', 'Стоимость остатков уже соответствует себестоимости товаров.');
        return;
      }
      setRecalcPlan({
        affectedPositions: plan.affectedPositions,
        affectedMovements: plan.affectedMovements,
      });
    } catch (error) {
      notifyError(
        'Не удалось рассчитать пересчёт',
        error instanceof Error ? error.message : undefined,
      );
    }
  };

  const applyRecalc = async () => {
    try {
      const result = await recalcMutation.mutateAsync({ warehouseId: warehouseId ?? null, dryRun: false });
      notifySuccess(
        'Стоимость остатков пересчитана',
        `Обновлено позиций: ${result.updatedPositions}, движений: ${result.updatedMovements}`,
      );
      setRecalcPlan(null);
    } catch (error) {
      notifyError('Не удалось пересчитать стоимость', error instanceof Error ? error.message : undefined);
    }
  };

  const deleteMovement = async () => {
    if (!deleting) return;
    try {
      await deleteMutation.mutateAsync(deleting.id);
      notifySuccess('Движение удалено', `${deleting.productName} · ${deleting.warehouseName}`);
      setDeleting(null);
    } catch {
      notifyError(
        'Не удалось удалить движение',
        'Не удалось выполнить операцию. Повторите попытку.',
      );
    }
  };

  const movementActions = (movement: StockMovement): DropdownMenuItem[] => [
    {
      text: 'Изменить',
      iconStart: <Pencil />,
      action: () => setEditing(movement),
    },
    {
      text: 'Удалить',
      iconStart: <TrashBin />,
      theme: 'danger',
      action: () => setDeleting(movement),
    },
  ];

  const actionSwitcher = (label: string) => (
    <Button view="flat" size="s" aria-label={label}>
      <Button.Icon>
        <EllipsisVertical width={16} height={16} aria-hidden />
      </Button.Icon>
    </Button>
  );

  const movementColumns: TableColumnConfig<StockMovement>[] = [
    {
      id: 'date',
      name: () => (
        <SortableHeader label="Дата" field="date" sort={filters.sort} order={filters.order} onSort={changeSort} />
      ),
      width: '12%',
      template: (movement) => formatDateRu(movement.date),
    },
    {
      id: 'type',
      name: () => (
        <SortableHeader label="Тип" field="type" sort={filters.sort} order={filters.order} onSort={changeSort} />
      ),
      width: '14%',
      template: (movement) => (
        <StatusLabel theme={TYPE_THEMES[movement.type] ?? 'info'}>
          {TYPE_LABELS[movement.type] ?? movement.type}
        </StatusLabel>
      ),
    },
    {
      id: 'name',
      name: () => (
        <SortableHeader label="Товар" field="name" sort={filters.sort} order={filters.order} onSort={changeSort} />
      ),
      width: '32%',
      template: (movement) => (
        <TwoLineCell
          primary={movement.productName}
          secondary={`${movement.productSku} · ${movement.warehouseName}`}
        />
      ),
    },
    {
      id: 'quantity',
      name: () => (
        <SortableHeader label="Количество" field="quantity" sort={filters.sort} order={filters.order} onSort={changeSort} align="end" />
      ),
      align: 'end',
      width: '16%',
      template: (movement) => (
        <NumberCell
          value={formatSignedQuantity(movement.signedQuantity)}
          unit={movement.unit}
          tone={movement.signedQuantity < 0 ? 'danger' : 'default'}
        />
      ),
    },
    {
      id: 'totalCost',
      name: () => (
        <SortableHeader label="Сумма" field="totalCost" sort={filters.sort} order={filters.order} onSort={changeSort} align="end" />
      ),
      align: 'end',
      width: '16%',
      template: (movement) => (
        <NumberCell
          value={formatKopecks(movement.totalCost)}
          tone={movement.totalCost < 0 ? 'danger' : 'default'}
        />
      ),
    },
    {
      id: 'actions',
      name: '',
      width: 60,
      align: 'end',
      sticky: 'end',
      template: (movement) => (
        <DropdownMenu
          items={movementActions(movement)}
          size="s"
          switcher={actionSwitcher(`Действия с движением «${movement.productName}»`)}
        />
      ),
    },
  ];

  const methodologyHint = (method: string): string =>
    method === 'product_cost'
      ? 'Учётная себестоимость товара: остаток без приходов оценён как количество × себестоимость из карточки товара.'
      : 'Средневзвешенная по приходам: явная цена прихода сохраняется исторически, приходы без цены используют учётную себестоимость товара.';

  const missingCost = (productId: number, qaPrefix: string) => (
    <span className={styles.missingCost} data-qa={`${qaPrefix}-missing-cost-${productId}`}>
      <Text color="secondary" variant="body-2">
        Себестоимость не задана
      </Text>{' '}
      <a
        className={styles.fillLink}
        href={`#/products/${productId}`}
        data-qa={`${qaPrefix}-fill-cost-${productId}`}
      >
        Заполнить
      </a>
    </span>
  );

  const costCell = (value: Parameters<typeof formatKopecks>[0], method: string, available: boolean, productId: number, qaPrefix: string) =>
    available ? (
      <Tooltip content={methodologyHint(method)}>
        <span tabIndex={0} className={styles.costTooltip}>
          <NumberCell value={formatKopecks(value)} />
        </span>
      </Tooltip>
    ) : (
      missingCost(productId, qaPrefix)
    );

  const balanceColumns: TableColumnConfig<StockBalance>[] = [
    {
      id: 'name',
      name: () => (
        <SortableHeader label="Товар" field="name" sort={filters.sort} order={filters.order} onSort={changeSort} />
      ),
      width: '32%',
      template: (balance) => (
        <TwoLineCell
          primary={balance.productName}
          secondary={`${balance.productSku} · резерв ${balance.reserve ?? 0} · доступно ${balance.available ?? balance.quantity}`}
        />
      ),
    },
    {
      id: 'warehouse',
      name: () => (
        <SortableHeader label="Склад" field="warehouse" sort={filters.sort} order={filters.order} onSort={changeSort} />
      ),
      width: '18%',
      template: (balance) => balance.warehouseName,
    },
    {
      id: 'quantity',
      name: () => (
        <SortableHeader label="Остаток" field="quantity" sort={filters.sort} order={filters.order} onSort={changeSort} align="end" />
      ),
      align: 'end',
      width: '12%',
      template: (balance) => (
        <NumberCell
          value={formatQuantity(balance.quantity)}
          unit={balance.unit}
          tone={balance.quantity < 0 ? 'danger' : 'default'}
        />
      ),
    },
    {
      id: 'averageUnitCost',
      name: () => (
        <SortableHeader label="Себестоимость" field="averageUnitCost" sort={filters.sort} order={filters.order} onSort={changeSort} align="end" />
      ),
      align: 'end',
      width: '20%',
      template: (balance) =>
        costCell(
          balance.averageUnitCost,
          balance.valuationMethod,
          balance.valuationAvailable,
          balance.productId,
          'stock-balance',
        ),
    },
    {
      id: 'totalValue',
      name: () => (
        <SortableHeader label="Стоимость остатка" field="totalValue" sort={filters.sort} order={filters.order} onSort={changeSort} align="end" />
      ),
      align: 'end',
      width: '18%',
      template: (balance) =>
        balance.valuationAvailable ? (
          <NumberCell value={formatKopecks(balance.totalValue)} />
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
  ];

  const valuationColumns: TableColumnConfig<InventoryValuationItem>[] = [
    {
      id: 'name',
      name: () => (
        <SortableHeader label="Товар" field="name" sort={filters.sort} order={filters.order} onSort={changeSort} />
      ),
      width: '36%',
      template: (item) => (
        <TwoLineCell
          primary={item.name}
          secondary={`${item.sku}${item.warehouseName ? ` · ${item.warehouseName}` : ''}`}
        />
      ),
    },
    {
      id: 'quantity',
      name: () => (
        <SortableHeader label="Количество" field="quantity" sort={filters.sort} order={filters.order} onSort={changeSort} align="end" />
      ),
      align: 'end',
      width: '14%',
      template: (item) => <NumberCell value={formatQuantity(item.quantity)} unit={item.unit} />,
    },
    {
      id: 'averageUnitCost',
      name: () => (
        <SortableHeader label="Себестоимость" field="averageUnitCost" sort={filters.sort} order={filters.order} onSort={changeSort} align="end" />
      ),
      align: 'end',
      width: '25%',
      template: (item) =>
        costCell(
          item.averageUnitCost,
          item.valuationMethod,
          item.valuationAvailable,
          item.productId,
          'stock-valuation',
        ),
    },
    {
      id: 'totalValue',
      name: () => (
        <SortableHeader label="Стоимость остатка" field="totalValue" sort={filters.sort} order={filters.order} onSort={changeSort} align="end" />
      ),
      align: 'end',
      width: '25%',
      template: (item) =>
        item.valuationAvailable ? (
          <NumberCell value={formatKopecks(item.totalValue)} />
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
  ];

  const turnoverColumns: TableColumnConfig<StockTurnoverItem>[] = [
    {
      id: 'name',
      name: 'Товар',
      width: '32%',
      template: (item) => <TwoLineCell primary={item.productName} secondary={item.productSku} />,
    },
    { id: 'warehouse', name: 'Склад', width: '20%', template: (item) => item.warehouseName },
    {
      id: 'incomingQuantity',
      name: 'Приход',
      align: 'end',
      width: '12%',
      template: (item) => `${formatQuantity(item.incomingQuantity)} ${item.unit}`,
    },
    {
      id: 'outgoingQuantity',
      name: 'Расход',
      align: 'end',
      width: '12%',
      template: (item) => `${formatQuantity(item.outgoingQuantity)} ${item.unit}`,
    },
    {
      id: 'closingQuantity',
      name: 'Остаток на конец',
      align: 'end',
      width: '16%',
      template: (item) => `${formatQuantity(item.closingQuantity)} ${item.unit}`,
    },
  ];

  let content: ReactNode;

  if (filters.tab === 'movements') {
    if (movementsQuery.isLoading) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Движения товаров">
          <TableSkeleton rows={8} columns={6} label="Загрузка движений" />
        </ContentCard>
      );
    } else if (movementsQuery.isError) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Движения товаров">
          <ErrorState
            message="Не удалось загрузить движения. Проверьте соединение и повторите попытку."
            onRetry={() => void movementsQuery.refetch()}
          />
        </ContentCard>
      );
    } else if (sortedMovements.length === 0) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Движения товаров">
          <EmptyState
            title="Движений пока нет"
            description="Оприходуйте первый товар, чтобы увидеть движения"
            action={
              <Button view="action" onClick={() => setCreateOpen(true)}>
                Новое движение
              </Button>
            }
          />
        </ContentCard>
      );
    } else {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Движения товаров">
          <div className={tableStyles.tableOnly}>
            <Table
              columns={movementColumns}
              data={sortedMovements}
              getRowId={(movement) => String(movement.id)}
              width="max"
              qa="stock-movements-table"
              aria-label="Движения товаров"
              onRowClick={(movement, _index, event) => {
                if (!isInteractiveRowClick(event)) setEditing(movement);
              }}
            />
          </div>
          <DataCardList label="Движения товаров" busy={movementsQuery.isFetching}>
            {sortedMovements.map((movement) => (
              <DataCard
                key={movement.id}
                title={movement.productName}
                subtitle={`${movement.productSku} · ${movement.warehouseName}`}
                badge={
                  <StatusLabel theme={TYPE_THEMES[movement.type] ?? 'info'}>
                    {TYPE_LABELS[movement.type] ?? movement.type}
                  </StatusLabel>
                }
                actions={
                  <DropdownMenu
                    items={movementActions(movement)}
                    size="s"
                    switcher={actionSwitcher(`Действия с движением «${movement.productName}»`)}
                  />
                }
                ariaLabel={`Движение: ${movement.productName}, ${movement.date}`}
              >
                <DataCardRow label="Дата">{formatDateRu(movement.date)}</DataCardRow>
                <DataCardRow label="Количество">
                  <NumberCell
                    value={formatSignedQuantity(movement.signedQuantity)}
                    unit={movement.unit}
                    tone={movement.signedQuantity < 0 ? 'danger' : 'default'}
                  />
                </DataCardRow>
                <DataCardRow label="Сумма">{formatKopecks(movement.totalCost)}</DataCardRow>
              </DataCard>
            ))}
          </DataCardList>
          <DataPagination
            page={movementsQuery.data}
            onPageChange={(page, perPage) => update({ page, perPage })}
          />
        </ContentCard>
      );
    }
  } else if (filters.tab === 'balances') {
    if (balancesQuery.isLoading) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Складские остатки">
          <TableSkeleton rows={8} columns={5} label="Загрузка остатков" />
        </ContentCard>
      );
    } else if (balancesQuery.isError) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Складские остатки">
          <ErrorState
            message="Не удалось загрузить остатки. Проверьте соединение и повторите попытку."
            onRetry={() => void balancesQuery.refetch()}
          />
        </ContentCard>
      );
    } else if (sortedBalances.length === 0) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Складские остатки">
          <EmptyState
            title="Остатков нет"
            description="Добавьте движения, чтобы увидеть остатки на выбранную дату"
            action={
              <Button view="action" onClick={() => setCreateOpen(true)}>
                Новое движение
              </Button>
            }
          />
        </ContentCard>
      );
    } else {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Складские остатки">
          <div className={tableStyles.tableOnly}>
            <Table
              columns={balanceColumns}
              data={balancePage.items}
              getRowId={(balance) => `${balance.productId}-${balance.warehouseId}`}
              width="max"
              qa="stock-balances-table"
              aria-label="Складские остатки"
            />
          </div>
          <DataCardList label="Складские остатки" busy={balancesQuery.isFetching}>
            {balancePage.items.map((balance) => (
              <DataCard
                key={`${balance.productId}-${balance.warehouseId}`}
                title={balance.productName}
                subtitle={balance.productSku}
                actions={
                  <StatusLabel theme={balance.quantity < 0 ? 'danger' : 'normal'}>
                    {formatQuantity(balance.quantity)} {balance.unit}
                  </StatusLabel>
                }
              >
                <DataCardRow label="Склад">{balance.warehouseName}</DataCardRow>
                <DataCardRow label="Остаток">
                  <NumberCell
                    value={formatQuantity(balance.quantity)}
                    unit={balance.unit}
                    tone={balance.quantity < 0 ? 'danger' : 'default'}
                  />
                </DataCardRow>
                <DataCardRow label="Себестоимость">
                  {balance.valuationAvailable ? (
                    <span title={methodologyHint(balance.valuationMethod)}>
                      {formatKopecks(balance.averageUnitCost)}
                    </span>
                  ) : (
                    missingCost(balance.productId, 'stock-balance')
                  )}
                </DataCardRow>
                <DataCardRow label="Стоимость остатка">
                  {balance.valuationAvailable ? formatKopecks(balance.totalValue) : '—'}
                </DataCardRow>
              </DataCard>
            ))}
          </DataCardList>
          <DataPagination
            page={balancePage}
            onPageChange={(page, perPage) => update({ page, perPage })}
          />
        </ContentCard>
      );
    }
  } else if (filters.tab === 'turnover') {
    if (turnoverQuery.isLoading) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Обороты товаров">
          <TableSkeleton rows={8} columns={5} label="Загрузка оборотов" />
        </ContentCard>
      );
    } else if (turnoverQuery.isError) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Обороты товаров">
          <ErrorState
            message="Не удалось загрузить обороты. Проверьте соединение и повторите попытку."
            onRetry={() => void turnoverQuery.refetch()}
          />
        </ContentCard>
      );
    } else if (sortedTurnover.length === 0) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Обороты товаров">
          <EmptyState
            title="Оборотов нет"
            description="За выбранный период движений товаров не найдено"
          />
        </ContentCard>
      );
    } else {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Обороты товаров">
          <div className={tableStyles.tableOnly}>
            <Table
              columns={turnoverColumns}
              data={turnoverPage.items}
              getRowId={(item) => `${item.productId}-${item.warehouseId}`}
              width="max"
              qa="inventory-turnover-table"
              aria-label="Обороты товаров"
            />
          </div>
          <DataCardList label="Обороты товаров" busy={turnoverQuery.isFetching}>
            {turnoverPage.items.map((item) => (
              <DataCard
                key={`${item.productId}-${item.warehouseId}`}
                title={item.productName}
                subtitle={`${item.productSku} · ${item.warehouseName}`}
              >
                <DataCardRow label="Приход">{formatQuantity(item.incomingQuantity)} {item.unit}</DataCardRow>
                <DataCardRow label="Расход">{formatQuantity(item.outgoingQuantity)} {item.unit}</DataCardRow>
                <DataCardRow label="Остаток на конец">{formatQuantity(item.closingQuantity)} {item.unit}</DataCardRow>
              </DataCard>
            ))}
          </DataCardList>
          <DataPagination
            page={turnoverPage}
            onPageChange={(page, perPage) => update({ page, perPage })}
          />
        </ContentCard>
      );
    }
  } else if (valuationQuery.isLoading) {
    content = (
      <>
        <div className={styles.summaryGrid} aria-hidden>
          {Array.from({ length: 3 }, (_, index) => (
            <div key={index} className={styles.summarySkeleton} />
          ))}
        </div>
        <ContentCard className={styles.tableCard} ariaLabel="Оценка запасов">
          <TableSkeleton rows={8} columns={4} label="Загрузка оценки запасов" />
        </ContentCard>
      </>
    );
  } else if (valuationQuery.isError) {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Оценка запасов">
        <ErrorState
          message="Не удалось загрузить оценку запасов. Проверьте соединение и повторите попытку."
          onRetry={() => void valuationQuery.refetch()}
        />
      </ContentCard>
    );
  } else if (sortedValuation.length === 0) {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Оценка запасов">
        <EmptyState
          title="Нет данных для оценки"
          description="Нет остатков на выбранную дату. Укажите себестоимость в карточке товара или добавьте приход."
          action={
            <Button view="action" onClick={() => setCreateOpen(true)}>
              Новое движение
            </Button>
          }
        />
      </ContentCard>
    );
  } else {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Оценка запасов">
        <div className={tableStyles.tableOnly}>
          <Table
            columns={valuationColumns}
            data={valuationPage.items}
            getRowId={(item) => `${item.productId}-${item.warehouseId ?? 'all'}`}
            width="max"
            qa="inventory-valuation-table"
            aria-label="Оценка запасов"
          />
        </div>
        <DataCardList label="Оценка запасов" busy={valuationQuery.isFetching}>
          {valuationPage.items.map((item) => (
            <DataCard
              key={`${item.productId}-${item.warehouseId ?? 'all'}`}
              title={item.name}
              subtitle={`${item.sku}${item.warehouseName ? ` · ${item.warehouseName}` : ''}`}
            >
              <DataCardRow label="Количество">
                <NumberCell value={formatQuantity(item.quantity)} unit={item.unit} />
              </DataCardRow>
              <DataCardRow label="Себестоимость">
                {item.valuationAvailable ? (
                  <span title={methodologyHint(item.valuationMethod)}>
                    {formatKopecks(item.averageUnitCost)}
                  </span>
                ) : (
                  missingCost(item.productId, 'stock-valuation')
                )}
              </DataCardRow>
              <DataCardRow label="Стоимость остатка">
                {item.valuationAvailable ? formatKopecks(item.totalValue) : '—'}
              </DataCardRow>
            </DataCard>
          ))}
        </DataCardList>
        <DataPagination
          page={valuationPage}
          onPageChange={(page, perPage) => update({ page, perPage })}
        />
      </ContentCard>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Складские остатки"
        subtitle="Движения, остатки и оценка запасов: учётная себестоимость товара и средневзвешенная по приходам"
        actions={
          <>
            <Button view="outlined" href="#/stock/receipts" qa="stock-receipts-link">
              Приёмки
            </Button>
            {canReceive ? (
              <Button
                view="outlined"
                href="#/stock/receipts/new"
                qa="stock-receipt-create-button"
              >
                <Button.Icon>
                  <Plus width={16} height={16} aria-hidden />
                </Button.Icon>
                Новая приёмка
              </Button>
            ) : (
              <Tooltip content="Нет прав на создание приёмки">
                <span className={styles.disabledWrap}>
                  <Button view="outlined" disabled qa="stock-receipt-create-button">
                    <Button.Icon>
                      <Plus width={16} height={16} aria-hidden />
                    </Button.Icon>
                    Новая приёмка
                  </Button>
                </span>
              </Tooltip>
            )}
            {filters.tab === 'movements' ? (
              <Button view="action" onClick={() => setCreateOpen(true)} qa="movement-create-button">
                <Button.Icon>
                  <Plus />
                </Button.Icon>
                Новое движение
              </Button>
            ) : (filters.tab === 'balances' || filters.tab === 'valuation') && canRecalc ? (
              <Button
                view="outlined"
                onClick={() => void startRecalc()}
                loading={recalcMutation.isPending && recalcPlan === null}
                qa="stock-recalculate-button"
              >
                Пересчитать стоимость остатков
              </Button>
            ) : null}
          </>
        }
      />

      <Tabs
        size="m"
        activeTab={filters.tab}
        items={TAB_ITEMS}
        onSelectTab={(tabId) => switchTab(tabId as StockTab)}
        qa="stock-tabs"
      />

      <ResponsiveFilters activeCount={activeFilterCount} onReset={resetFilters}>
        <Select
          label="Склад"
          value={[filters.warehouse]}
          onUpdate={(value) => update({ warehouse: value[0] ?? 'all', page: 1 })}
          width={220}
          qa="stock-warehouse-filter"
          options={warehouseOptions}
        />
        {filters.tab === 'movements' ? (
          <Select
            label="Тип"
            value={[filters.type]}
            onUpdate={(value) => update({ type: (value[0] as TypeFilter) ?? 'all', page: 1 })}
            width={220}
            qa="stock-type-filter"
            options={[
              { value: 'all', content: 'Все движения' },
              { value: 'in', content: 'Приход' },
              { value: 'out', content: 'Расход' },
              { value: 'adjustment', content: 'Инвентаризация' },
            ]}
          />
        ) : (
          <div className={styles.field}>
            <span className={styles.label}>На дату</span>
            <DatePicker
              format={UI_DATE_FORMAT}
              value={fromApiDate(filters.asOf)}
              onUpdate={(date) => {
                if (date) update({ asOf: toApiDate(date), page: 1 });
              }}
              className={styles.dateControl}
            />
          </div>
        )}
      </ResponsiveFilters>

      {filters.tab === 'valuation' && valuationQuery.data ? (
        <div className={styles.summaryGrid}>
          <div className={styles.summaryCard}>
            <StatRow label="Стоимость запасов" value={formatKopecks(valuationQuery.data.totalValue)} />
          </div>
          <div className={styles.summaryCard}>
            <StatRow label="Позиций" value={String(valuationQuery.data.productCount)} />
          </div>
          <div className={styles.summaryCard}>
            <StatRow label="Всего единиц" value={formatQuantity(valuationQuery.data.totalQuantity)} />
          </div>
          {valuationQuery.data.missingCostCount > 0 ? (
            <div className={styles.missingWarning} data-qa="stock-valuation-missing-warning">
              <Text color="warning" variant="body-2">
                Позиций без себестоимости: {valuationQuery.data.missingCostCount}. Заполните себестоимость
                в карточках товаров, чтобы оценить остатки.
              </Text>
            </div>
          ) : null}
        </div>
      ) : null}

      {content}

      <StockMovementFormModal open={createOpen} onClose={() => setCreateOpen(false)} />
      <StockMovementFormModal
        open={editing !== null}
        movement={editing}
        onClose={() => setEditing(null)}
      />
      <ConfirmDialog
        open={deleting !== null}
        title="Удалить движение?"
        message={
          deleting ? (
            <>
              Движение по товару <b>{deleting.productName}</b> будет удалено, остаток
              пересчитается. Если движение покрывало расход, расход может быть отклонён.
            </>
          ) : (
            ''
          )
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void deleteMovement()}
        onClose={() => setDeleting(null)}
      />
      <ConfirmDialog
        open={recalcPlan !== null}
        title="Пересчитать стоимость остатков?"
        message={
          recalcPlan ? (
            <>
              Будет обновлена стоимость приходов у <b>{recalcPlan.affectedPositions}</b> позиций
              (движений: <b>{recalcPlan.affectedMovements}</b>). Количество, даты, типы и состав движений
              не изменятся; исторические документы сохранятся. Повторный пересчёт не создаёт дублей.
            </>
          ) : (
            ''
          )
        }
        confirmLabel="Пересчитать"
        loading={recalcMutation.isPending}
        onConfirm={() => void applyRecalc()}
        onClose={() => {
          if (!recalcMutation.isPending) setRecalcPlan(null);
        }}
        qa="stock-recalculate-dialog"
      />
    </div>
  );
}
