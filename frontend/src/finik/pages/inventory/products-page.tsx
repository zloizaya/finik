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
import { Button, DropdownMenu, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Pencil, Plus, Power, TrashBin } from '@gravity-ui/icons';
import {
  useDeleteProductMutation,
  useProductsQuery,
  useUpdateProductMutation,
} from '../../features/inventory/api/inventory-api';
import { ProductFormModal } from '../../features/inventory/ui/product-form-modal';
import { ConfirmDialog } from '../../shared/ui/confirm-dialog';
import { formatKopecks } from '../../shared/lib/money';
import {
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import type { Product } from '../../entities/inventory';
import styles from './products-page.module.css';

function useDebouncedValue<T>(value: T, delayMs: number): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(value), delayMs);
    return () => window.clearTimeout(timer);
  }, [value, delayMs]);
  return debounced;
}

/** Product catalogue (GET /products). */
export function ProductsPage() {
  const [inputValue, setInputValue] = useState('');
  const search = useDebouncedValue(inputValue.trim(), 300);
  const [activeFilter, setActiveFilter] = useState<'all' | 'active' | 'inactive'>('all');
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<Product | null>(null);
  const [deleting, setDeleting] = useState<Product | null>(null);
  const paging = usePageState(25);

  const deleteMutation = useDeleteProductMutation();
  const updateMutation = useUpdateProductMutation();

  useEffect(() => {
    paging.reset();
  }, [search, activeFilter, paging.reset]);

  const productsQuery = useProductsQuery(
    {
      search,
      isActive: activeFilter === 'all' ? null : activeFilter === 'active',
    },
    paging.page,
    paging.perPage,
  );

  const confirmDelete = (): void => {
    if (!deleting) return;
    deleteMutation
      .mutateAsync(deleting.id)
      .then(() => {
        notifySuccess('Товар удалён', deleting.sku);
        setDeleting(null);
      })
      .catch((error: unknown) => {
        notifyError('Не удалось удалить товар', error instanceof Error ? error.message : undefined);
      });
  };

  const toggleActive = (product: Product): void => {
    updateMutation
      .mutateAsync({ id: product.id, payload: { isActive: !product.isActive } })
      .then(() => notifySuccess(product.isActive ? 'Товар деактивирован' : 'Товар активирован', product.sku))
      .catch((error: unknown) =>
        notifyError('Не удалось изменить товар', error instanceof Error ? error.message : undefined),
      );
  };

  const rowActions = (product: Product): DropdownMenuItem[] => [
    {
      action: () => setEditing(product),
      text: 'Изменить',
      iconStart: <Pencil width={16} height={16} />,
    },
    {
      action: () => toggleActive(product),
      text: product.isActive ? 'Деактивировать' : 'Активировать',
      iconStart: <Power width={16} height={16} />,
    },
    {
      action: () => setDeleting(product),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} />,
    },
  ];

  const columns: TableColumnConfig<Product>[] = [
    {
      id: 'sku',
      name: 'Артикул',
      template: (product) => (
        <div>
          <span className={styles.name}>{product.sku}</span>
          <span className={styles.sub}>{product.name}</span>
        </div>
      ),
    },
    { id: 'unit', name: 'Ед.', template: (product) => product.unit },
    {
      id: 'costPrice',
      name: 'Себестоимость',
      template: (product) => formatKopecks(product.costPrice),
      align: 'end',
    },
    {
      id: 'salePrice',
      name: 'Цена',
      template: (product) => formatKopecks(product.salePrice),
      align: 'end',
    },
    {
      id: 'vatRate',
      name: 'НДС',
      template: (product) =>
        product.vatRate === null ? <Text color="secondary">—</Text> : `${product.vatRate}%`,
      align: 'end',
    },
    {
      id: 'isActive',
      name: 'Статус',
      template: (product) => (
        <Label theme={product.isActive ? 'success' : 'info'} size="s">
          {product.isActive ? 'Активен' : 'Неактивен'}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      template: (product) => (
        <DropdownMenu
          aria-label={`Действия с товаром «${product.sku}»`}
          items={rowActions(product)}
        />
      ),
      width: 60,
    },
  ];

  let content: React.ReactNode;
  if (productsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (productsQuery.isError) {
    content = (
      <ErrorState
        message={productsQuery.error.message}
        onRetry={() => void productsQuery.refetch()}
      />
    );
  } else if (!productsQuery.data || productsQuery.data.items.length === 0) {
    content = (
      <EmptyState
        title={search ? 'Ничего не найдено' : 'Товаров пока нет'}
        description={search ? 'Измените поисковый запрос' : 'Добавьте первый товар в справочник'}
      />
    );
  } else {
    content = (
      <>
        <Table
          columns={columns}
          data={productsQuery.data.items}
          getRowId={(product) => String(product.id)}
          width="max"
          qa="products-table"
        />
        <DataPagination page={productsQuery.data} onPageChange={paging.onPageChange} />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Товары"
        subtitle="Справочник номенклатуры"
        actions={
          <Button view="action" onClick={() => setCreateOpen(true)} qa="product-create-button">
            <Plus width={16} height={16} aria-hidden />
            Новый товар
          </Button>
        }
      />

      <FilterBar>
        <TextInput
          label="Поиск"
          placeholder="Артикул или наименование"
          value={inputValue}
          onUpdate={setInputValue}
          hasClear
          qa="product-search"
        />
        <Select
          label="Статус"
          width="max"
          value={[activeFilter]}
          options={[
            { value: 'all', content: 'Все' },
            { value: 'active', content: 'Активные' },
            { value: 'inactive', content: 'Неактивные' },
          ]}
          onUpdate={(value) => setActiveFilter((value[0] ?? 'all') as typeof activeFilter)}
          qa="product-status-filter"
        />
      </FilterBar>

      <ContentCard className={styles.tableCard} ariaLabel="Список товаров">
        {content}
      </ContentCard>

      <ProductFormModal open={createOpen} onClose={() => setCreateOpen(false)} />
      <ProductFormModal
        open={editing !== null}
        product={editing}
        onClose={() => setEditing(null)}
      />
      <ConfirmDialog
        open={deleting !== null}
        title="Удалить товар?"
        message={
          <>
            Товар <b>{deleting?.sku}</b> ({deleting?.name}) будет удалён. Движения по нему
            сохранятся без товара.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={confirmDelete}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
