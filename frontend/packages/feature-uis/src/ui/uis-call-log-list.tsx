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
import { CircleInfo } from '@gravity-ui/icons';
import type { UisCallLog, UisCallStatus } from '../entities';
import { formatDateTimeRu } from '@/finik/shared/lib/date';
import { EmptyState, ErrorState, SectionLoader } from '@/finik/shared/ui';
import { useUisCallLogsQuery } from '../api/uis-api';

const STATUS_THEME: Record<UisCallStatus, 'success' | 'warning' | 'danger' | 'info'> = {
  ringing: 'info',
  answered: 'info',
  completed: 'success',
  missed: 'warning',
  failed: 'danger',
};

function formatDuration(seconds: number): string {
  if (seconds <= 0) {
    return '—';
  }
  const minutes = Math.floor(seconds / 60);
  const rest = seconds % 60;
  return `${minutes}:${String(rest).padStart(2, '0')}`;
}

function counterpartyNumber(call: UisCallLog): string {
  return call.direction === 'in' ? call.fromNumber ?? '—' : call.toNumber ?? '—';
}

const columns: TableColumnConfig<UisCallLog>[] = [
  {
    id: 'direction',
    name: 'Направление',
    template: (call) => (
      <Label size="s" theme={call.direction === 'in' ? 'info' : 'unknown'}>
        {call.directionLabel}
      </Label>
    ),
  },
  { id: 'number', name: 'Номер', template: (call) => counterpartyNumber(call) },
  {
    id: 'status',
    name: 'Статус',
    template: (call) => (
      <Label size="s" theme={STATUS_THEME[call.status]}>
        {call.statusLabel}
      </Label>
    ),
  },
  {
    id: 'startedAt',
    name: 'Когда',
    template: (call) => (call.startedAt ? formatDateTimeRu(call.startedAt) : '—'),
  },
  { id: 'duration', name: 'Длительность', align: 'end', template: (call) => formatDuration(call.durationSeconds) },
  {
    id: 'recording',
    name: 'Запись',
    template: (call) =>
      call.recordingUrl ? (
        <a href={call.recordingUrl} target="_blank" rel="noreferrer">
          Прослушать
        </a>
      ) : (
        <Text color="secondary">—</Text>
      ),
  },
];

interface UisCallLogListProps {
  counterpartyId?: number | null;
  dealId?: number | null;
  limit?: number;
  title?: string;
  table?: boolean;
}

/** Последние звонки по контрагенту или сделке. */
export function UisCallLogList({
  counterpartyId,
  dealId,
  limit = 5,
  title = 'Звонки',
  table = false,
}: UisCallLogListProps) {
  const callsQuery = useUisCallLogsQuery(
    { counterpartyId, dealId, perPage: limit },
    { enabled: counterpartyId != null || dealId != null },
  );

  let content: React.ReactNode;
  if (callsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (callsQuery.isError) {
    content = <ErrorState message={callsQuery.error.message} onRetry={() => void callsQuery.refetch()} />;
  } else if (!callsQuery.data || callsQuery.data.items.length === 0) {
    content = (
      <EmptyState
        icon={<CircleInfo width={40} height={40} aria-hidden />}
        title="Звонков пока нет"
        description="Звонки появятся после синхронизации с UIS"
      />
    );
  } else if (table) {
    content = (
      <Table
        columns={columns}
        data={callsQuery.data.items}
        getRowId={(call) => String(call.id)}
        width="max"
        qa="uis-call-log-table"
      />
    );
  } else {
    content = (
      <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
        {callsQuery.data.items.map((call) => (
          <div key={call.id} style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 2 }}>
              <Text variant="body-2">
                {call.direction === 'in' ? 'Входящий' : 'Исходящий'} · {counterpartyNumber(call)}
              </Text>
              <Text variant="caption-2" color="secondary">
                {call.startedAt ? formatDateTimeRu(call.startedAt) : '—'} · {call.statusLabel}
              </Text>
            </div>
            <Text variant="body-2">{formatDuration(call.durationSeconds)}</Text>
          </div>
        ))}
      </div>
    );
  }

  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
      <Text variant="subheader-2">{title}</Text>
      {content}
    </div>
  );
}
