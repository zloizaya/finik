'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useState } from 'react';
import {
  Button,
  Card,
  DropdownMenu,
  Icon,
  Popover,
  Select,
  Table,
  Text,
  TextInput,
  Tooltip,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { EllipsisVertical, Funnel, Pencil, Plus, Power, TrashBin, Xmark } from '@gravity-ui/icons';
import type { Product } from '../../entities/inventory';
import {
  useAllProductsQuery,
  useDeleteProductMutation,
  useProductFilterOptionsQuery,
  useProductsQuery,
  useUpdateProductMutation,
} from '../../features/inventory/api/inventory-api';
import {
  PRODUCT_DEFAULT_ORDER,
  PRODUCTS_DEFAULT_FILTERS,
  buildProductFilterChips,
  parseProductsFilters,
  toProductFilters,
  type ProductFilterChip,
  type ProductSortField,
  type ProductsFilterState,
} from '../../features/inventory/model/product-filters';
import {
  matchesSearchTokens,
  splitBySearchTokens,
} from '../../features/inventory/model/product-search';
import { ProductFiltersPanel } from '../../features/inventory/ui/product-filters-panel';
import { ProductFormModal } from '../../features/inventory/ui/product-form-modal';
import { formatKopecks } from '../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { MEDIA_MOBILE, useMediaQuery } from '../../shared/lib/use-media-query';
import { nextSortOrder, useHashFilters } from '../../shared/lib/use-hash-filters';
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
  SortableHeader,
  StatusLabel,
  TableSkeleton,
  TwoLineCell,
} from '../../shared/ui/data-table';
import tableStyles from '../../shared/ui/data-table.module.css';
import styles from './products-page.module.css';

function formatVat(rate: number | null): string {
  return rate === null ? '—' : `${rate}%`;
}

function HighlightedText({ text, query }: { text: string; query: string }) {
  const parts = splitBySearchTokens(text, query);
  if (!parts.some((part) => part.match)) return <>{text}</>;
  return (
    <>
      {parts.map((part, index) =>
        part.match ? (
          <mark key={`${index}-${part.text}`} className={styles.match}>
            {part.text}
          </mark>
        ) : (
          <span key={`${index}-${part.text}`}>{part.text}</span>
        ),
      )}
    </>
  );
}

export function ProductsPage() {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const [filters, update] = useHashFilters(PRODUCTS_DEFAULT_FILTERS, parseProductsFilters);
  const [searchDraft, setSearchDraft] = useState<string | null>(null);
  const searchInput = searchDraft ?? filters.q;
  const [suggestionsOpen, setSuggestionsOpen] = useState(false);
  const [advancedOpen, setAdvancedOpen] = useState(false);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<Product | null>(null);
  const [deleting, setDeleting] = useState<Product | null>(null);

  const canReceive = usePermission(PERMISSIONS.inventoryMovementCreate);
  const filterOptionsQuery = useProductFilterOptionsQuery(true);
  const filterOptions = filterOptionsQuery.data;
  const queryFilters = useMemo(() => toProductFilters(filters), [filters]);
  const productsQuery = useProductsQuery(queryFilters, filters.page, filters.perPage);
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
    const query = searchInput.trim();
    if (query.length < 2) return [];
    return (suggestionsQuery.data ?? [])
      .filter((product) =>
        matchesSearchTokens(
          [
            product.name,
            product.sku,
            product.article,
            product.code,
            ...(product.barcodes ?? []),
          ],
          query,
        ),
      )
      .slice(0, 6);
  }, [searchInput, suggestionsQuery.data]);

  const chips = useMemo(() => {
    const filterOptionsData = filterOptions;
    const warehouseName =
      filters.warehouseId === null
        ? null
        : ((filterOptionsData?.warehouses ?? []).find(
            (warehouse) => warehouse.id === filters.warehouseId,
          )?.name ?? null);
    const folderName =
      filters.folderId === null
        ? null
        : ((filterOptionsData?.folders ?? []).find(
            (folder) => folder.id === filters.folderId,
          )?.name ?? null);
    const trackingTypeName =
      filters.trackingType === ''
        ? null
        : ((filterOptionsData?.trackingTypes ?? []).find(
            (trackingType) => trackingType.value === filters.trackingType,
          )?.label ?? null);
    return buildProductFilterChips(filters, {
      warehouseName,
      folderName,
      trackingTypeName,
    });
  }, [filters, filterOptions]);

  const items = productsQuery.data?.items ?? [];
  const activeFilterCount = chips.length;
  const advancedFilterCount = chips.filter(
    (chip) => chip.key !== 'q' && chip.key !== 'status',
  ).length;
  const isFiltered = activeFilterCount > 0;

  const resetFilters = () => {
    setSearchDraft(null);
    setSuggestionsOpen(false);
    setAdvancedOpen(false);
    update(PRODUCTS_DEFAULT_FILTERS);
  };

  const applyAdvancedFilters = (patch: Partial<ProductsFilterState>) => {
    update({ ...patch, page: 1 });
  };

  const removeFilterChip = (chip: ProductFilterChip) => {
    if (chip.key === 'q') setSearchDraft(null);
    setAdvancedOpen(false);
    update({ ...chip.patch, page: 1 });
  };

  const changeSort = (field: string) => {
    const sortField = field as ProductSortField;
    const next = nextSortOrder(
      filters.sort,
      filters.order,
      sortField,
      PRODUCT_DEFAULT_ORDER[sortField] ?? 'asc',
    );
    update({ sort: next.sort as ProductSortField, order: next.order, page: 1 });
  };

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
        <SortableHeader
          label="Наименование"
          field="name"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: '28%',
      template: (product) => (
        <a
          href={`#/products/${product.id}`}
          className={styles.productLink}
          aria-label={`Открыть карточку товара «${product.name}»`}
        >
          <TwoLineCell primary={<HighlightedText text={product.name} query={filters.q} />} />
        </a>
      ),
    },
    {
      id: 'sku',
      name: () => (
        <SortableHeader
          label="Артикул"
          field="sku"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: '11%',
      template: (product) => (
        <span className={styles.skuCell}>
          <HighlightedText text={product.sku} query={filters.q} />
        </span>
      ),
    },
    {
      id: 'unit',
      name: 'Ед. изм.',
      width: '7%',
    },
    {
      id: 'quantity',
      name: () => (
        <SortableHeader
          label="Количество"
          field="quantity"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
          align="end"
        />
      ),
      align: 'end',
      width: '10%',
      template: (product) => <NumberCell value={String(product.quantity ?? 0)} />,
    },
    {
      id: 'costPrice',
      name: () => (
        <SortableHeader
          label="Себестоимость"
          field="costPrice"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
          align="end"
        />
      ),
      align: 'end',
      width: '14%',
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
        <SortableHeader
          label="Цена"
          field="salePrice"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
          align="end"
        />
      ),
      align: 'end',
      width: '14%',
      template: (product) => <NumberCell value={formatKopecks(product.salePrice)} />,
    },
    {
      id: 'vatRate',
      name: () => (
        <SortableHeader
          label="НДС"
          field="vatRate"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
          align="end"
        />
      ),
      align: 'end',
      width: '6%',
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
        <SortableHeader
          label="Статус"
          field="isActive"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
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
      <TableSkeleton rows={8} columns={9} label="Загрузка товаров" />
    </ContentCard>
  ) : productsQuery.isError ? (
    <ContentCard className={styles.tableCard} ariaLabel="Список товаров">
      <ErrorState
        message="Не удалось загрузить товары. Проверьте соединение и повторите попытку."
        onRetry={() => void productsQuery.refetch()}
      />
    </ContentCard>
  ) : items.length === 0 ? (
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
          data={items}
          getRowId={(product) => String(product.id)}
          width="max"
          qa="products-table"
          aria-label="Товары"
        />
      </div>
      <DataCardList label="Товары" busy={productsQuery.isFetching}>
        {items.map((product) => (
          <DataCard
            key={product.id}
            title={
              <a
                href={`#/products/${product.id}`}
                className={styles.productLink}
                aria-label={`Открыть карточку товара «${product.name}»`}
              >
                <HighlightedText text={product.name} query={filters.q} />
              </a>
            }
            subtitle={
              <>
                Артикул: <HighlightedText text={product.sku} query={filters.q} />
              </>
            }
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
        hideControlsOnSinglePage
      />
    </ContentCard>
  );

  const advancedButton = (onClick?: () => void) => (
    <Button
      view={advancedOpen || advancedFilterCount > 0 ? 'action' : 'outlined'}
      onClick={onClick}
      aria-expanded={advancedOpen}
      qa="products-advanced-filters-toggle"
    >
      <Button.Icon>
        <Funnel width={16} height={16} aria-hidden />
      </Button.Icon>
      Все фильтры
      {advancedFilterCount > 0 ? ` · ${advancedFilterCount}` : ''}
    </Button>
  );

  const receiveButton = canReceive ? (
    <Button view="outlined" href="#/stock/receipts/new" qa="product-receive-button">
      <Button.Icon>
        <Plus width={16} height={16} aria-hidden />
      </Button.Icon>
      Принять товар
    </Button>
  ) : (
    <Tooltip content="Нет прав на приёмку">
      <span className={styles.disabledWrap}>
        <Button view="outlined" disabled qa="product-receive-button">
          <Button.Icon>
            <Plus width={16} height={16} aria-hidden />
          </Button.Icon>
          Принять товар
        </Button>
      </span>
    </Tooltip>
  );

  const filtersPanel = (
    <ProductFiltersPanel
      key={advancedOpen ? 'open' : 'closed'}
      value={filters}
      options={filterOptions}
      optionsLoading={filterOptionsQuery.isLoading}
      inline={isMobile}
      onApply={applyAdvancedFilters}
      onReset={resetFilters}
      onClose={() => setAdvancedOpen(false)}
    />
  );

  return (
    <div className={styles.page}>
      <PageHeader
        title="Товары"
        subtitle="Справочник номенклатуры"
        actions={
          <>
            {receiveButton}
            <Button view="action" onClick={() => setCreateOpen(true)} qa="product-create-button">
              <Button.Icon>
                <Plus />
              </Button.Icon>
              Новый товар
            </Button>
          </>
        }
      />

      <Card view="raised" className={styles.filtersCard}>
        <div className={styles.toolbar} role="search" aria-label="Поиск и фильтры товаров">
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
              placeholder="Наименование, SKU, артикул, код, артикул поставщика, штрихкод"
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
              controlProps={{
                'aria-autocomplete': 'list',
                'aria-controls': 'product-search-suggestions',
              }}
            />
            {suggestionsOpen && suggestions.length > 0 ? (
              <ul
                id="product-search-suggestions"
                role="listbox"
                className={styles.suggestions}
                aria-label="Подсказки товаров"
              >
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
                      <span className={styles.suggestionName}>
                        <HighlightedText text={product.name} query={searchInput} />
                      </span>
                      <span className={styles.suggestionSku}>
                        <HighlightedText text={product.sku} query={searchInput} />
                      </span>
                    </button>
                  </li>
                ))}
              </ul>
            ) : null}
          </div>

          <div className={styles.statusControl}>
            <Select
              label="Статус"
              value={[filters.status]}
              onUpdate={(value) =>
                update({
                  status: (value[0] as ProductsFilterState['status']) ?? 'all',
                  page: 1,
                })
              }
              width="max"
              qa="product-status-filter"
              options={[
                { value: 'all', content: 'Все товары' },
                { value: 'active', content: 'Активные' },
                { value: 'archived', content: 'Архивные' },
              ]}
            />
          </div>

          <div className={styles.toolbarActions}>
            {isMobile ? (
              advancedButton(() => setAdvancedOpen((open) => !open))
            ) : (
              <Popover
                open={advancedOpen}
                onOpenChange={setAdvancedOpen}
                trigger="click"
                placement="bottom-start"
                hasArrow={false}
                content={filtersPanel}
              >
                {advancedButton()}
              </Popover>
            )}
          </div>
        </div>

        <Text variant="caption-2" color="secondary" className={styles.searchHint}>
          Поиск по наименованию, SKU, артикулу, коду, артикулу поставщика и штрихкоду. Можно ввести
          несколько слов — сервер найдёт товары, где встречаются все слова.
        </Text>

        {isMobile && advancedOpen ? filtersPanel : null}

        <div className={styles.activeFilters} data-qa="products-active-filters">
          <div className={styles.activeFiltersHeader}>
            <Text variant="body-2" color="secondary" qa="products-active-count">
              Активно: {activeFilterCount}
            </Text>
            <Tooltip
              content={
                activeFilterCount > 0
                  ? 'Сбросить все фильтры'
                  : 'Все фильтры уже сброшены'
              }
            >
              <span tabIndex={activeFilterCount === 0 ? 0 : undefined}>
                <Button
                  view="flat"
                  size="s"
                  onClick={resetFilters}
                  disabled={activeFilterCount === 0}
                  qa="products-reset-all"
                >
                  Сбросить все
                </Button>
              </span>
            </Tooltip>
          </div>
          {chips.length > 0 ? (
            <div className={styles.chips} aria-label="Активные фильтры">
              {chips.map((chip) => (
                <Button
                  key={chip.key}
                  view="flat"
                  size="s"
                  className={styles.chip}
                  onClick={() => removeFilterChip(chip)}
                  aria-label={`Убрать фильтр: ${chip.label}`}
                  qa={`products-chip-${chip.key}`}
                >
                  <span className={styles.chipLabel}>{chip.label}</span>
                  <Icon data={Xmark} size={12} aria-hidden />
                </Button>
              ))}
            </div>
          ) : null}
        </div>
      </Card>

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
