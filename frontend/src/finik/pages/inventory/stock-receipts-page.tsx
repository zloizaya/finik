'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useState } from 'react';
import { Button, Card, Label, Select, Table, Text, TextInput, Tooltip } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { ArrowDownFromLine, Plus } from '@gravity-ui/icons';
import type {
  StockReceipt,
  StockReceiptListFilters,
  StockReceiptSortField,
} from '../../entities/stock-receipt';
import { useAllWarehousesQuery } from '../../features/inventory/api/inventory-api';
import {
  downloadStockReceiptsExport,
  useStockReceiptsQuery,
} from '../../features/stock-receipts/api/stock-receipts-api';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { navigateToStockReceipt } from '../../app/router';
import { formatDateRu, fromApiDate, toApiDate, UI_DATE_FORMAT } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { MEDIA_MOBILE, useMediaQuery } from '../../shared/lib/use-media-query';
import { isInteractiveRowClick } from '../../shared/lib/table';
import { nextSortOrder, useHashFilters, type SortOrder } from '../../shared/lib/use-hash-filters';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  PageHeader,
} from '../../shared/ui';
import {
  DataCard,
  DataCardList,
  DataCardRow,
  NumberCell,
  SortableHeader,
  TableSkeleton,
  TwoLineCell,
} from '../../shared/ui/data-table';
import tableStyles from '../../shared/ui/data-table.module.css';
import styles from './stock-receipts-page.module.css';

type StatusFilter = 'all' | 'draft' | 'posted';

interface StockReceiptsFilters {
  status: StatusFilter;
  warehouse: string;
  dateFrom: string;
  dateTo: string;
  q: string;
  sort: StockReceiptSortField;
  order: SortOrder;
  page: number;
  perPage: number;
}

const DEFAULT_FILTERS: StockReceiptsFilters = {
  status: 'all',
  warehouse: 'all',
  dateFrom: '',
  dateTo: '',
  q: '',
  sort: 'date',
  order: 'desc',
  page: 1,
  perPage: 20,
};

const SORT_FIELDS: StockReceiptSortField[] = ['date', 'number', 'status', 'id'];
const ISO_DATE_RE = /^\d{4}-\d{2}-\d{2}$/;
const PER_PAGE_OPTIONS = [20, 50, 100, 200];

function parseFilters(params: URLSearchParams): StockReceiptsFilters {
  const statusRaw = params.get('status');
  const status: StatusFilter =
    statusRaw === 'draft' || statusRaw === 'posted' ? statusRaw : 'all';
  const warehouseRaw = params.get('warehouse');
  const warehouse =
    warehouseRaw !== null && /^\d+$/.test(warehouseRaw) && Number(warehouseRaw) > 0
      ? warehouseRaw
      : 'all';
  const dateFromRaw = params.get('dateFrom') ?? '';
  const dateToRaw = params.get('dateTo') ?? '';
  const dateFrom = ISO_DATE_RE.test(dateFromRaw) ? dateFromRaw : '';
  const dateTo = ISO_DATE_RE.test(dateToRaw) ? dateToRaw : '';
  const sortRaw = params.get('sort');
  const sort: StockReceiptSortField =
    sortRaw !== null && (SORT_FIELDS as string[]).includes(sortRaw)
      ? (sortRaw as StockReceiptSortField)
      : DEFAULT_FILTERS.sort;
  const pageRaw = Number(params.get('page'));
  const perPageRaw = Number(params.get('perPage'));
  return {
    status,
    warehouse,
    dateFrom: dateFrom && dateTo && dateFrom > dateTo ? dateTo : dateFrom,
    dateTo: dateFrom && dateTo && dateFrom > dateTo ? dateFrom : dateTo,
    q: (params.get('q') ?? '').trim(),
    sort,
    order: params.get('order') === 'asc' ? 'asc' : params.get('order') === 'desc' ? 'desc' : 'desc',
    page: Number.isFinite(pageRaw) && pageRaw > 0 ? Math.floor(pageRaw) : 1,
    perPage: PER_PAGE_OPTIONS.includes(perPageRaw) ? perPageRaw : DEFAULT_FILTERS.perPage,
  };
}

function formatQuantity(value: number): string {
  return new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 3 }).format(value);
}

export function StockReceiptsPage() {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const [filters, update] = useHashFilters(DEFAULT_FILTERS, parseFilters);
  const [searchDraft, setSearchDraft] = useState<string | null>(null);
  const [exporting, setExporting] = useState(false);

  const canManage = usePermission(PERMISSIONS.inventoryMovementCreate);
  const canExportByPermission = usePermission(PERMISSIONS.stockReceiptExport);
  const roles = useAuthStore((state) => state.roles) ?? [];
  const stockGrant = useAuthStore((state) => state.grants?.stock);
  const canExport =
    canExportByPermission ||
    canManage ||
    roles.includes('accountant') ||
    roles.includes('manager');

  const warehousesQuery = useAllWarehousesQuery(canManage);
  const queryFilters = useMemo<StockReceiptListFilters>(
    () => ({
      status: filters.status === 'all' ? undefined : filters.status,
      warehouseId: filters.warehouse === 'all' ? undefined : Number(filters.warehouse),
      dateFrom: filters.dateFrom || undefined,
      dateTo: filters.dateTo || undefined,
      q: filters.q || undefined,
      sort: filters.sort,
      order: filters.order,
      page: filters.page,
      perPage: filters.perPage,
    }),
    [filters],
  );
  const receiptsQuery = useStockReceiptsQuery(queryFilters);

  const searchInput = searchDraft ?? filters.q;
  useEffect(() => {
    const timer = window.setTimeout(() => {
      const value = searchInput.trim();
      if (value !== filters.q) update({ q: value, page: 1 });
    }, 300);
    return () => window.clearTimeout(timer);
  }, [searchInput, filters.q, update]);

  const rangeValue = useMemo<RangeValue<DateTime> | null>(() => {
    const start = filters.dateFrom ? fromApiDate(filters.dateFrom) : null;
    const end = filters.dateTo ? fromApiDate(filters.dateTo) : null;
    return start && end ? { start, end } : null;
  }, [filters.dateFrom, filters.dateTo]);

  const warehouseOptions = [
    { value: 'all', content: 'Все склады' },
    ...(warehousesQuery.data ?? []).map((warehouse) => ({
      value: String(warehouse.id),
      content: warehouse.name,
    })),
  ];

  const activeFilterCount =
    (filters.status !== 'all' ? 1 : 0) +
    (filters.warehouse !== 'all' ? 1 : 0) +
    (filters.dateFrom || filters.dateTo ? 1 : 0) +
    (filters.q !== '' ? 1 : 0);

  const resetFilters = () => {
    setSearchDraft(null);
    update(DEFAULT_FILTERS);
  };

  const changeSort = (field: string) => {
    const next = nextSortOrder(
      filters.sort,
      filters.order,
      field,
      field === 'date' ? 'desc' : 'asc',
    );
    update({ sort: next.sort as StockReceiptSortField, order: next.order, page: 1 });
  };

  const handleExport = async () => {
    if (exporting) return;
    setExporting(true);
    try {
      await downloadStockReceiptsExport(queryFilters);
      notifySuccess('Экспорт приёмок готов', 'Файл CSV скачан');
    } catch (error) {
      notifyError(
        'Не удалось выгрузить приёмки',
        error instanceof Error ? error.message : undefined,
      );
    } finally {
      setExporting(false);
    }
  };

  const columns: TableColumnConfig<StockReceipt>[] = [
    {
      id: 'number',
      name: () => (
        <SortableHeader
          label="Номер"
          field="number"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: '12%',
      template: (receipt) => (
        <a
          href={`#/stock/receipts/${receipt.id}`}
          className={styles.link}
          data-qa={`stock-receipt-link-${receipt.id}`}
        >
          <span data-qa="stock-receipt-number">{receipt.number}</span>
        </a>
      ),
    },
    {
      id: 'date',
      name: () => (
        <SortableHeader
          label="Дата"
          field="date"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: '11%',
      template: (receipt) => (
        <span data-qa="stock-receipt-date">{formatDateRu(receipt.date)}</span>
      ),
    },
    {
      id: 'warehouse',
      name: 'Склад',
      width: '17%',
      template: (receipt) => (
        <span data-qa="stock-receipt-warehouse">{receipt.warehouseName ?? '—'}</span>
      ),
    },
    {
      id: 'counterparty',
      name: 'Поставщик',
      width: '17%',
      template: (receipt) => (
        <span data-qa="stock-receipt-counterparty">{receipt.counterpartyName ?? '—'}</span>
      ),
    },
    {
      id: 'items',
      name: 'Позиций / Кол-во',
      width: '12%',
      template: (receipt) => (
        <TwoLineCell
          primary={`${receipt.items.length} поз.`}
          secondary={`${formatQuantity(receipt.totalQuantity)} ед.`}
        />
      ),
    },
    {
      id: 'totalAmount',
      name: 'Сумма',
      align: 'end',
      width: '13%',
      template: (receipt) => <NumberCell value={formatKopecks(receipt.totalAmount)} />,
    },
    {
      id: 'totalVat',
      name: 'НДС',
      align: 'end',
      width: '10%',
      template: (receipt) => <NumberCell value={formatKopecks(receipt.totalVat)} />,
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
      template: (receipt) => (
        <span data-qa="stock-receipt-status">
          <Label theme={receipt.status === 'posted' ? 'success' : 'warning'} size="xs">
            {receipt.statusLabel}
          </Label>
        </span>
      ),
    },
    {
      id: 'actions',
      name: '',
      width: 90,
      align: 'end',
      sticky: 'end',
      template: (receipt) => (
        <Button
          view="flat"
          size="s"
          href={`#/stock/receipts/${receipt.id}`}
          qa={`stock-receipt-open-${receipt.id}`}
        >
          Открыть
        </Button>
      ),
    },
  ];

  const items = receiptsQuery.data?.items ?? [];

  const createButton = canManage ? (
    <Button view="action" href="#/stock/receipts/new" qa="stock-receipt-create-button">
      <Button.Icon>
        <Plus width={16} height={16} aria-hidden />
      </Button.Icon>
      Новая приёмка
    </Button>
  ) : (
    <Tooltip content="Нет прав на создание приёмки">
      <span className={styles.disabledWrap}>
        <Button view="action" disabled qa="stock-receipt-create-button">
          <Button.Icon>
            <Plus width={16} height={16} aria-hidden />
          </Button.Icon>
          Новая приёмка
        </Button>
      </span>
    </Tooltip>
  );

  const exportButton = canExport ? (
    <Button
      view="outlined"
      onClick={() => void handleExport()}
      loading={exporting}
      disabled={exporting || receiptsQuery.isLoading}
      qa="stock-receipt-export-button"
    >
      <Button.Icon>
        <ArrowDownFromLine width={16} height={16} aria-hidden />
      </Button.Icon>
      Экспорт CSV
    </Button>
  ) : (
    <Tooltip content="Нет прав на экспорт приёмок">
      <span className={styles.disabledWrap}>
        <Button view="outlined" disabled qa="stock-receipt-export-button">
          <Button.Icon>
            <ArrowDownFromLine width={16} height={16} aria-hidden />
          </Button.Icon>
          Экспорт CSV
        </Button>
      </span>
    </Tooltip>
  );

  const isFiltered = activeFilterCount > 0;
  let content;
  if (receiptsQuery.isLoading) {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Приёмки товаров">
        <TableSkeleton rows={8} columns={8} label="Загрузка приёмок" />
      </ContentCard>
    );
  } else if (receiptsQuery.isError) {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Приёмки товаров">
        <ErrorState
          message="Не удалось загрузить приёмки. Проверьте соединение и повторите попытку."
          onRetry={() => void receiptsQuery.refetch()}
        />
      </ContentCard>
    );
  } else if (items.length === 0) {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Приёмки товаров">
        <EmptyState
          title={isFiltered ? 'Ничего не найдено' : 'Приёмок пока нет'}
          description={
            isFiltered
              ? 'Измените фильтры или сбросьте их, чтобы увидеть все приёмки'
              : 'Создайте первую приёмку товаров на склад'
          }
          action={
            isFiltered ? (
              <Button view="outlined" onClick={resetFilters}>
                Сбросить фильтры
              </Button>
            ) : canManage ? (
              <Button view="action" href="#/stock/receipts/new">
                Новая приёмка
              </Button>
            ) : undefined
          }
        />
      </ContentCard>
    );
  } else {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Приёмки товаров">
        {isMobile ? (
          <div data-qa="stock-receipts-cards">
            <DataCardList label="Приёмки товаров" busy={receiptsQuery.isFetching}>
              {items.map((receipt) => (
                <div key={receipt.id} data-qa={`stock-receipt-card-${receipt.id}`}>
                <DataCard
                  title={
                    <a
                      href={`#/stock/receipts/${receipt.id}`}
                      className={styles.link}
                      data-qa={`stock-receipt-link-${receipt.id}`}
                    >
                      <span data-qa="stock-receipt-number">{receipt.number}</span>
                    </a>
                  }
                  subtitle={`${formatDateRu(receipt.date)} · ${receipt.warehouseName ?? 'Склад не указан'}`}
                  badge={
                    <span data-qa="stock-receipt-status">
                      <Label theme={receipt.status === 'posted' ? 'success' : 'warning'} size="xs">
                        {receipt.statusLabel}
                      </Label>
                    </span>
                  }
                  actions={
                    <Button
                      view="flat"
                      size="s"
                      href={`#/stock/receipts/${receipt.id}`}
                      qa={`stock-receipt-open-${receipt.id}`}
                    >
                      Открыть
                    </Button>
                  }
                  ariaLabel={`Приёмка №${receipt.number} от ${formatDateRu(receipt.date)}`}
                >
                  <DataCardRow label="Склад">{receipt.warehouseName ?? '—'}</DataCardRow>
                  <DataCardRow label="Поставщик">{receipt.counterpartyName ?? '—'}</DataCardRow>
                  <DataCardRow label="Позиции">
                    {receipt.items.length} поз. · {formatQuantity(receipt.totalQuantity)} ед.
                  </DataCardRow>
                  <DataCardRow label="Дата">{formatDateRu(receipt.date)}</DataCardRow>
                  <DataCardRow label="Сумма">{formatKopecks(receipt.totalAmount)}</DataCardRow>
                  <DataCardRow label="НДС">{formatKopecks(receipt.totalVat)}</DataCardRow>
                </DataCard>
                </div>
              ))}
            </DataCardList>
          </div>
        ) : (
          <div className={tableStyles.tableOnly}>
            <Table
              columns={columns}
              data={items}
              getRowId={(receipt) => String(receipt.id)}
              width="max"
              qa="stock-receipts-table"
              aria-label="Приёмки товаров"
              onRowClick={(receipt, _index, event) => {
                if (!isInteractiveRowClick(event)) navigateToStockReceipt(receipt.id);
              }}
            />
          </div>
        )}
        <DataPagination
          page={receiptsQuery.data}
          onPageChange={(page, perPage) => update({ page, perPage })}
        />
      </ContentCard>
    );
  }

  return (
    <div className={styles.page} data-qa="stock-receipts-page">
      <nav className={styles.breadcrumbs} aria-label="Хлебные крошки">
        {stockGrant !== false ? (
          <a href="#/stock" className={styles.crumb}>
            Склад
          </a>
        ) : (
          <span className={styles.crumb}>Склад</span>
        )}
        <span className={styles.crumbSeparator} aria-hidden>
          →
        </span>
        <span className={styles.crumbCurrent} aria-current="page">
          Приёмки товаров
        </span>
      </nav>

      <PageHeader
        title="Приёмки товаров"
        subtitle="Приход товаров на склад: черновики, проведённые приёмки и документы"
        actions={
          <>
            {exportButton}
            {createButton}
          </>
        }
      />

      <Card view="raised" className={styles.filtersCard}>
        <div className={styles.filters} role="search" aria-label="Фильтры приёмок">
          <div className={styles.filterItem}>
            <TextInput
              label="Поиск"
              placeholder="Номер или комментарий"
              value={searchInput}
              onUpdate={setSearchDraft}
              hasClear
              qa="stock-receipts-search"
            />
          </div>
          <div className={styles.filterItem}>
            <Select
              label="Статус"
              value={[filters.status]}
              options={[
                { value: 'all', content: 'Все' },
                { value: 'draft', content: 'Черновики' },
                { value: 'posted', content: 'Проведённые' },
              ]}
              onUpdate={(values) =>
                update({
                  status: (values[0] as StatusFilter | undefined) ?? 'all',
                  page: 1,
                })
              }
              width="max"
              qa="stock-receipts-status-filter"
            />
          </div>
          <div className={styles.filterItem}>
            <Select
              label="Склад"
              filterable
              value={[filters.warehouse]}
              options={warehouseOptions}
              onUpdate={(values) =>
                update({ warehouse: values[0] ?? 'all', page: 1 })
              }
              loading={warehousesQuery.isLoading}
              width="max"
              qa="stock-receipts-warehouse-filter"
            />
          </div>
          <div className={styles.filterItemWide} data-qa="stock-receipts-date-filter">
            <RangeDatePicker
              label="Период"
              format={UI_DATE_FORMAT}
              value={rangeValue}
              onUpdate={(next) => {
                if (!next) {
                  update({ dateFrom: '', dateTo: '', page: 1 });
                  return;
                }
                const start = toApiDate(next.start);
                const end = toApiDate(next.end);
                update({
                  dateFrom: start <= end ? start : end,
                  dateTo: start <= end ? end : start,
                  page: 1,
                });
              }}
              size="m"
              aria-label="Период приёмок"
            />
          </div>
          <Button
            view="flat"
            onClick={resetFilters}
            disabled={activeFilterCount === 0}
            qa="stock-receipts-reset"
          >
            Сбросить
          </Button>
        </div>
        {warehousesQuery.isError ? (
          <Text color="warning" variant="body-2">
            Не удалось загрузить список складов — фильтр по складу может быть неполным.
          </Text>
        ) : null}
      </Card>

      {content}
    </div>
  );
}
