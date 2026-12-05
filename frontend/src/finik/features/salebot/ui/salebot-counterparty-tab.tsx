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
import { Button, Label, Text, TextArea } from '@gravity-ui/uikit';
import type { SalebotMessage } from '../../../entities/salebot';
import { EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import {
  useSalebotCounterpartyQuery,
  useSendSalebotMessageMutation,
} from '../api/salebot-api';
import styles from './salebot-counterparty-tab.module.css';

/** Вкладка «Salebot» в карточке контрагента. */
export function SalebotCounterpartyTab({ counterpartyId }: { counterpartyId: number }) {
  const query = useSalebotCounterpartyQuery(counterpartyId);

  if (query.isLoading) return <SectionLoader />;
  if (query.isError || !query.data) {
    return (
      <ErrorState
        message={query.error ? errorToMessage(query.error) : 'Salebot недоступен'}
        onRetry={() => void query.refetch()}
      />
    );
  }

  if (query.data.clients.length === 0) {
    return (
      <EmptyState
        title="Salebot-клиент не найден"
        description="Клиент появится здесь после webhook из Salebot или синхронизации"
      />
    );
  }

  return (
    <div className={styles.root}>
      <div className={styles.metrics}>
        <Metric label="Сообщений" value={String(query.data.metrics.messagesCount)} />
        <Metric label="Последнее" value={query.data.metrics.lastMessageAt ?? '—'} />
        <Metric label="Этап воронки" value={query.data.metrics.currentFunnelStage ?? '—'} />
      </div>
      {query.data.clients.map(({ client, messages }) => (
        <div key={client.id} className={styles.clientBlock}>
          <div className={styles.clientHeader}>
            <Text variant="subheader-2">{client.name ?? `Salebot #${client.externalClientId}`}</Text>
            <div className={styles.badges}>
              <Label theme="success" size="xs">Salebot</Label>
              {client.currentFunnelStage ? <Label theme="info" size="xs">{client.currentFunnelStage}</Label> : null}
              {client.phone ? <Text color="secondary">{client.phone}</Text> : null}
            </div>
          </div>
          <div className={styles.messages}>
            {messages.length === 0 ? (
              <Text color="secondary">Сообщений пока нет.</Text>
            ) : (
              messages.slice(0, 10).map((message) => <MessageBubble key={message.id} message={message} />)
            )}
          </div>
          <Composer clientId={client.id} onSent={() => void query.refetch()} />
        </div>
      ))}
    </div>
  );
}

function Metric({ label, value }: { label: string; value: string }) {
  return (
    <div className={styles.metric}>
      <Text color="secondary" variant="caption-1">{label}</Text>
      <Text variant="subheader-1">{value}</Text>
    </div>
  );
}

function MessageBubble({ message }: { message: SalebotMessage }) {
  const inbound = message.direction === 'in';
  return (
    <div className={inbound ? styles.bubbleIn : styles.bubbleOut}>
      <Text>{message.text ?? 'Вложение'}</Text>
      <Text color="secondary" variant="caption-1">
        {new Date(message.sentAt).toLocaleString('ru-RU')}
      </Text>
    </div>
  );
}

function Composer({ clientId, onSent }: { clientId: number; onSent: () => void }) {
  const mutation = useSendSalebotMessageMutation(clientId);
  const canSend = usePermission(PERMISSIONS.salebotSend);
  const [text, setText] = useState('');

  if (!canSend) {
    return null;
  }

  return (
    <div className={styles.composer}>
      <TextArea
        value={text}
        onUpdate={setText}
        placeholder="Написать в Salebot"
        minRows={2}
        qa={`salebot-counterparty-message-${clientId}`}
      />
      <Button
        view="action"
        loading={mutation.isPending}
        disabled={text.trim() === ''}
        onClick={() =>
          mutation.mutate(text.trim(), {
            onSuccess: () => {
              setText('');
              notifySuccess('Сообщение отправлено');
              onSent();
            },
            onError: (error) => notifyError('Не удалось отправить сообщение', errorToMessage(error)),
          })
        }
        qa={`salebot-counterparty-send-${clientId}`}
      >
        Отправить
      </Button>
    </div>
  );
}
