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

import { useEffect, useMemo, useState } from 'react';
import { Button, Checkbox, Label, Select, Text, TextInput } from '@gravity-ui/uikit';
import { ArrowLeft, ArrowRotateRight } from '@gravity-ui/icons';
import {
  useImboxAmoOAuthStatusQuery,
  useImboxBulkStatusMutation,
  useImboxConversationQuery,
  useImboxConversationsQuery,
  useImboxFavoriteMutation,
  useImboxLinkMutation,
  useImboxMessagesQuery,
  useImboxParticipantsQuery,
  useImboxReadMutation,
  useImboxStatusMutation,
  useImboxUnlinkMutation,
} from '../../features/imbox/api/imbox-api';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { API_BASE } from '../../shared/config/env';
import { useDealsQuery } from '../../features/deals/api/deals-api';
import { useContactsQuery } from '../../features/contacts/api/contacts-api';
import { useCounterpartiesQuery } from '../../features/counterparties/api/counterparties-api';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { navigateToContact, navigateToCounterparty, navigateToDeal } from '../../app/router';
import { formatDateTimeRu } from '../../shared/lib/date';
import { errorToMessage } from '../../shared/lib/form';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { EmptyState, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import type {
  ImboxChannel,
  ImboxConversation,
  ImboxConversationStatus,
  ImboxLinkEntityType,
  ImboxMessage,
} from '../../entities/imbox';
import styles from './imbox-page.module.css';

const STATUS_OPTIONS: Array<{ value: ImboxConversationStatus | ''; content: string }> = [
  { value: '', content: 'Все статусы' },
  { value: 'open', content: 'Открытые' },
  { value: 'needs_reply', content: 'Требует ответа' },
  { value: 'no_reply_needed', content: 'Не требует ответа' },
  { value: 'closed', content: 'Закрытые' },
];

const STATUS_ACTIONS: Array<{ value: ImboxConversationStatus; content: string }> = [
  { value: 'open', content: 'Открыть' },
  { value: 'needs_reply', content: 'Требует ответа' },
  { value: 'no_reply_needed', content: 'Не требует ответа' },
  { value: 'closed', content: 'Закрыть' },
];

const CHANNEL_OPTIONS = [
  { value: '', content: 'Все каналы' },
  { value: 'telegram', content: 'Telegram' },
  { value: 'whatsapp', content: 'WhatsApp' },
  { value: 'viber', content: 'Viber' },
  { value: 'website', content: 'Сайт' },
  { value: 'amocrm', content: 'amoCRM' },
  { value: 'max', content: 'MAX' },
  { value: 'other', content: 'Другое' },
];

const LINK_TYPE_OPTIONS: Array<{ value: ImboxLinkEntityType; content: string }> = [
  { value: 'deal', content: 'Сделка' },
  { value: 'contact', content: 'Контакт' },
  { value: 'counterparty', content: 'Контрагент' },
];

function conversationTitle(conversation: ImboxConversation): string {
  return (
    conversation.contactName ??
    conversation.counterpartyName ??
    conversation.dealTitle ??
    conversation.subject ??
    `Диалог #${conversation.id}`
  );
}

function statusTheme(status: ImboxConversationStatus): 'info' | 'success' | 'warning' | 'danger' | 'normal' {
  switch (status) {
    case 'needs_reply':
      return 'warning';
    case 'no_reply_needed':
      return 'info';
    case 'closed':
      return 'normal';
    default:
      return 'success';
  }
}

function messageMediaLabel(message: ImboxMessage): string {
  switch (message.mediaType) {
    case 'image':
      return 'Изображение';
    case 'video':
      return 'Видео';
    case 'audio':
      return 'Аудио';
    case 'file':
      return 'Файл';
    case 'sticker':
      return 'Стикер';
    case 'location':
      return 'Геолокация';
    case 'contact':
      return 'Контакт';
    default:
      return 'Вложение';
  }
}

function formatMessageTime(value: string): string {
  if (value.length >= 16) {
    return value.slice(11, 16);
  }
  return formatDateTimeRu(value);
}

function MessageBubble({ message }: { message: ImboxMessage }) {
  const incoming = message.direction === 'in';
  return (
    <div className={`${styles.message} ${incoming ? styles.messageIn : styles.messageOut}`}>
      <div className={`${styles.bubble} ${incoming ? '' : styles.bubbleOut}`}>
        {message.text ? <div>{message.text}</div> : null}
        {message.mediaUrl ? (
          <a className={styles.media} href={message.mediaUrl} target="_blank" rel="noreferrer">
            {messageMediaLabel(message)}
          </a>
        ) : null}
      </div>
      <div className={styles.messageMeta}>
        <span>{message.senderName ?? (incoming ? 'Клиент' : 'Сотрудник')}</span>
        <span>{formatMessageTime(message.createdAt)}</span>
      </div>
    </div>
  );
}

function LinkEntityForm({ conversationId }: { conversationId: number }) {
  const [linkType, setLinkType] = useState<ImboxLinkEntityType>('deal');
  const [entityId, setEntityId] = useState('');
  const linkMutation = useImboxLinkMutation(conversationId);

  const dealsQuery = useDealsQuery({ page: 1, perPage: 100 }, { enabled: linkType === 'deal' });
  const contactsQuery = useContactsQuery({ page: 1, perPage: 100 }, linkType === 'contact');
  const counterpartiesQuery = useCounterpartiesQuery(
    { page: 1, perPage: 100 },
    linkType === 'counterparty',
  );

  const options = useMemo(() => {
    if (linkType === 'deal') {
      return (dealsQuery.data?.items ?? []).map((deal) => ({
        value: String(deal.id),
        content: deal.title,
      }));
    }
    if (linkType === 'contact') {
      return (contactsQuery.data?.items ?? []).map((contact) => ({
        value: String(contact.id),
        content: contact.fullName,
      }));
    }
    return (counterpartiesQuery.data?.items ?? []).map((counterparty) => ({
      value: String(counterparty.id),
      content: counterparty.name,
    }));
  }, [linkType, dealsQuery.data, contactsQuery.data, counterpartiesQuery.data]);

  return (
    <div className={styles.cardSection}>
      <div className={styles.cardSectionTitle}>Привязать сущность</div>
      <Select
        value={[linkType]}
        onUpdate={(values) => {
          setLinkType((values[0] as ImboxLinkEntityType | undefined) ?? 'deal');
          setEntityId('');
        }}
        options={LINK_TYPE_OPTIONS}
        width="max"
        qa="imbox-link-type"
      />
      <Select
        value={entityId === '' ? [] : [entityId]}
        onUpdate={(values) => setEntityId(values[0] ?? '')}
        options={options}
        placeholder={options.length === 0 ? 'Нет доступных значений' : 'Выберите значение'}
        width="max"
        qa="imbox-link-entity"
      />
      <Button
        view="action"
        disabled={entityId === ''}
        loading={linkMutation.isPending}
        onClick={() => {
          linkMutation.mutate(
            { entityType: linkType, entityId: Number(entityId) },
            {
              onSuccess: () => {
                notifySuccess('Беседа привязана');
                setEntityId('');
              },
              onError: (error) => notifyError('Не удалось привязать', errorToMessage(error)),
            },
          );
        }}
        qa="imbox-link-submit"
      >
        Привязать
      </Button>
    </div>
  );
}

function ImboxAmoOAuthNotice() {
  const roles = useAuthStore((state) => state.roles);
  const isAdmin = roles.includes('admin');
  const oauthQuery = useImboxAmoOAuthStatusQuery({ enabled: isAdmin });

  if (!isAdmin) return null;
  if (oauthQuery.isLoading) return <SectionLoader />;
  if (oauthQuery.isError || !oauthQuery.data) {
    return (
      <div className={`${styles.oauthNotice} ${styles.oauthWarning}`} data-qa="imbox-oauth-error">
        <Text>
          {oauthQuery.error
            ? `Не удалось проверить OAuth amoCRM: ${errorToMessage(oauthQuery.error)}`
            : 'Состояние OAuth amoCRM недоступно.'}
        </Text>
      </div>
    );
  }

  const state = oauthQuery.data;

  if (!state.configured) {
    return (
      <div className={`${styles.oauthNotice} ${styles.oauthWarning}`} data-qa="imbox-oauth-not-configured">
        <div>
          <Text variant="subheader-1">OAuth amoCRM не настроен</Text>
          <Text color="secondary">
            Заполните {state.missingConfiguration.join(', ')} в «Настройки → CRM → Подключение
            amoCRM». Redirect URI и возврат в интерфейс определяются автоматически по текущему
            хосту. Без OAuth история чатов недоступна: долгоживущий токен не может запросить scope
            external_chat_history.
          </Text>
        </div>
      </div>
    );
  }

  const connected = state.status === 'connected' && state.hasChatHistoryScope;
  const startOAuth = (): void => {
    const returnUrl = `${window.location.origin}/#/imbox?amocrm=connected`;
    // Полный переход нужен, чтобы браузер ушёл на amoCRM и вернулся на callback.
    // eslint-disable-next-line @next/next/no-location-assign-relative-destination
    window.location.href = `${API_BASE}${state.reauthUrl}?returnUrl=${encodeURIComponent(returnUrl)}`;
  };

  return (
    <div
      className={`${styles.oauthNotice} ${connected ? styles.oauthConnected : styles.oauthWarning}`}
      data-qa="imbox-oauth-notice"
    >
      <div>
        <Text variant="subheader-1">
          {connected ? 'amoCRM OAuth подключён' : 'Нужна авторизация amoCRM для доступа к чатам'}
        </Text>
        <Text color="secondary">
          {connected
            ? `Scope external_chat_history выдан. Токен действует до ${
                state.accessExpiresAt ? formatDateTimeRu(state.accessExpiresAt) : '—'
              }.`
            : 'Нажмите кнопку и разрешите доступ к истории внешних чатов. Если доступ уже выдавался, авторизуйтесь заново после изменения scope интеграции.'}
        </Text>
        {state.lastError ? <Text color="danger">{state.lastError}</Text> : null}
      </div>
      <Button
        view={connected ? 'outlined' : 'action'}
        onClick={startOAuth}
        qa="imbox-oauth-start"
      >
        Авторизоваться в amoCRM для доступа к чатам
      </Button>
    </div>
  );
}

export function ImboxPage() {
  const enabled = useModuleEnabled('imbox');
  const [status, setStatus] = useState<ImboxConversationStatus | ''>('open');
  const [channel, setChannel] = useState<ImboxChannel | ''>('');
  const [favoriteOnly, setFavoriteOnly] = useState(false);
  const [search, setSearch] = useState('');
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set());

  const conversationsQuery = useImboxConversationsQuery(
    {
      status: status === '' ? null : status,
      channel: channel === '' ? null : channel,
      isFavorite: favoriteOnly ? true : null,
      search,
      page: 1,
      perPage: 100,
    },
    { enabled, refetchInterval: 5000 },
  );

  const conversations = useMemo(() => conversationsQuery.data?.items ?? [], [conversationsQuery.data]);
  const effectiveSelectedId = useMemo(() => {
    if (selectedId !== null && conversations.some((conversation) => conversation.id === selectedId)) {
      return selectedId;
    }
    return conversations[0]?.id ?? null;
  }, [conversations, selectedId]);

  const conversationQuery = useImboxConversationQuery(effectiveSelectedId);
  const messagesQuery = useImboxMessagesQuery(effectiveSelectedId, { refetchInterval: 5000 });
  const participantsQuery = useImboxParticipantsQuery(effectiveSelectedId);
  const statusMutation = useImboxStatusMutation(effectiveSelectedId ?? 0);
  const favoriteMutation = useImboxFavoriteMutation(effectiveSelectedId ?? 0);
  const readMutation = useImboxReadMutation(effectiveSelectedId ?? 0);
  const unlinkMutation = useImboxUnlinkMutation(effectiveSelectedId ?? 0);
  const bulkMutation = useImboxBulkStatusMutation();

  const conversation =
    conversationQuery.data ?? conversations.find((item) => item.id === effectiveSelectedId);
  const messages = useMemo(
    () => [...(messagesQuery.data ?? [])].sort((left, right) => left.createdAt.localeCompare(right.createdAt)),
    [messagesQuery.data],
  );

  useEffect(() => {
    if (
      conversation &&
      conversation.unreadCount > 0 &&
      effectiveSelectedId !== null &&
      !readMutation.isPending
    ) {
      readMutation.mutate();
    }
  }, [conversation, effectiveSelectedId, readMutation]);

  if (!enabled) {
    return (
      <EmptyState
        title="Модуль Imbox выключен"
        description="Включите модуль в настройках модулей."
      />
    );
  }

  const toggleSelected = (id: number): void => {
    setSelectedIds((previous) => {
      const next = new Set(previous);
      if (next.has(id)) {
        next.delete(id);
      } else {
        next.add(id);
      }
      return next;
    });
  };

  const bulkStatus = (nextStatus: ImboxConversationStatus): void => {
    if (selectedIds.size === 0) return;
    bulkMutation.mutate(
      { ids: [...selectedIds], status: nextStatus },
      {
        onSuccess: (result) => {
          notifySuccess(`Обновлено бесед: ${result.updated}`);
          setSelectedIds(new Set());
        },
        onError: (error) => notifyError('Не удалось обновить', errorToMessage(error)),
      },
    );
  };

  let listContent: React.ReactNode;
  if (conversationsQuery.isLoading) {
    listContent = <SectionLoader />;
  } else if (conversationsQuery.isError) {
    listContent = (
      <ErrorState
        message={conversationsQuery.error.message}
        onRetry={() => void conversationsQuery.refetch()}
      />
    );
  } else if (conversations.length === 0) {
    listContent = (
      <div className={styles.empty}>
        <Text color="secondary">Бесед нет. Выполните синхронизацию с amoCRM.</Text>
      </div>
    );
  } else {
    listContent = (
      <div className={styles.list}>
        {conversations.map((item) => (
          <div
            key={item.id}
            role="button"
            tabIndex={0}
            className={`${styles.row} ${item.id === effectiveSelectedId ? styles.rowActive : ''}`}
            onClick={() => setSelectedId(item.id)}
            onKeyDown={(event) => {
              if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                setSelectedId(item.id);
              }
            }}
            data-qa={`imbox-conversation-${item.id}`}
          >
            <div onClick={(event) => event.stopPropagation()}>
              <Checkbox
                checked={selectedIds.has(item.id)}
                onUpdate={() => toggleSelected(item.id)}
                qa={`imbox-select-${item.id}`}
              />
            </div>
            <div className={styles.rowMain}>
              <div className={styles.rowTop}>
                <span className={styles.rowTitle}>{conversationTitle(item)}</span>
                <span className={styles.rowTime}>
                  {item.lastMessageAt ? formatDateTimeRu(item.lastMessageAt) : '—'}
                </span>
              </div>
              <div className={styles.rowMeta}>
                <Label size="s" theme="info">
                  {item.channelLabel}
                </Label>
                <Label size="s" theme={statusTheme(item.status)}>
                  {item.statusLabel}
                </Label>
                {item.isFavorite ? <span className={styles.star}>★</span> : null}
                {item.unreadCount > 0 ? <span className={styles.unread}>{item.unreadCount}</span> : null}
              </div>
              <div className={styles.rowPreview}>{item.lastMessagePreview ?? 'Нет сообщений'}</div>
            </div>
          </div>
        ))}
      </div>
    );
  }

  let chatContent: React.ReactNode;
  if (effectiveSelectedId === null) {
    chatContent = (
      <div className={styles.empty}>
        <Text color="secondary">Выберите беседу слева</Text>
      </div>
    );
  } else if (messagesQuery.isLoading || conversationQuery.isLoading) {
    chatContent = <SectionLoader />;
  } else if (messagesQuery.isError || conversationQuery.isError) {
    chatContent = (
      <ErrorState
        message={(messagesQuery.error ?? conversationQuery.error)?.message ?? 'Ошибка загрузки'}
        onRetry={() => {
          void messagesQuery.refetch();
          void conversationQuery.refetch();
        }}
      />
    );
  } else {
    chatContent = (
      <>
        <div className={styles.chatHead}>
          <div className={styles.chatTitleRow}>
            <span className={styles.chatTitle}>
              {conversation ? conversationTitle(conversation) : `Беседа #${effectiveSelectedId}`}
            </span>
            <Button
              view="flat"
              onClick={() => {
                if (!conversation) return;
                favoriteMutation.mutate(!conversation.isFavorite);
              }}
              qa="imbox-favorite"
            >
              {conversation?.isFavorite ? '★ В избранном' : '☆ В избранное'}
            </Button>
          </div>
          <div className={styles.filters}>
            <Select
              value={conversation ? [conversation.status] : []}
              onUpdate={(values) => {
                const next = values[0];
                if (next) statusMutation.mutate(next as ImboxConversationStatus);
              }}
              options={STATUS_ACTIONS}
              width={180}
              qa="imbox-status"
            />
            <Button
              view="outlined"
              onClick={() => readMutation.mutate()}
              qa="imbox-read"
            >
              Отметить прочитанным
            </Button>
          </div>
          <div className={styles.participants}>
            {(participantsQuery.data ?? []).map((participant) => (
              <Label key={participant.id} size="s" theme={participant.participantType === 'client' ? 'info' : 'normal'}>
                {participant.name ?? participant.phone ?? participant.externalParticipantId}
              </Label>
            ))}
          </div>
        </div>
        <div className={styles.messages}>
          {messages.length === 0 ? (
            <div className={styles.empty}>
              <Text color="secondary">Сообщений нет</Text>
            </div>
          ) : (
            messages.map((message) => <MessageBubble key={message.id} message={message} />)
          )}
        </div>
        <div className={styles.notice}>
          Отправка сообщений появится после подключения исходящего канала. Сейчас доступен только
          просмотр истории из amoCRM.
        </div>
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Imbox"
        subtitle="Единая лента диалогов из внешних каналов"
        actions={
          <>
            <Button
              view="outlined"
              onClick={() => void conversationsQuery.refetch()}
              loading={conversationsQuery.isFetching}
              qa="imbox-refresh"
            >
              <ArrowRotateRight width={16} height={16} />
              Обновить
            </Button>
            <Button view="flat" onClick={() => setSelectedId(null)}>
              <ArrowLeft width={16} height={16} />
              Сбросить выбор
            </Button>
          </>
        }
      />

      <ImboxAmoOAuthNotice />

      <div className={styles.layout}>
        <div className={styles.column}>
          <div className={styles.listHead}>
            <div className={styles.filters}>
              <Select
                value={[status]}
                onUpdate={(values) => setStatus((values[0] as ImboxConversationStatus | '') ?? '')}
                options={STATUS_OPTIONS}
                width="max"
                qa="imbox-filter-status"
              />
              <Select
                value={[channel]}
                onUpdate={(values) => setChannel((values[0] as ImboxChannel | undefined) ?? '')}
                options={CHANNEL_OPTIONS}
                width="max"
                qa="imbox-filter-channel"
              />
            </div>
            <TextInput
              value={search}
              onUpdate={setSearch}
              placeholder="Поиск по диалогам"
              hasClear
              qa="imbox-search"
            />
            <Checkbox
              checked={favoriteOnly}
              onUpdate={setFavoriteOnly}
              content="Только избранные"
              qa="imbox-filter-favorite"
            />
            <div className={styles.bulk}>
              <Text color="secondary">Выбрано: {selectedIds.size}</Text>
              <Button
                view="flat"
                size="s"
                disabled={selectedIds.size === 0}
                onClick={() => bulkStatus('closed')}
                qa="imbox-bulk-close"
              >
                Закрыть
              </Button>
              <Button
                view="flat"
                size="s"
                disabled={selectedIds.size === 0}
                onClick={() => bulkStatus('no_reply_needed')}
                qa="imbox-bulk-no-reply"
              >
                Не требует ответа
              </Button>
              <Button
                view="flat"
                size="s"
                disabled={selectedIds.size === 0}
                onClick={() => bulkStatus('needs_reply')}
                qa="imbox-bulk-needs-reply"
              >
                Требует ответа
              </Button>
            </div>
          </div>
          {listContent}
        </div>

        <div className={styles.column}>{chatContent}</div>

        <div className={`${styles.column} ${styles.cardColumn}`}>
          {conversation ? (
            <>
              <div className={styles.cardSection}>
                <div className={styles.cardSectionTitle}>Беседа</div>
                <div className={styles.linkRow}>
                  <Text color="secondary">Канал</Text>
                  <Label size="s" theme="info">
                    {conversation.channelLabel}
                  </Label>
                </div>
                <div className={styles.linkRow}>
                  <Text color="secondary">Статус</Text>
                  <Label size="s" theme={statusTheme(conversation.status)}>
                    {conversation.statusLabel}
                  </Label>
                </div>
                <div className={styles.linkRow}>
                  <Text color="secondary">Сообщений</Text>
                  <Text>{messages.length}</Text>
                </div>
              </div>

              <div className={styles.cardSection}>
                <div className={styles.cardSectionTitle}>Связанные сущности</div>
                {conversation.dealId !== null ? (
                  <div className={styles.linkRow}>
                    <Button view="flat" onClick={() => navigateToDeal(conversation.dealId as number)}>
                      {conversation.dealTitle ?? `Сделка #${conversation.dealId}`}
                    </Button>
                    <Button
                      view="flat-danger"
                      size="s"
                      onClick={() =>
                        unlinkMutation.mutate('deal', {
                          onError: (error) => notifyError('Не удалось отвязать', errorToMessage(error)),
                        })
                      }
                    >
                      Отвязать
                    </Button>
                  </div>
                ) : null}
                {conversation.contactId !== null ? (
                  <div className={styles.linkRow}>
                    <Button
                      view="flat"
                      onClick={() => navigateToContact(conversation.contactId as number)}
                    >
                      {conversation.contactName ?? `Контакт #${conversation.contactId}`}
                    </Button>
                    <Button
                      view="flat-danger"
                      size="s"
                      onClick={() =>
                        unlinkMutation.mutate('contact', {
                          onError: (error) => notifyError('Не удалось отвязать', errorToMessage(error)),
                        })
                      }
                    >
                      Отвязать
                    </Button>
                  </div>
                ) : null}
                {conversation.counterpartyId !== null ? (
                  <div className={styles.linkRow}>
                    <Button
                      view="flat"
                      onClick={() => navigateToCounterparty(conversation.counterpartyId as number)}
                    >
                      {conversation.counterpartyName ?? `Контрагент #${conversation.counterpartyId}`}
                    </Button>
                    <Button
                      view="flat-danger"
                      size="s"
                      onClick={() =>
                        unlinkMutation.mutate('counterparty', {
                          onError: (error) => notifyError('Не удалось отвязать', errorToMessage(error)),
                        })
                      }
                    >
                      Отвязать
                    </Button>
                  </div>
                ) : null}
                {conversation.dealId === null &&
                conversation.contactId === null &&
                conversation.counterpartyId === null ? (
                  <Text color="secondary">Связей пока нет</Text>
                ) : null}
              </div>

              <LinkEntityForm conversationId={conversation.id} />
            </>
          ) : (
            <div className={styles.empty}>
              <Text color="secondary">Выберите беседу, чтобы увидеть карточку</Text>
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
