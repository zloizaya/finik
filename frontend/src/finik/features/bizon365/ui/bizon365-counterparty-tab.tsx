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

import { Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import type { Bizon365Order, Bizon365Viewer } from '../../../entities/bizon365';
import { ContentCard, EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { errorToMessage } from '../../../shared/lib/form';
import { formatKopecks } from '../../../shared/lib/money';
import { useBizon365CounterpartyActivityQuery } from '../api/bizon365-api';

function formatDateTime(value: string | null): string {
  if (!value) return '—';
  return new Date(value).toLocaleString('ru-RU');
}

export function Bizon365CounterpartyTab({ counterpartyId }: { counterpartyId: number }) {
  const query = useBizon365CounterpartyActivityQuery(counterpartyId);

  if (query.isLoading) return <SectionLoader />;
  if (query.isError || !query.data) {
    return (
      <ErrorState
        message={query.error ? errorToMessage(query.error) : 'Активность Bizon365 недоступна'}
        onRetry={() => void query.refetch()}
      />
    );
  }

  const { activity, viewers, orders } = query.data;
  const viewerColumns: TableColumnConfig<Bizon365Viewer>[] = [
    { id: 'date', name: 'Вебинар', template: (item) => `#${item.webinarId}` },
    {
      id: 'viewer',
      name: 'Зритель',
      template: (item) => item.username ?? item.email ?? item.externalViewerId,
    },
    {
      id: 'finished',
      name: 'Дошёл',
      template: (item) => (item.finished ? <Label theme="success" size="xs">да</Label> : <Label theme="warning" size="xs">нет</Label>),
    },
  ];
  const orderColumns: TableColumnConfig<Bizon365Order>[] = [
    { id: 'id', name: 'Заказ', template: (item) => item.externalOrderId },
    { id: 'amount', name: 'Сумма', align: 'end', template: (item) => formatKopecks(item.amountKopecks) },
    { id: 'date', name: 'Дата', template: (item) => formatDateTime(item.createdAt) },
    { id: 'status', name: 'Статус', template: (item) => item.status || '—' },
  ];

  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
      <ContentCard>
        <div style={{ display: 'flex', gap: 32, flexWrap: 'wrap' }}>
          <div>
            <Text color="secondary">Последний вебинар</Text>
            <Text variant="subheader-2">{formatDateTime(activity.lastWebinarAt)}</Text>
          </div>
          <div>
            <Text color="secondary">Посещено вебинаров</Text>
            <Text variant="subheader-2">{activity.webinarsAttendedCount}</Text>
          </div>
        </div>
      </ContentCard>

      <ContentCard>
        <Text variant="subheader-2">Последние вебинары</Text>
        {viewers.length === 0 ? (
          <EmptyState title="Нет вебинаров" description="Контрагент пока не сопоставлен со зрителями" />
        ) : (
          <Table
            columns={viewerColumns}
            data={viewers}
            getRowId={(item) => String(item.id)}
            width="max"
            qa="bizon365-counterparty-viewers"
          />
        )}
      </ContentCard>

      <ContentCard>
        <Text variant="subheader-2">Последние заказы</Text>
        {orders.length === 0 ? (
          <EmptyState title="Нет заказов" description="Заказы Bizon365 не сопоставлены с контрагентом" />
        ) : (
          <Table
            columns={orderColumns}
            data={orders}
            getRowId={(item) => String(item.id)}
            width="max"
            qa="bizon365-counterparty-orders"
          />
        )}
      </ContentCard>
    </div>
  );
}
