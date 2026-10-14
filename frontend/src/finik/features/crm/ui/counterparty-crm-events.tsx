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
import {
  CRM_EVENT_STATUS_LABELS,
  CRM_EVENT_STATUS_THEME,
  CRM_EVENT_TYPE_LABELS,
  CRM_PROVIDER_LABELS,
} from '../../../entities/crm';
import type { CrmEvent } from '../../../entities/crm';
import { ContentCard, EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { formatDateTimeRu } from '../../../shared/lib/date';
import { errorToMessage } from '../../../shared/lib/form';
import { formatKopecks } from '../../../shared/lib/money';
import { useCounterpartyCrmEventsQuery } from '../api/crm-api';
import styles from './counterparty-crm-events.module.css';

/** Вкладка «Сделки из CRM» карточки контрагента: журнал связанных событий. */
export function CounterpartyCrmEventsTab({ counterpartyId }: { counterpartyId: number }) {
  const query = useCounterpartyCrmEventsQuery(counterpartyId);

  const columns: TableColumnConfig<CrmEvent>[] = [
    {
      id: 'createdAt',
      name: 'Получено',
      width: '18%',
      template: (event) => formatDateTimeRu(event.createdAt),
    },
    {
      id: 'provider',
      name: 'Провайдер',
      width: '12%',
      template: (event) => CRM_PROVIDER_LABELS[event.provider] ?? event.provider,
    },
    {
      id: 'eventType',
      name: 'Событие',
      width: '20%',
      template: (event) => CRM_EVENT_TYPE_LABELS[event.eventType] ?? event.eventType,
    },
    {
      id: 'status',
      name: 'Статус',
      width: '14%',
      template: (event) => (
        <Label theme={CRM_EVENT_STATUS_THEME[event.status] ?? 'normal'} size="xs">
          {CRM_EVENT_STATUS_LABELS[event.status] ?? event.status}
        </Label>
      ),
    },
    {
      id: 'amount',
      name: 'Сумма',
      width: '14%',
      template: (event) => (event.amount === null ? '—' : formatKopecks(event.amount, event.currency ?? 'RUB')),
    },
    {
      id: 'deal',
      name: 'Сделка',
      width: '22%',
      template: (event) => event.dealName ?? '—',
    },
  ];

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return <ErrorState message={errorToMessage(query.error)} onRetry={() => void query.refetch()} />;
  }

  const items = query.data?.items ?? [];

  return (
    <div className={styles.wrapper}>
      {items.length === 0 ? (
        <EmptyState
          title="Сделок из CRM нет"
          description="События появятся здесь, когда CRM пришлёт webhook по сделке этого контрагента."
        />
      ) : (
        <>
          <Text variant="body-1" className={styles.hint}>
            Всего событий: {query.data?.total ?? items.length}
          </Text>
          <ContentCard>
            <Table
              width="max"
              data={items}
              columns={columns}
              getRowId={(event) => String(event.id)}
              qa="counterparty-crm-events-table"
            />
          </ContentCard>
        </>
      )}
    </div>
  );
}
