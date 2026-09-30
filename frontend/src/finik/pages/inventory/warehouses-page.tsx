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
import { Button, DropdownMenu, Table, TextInput } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import { useDeleteWarehouseMutation, useWarehousesQuery } from '../../features/inventory/api/inventory-api';
import { WarehouseFormModal } from '../../features/inventory/ui/warehouse-form-modal';
import { ConfirmDialog } from '../../shared/ui/confirm-dialog';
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
import type { Warehouse } from '../../entities/inventory';
import styles from './warehouses-page.module.css';

function useDebouncedValue<T>(value: T, delayMs: number): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(value), delayMs);
    return () => window.clearTimeout(timer);
  }, [value, delayMs]);
  return debounced;
}

/** Warehouses reference book (GET /warehouses). */
export function WarehousesPage() {
  const [inputValue, setInputValue] = useState('');
  const search = useDebouncedValue(inputValue.trim(), 300);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<Warehouse | null>(null);
  const [deleting, setDeleting] = useState<Warehouse | null>(null);
  const paging = usePageState(25);
  const deleteMutation = useDeleteWarehouseMutation();

  useEffect(() => {
    paging.reset();
  }, [search, paging.reset]);

  const warehousesQuery = useWarehousesQuery({ search }, paging.page, paging.perPage);

  const confirmDelete = (): void => {
    if (!deleting) return;
    deleteMutation
      .mutateAsync(deleting.id)
      .then(() => {
        notifySuccess('Склад удалён', deleting.name);
        setDeleting(null);
      })
      .catch((error: unknown) => {
        notifyError('Не удалось удалить склад', error instanceof Error ? error.message : undefined);
      });
  };

  const rowActions = (warehouse: Warehouse): DropdownMenuItem[] => [
    {
      action: () => setEditing(warehouse),
      text: 'Изменить',
      iconStart: <Pencil width={16} height={16} />,
    },
    {
      action: () => setDeleting(warehouse),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} />,
    },
  ];

  const columns: TableColumnConfig<Warehouse>[] = [
    { id: 'name', name: 'Название', template: (warehouse) => <span className={styles.name}>{warehouse.name}</span> },
    {
      id: 'address',
      name: 'Адрес',
      template: (warehouse) => warehouse.address ?? '—',
    },
    {
      id: 'actions',
      name: '',
      template: (warehouse) => (
        <DropdownMenu
          aria-label={`Действия со складом «${warehouse.name}»`}
          items={rowActions(warehouse)}
        />
      ),
      width: 60,
    },
  ];

  let content: React.ReactNode;
  if (warehousesQuery.isLoading) {
    content = <SectionLoader />;
  } else if (warehousesQuery.isError) {
    content = (
      <ErrorState
        message={warehousesQuery.error.message}
        onRetry={() => void warehousesQuery.refetch()}
      />
    );
  } else if (!warehousesQuery.data || warehousesQuery.data.items.length === 0) {
    content = (
      <EmptyState
        title={search ? 'Ничего не найдено' : 'Складов пока нет'}
        description={search ? 'Измените поисковый запрос' : 'Добавьте первый склад'}
      />
    );
  } else {
    content = (
      <>
        <Table
          columns={columns}
          data={warehousesQuery.data.items}
          getRowId={(warehouse) => String(warehouse.id)}
          width="max"
          qa="warehouses-table"
        />
        <DataPagination page={warehousesQuery.data} onPageChange={paging.onPageChange} />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Склады"
        subtitle="Места хранения товарных остатков"
        actions={
          <Button view="action" onClick={() => setCreateOpen(true)} qa="warehouse-create-button">
            <Plus width={16} height={16} aria-hidden />
            Новый склад
          </Button>
        }
      />

      <FilterBar>
        <TextInput
          label="Поиск"
          placeholder="Название склада"
          value={inputValue}
          onUpdate={setInputValue}
          hasClear
          qa="warehouse-search"
        />
      </FilterBar>

      <ContentCard className={styles.tableCard} ariaLabel="Список складов">
        {content}
      </ContentCard>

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
          <>
            Склад <b>{deleting?.name}</b> будет удалён. Движения по нему сохранятся без склада.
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
