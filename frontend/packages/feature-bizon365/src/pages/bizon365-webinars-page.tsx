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

import { useState } from 'react';
import { Button, Label, Select, Table, Text } from '@gravity-ui/uikit';
import { AppDrawer as Drawer } from '@/finik/shared/ui/app-dialog';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowRotateRight, Persons } from '@gravity-ui/icons';
import type { Bizon365Order, Bizon365Viewer, Bizon365Webinar } from '@/finik/entities/bizon365';
import {
  DataPagination,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  SectionLoader,
} from '@/finik/shared/ui';
import { errorToMessage } from '@/finik/shared/lib/form';
import { formatKopecks } from '@/finik/shared/lib/money';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { usePageState } from '@/finik/shared/lib/use-pagination';
import { PERMISSIONS, usePermission } from '@/finik/shared/lib/permissions';
import {
  useBizon365OrdersQuery,
  useBizon365ViewersQuery,
  useBizon365WebinarsQuery,
  useMatchBizon365Mutation,
  useSyncBizon365OrdersMutation,
  useSyncBizon365ViewersMutation,
  useSyncBizon365WebinarsMutation,
} from '../api/bizon365-api';
import styles from './bizon365-webinars-page.module.css';

function formatDateTime(value: string | null): string {
  if (!value) return '—';
  return new Date(value).toLocaleString('ru-RU');
}

function formatDuration(seconds: number): string {
  const hours = Math.floor(seconds / 3600);
  const minutes = Math.floor((seconds % 3600) / 60);
  return hours > 0 ? `${hours} ч ${minutes} мин` : `${minutes} мин`;
}

export function Bizon365WebinarsPage() {
  const page = usePageState(50);
  const [type, setType] = useState<string | null>(null);
  const [selected, setSelected] = useState<Bizon365Webinar | null>(null);
  const webinarsQuery = useBizon365WebinarsQuery({
    type,
    page: page.page,
    perPage: page.perPage,
  });
  const ordersQuery = useBizon365OrdersQuery({ page: 1, perPage: 20 });
  const syncWebinars = useSyncBizon365WebinarsMutation();
  const syncOrders = useSyncBizon365OrdersMutation();
  const matchEntities = useMatchBizon365Mutation();
  const canSync = usePermission(PERMISSIONS.bizon365Sync);

  const webinarColumns: TableColumnConfig<Bizon365Webinar>[] = [
    { id: 'date', name: 'Дата', template: (item) => formatDateTime(item.startedAt) },
    { id: 'title', name: 'Вебинар', template: (item) => item.title },
    {
      id: 'type',
      name: 'Тип',
      template: (item) => (
        <Label theme={item.type === 'live' ? 'info' : 'normal'} size="xs">
          {item.typeLabel}
        </Label>
      ),
    },
    { id: 'externalId', name: 'ID Bizon365', template: (item) => item.externalId },
  ];

  const orderColumns: TableColumnConfig<Bizon365Order>[] = [
    { id: 'externalId', name: 'Заказ', template: (item) => item.externalOrderId },
    { id: 'amount', name: 'Сумма', align: 'end', template: (item) => formatKopecks(item.amountKopecks) },
    { id: 'status', name: 'Статус', template: (item) => item.status || '—' },
    { id: 'date', name: 'Дата', template: (item) => formatDateTime(item.createdAt) },
    {
      id: 'match',
      name: 'CRM',
      template: (item) =>
        item.matched ? <Label theme="success" size="xs">сматчен</Label> : <Label theme="warning" size="xs">не сматчен</Label>,
    },
  ];

  const run = (action: () => Promise<unknown>, message: string) => {
    void action()
      .then(() => notifySuccess(message))
      .catch((error: unknown) => notifyError('Ошибка Bizon365', errorToMessage(error)));
  };

  let content: React.ReactNode;
  if (webinarsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (webinarsQuery.isError) {
    content = (
      <ErrorState
        message={errorToMessage(webinarsQuery.error)}
        onRetry={() => void webinarsQuery.refetch()}
      />
    );
  } else if (!webinarsQuery.data || webinarsQuery.data.items.length === 0) {
    content = (
      <EmptyState
        title="Вебинаров нет"
        description="Настройте интеграцию и запустите синхронизацию"
      />
    );
  } else {
    content = (
      <>
        <Table
          columns={webinarColumns}
          data={webinarsQuery.data.items}
          getRowId={(item) => String(item.id)}
          onRowClick={setSelected}
          width="max"
          qa="bizon365-webinars-table"
        />
        <DataPagination page={webinarsQuery.data} onPageChange={page.onPageChange} />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Вебинары Bizon365"
        subtitle="Зрители, посещаемость и заказы из Bizon365"
        actions={
          canSync ? (
            <div className={styles.actions}>
              <Button
                view="action"
                loading={syncWebinars.isPending}
                onClick={() => run(() => syncWebinars.mutateAsync(), 'Вебинары синхронизированы')}
                qa="bizon365-sync-webinars"
              >
                <ArrowRotateRight width={16} height={16} />
                Вебинары
              </Button>
              <Button
                view="outlined"
                loading={syncOrders.isPending}
                onClick={() => run(() => syncOrders.mutateAsync({}), 'Заказы синхронизированы')}
                qa="bizon365-sync-orders"
              >
                Заказы
              </Button>
              <Button
                view="outlined"
                loading={matchEntities.isPending}
                onClick={() => run(() => matchEntities.mutateAsync(), 'Сопоставление выполнено')}
                qa="bizon365-match"
              >
                Сопоставить
              </Button>
            </div>
          ) : null
        }
      />

      <FilterBar>
        <Select
          value={type ? [type] : []}
          onUpdate={(values) => {
            setType(values[0] ?? null);
            page.reset();
          }}
          placeholder="Все типы"
          options={[
            { value: 'live', content: 'Live' },
            { value: 'auto', content: 'Автовебинар' },
          ]}
          width={220}
          qa="bizon365-type-filter"
        />
      </FilterBar>

      {content}

      <div className={styles.orders}>
        <Text variant="subheader-2">Последние заказы</Text>
        {ordersQuery.isLoading ? (
          <SectionLoader />
        ) : ordersQuery.isError ? (
          <ErrorState message={errorToMessage(ordersQuery.error)} onRetry={() => void ordersQuery.refetch()} />
        ) : !ordersQuery.data || ordersQuery.data.items.length === 0 ? (
          <EmptyState title="Заказов нет" description="Запустите синхронизацию заказов" />
        ) : (
          <Table
            columns={orderColumns}
            data={ordersQuery.data.items}
            getRowId={(item) => String(item.id)}
            width="max"
            qa="bizon365-orders-table"
          />
        )}
      </div>

      <ViewersDrawer webinar={selected} onClose={() => setSelected(null)} />
    </div>
  );
}

function ViewersDrawer({ webinar, onClose }: { webinar: Bizon365Webinar | null; onClose: () => void }) {
  const viewersQuery = useBizon365ViewersQuery(webinar?.id ?? null, 1, 100);
  const syncViewers = useSyncBizon365ViewersMutation();
  const canSync = usePermission(PERMISSIONS.bizon365Sync);

  const columns: TableColumnConfig<Bizon365Viewer>[] = [
    {
      id: 'viewer',
      name: 'Зритель',
      template: (item) => (
        <div>
          <Text>{item.username ?? item.email ?? item.externalViewerId}</Text>
          <Text color="secondary" variant="body-1">{item.phone ?? item.email ?? '—'}</Text>
        </div>
      ),
    },
    { id: 'duration', name: 'Просмотр', template: (item) => formatDuration(item.viewDurationSeconds) },
    {
      id: 'finished',
      name: 'Дошёл',
      template: (item) => (item.finished ? <Label theme="success" size="xs">да</Label> : <Label theme="warning" size="xs">нет</Label>),
    },
    { id: 'utm', name: 'UTM', template: (item) => item.utmSource ?? '—' },
    {
      id: 'match',
      name: 'CRM',
      template: (item) =>
        item.matched ? <Label theme="success" size="xs">сматчен</Label> : <Label theme="warning" size="xs">не сматчен</Label>,
    },
  ];

  return (
    <Drawer
      open={webinar !== null}
      onOpenChange={(next) => {
        if (!next) onClose();
      }}
      size={600}
    >
      {webinar ? (
        <div className={styles.drawer}>
          <Text variant="header-1">{webinar.title}</Text>
          <Text color="secondary">{formatDateTime(webinar.startedAt)}</Text>
          {canSync ? (
            <Button
              view="action"
              loading={syncViewers.isPending}
              onClick={() =>
                syncViewers.mutate(webinar.id, {
                  onSuccess: () => notifySuccess('Зрители синхронизированы'),
                  onError: (error) => notifyError('Не удалось синхронизировать зрителей', errorToMessage(error)),
                })
              }
              qa="bizon365-sync-viewers"
            >
              <Persons width={16} height={16} />
              Синхронизировать зрителей
            </Button>
          ) : null}
          {viewersQuery.isLoading ? (
            <SectionLoader />
          ) : viewersQuery.isError ? (
            <ErrorState message={errorToMessage(viewersQuery.error)} onRetry={() => void viewersQuery.refetch()} />
          ) : !viewersQuery.data || viewersQuery.data.items.length === 0 ? (
            <EmptyState title="Зрителей нет" description="Запустите синхронизацию зрителей" />
          ) : (
            <Table
              columns={columns}
              data={viewersQuery.data.items}
              getRowId={(item) => String(item.id)}
              width="max"
              qa="bizon365-viewers-table"
            />
          )}
        </div>
      ) : null}
    </Drawer>
  );
}
