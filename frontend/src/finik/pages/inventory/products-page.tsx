'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useState } from 'react';
import { Button, DropdownMenu, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { EllipsisVertical, Pencil, Plus, Power, TrashBin } from '@gravity-ui/icons';
import type { Product } from '../../entities/inventory';
import {
  useAllProductsQuery,
  useDeleteProductMutation,
  useProductsQuery,
  useUpdateProductMutation,
} from '../../features/inventory/api/inventory-api';
import { ProductFormModal } from '../../features/inventory/ui/product-form-modal';
import { formatKopecks } from '../../shared/lib/money';
import { nextSortOrder, useHashFilters, type SortOrder } from '../../shared/lib/use-hash-filters';
import { navigateToProduct } from '../../app/router';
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
  NumberCell,
  ResponsiveFilters,
  SortableHeader,
  StatusLabel,
  TableSkeleton,
  TwoLineCell,
} from '../../shared/ui/data-table';
import tableStyles from '../../shared/ui/data-table.module.css';
import styles from './products-page.module.css';

type ProductStatus = 'all' | 'active' | 'inactive';

interface ProductsFilters {
  q: string;
  status: ProductStatus;
  sort: string;
  order: SortOrder;
  page: number;
  perPage: number;
}

const DEFAULT_FILTERS: ProductsFilters = {
  q: '',
  status: 'all',
  sort: 'name',
  order: 'asc',
  page: 1,
  perPage: 20,
};

const SORT_FIELDS = ['name', 'sku', 'costPrice', 'salePrice', 'isActive', 'createdAt'];
const DEFAULT_ORDER: Record<string, SortOrder> = {
  name: 'asc',
  sku: 'asc',
  costPrice: 'desc',
  salePrice: 'desc',
  isActive: 'asc',
  createdAt: 'desc',
};

function parseFilters(params: URLSearchParams): ProductsFilters {
  const status = params.get('status');
  const sortRaw = params.get('sort') ?? DEFAULT_FILTERS.sort;
  const pageRaw = Number(params.get('page'));
  const perPageRaw = Number(params.get('perPage'));
  return {
    q: (params.get('q') ?? '').slice(0, 255),
    status: status === 'active' || status === 'inactive' ? status : 'all',
    sort: SORT_FIELDS.includes(sortRaw) ? sortRaw : DEFAULT_FILTERS.sort,
    order: params.get('order') === 'desc' ? 'desc' : 'asc',
    page: Number.isFinite(pageRaw) && pageRaw > 0 ? Math.floor(pageRaw) : 1,
    perPage: [20, 50, 100, 200].includes(perPageRaw) ? perPageRaw : DEFAULT_FILTERS.perPage,
  };
}

function sortProducts(items: Product[], sort: string, order: SortOrder): Product[] {
  const factor = order === 'asc' ? 1 : -1;
  return [...items].sort((a, b) => {
    let result = 0;
    switch (sort) {
      case 'sku':
        result = a.sku.localeCompare(b.sku, 'ru');
        break;
      case 'costPrice':
        result = a.costPrice - b.costPrice;
        break;
      case 'salePrice':
        result = a.salePrice - b.salePrice;
        break;
      case 'isActive':
        result = Number(a.isActive) - Number(b.isActive);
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

function formatVat(rate: number | null): string {
  return rate === null ? '—' : `${rate}%`;
}

export function ProductsPage() {
  const [filters, update] = useHashFilters(DEFAULT_FILTERS, parseFilters);
  const [searchDraft, setSearchDraft] = useState<string | null>(null);
  const searchInput = searchDraft ?? filters.q;
  const [suggestionsOpen, setSuggestionsOpen] = useState(false);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<Product | null>(null);
  const [deleting, setDeleting] = useState<Product | null>(null);

  const productsQuery = useProductsQuery(
    { search: filters.q || undefined, isActive: filters.status === 'all' ? null : filters.status === 'active' },
    filters.page,
    filters.perPage,
  );
  const suggestionsQuery = useAllProductsQuery({}, true);
  const deleteMutation = useDeleteProductMutation();
  const updateMutation = useUpdateProductMutation();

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
        (product) =>
          product.name.toLocaleLowerCase('ru').includes(query) ||
          product.sku.toLocaleLowerCase('ru').includes(query),
      )
      .slice(0, 6);
  }, [searchInput, suggestionsQuery.data]);

  const sortedItems = useMemo(
    () => sortProducts(productsQuery.data?.items ?? [], filters.sort, filters.order),
    [productsQuery.data?.items, filters.sort, filters.order],
  );

  const changeSort = (field: string) => {
    const next = nextSortOrder(filters.sort, filters.order, field, DEFAULT_ORDER[field] ?? 'asc');
    update({ ...next, page: 1 });
  };

  const resetFilters = () => update(DEFAULT_FILTERS);
  const activeFilterCount = (filters.q !== '' ? 1 : 0) + (filters.status !== 'all' ? 1 : 0);
  const isFiltered = activeFilterCount > 0;

  const confirmDelete = async () => {
    if (!deleting) return;
    try {
      await deleteMutation.mutateAsync(deleting.id);
      notifySuccess('Товар удалён', deleting.sku);
      setDeleting(null);
    } catch {
      notifyError('Не удалось удалить товар', 'Не удалось выполнить операцию. Повторите попытку.');
    }
  };

  const toggleActive = async (product: Product) => {
    try {
      await updateMutation.mutateAsync({ id: product.id, payload: { isActive: !product.isActive } });
      notifySuccess(product.isActive ? 'Товар деактивирован' : 'Товар активирован', product.name);
    } catch {
      notifyError('Не удалось изменить статус', 'Не удалось выполнить операцию. Повторите попытку.');
    }
  };

  const rowActions = (product: Product): DropdownMenuItem[] => [
    {
      text: 'Открыть',
      action: () => navigateToProduct(product.id),
    },
    {
      text: 'Изменить',
      iconStart: <Pencil />,
      action: () => setEditing(product),
    },
    {
      text: product.isActive ? 'Деактивировать' : 'Активировать',
      iconStart: <Power />,
      action: () => void toggleActive(product),
    },
    {
      text: 'Удалить',
      iconStart: <TrashBin />,
      theme: 'danger',
      action: () => setDeleting(product),
    },
  ];

  const columns: TableColumnConfig<Product>[] = [
    {
      id: 'name',
      name: () => (
        <SortableHeader label="Наименование / артикул" field="name" sort={filters.sort} order={filters.order} onSort={changeSort} />
      ),
      width: '38%',
      template: (product) => (
        <a
          href={`#/products/${product.id}`}
          className={styles.productLink}
          aria-label={`Открыть карточку товара «${product.name}»`}
        >
          <TwoLineCell primary={product.name} secondary={product.sku} />
        </a>
      ),
    },
    {
      id: 'unit',
      name: 'Ед. изм.',
      width: '8%',
    },
    {
      id: 'quantity',
      name: 'Количество',
      align: 'end',
      width: '11%',
      template: (product) => <NumberCell value={String(product.quantity ?? 0)} />,
    },
    {
      id: 'costPrice',
      name: () => (
        <SortableHeader label="Себестоимость" field="costPrice" sort={filters.sort} order={filters.order} onSort={changeSort} align="end" />
      ),
      align: 'end',
      width: '15%',
      template: (product) =>
        product.costPriceSet === false ? (
          <Text color="secondary">Не задана</Text>
        ) : (
          <NumberCell value={formatKopecks(product.costPrice)} />
        ),
    },
    {
      id: 'salePrice',
      name: () => (
        <SortableHeader label="Цена" field="salePrice" sort={filters.sort} order={filters.order} onSort={changeSort} align="end" />
      ),
      align: 'end',
      width: '15%',
      template: (product) => <NumberCell value={formatKopecks(product.salePrice)} />,
    },
    {
      id: 'vatRate',
      name: 'НДС',
      align: 'end',
      width: '8%',
      template: (product) =>
        product.vatRate === null ? (
          <Text color="secondary">—</Text>
        ) : (
          <NumberCell value={formatVat(product.vatRate)} />
        ),
    },
    {
      id: 'isActive',
      name: () => (
        <SortableHeader label="Статус" field="isActive" sort={filters.sort} order={filters.order} onSort={changeSort} />
      ),
      width: '10%',
      template: (product) => (
        <StatusLabel theme={product.isActive ? 'success' : 'unknown'}>
          {product.isActive ? 'Активен' : 'Неактивен'}
        </StatusLabel>
      ),
    },
    {
      id: 'actions',
      name: '',
      width: 60,
      align: 'end',
      sticky: 'end',
      template: (product) => (
        <DropdownMenu
          items={rowActions(product)}
          size="s"
          switcher={
            <Button view="flat" size="s" aria-label={`Действия с товаром «${product.sku}»`}>
              <Button.Icon>
                <EllipsisVertical width={16} height={16} aria-hidden />
              </Button.Icon>
            </Button>
          }
        />
      ),
    },
  ];

  const content = productsQuery.isLoading ? (
    <ContentCard className={styles.tableCard} ariaLabel="Список товаров">
      <TableSkeleton rows={8} columns={7} label="Загрузка товаров" />
    </ContentCard>
  ) : productsQuery.isError ? (
    <ContentCard className={styles.tableCard} ariaLabel="Список товаров">
      <ErrorState
        message="Не удалось загрузить товары. Проверьте соединение и повторите попытку."
        onRetry={() => void productsQuery.refetch()}
      />
    </ContentCard>
  ) : sortedItems.length === 0 ? (
    <ContentCard className={styles.tableCard} ariaLabel="Список товаров">
      <EmptyState
        title={isFiltered ? 'Ничего не найдено' : 'Товаров пока нет'}
        description={
          isFiltered
            ? 'Измените поисковый запрос или сбросьте фильтры'
            : 'Добавьте первый товар: он понадобится для движений и оценки запасов'
        }
        action={
          isFiltered ? (
            <Button view="outlined" onClick={resetFilters}>
              Сбросить фильтры
            </Button>
          ) : (
            <Button view="action" onClick={() => setCreateOpen(true)}>
              Новый товар
            </Button>
          )
        }
      />
    </ContentCard>
  ) : (
    <ContentCard className={styles.tableCard} ariaLabel="Список товаров">
      <div className={tableStyles.tableOnly}>
        <Table
          columns={columns}
          data={sortedItems}
          getRowId={(product) => String(product.id)}
          width="max"
          qa="products-table"
          aria-label="Товары"
        />
      </div>
      <DataCardList label="Товары" busy={productsQuery.isFetching}>
        {sortedItems.map((product) => (
          <DataCard
            key={product.id}
            title={
              <a
                href={`#/products/${product.id}`}
                className={styles.productLink}
                aria-label={`Открыть карточку товара «${product.name}»`}
              >
                {product.name}
              </a>
            }
            subtitle={`Артикул: ${product.sku}`}
            badge={
              <StatusLabel theme={product.isActive ? 'success' : 'unknown'}>
                {product.isActive ? 'Активен' : 'Неактивен'}
              </StatusLabel>
            }
            actions={
              <DropdownMenu
                items={rowActions(product)}
                size="s"
                switcher={
                  <Button view="flat" size="s" aria-label={`Действия с товаром «${product.sku}»`}>
                    <Button.Icon>
                      <EllipsisVertical width={16} height={16} aria-hidden />
                    </Button.Icon>
                  </Button>
                }
              />
            }
          >
            <DataCardRow label="Ед. изм.">{product.unit}</DataCardRow>
            <DataCardRow label="Количество">{product.quantity ?? 0}</DataCardRow>
            <DataCardRow label="Себестоимость">
              {product.costPriceSet === false ? (
                <Text color="secondary">Не задана</Text>
              ) : (
                <NumberCell value={formatKopecks(product.costPrice)} />
              )}
            </DataCardRow>
            <DataCardRow label="Цена">
              <NumberCell value={formatKopecks(product.salePrice)} />
            </DataCardRow>
            <DataCardRow label="НДС">{formatVat(product.vatRate)}</DataCardRow>
          </DataCard>
        ))}
      </DataCardList>
      <DataPagination
        page={productsQuery.data}
        onPageChange={(page, perPage) => update({ page, perPage })}
      />
    </ContentCard>
  );

  return (
    <div className={styles.page}>
      <PageHeader
        title="Товары"
        subtitle="Справочник номенклатуры"
        actions={
          <Button view="action" onClick={() => setCreateOpen(true)} qa="product-create-button">
            <Button.Icon>
              <Plus />
            </Button.Icon>
            Новый товар
          </Button>
        }
      />

      <ResponsiveFilters activeCount={activeFilterCount} onReset={resetFilters}>
        <div
          className={styles.searchWrap}
          role="combobox"
          aria-expanded={suggestionsOpen && suggestions.length > 0}
          aria-haspopup="listbox"
          aria-controls="product-search-suggestions"
          aria-owns="product-search-suggestions"
        >
          <TextInput
            label="Поиск"
            placeholder="Артикул или наименование"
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
            qa="product-search"
            controlProps={{ 'aria-autocomplete': 'list', 'aria-controls': 'product-search-suggestions' }}
          />
          {suggestionsOpen && suggestions.length > 0 ? (
            <ul id="product-search-suggestions" role="listbox" className={styles.suggestions} aria-label="Подсказки товаров">
              {suggestions.map((product) => (
                <li key={product.id} role="option" aria-selected={false}>
                  <button
                    type="button"
                    className={styles.suggestion}
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => {
                      setSearchDraft(product.sku);
                      update({ q: product.sku, page: 1 });
                      setSuggestionsOpen(false);
                    }}
                  >
                    <span className={styles.suggestionName}>{product.name}</span>
                    <span className={styles.suggestionSku}>{product.sku}</span>
                  </button>
                </li>
              ))}
            </ul>
          ) : null}
        </div>
        <Select
          label="Статус"
          value={[filters.status]}
          onUpdate={(value) => update({ status: value[0] as ProductStatus, page: 1 })}
          width={220}
          qa="product-status-filter"
          options={[
            { value: 'all', content: 'Все товары' },
            { value: 'active', content: 'Активные' },
            { value: 'inactive', content: 'Неактивные' },
          ]}
        />
      </ResponsiveFilters>

      {content}

      <ProductFormModal
        open={createOpen}
        onClose={() => setCreateOpen(false)}
        variant="offcanvas"
      />
      <ProductFormModal
        open={editing !== null}
        product={editing}
        onClose={() => setEditing(null)}
        variant="offcanvas"
      />
      <ConfirmDialog
        open={deleting !== null}
        title="Удалить товар?"
        message={
          deleting ? (
            <>
              Товар <b>{deleting.name}</b> будет удалён. Движения по нему сохранятся, но потеряют
              связь с номенклатурой.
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
