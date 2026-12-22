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

import { useMemo, useState } from 'react';
import { Button, Checkbox, Label, Table, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import { AppDrawer as Drawer } from '@/finik/shared/ui/app-dialog';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowRotateRight } from '@gravity-ui/icons';
import type { SalebotClient, SalebotMessage } from '@/finik/entities/salebot';
import {
  DataPagination,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  SectionLoader,
} from '@/finik/shared/ui';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { usePageState } from '@/finik/shared/lib/use-pagination';
import { PERMISSIONS, usePermission } from '@/finik/shared/lib/permissions';
import {
  useSalebotClientMessagesQuery,
  useSalebotClientsQuery,
  useSendSalebotMessageMutation,
  useSyncSalebotClientsMutation,
} from '../api/salebot-api';
import styles from './salebot-clients-page.module.css';

function formatDateTime(value: string | null): string {
  if (!value) return '—';
  return new Date(value).toLocaleString('ru-RU');
}

/** Страница синхронизированных клиентов Salebot. */
export function SalebotClientsPage() {
  const page = usePageState(50);
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [unmatchedOnly, setUnmatchedOnly] = useState(false);
  const [selected, setSelected] = useState<SalebotClient | null>(null);

  const filters = useMemo(
    () => ({
      search,
      unmatched: unmatchedOnly ? true : null,
      page: page.page,
      perPage: page.perPage,
    }),
    [search, unmatchedOnly, page.page, page.perPage],
  );
  const clientsQuery = useSalebotClientsQuery(filters);
  const syncMutation = useSyncSalebotClientsMutation();
  const canSync = usePermission(PERMISSIONS.salebotSync);

  const columns: TableColumnConfig<SalebotClient>[] = [
    {
      id: 'name',
      name: 'Клиент',
      template: (client) => (
        <div className={styles.clientCell}>
          <Text>{client.name ?? `Salebot #${client.externalClientId}`}</Text>
          <Text color="secondary" variant="body-1">
            id {client.externalClientId}
            {client.platformId ? ` · ${client.platformId}` : ''}
          </Text>
        </div>
      ),
    },
    {
      id: 'contacts',
      name: 'Контакты',
      template: (client) => (
        <div className={styles.clientCell}>
          <Text>{client.phone ?? '—'}</Text>
          <Text color="secondary" variant="body-1">{client.email ?? '—'}</Text>
        </div>
      ),
    },
    {
      id: 'match',
      name: 'CRM',
      template: (client) =>
        client.matched ? (
          <Label theme="success" size="xs">сматчен</Label>
        ) : (
          <Label theme="warning" size="xs">не сматчен</Label>
        ),
    },
    {
      id: 'stage',
      name: 'Этап Salebot',
      template: (client) => client.currentFunnelStage ?? '—',
    },
    {
      id: 'lastMessage',
      name: 'Последнее сообщение',
      template: (client) => formatDateTime(client.lastMessageAt),
    },
  ];

  let content: React.ReactNode;
  if (clientsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (clientsQuery.isError) {
    content = (
      <ErrorState
        message={errorToMessage(clientsQuery.error)}
        onRetry={() => void clientsQuery.refetch()}
      />
    );
  } else if (!clientsQuery.data || clientsQuery.data.items.length === 0) {
    content = (
      <EmptyState
        title="Клиентов Salebot нет"
        description="Настройте Webhook URL в Salebot или запустите синхронизацию"
      />
    );
  } else {
    content = (
      <>
        <Table
          columns={columns}
          data={clientsQuery.data.items}
          getRowId={(client) => String(client.id)}
          onRowClick={(client) => setSelected(client)}
          width="max"
          qa="salebot-clients-table"
        />
        <DataPagination page={clientsQuery.data} onPageChange={page.onPageChange} />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Клиенты Salebot"
        subtitle="Сообщения и матчинг с контрагентами и контактами Finik"
        actions={
          canSync ? (
            <Button
              view="action"
              loading={syncMutation.isPending}
              onClick={() =>
                syncMutation.mutate(
                  { limit: 500, maxPages: 20 },
                  {
                    onSuccess: (result) => notifySuccess('Синхронизация завершена', `Страниц: ${result.pages}`),
                    onError: (error) => notifyError('Не удалось синхронизировать клиентов', errorToMessage(error)),
                  },
                )
              }
              qa="salebot-sync-clients"
            >
              <ArrowRotateRight width={16} height={16} />
              Синхронизировать
            </Button>
          ) : null
        }
      />

      <FilterBar>
        <TextInput
          value={searchInput}
          onUpdate={(value) => {
            setSearchInput(value);
            setSearch(value.trim());
            page.reset();
          }}
          placeholder="Имя, телефон, email или id"
          qa="salebot-search"
          className={styles.search}
        />
        <Checkbox
          checked={unmatchedOnly}
          onUpdate={(checked) => {
            setUnmatchedOnly(checked);
            page.reset();
          }}
          qa="salebot-unmatched-only"
        >
          Только несматченные
        </Checkbox>
      </FilterBar>

      {content}

      <ClientDrawer client={selected} onClose={() => setSelected(null)} />
    </div>
  );
}

function ClientDrawer({ client, onClose }: { client: SalebotClient | null; onClose: () => void }) {
  const messagesQuery = useSalebotClientMessagesQuery(client?.id ?? null, 1, 100);
  const sendMutation = useSendSalebotMessageMutation(client?.id ?? 0);
  const canSend = usePermission(PERMISSIONS.salebotSend);
  const [text, setText] = useState('');

  return (
    <Drawer
      open={client !== null}
      onOpenChange={(next) => {
        if (!next) onClose();
      }}
      placement="right"
      size={520}
      contentOverflow="visible"
      qa="salebot-client-drawer"
    >
      {client ? (
        <div className={styles.drawer}>
          <div>
            <Text variant="header-2">{client.name ?? `Salebot #${client.externalClientId}`}</Text>
            <Text color="secondary">
              {client.phone ?? '—'} · {client.email ?? '—'}
            </Text>
            <div className={styles.badges}>
              <Label theme={client.matched ? 'success' : 'warning'} size="xs">
                {client.matched ? 'сматчен с CRM' : 'не сматчен'}
              </Label>
              {client.currentFunnelStage ? (
                <Label theme="info" size="xs">{client.currentFunnelStage}</Label>
              ) : null}
            </div>
          </div>

          <div className={styles.messages}>
            {messagesQuery.isLoading ? <SectionLoader /> : null}
            {messagesQuery.isError ? (
              <ErrorState message={errorToMessage(messagesQuery.error)} onRetry={() => void messagesQuery.refetch()} />
            ) : null}
            {(messagesQuery.data?.items ?? []).map((message) => (
              <MessageBubble key={message.id} message={message} />
            ))}
            {messagesQuery.data && messagesQuery.data.items.length === 0 ? (
              <Text color="secondary">Сообщений пока нет.</Text>
            ) : null}
          </div>

          {canSend ? (
            <div className={styles.composer}>
              <TextArea
              value={text}
              onUpdate={setText}
              placeholder="Текст сообщения"
              minRows={3}
                qa="salebot-message-text"
              />
              <Button
              view="action"
              loading={sendMutation.isPending}
              disabled={text.trim() === ''}
              onClick={() =>
                sendMutation.mutate(text.trim(), {
                  onSuccess: () => {
                    setText('');
                    notifySuccess('Сообщение отправлено');
                    void messagesQuery.refetch();
                  },
                  onError: (error) => notifyError('Не удалось отправить сообщение', errorToMessage(error)),
                })
              }
                qa="salebot-send-message"
              >
                Отправить
              </Button>
            </div>
          ) : null}
        </div>
      ) : null}
    </Drawer>
  );
}

function MessageBubble({ message }: { message: SalebotMessage }) {
  const inbound = message.direction === 'in';
  return (
    <div className={inbound ? styles.bubbleIn : styles.bubbleOut}>
      <Text>{message.text ?? 'Вложение'}</Text>
      <Text color="secondary" variant="caption-1">
        {formatDateTime(message.sentAt)}
        {message.errorMessage ? ` · ошибка: ${message.errorMessage}` : ''}
      </Text>
    </div>
  );
}
