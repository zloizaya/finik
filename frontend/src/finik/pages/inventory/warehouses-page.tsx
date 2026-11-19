'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useState } from 'react';
import { Button, DropdownMenu, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { EllipsisVertical, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import type { Warehouse } from '../../entities/inventory';
import {
  useAllWarehousesQuery,
  useDeleteWarehouseMutation,
  useWarehousesQuery,
} from '../../features/inventory/api/inventory-api';
import { WarehouseFormModal } from '../../features/inventory/ui/warehouse-form-modal';
import { formatDateRu } from '../../shared/lib/date';
import { nextSortOrder, useHashFilters, type SortOrder } from '../../shared/lib/use-hash-filters';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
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
  ResponsiveFilters,
  SortableHeader,
  TableSkeleton,
  TwoLineCell,
} from '../../shared/ui/data-table';
import tableStyles from '../../shared/ui/data-table.module.css';
import styles from './warehouses-page.module.css';

interface WarehousesFilters {
  q: string;
  sort: string;
  order: SortOrder;
  page: number;
  perPage: number;
}

const DEFAULT_FILTERS: WarehousesFilters = {
  q: '',
  sort: 'name',
  order: 'asc',
  page: 1,
  perPage: 20,
};

const SORT_FIELDS = ['name', 'address', 'createdAt'];
const DEFAULT_ORDER: Record<string, SortOrder> = {
  name: 'asc',
  address: 'asc',
  createdAt: 'desc',
};

function parseFilters(params: URLSearchParams): WarehousesFilters {
  const sortRaw = params.get('sort') ?? DEFAULT_FILTERS.sort;
  const pageRaw = Number(params.get('page'));
  const perPageRaw = Number(params.get('perPage'));
  return {
    q: (params.get('q') ?? '').slice(0, 255),
    sort: SORT_FIELDS.includes(sortRaw) ? sortRaw : DEFAULT_FILTERS.sort,
    order: params.get('order') === 'desc' ? 'desc' : 'asc',
    page: Number.isFinite(pageRaw) && pageRaw > 0 ? Math.floor(pageRaw) : 1,
    perPage: [20, 50, 100, 200].includes(perPageRaw) ? perPageRaw : DEFAULT_FILTERS.perPage,
  };
}

function sortWarehouses(items: Warehouse[], sort: string, order: SortOrder): Warehouse[] {
  const factor = order === 'asc' ? 1 : -1;
  return [...items].sort((a, b) => {
    let result = 0;
    switch (sort) {
      case 'address':
        result = (a.address ?? '').localeCompare(b.address ?? '', 'ru');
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

export function WarehousesPage() {
  const [filters, update] = useHashFilters(DEFAULT_FILTERS, parseFilters);
  const [searchDraft, setSearchDraft] = useState<string | null>(null);
  const searchInput = searchDraft ?? filters.q;
  const [suggestionsOpen, setSuggestionsOpen] = useState(false);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<Warehouse | null>(null);
  const [deleting, setDeleting] = useState<Warehouse | null>(null);

  const warehousesQuery = useWarehousesQuery(
    { search: filters.q || undefined },
    filters.page,
    filters.perPage,
  );
  const suggestionsQuery = useAllWarehousesQuery(true);
  const deleteMutation = useDeleteWarehouseMutation();

  useEffect(() => {
    const timer = window.setTimeout(() => {
      const value = searchInput.trim();
      if (value !== filters.q) update({ q: value, page: 1 });
    }, 300);
    return () => window.clearTimeout(timer);
  }, [searchInput, filters.q, update]);

  const suggestions = useMemo(() => {
    const query = searchInput.trim().toLocaleLowerCase('ru');
    if (query.length < 2) return [];
    return (suggestionsQuery.data ?? [])
      .filter(
        (warehouse) =>
          warehouse.name.toLocaleLowerCase('ru').includes(query) ||
          (warehouse.address ?? '').toLocaleLowerCase('ru').includes(query),
      )
      .slice(0, 6);
  }, [searchInput, suggestionsQuery.data]);

  const sortedItems = useMemo(
    () => sortWarehouses(warehousesQuery.data?.items ?? [], filters.sort, filters.order),
    [warehousesQuery.data?.items, filters.sort, filters.order],
  );

  const changeSort = (field: string) => {
    const next = nextSortOrder(filters.sort, filters.order, field, DEFAULT_ORDER[field] ?? 'asc');
    update({ ...next, page: 1 });
  };

  const resetFilters = () => update(DEFAULT_FILTERS);
  const activeFilterCount = filters.q === '' ? 0 : 1;

  const confirmDelete = async () => {
    if (!deleting) return;
    try {
      await deleteMutation.mutateAsync(deleting.id);
      notifySuccess('Склад удалён', deleting.name);
      setDeleting(null);
    } catch {
      notifyError('Не удалось удалить склад', 'Не удалось выполнить операцию. Повторите попытку.');
    }
  };

  const rowActions = (warehouse: Warehouse): DropdownMenuItem[] => [
    {
      text: 'Изменить',
      iconStart: <Pencil />,
      action: () => setEditing(warehouse),
    },
    {
      text: 'Удалить',
      iconStart: <TrashBin />,
      theme: 'danger',
      action: () => setDeleting(warehouse),
    },
  ];

  const actionSwitcher = (warehouse: Warehouse) => (
    <Button view="flat" size="s" aria-label={`Действия со складом «${warehouse.name}»`}>
      <Button.Icon>
        <EllipsisVertical width={16} height={16} aria-hidden />
      </Button.Icon>
    </Button>
  );

  const columns: TableColumnConfig<Warehouse>[] = [
    {
      id: 'name',
      name: () => (
        <SortableHeader
          label="Склад"
          field="name"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: '64%',
      template: (warehouse) => (
        <TwoLineCell
          primary={warehouse.name}
          secondary={warehouse.address ?? 'Адрес не указан'}
          secondaryTitle={warehouse.address ?? undefined}
        />
      ),
    },
    {
      id: 'createdAt',
      name: () => (
        <SortableHeader
          label="Добавлен"
          field="createdAt"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: '20%',
      template: (warehouse) => <Text color="secondary">{formatDateRu(warehouse.createdAt)}</Text>,
    },
    {
      id: 'actions',
      name: '',
      width: 60,
      align: 'end',
      sticky: 'end',
      template: (warehouse) => (
        <DropdownMenu
          items={rowActions(warehouse)}
          size="s"
          switcher={actionSwitcher(warehouse)}
        />
      ),
    },
  ];

  const content = warehousesQuery.isLoading ? (
    <ContentCard className={styles.tableCard} ariaLabel="Список складов">
      <TableSkeleton rows={7} columns={3} label="Загрузка складов" />
    </ContentCard>
  ) : warehousesQuery.isError ? (
    <ContentCard className={styles.tableCard} ariaLabel="Список складов">
      <ErrorState
        message="Не удалось загрузить склады. Проверьте соединение и повторите попытку."
        onRetry={() => void warehousesQuery.refetch()}
      />
    </ContentCard>
  ) : sortedItems.length === 0 ? (
    <ContentCard className={styles.tableCard} ariaLabel="Список складов">
      <EmptyState
        title={activeFilterCount > 0 ? 'Ничего не найдено' : 'Складов пока нет'}
        description={
          activeFilterCount > 0
            ? 'Измените поисковый запрос или сбросьте фильтры'
            : 'Добавьте первый склад, чтобы учитывать остатки по местам хранения'
        }
        action={
          activeFilterCount > 0 ? (
            <Button view="outlined" onClick={resetFilters}>
              Сбросить фильтры
            </Button>
          ) : (
            <Button view="action" onClick={() => setCreateOpen(true)}>
              Новый склад
            </Button>
          )
        }
      />
    </ContentCard>
  ) : (
    <ContentCard className={styles.tableCard} ariaLabel="Список складов">
      <div className={tableStyles.tableOnly}>
        <Table
          columns={columns}
          data={sortedItems}
          getRowId={(warehouse) => String(warehouse.id)}
          width="max"
          qa="warehouses-table"
          aria-label="Склады"
        />
      </div>
      <DataCardList label="Склады" busy={warehousesQuery.isFetching}>
        {sortedItems.map((warehouse) => (
          <DataCard
            key={warehouse.id}
            title={warehouse.name}
            subtitle={warehouse.address ?? 'Адрес не указан'}
            subtitleTitle={warehouse.address ?? undefined}
            actions={
              <DropdownMenu
                items={rowActions(warehouse)}
                size="s"
                switcher={actionSwitcher(warehouse)}
              />
            }
          >
            <DataCardRow label="Добавлен">{formatDateRu(warehouse.createdAt)}</DataCardRow>
          </DataCard>
        ))}
      </DataCardList>
      <DataPagination
        page={warehousesQuery.data}
        onPageChange={(page, perPage) => update({ page, perPage })}
      />
    </ContentCard>
  );

  return (
    <div className={styles.page}>
      <PageHeader
        title="Склады"
        subtitle="Места хранения товарных остатков"
        actions={
          <Button view="action" onClick={() => setCreateOpen(true)} qa="warehouse-create-button">
            <Button.Icon>
              <Plus />
            </Button.Icon>
            Новый склад
          </Button>
        }
      />

      <ResponsiveFilters activeCount={activeFilterCount} onReset={resetFilters}>
        <div
          className={styles.searchWrap}
          role="combobox"
          aria-expanded={suggestionsOpen && suggestions.length > 0}
          aria-haspopup="listbox"
          aria-controls="warehouse-search-suggestions"
          aria-owns="warehouse-search-suggestions"
        >
          <TextInput
            label="Поиск"
            placeholder="Название или адрес склада"
            value={searchInput}
            onUpdate={setSearchDraft}
            onFocus={() => {
              setSearchDraft(filters.q);
              setSuggestionsOpen(true);
            }}
            onBlur={() =>
              window.setTimeout(() => {
                setSuggestionsOpen(false);
                setSearchDraft(null);
              }, 120)
            }
            hasClear
            qa="warehouse-search"
            controlProps={{
              'aria-autocomplete': 'list',
              'aria-controls': 'warehouse-search-suggestions',
            }}
          />
          {suggestionsOpen && suggestions.length > 0 ? (
            <ul
              id="warehouse-search-suggestions"
              role="listbox"
              className={styles.suggestions}
              aria-label="Подсказки складов"
            >
              {suggestions.map((warehouse) => (
                <li key={warehouse.id} role="option" aria-selected={false}>
                  <button
                    type="button"
                    className={styles.suggestion}
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => {
                      setSearchDraft(warehouse.name);
                      update({ q: warehouse.name, page: 1 });
                      setSuggestionsOpen(false);
                    }}
                  >
                    <span className={styles.suggestionName}>{warehouse.name}</span>
                    <span className={styles.suggestionSku}>{warehouse.address ?? '—'}</span>
                  </button>
                </li>
              ))}
            </ul>
          ) : null}
        </div>
      </ResponsiveFilters>

      {content}

      <WarehouseFormModal open={createOpen} onClose={() => setCreateOpen(false)} />
      <WarehouseFormModal
        open={editing !== null}
        warehouse={editing}
        onClose={() => setEditing(null)}
      />
      <ConfirmDialog
        open={deleting !== null}
        title="Удалить склад?"
        message={
          deleting ? (
            <>
              Склад <b>{deleting.name}</b> будет удалён. Движения по нему сохранятся без склада.
            </>
          ) : (
            ''
          )
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void confirmDelete()}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
