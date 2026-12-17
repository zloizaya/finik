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

import { useEffect, useMemo, useRef, useState } from 'react';
import {
  Avatar,
  Button,
  Checkbox,
  Drawer,
  DropdownMenu,
  Icon,
  Label,
  Link,
  SegmentedRadioGroup,
  Select,
  Skeleton,
  Text,
  TextArea,
  TextInput,
  Tooltip,
} from '@gravity-ui/uikit';
import {
  ArrowLeft,
  ArrowRotateRight,
  CheckDouble,
  CircleExclamation,
  Comment,
  EllipsisVertical,
  Envelope,
  File,
  Globe,
  Handset,
  LayoutColumns3,
  Magnifier,
  OfficeBadge,
  Paperclip,
  PaperPlane,
  Pencil,
  Person,
  Sliders,
  Star,
  StarFill,
  Xmark,
} from '@gravity-ui/icons';
import {
  downloadImboxAttachment,
  useImboxAmoOAuthStatusQuery,
  useImboxBulkStatusMutation,
  useImboxConversationQuery,
  useImboxConversationsQuery,
  useImboxFavoriteMutation,
  useImboxLinkMutation,
  useImboxMessagesQuery,
  useImboxReadMutation,
  useImboxStatusMutation,
  useImboxUnlinkMutation,
} from '../api/imbox-api';
import { useAuthStore } from '@/finik/features/auth/model/auth-store';
import { useUsersQuery } from '@/finik/features/auth/api/auth-api';
import { API_BASE } from '@/finik/shared/config/env';
import { useDealsQuery } from '@/finik/features/deals/api/deals-api';
import {
  useContactQuery,
  useContactsQuery,
  usePatchContactMutation,
} from '@/finik/features/contacts/api/contacts-api';
import {
  useCounterpartiesQuery,
  useCounterpartyQuery,
} from '@/finik/features/counterparties/api/counterparties-api';
import { useModuleEnabled } from '@/finik/features/modules/ui/module-gate';
import {
  navigateToContact,
  navigateToCounterparty,
  navigateToDeal,
} from '@/finik/app/router';
import { formatFileSize, triggerBlobDownload } from '@/finik/shared/lib/download';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { useDebouncedValue } from '@/finik/shared/lib/use-debounced-value';
import { useHashFilters } from '@/finik/shared/lib/use-hash-filters';
import { useMediaQuery } from '@/finik/shared/lib/use-media-query';
import { PERMISSIONS, hasRole, usePermission } from '@/finik/shared/lib/permissions';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  PageHeader,
  SectionLoader,
} from '@/finik/shared/ui';
import {
  ASYNC_SELECT_MIN_SEARCH,
  ASYNC_SELECT_PAGE_SIZE,
  AsyncEntitySelect,
} from '@/finik/shared/ui/async-entity-select';
import type { Contact } from '@/finik/entities/contact';
import type { Counterparty } from '@/finik/entities/counterparty';
import type {
  ImboxAttachment,
  ImboxChannel,
  ImboxConversation,
  ImboxConversationFilters,
  ImboxConversationStatus,
  ImboxLinkEntityType,
  ImboxMessage,
} from '@/finik/entities/imbox';
import type { User } from '@/finik/entities/user';
import { ImboxDealsPanel } from '../ui/imbox-deals-panel';
import styles from './imbox-page.module.css';

/* -------------------------------------------------------------------------------------------------
 * URL state
 * ------------------------------------------------------------------------------------------------ */

type ImboxScope = 'inbox' | 'mine' | 'other';
type ImboxSort = 'recent' | 'oldest' | 'unread' | 'created';

interface ImboxUrlState {
  q: string;
  scope: ImboxScope;
  sort: ImboxSort;
  conversation: number | null;
}

const DEFAULT_IMBOX_URL_STATE: ImboxUrlState = {
  q: '',
  scope: 'inbox',
  sort: 'recent',
  conversation: null,
};

const LIST_PAGE_STEP = 30;
const NOTE_MAX_LENGTH = 5000;
/** The Imbox API is read-only; there is no send endpoint to wire the composer to. */
const SEND_SUPPORTED = false;

function isImboxScope(value: string | null): value is ImboxScope {
  return value === 'inbox' || value === 'mine' || value === 'other';
}

function isImboxSort(value: string | null): value is ImboxSort {
  return value === 'recent' || value === 'oldest' || value === 'unread' || value === 'created';
}

function parseImboxUrlState(params: URLSearchParams): ImboxUrlState {
  const scope = params.get('scope');
  const sort = params.get('sort');
  const conversationRaw = params.get('conversation');
  const conversation = conversationRaw === null ? null : Number(conversationRaw);

  return {
    q: params.get('q') ?? '',
    scope: isImboxScope(scope) ? scope : DEFAULT_IMBOX_URL_STATE.scope,
    sort: isImboxSort(sort) ? sort : DEFAULT_IMBOX_URL_STATE.sort,
    conversation:
      conversation !== null && Number.isInteger(conversation) && conversation > 0
        ? conversation
        : null,
  };
}

const SORT_TO_API: Record<ImboxSort, string> = {
  recent: 'last_message_at',
  oldest: 'last_message_at_asc',
  unread: 'unread_count',
  created: 'created_at',
};

const SCOPE_OPTIONS: Array<{ value: ImboxScope; content: string }> = [
  { value: 'inbox', content: 'Входящие' },
  { value: 'mine', content: 'Мои' },
  { value: 'other', content: 'Другое' },
];

const SORT_OPTIONS: Array<{ value: ImboxSort; content: string }> = [
  { value: 'recent', content: 'Сначала новые' },
  { value: 'oldest', content: 'Сначала старые' },
  { value: 'unread', content: 'Непрочитанные' },
  { value: 'created', content: 'По дате создания' },
];

const STATUS_ACTIONS: Array<{ value: ImboxConversationStatus; content: string }> = [
  { value: 'open', content: 'Открыть' },
  { value: 'needs_reply', content: 'Требует ответа' },
  { value: 'no_reply_needed', content: 'Не требует ответа' },
  { value: 'closed', content: 'Закрыть' },
];

const LINK_TYPE_OPTIONS: Array<{ value: ImboxLinkEntityType; content: string }> = [
  { value: 'deal', content: 'Сделка' },
  { value: 'contact', content: 'Контакт' },
  { value: 'counterparty', content: 'Контрагент' },
];

const COUNTERPARTY_STATUS_LABELS: Record<Counterparty['status'], string> = {
  active: 'Активен',
  liquidating: 'Ликвидируется',
  liquidated: 'Ликвидирован',
  bankrupt: 'Банкрот',
};

const CATEGORY_REASON =
  'Imbox API не отдаёт категорию обращения и не поддерживает её изменение. Поле доступно только в CRM-карточке.';
const PRIORITY_REASON =
  'Imbox API не отдаёт приоритет обращения и не поддерживает его изменение. Поле доступно только в CRM-карточке.';
const RESPONSIBLE_REASON =
  'Imbox API хранит только идентификатор ответственного и не поддерживает назначение из этого экрана.';
const CONTACT_PERMISSION_REASON = 'Нет права contact/update на редактирование карточки контакта.';
const LINK_PERMISSION_REASON = 'Нет права imbox/conversation/link на изменение связей обращения.';
const STATUS_PERMISSION_REASON = 'Нет права imbox/conversation/status на изменение статуса.';
const FAVORITE_PERMISSION_REASON = 'Нет права imbox/conversation/favorite на изменение избранного.';
const READ_PERMISSION_REASON = 'Нет права imbox/conversation/read на изменение прочитанности.';

/* -------------------------------------------------------------------------------------------------
 * Formatting helpers
 * ------------------------------------------------------------------------------------------------ */

const DATE_FORMATTER = new Intl.DateTimeFormat('ru-RU', {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
});
const DATE_TIME_FORMATTER = new Intl.DateTimeFormat('ru-RU', {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
});
const TIME_FORMATTER = new Intl.DateTimeFormat('ru-RU', {
  hour: '2-digit',
  minute: '2-digit',
});

function parseDateValue(value: string | null | undefined): Date | null {
  if (!value) return null;
  const normalized = value.includes('T') ? value : value.replace(' ', 'T');
  const date = new Date(normalized);
  return Number.isNaN(date.getTime()) ? null : date;
}

function formatDateDisplay(value: string | null | undefined): string {
  if (!value) return '—';
  const date = parseDateValue(value);
  return date ? DATE_FORMATTER.format(date) : value;
}

function formatDateTimeDisplay(value: string | null | undefined): string {
  if (!value) return '—';
  const date = parseDateValue(value);
  return date ? DATE_TIME_FORMATTER.format(date) : value;
}

function pad2(value: number): string {
  return String(value).padStart(2, '0');
}

function localDateKey(date: Date): string {
  return `${date.getFullYear()}-${pad2(date.getMonth() + 1)}-${pad2(date.getDate())}`;
}

function formatListTimestamp(value: string | null | undefined): string {
  if (!value) return '—';
  const date = parseDateValue(value);
  if (!date) return value;

  const now = new Date();
  if (localDateKey(date) === localDateKey(now)) {
    return TIME_FORMATTER.format(date);
  }
  if (date.getFullYear() === now.getFullYear()) {
    return `${pad2(date.getDate())}.${pad2(date.getMonth() + 1)}`;
  }
  return `${pad2(date.getDate())}.${pad2(date.getMonth() + 1)}.${date.getFullYear()}`;
}

function formatMessageTime(value: string): string {
  const date = parseDateValue(value);
  return date ? TIME_FORMATTER.format(date) : value;
}

function messageGroupKey(value: string): string {
  const date = parseDateValue(value);
  return date ? localDateKey(date) : value.slice(0, 10);
}

function messageGroupLabel(key: string): string {
  const today = new Date();
  const yesterday = new Date(today);
  yesterday.setDate(today.getDate() - 1);

  if (key === localDateKey(today)) return 'Сегодня';
  if (key === localDateKey(yesterday)) return 'Вчера';

  const date = parseDateValue(`${key}T00:00:00`);
  return date ? DATE_FORMATTER.format(date) : key;
}

function initialsFromName(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return '?';
  const first = parts[0] ?? '';
  const second = parts[1] ?? '';
  return `${first.slice(0, 1)}${second.slice(0, 1) || first.slice(1, 2)}`.toUpperCase();
}

function conversationTitle(conversation: ImboxConversation): string {
  return (
    conversation.contactName ??
    conversation.counterpartyName ??
    conversation.dealTitle ??
    conversation.subject ??
    `Диалог #${conversation.id}`
  );
}

function conversationSubject(conversation: ImboxConversation): string {
  const subject = conversation.subject.trim();
  const title = conversationTitle(conversation).trim();
  return subject === '' || subject === title ? '' : subject;
}

function statusTheme(
  status: ImboxConversationStatus,
): 'info' | 'success' | 'warning' | 'normal' {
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

function counterpartyStatusTheme(
  status: Counterparty['status'],
): 'success' | 'warning' | 'danger' {
  switch (status) {
    case 'active':
      return 'success';
    case 'liquidating':
      return 'warning';
    default:
      return 'danger';
  }
}

function userDisplayName(user: User): string {
  const name = [user.lastName, user.firstName, user.middleName]
    .filter((part): part is string => Boolean(part && part.trim() !== ''))
    .join(' ')
    .trim();
  return name !== '' ? name : user.email;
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

function deliveryStatusLabel(message: ImboxMessage): string | null {
  if (message.direction !== 'out') return null;
  if (message.isRead) return 'Прочитано';

  switch (message.deliveryStatus?.toLowerCase()) {
    case 'sent':
      return 'Отправлено';
    case 'delivered':
      return 'Доставлено';
    case 'read':
      return 'Прочитано';
    case 'failed':
    case 'error':
      return 'Не доставлено';
    default:
      return message.deliveryStatus;
  }
}

function channelIcon(channel: ImboxChannel) {
  return channel === 'website' ? Globe : Comment;
}

function useRoutePermission(route: string): boolean {
  const roles = useAuthStore((state) => state.roles);
  const permissions = useAuthStore((state) => state.permissions);
  return hasRole({ roles }, 'admin') || permissions.includes(route);
}

/* -------------------------------------------------------------------------------------------------
 * OAuth notice
 * ------------------------------------------------------------------------------------------------ */

function ImboxAmoOAuthNotice() {
  const roles = useAuthStore((state) => state.roles);
  const isAdmin = roles.includes('admin');
  const oauthQuery = useImboxAmoOAuthStatusQuery({ enabled: isAdmin });

  if (!isAdmin) return null;
  if (oauthQuery.isLoading) {
    return (
      <div className={styles.oauthLoading}>
        <SectionLoader label="Проверяем OAuth amoCRM" />
      </div>
    );
  }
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
      <div
        className={`${styles.oauthNotice} ${styles.oauthWarning}`}
        data-qa="imbox-oauth-not-configured"
      >
        <div>
          <Text variant="subheader-2">OAuth amoCRM не настроен</Text>
          <Text color="complementary" variant="caption-1">
            Заполните {state.missingConfiguration.join(', ')} в «Настройки → CRM → Подключение
            amoCRM». Без OAuth история чатов недоступна.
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
        <Text variant="subheader-2">
          {connected ? 'amoCRM OAuth подключён' : 'Нужна авторизация amoCRM для доступа к чатам'}
        </Text>
        <Text color="complementary" variant="caption-1">
          {connected
            ? `Scope external_chat_history выдан. Токен действует до ${
                state.accessExpiresAt ? formatDateTimeDisplay(state.accessExpiresAt) : '—'
              }.`
            : 'Нажмите кнопку и разрешите доступ к истории внешних чатов.'}
        </Text>
        {state.lastError ? (
          <Text color="danger" variant="caption-1">
            {state.lastError}
          </Text>
        ) : null}
      </div>
      <Button view={connected ? 'outlined' : 'action'} onClick={startOAuth} qa="imbox-oauth-start">
        {connected ? 'Переавторизоваться' : 'Авторизоваться в amoCRM'}
      </Button>
    </div>
  );
}

/* -------------------------------------------------------------------------------------------------
 * Skeletons
 * ------------------------------------------------------------------------------------------------ */

function ConversationListSkeleton() {
  return (
    <div className={styles.skeletonList} role="status" aria-label="Загрузка обращений">
      {Array.from({ length: 7 }, (_, index) => (
        <div key={index} className={styles.skeletonRow} aria-hidden="true">
          <Skeleton width={16} height={16} />
          <div className={styles.skeletonLines}>
            <Skeleton width={`${62 + (index % 3) * 9}%`} height={14} />
            <Skeleton width={`${38 + (index % 4) * 8}%`} height={10} />
            <Skeleton width={`${70 - (index % 3) * 8}%`} height={10} />
          </div>
        </div>
      ))}
    </div>
  );
}

function ThreadMessagesSkeleton() {
  return (
    <div className={styles.threadSkeleton} role="status" aria-label="Загрузка диалога">
      <div className={styles.skeletonDate} aria-hidden="true">
        <Skeleton width={92} height={12} />
      </div>
      <div className={`${styles.skeletonMessage} ${styles.skeletonMessageIn}`} aria-hidden="true">
        <Skeleton width={32} height={32} variant="circle" />
        <div className={styles.skeletonLines}>
          <Skeleton width={130} height={10} />
          <Skeleton width={320} height={56} />
        </div>
      </div>
      <div className={`${styles.skeletonMessage} ${styles.skeletonMessageOut}`} aria-hidden="true">
        <div className={styles.skeletonLines}>
          <Skeleton width={110} height={10} />
          <Skeleton width={260} height={40} />
        </div>
        <Skeleton width={32} height={32} variant="circle" />
      </div>
      <div className={`${styles.skeletonMessage} ${styles.skeletonMessageIn}`} aria-hidden="true">
        <Skeleton width={32} height={32} variant="circle" />
        <div className={styles.skeletonLines}>
          <Skeleton width={100} height={10} />
          <Skeleton width={280} height={68} />
        </div>
      </div>
    </div>
  );
}

function PanelSkeleton() {
  return (
    <div className={styles.panelSkeleton} role="status" aria-label="Загрузка свойств обращения">
      {Array.from({ length: 3 }, (_, section) => (
        <div key={section} className={styles.panelSkeletonSection} aria-hidden="true">
          <Skeleton width={96} height={12} />
          <Skeleton width="100%" height={36} />
          <Skeleton width="82%" height={12} />
          <Skeleton width="64%" height={12} />
        </div>
      ))}
    </div>
  );
}

/* -------------------------------------------------------------------------------------------------
 * Message
 * ------------------------------------------------------------------------------------------------ */

function MessageBubble({
  message,
  channelLabel,
}: {
  message: ImboxMessage;
  channelLabel: string;
}) {
  const incoming = message.direction === 'in';
  const author = message.senderName ?? (incoming ? 'Клиент' : 'Сотрудник');
  const delivery = deliveryStatusLabel(message);
  const [downloadingId, setDownloadingId] = useState<number | null>(null);
  const downloadedAttachments = message.attachments.filter(
    (attachment) => attachment.status === 'downloaded' && attachment.downloadUrl,
  );

  const downloadAttachment = async (attachment: ImboxAttachment): Promise<void> => {
    if (downloadingId !== null) return;
    setDownloadingId(attachment.id);
    try {
      const { blob, filename } = await downloadImboxAttachment(attachment);
      triggerBlobDownload(blob, filename || attachment.fileName || 'file');
    } catch (error) {
      notifyError('Не удалось скачать вложение', errorToMessage(error));
    } finally {
      setDownloadingId(null);
    }
  };
  const avatar = message.senderAvatarUrl ? (
    <Avatar
      className={styles.messageAvatar}
      size="s"
      imgUrl={message.senderAvatarUrl}
      alt={author}
      aria-label={author}
    />
  ) : (
    <Avatar
      className={styles.messageAvatar}
      size="s"
      text={initialsFromName(author)}
      theme={incoming ? 'normal' : 'brand'}
      aria-label={author}
    />
  );

  return (
    <article
      className={`${styles.messageRow} ${incoming ? styles.messageIn : styles.messageOut}`}
      aria-label={`Сообщение от ${author}`}
    >
      {avatar}
      <div className={styles.messageBody}>
        <div className={styles.messageAuthorLine}>
          <span className={styles.messageAuthor}>{author}</span>
          <span aria-hidden="true">·</span>
          <span>{channelLabel}</span>
          <span aria-hidden="true">·</span>
          <time dateTime={message.createdAt}>{formatMessageTime(message.createdAt)}</time>
        </div>
        <div className={`${styles.messageBubble} ${incoming ? '' : styles.messageBubbleOut}`}>
          {message.text ? <p className={styles.messageText}>{message.text}</p> : null}
          {downloadedAttachments.length > 0 ? (
            <div className={styles.messageAttachments}>
              {downloadedAttachments.map((attachment) => (
                <button
                  key={attachment.id}
                  type="button"
                  className={styles.messageAttachment}
                  onClick={() => void downloadAttachment(attachment)}
                  disabled={downloadingId !== null}
                  aria-label={`Скачать ${attachment.fileName ?? messageMediaLabel(message)}`}
                >
                  <Icon data={File} size={14} aria-hidden="true" />
                  <span className={styles.messageAttachmentName}>
                    {attachment.fileName ?? messageMediaLabel(message)}
                  </span>
                  {attachment.size !== null ? (
                    <span className={styles.messageAttachmentSize}>
                      {downloadingId === attachment.id
                        ? 'Загрузка…'
                        : formatFileSize(attachment.size)}
                    </span>
                  ) : downloadingId === attachment.id ? (
                    <span className={styles.messageAttachmentSize}>Загрузка…</span>
                  ) : null}
                </button>
              ))}
            </div>
          ) : message.mediaUrl ? (
            <a
              className={styles.messageAttachment}
              href={message.mediaUrl}
              target="_blank"
              rel="noreferrer"
            >
              <Icon data={File} size={14} aria-hidden="true" />
              <span className={styles.messageAttachmentName}>{messageMediaLabel(message)}</span>
            </a>
          ) : null}
          {!message.text &&
          downloadedAttachments.length === 0 &&
          !message.mediaUrl &&
          message.mediaType ? (
            <Text color="complementary" variant="caption-1">
              {messageMediaLabel(message)} недоступно
            </Text>
          ) : null}
        </div>
        <div className={styles.messageMeta}>
          {delivery ? (
            <span className={styles.delivery}>
              {delivery === 'Прочитано' ? <Icon data={CheckDouble} size={12} aria-hidden="true" /> : null}
              {delivery}
            </span>
          ) : null}
        </div>
      </div>
    </article>
  );
}

/* -------------------------------------------------------------------------------------------------
 * Reply panel
 * ------------------------------------------------------------------------------------------------ */

function ReplyPanel({ conversation }: { conversation: ImboxConversation }) {
  const [text, setText] = useState('');
  const reason = conversation.canReply
    ? 'Отправка из интерфейса ещё не подключена: API Imbox не предоставляет метод отправки и загрузки вложений.'
    : 'Канал работает в режиме только для чтения: API Imbox не поддерживает исходящие сообщения и загрузку вложений.';
  const disabled = !conversation.canReply || !SEND_SUPPORTED;

  return (
    <section
      className={styles.replyPanel}
      aria-labelledby="imbox-reply-title"
      aria-describedby="imbox-reply-reason"
      tabIndex={0}
    >
      <div className={styles.replyHead}>
        <Text id="imbox-reply-title" variant="subheader-3" as="h3">
          Ответ
        </Text>
        <Label size="xs" theme="unknown" title={reason}>
          Только чтение
        </Label>
      </div>
      <TextArea
        controlProps={{
          'aria-label': 'Текст ответа',
          'aria-describedby': 'imbox-reply-reason',
        }}
        value={text}
        onUpdate={setText}
        disabled={disabled}
        minRows={2}
        maxRows={6}
        placeholder="Ответы в этом канале недоступны"
        qa="imbox-reply-text"
      />
      <div className={styles.replyFooter}>
        <Tooltip content={reason}>
          <span className={styles.tooltipAnchor}>
            <Button view="outlined" size="m" disabled={disabled} aria-label="Прикрепить файл">
              <Icon data={Paperclip} size={16} aria-hidden="true" />
              Вложение
            </Button>
          </span>
        </Tooltip>
        <div className={styles.replyActions}>
          <Text id="imbox-reply-reason" color="complementary" variant="caption-1" className={styles.replyReason}>
            {reason}
          </Text>
          <Tooltip content={reason}>
            <span className={styles.tooltipAnchor}>
              <Button
                view="action"
                size="m"
                disabled={disabled || text.trim() === '' || !conversation.canReply || !SEND_SUPPORTED}
                aria-label="Отправить ответ"
                qa="imbox-reply-send"
              >
                <Icon data={PaperPlane} size={16} aria-hidden="true" />
                Отправить
              </Button>
            </span>
          </Tooltip>
        </div>
      </div>
    </section>
  );
}

/* -------------------------------------------------------------------------------------------------
 * Property controls
 * ------------------------------------------------------------------------------------------------ */

function InlineError({ message, onRetry }: { message: string; onRetry: () => void }) {
  return (
    <div className={styles.inlineError} role="alert">
      <Icon data={CircleExclamation} size={14} aria-hidden="true" />
      <Text variant="caption-1" className={styles.inlineErrorText}>
        {message}
      </Text>
      <Button view="flat" size="s" onClick={onRetry}>
        Повторить
      </Button>
    </div>
  );
}

function UnsupportedField({
  label,
  reason,
  qa,
}: {
  label: string;
  reason: string;
  qa: string;
}) {
  return (
    <div className={styles.propertyField}>
      <span className={styles.propertyFieldLabel}>{label}</span>
      <Tooltip content={reason}>
        <span
          className={styles.controlWrap}
          tabIndex={0}
          aria-label={`${label}: не поддерживается API Imbox`}
        >
          <span
            className={styles.readonlyField}
            role="textbox"
            aria-readonly="true"
            aria-label={`${label}: не поддерживается API Imbox`}
            data-qa={qa}
          >
            Не поддерживается
          </span>
        </span>
      </Tooltip>
      <Text color="complementary" variant="caption-2">
        Поле не поддерживается API Imbox.
      </Text>
    </div>
  );
}

function PropertyRow({
  label,
  children,
}: {
  label: string;
  children: React.ReactNode;
}) {
  return (
    <div className={styles.propertyRow}>
      <span className={styles.propertyLabel}>{label}</span>
      <span className={styles.propertyValue}>{children}</span>
    </div>
  );
}

function UnlinkButton({
  label,
  disabled,
  disabledReason,
  onClick,
}: {
  label: string;
  disabled: boolean;
  disabledReason: string;
  onClick: () => void;
}) {
  const button = (
    <Button
      view="flat-danger"
      size="s"
      disabled={disabled}
      aria-label={`Отвязать ${label}`}
      onClick={onClick}
    >
      <Icon data={Xmark} size={14} aria-hidden="true" />
    </Button>
  );

  return disabled ? (
    <Tooltip content={disabledReason}>
      <span className={styles.tooltipAnchor}>{button}</span>
    </Tooltip>
  ) : (
    <Tooltip content={`Отвязать ${label}`}>
      <span className={styles.tooltipAnchor}>{button}</span>
    </Tooltip>
  );
}

/* -------------------------------------------------------------------------------------------------
 * Client note
 * ------------------------------------------------------------------------------------------------ */

function ClientNote({ contact, canEdit }: { contact: Contact; canEdit: boolean }) {
  const patch = usePatchContactMutation();
  const notes = contact.notes ?? '';
  const [editing, setEditing] = useState(false);
  const [draft, setDraft] = useState(notes);
  const [validationError, setValidationError] = useState<string | null>(null);

  const trimmed = draft.trim();
  const dirty = trimmed !== notes.trim();
  const tooLong = trimmed.length > NOTE_MAX_LENGTH;

  const cancel = (): void => {
    setDraft(notes);
    setValidationError(null);
    setEditing(false);
  };

  const save = (): void => {
    if (tooLong) {
      setValidationError(`Заметка не должна превышать ${NOTE_MAX_LENGTH} символов.`);
      return;
    }
    if (!dirty) {
      setEditing(false);
      return;
    }

    setValidationError(null);
    patch.mutate(
      { id: contact.id, payload: { notes: trimmed === '' ? null : trimmed } },
      {
        onSuccess: () => {
          setEditing(false);
          notifySuccess('Заметка сохранена');
        },
        onError: (error) => {
          setValidationError(errorToMessage(error));
          notifyError('Не удалось сохранить заметку', errorToMessage(error));
        },
      },
    );
  };

  if (!editing) {
    return (
      <div className={styles.noteBody}>
        {notes ? (
          <p className={styles.noteText}>{notes}</p>
        ) : (
          <Text color="complementary" variant="caption-1">
            Заметка не заполнена.
          </Text>
        )}
        {!canEdit ? (
          <Text color="complementary" variant="caption-2">
            {CONTACT_PERMISSION_REASON}
          </Text>
        ) : null}
        <div className={styles.noteActions}>
          <Tooltip content={CONTACT_PERMISSION_REASON} disabled={canEdit}>
            <span className={styles.tooltipAnchor}>
              <Button
                view="outlined"
                size="s"
                disabled={!canEdit}
                onClick={() => {
                  setDraft(notes);
                  setEditing(true);
                }}
                qa="imbox-note-edit"
              >
                <Icon data={Pencil} size={14} aria-hidden="true" />
                {notes ? 'Редактировать' : 'Добавить заметку'}
              </Button>
            </span>
          </Tooltip>
        </div>
      </div>
    );
  }

  return (
    <div className={styles.noteBody}>
      <TextArea
        controlProps={{ maxLength: NOTE_MAX_LENGTH, 'aria-label': 'Заметка по клиенту' }}
        value={draft}
        onUpdate={(value) => {
          setDraft(value);
          setValidationError(null);
        }}
        minRows={4}
        maxRows={8}
        validationState={validationError ? 'invalid' : undefined}
        errorMessage={validationError ?? undefined}
        qa="imbox-note-input"
      />
      <div className={styles.noteMeta}>
        <Text color={tooLong ? 'danger' : 'secondary'} variant="caption-2">
          {trimmed.length} / {NOTE_MAX_LENGTH}
        </Text>
      </div>
      <div className={styles.noteActions}>
        <Button view="flat" size="s" onClick={cancel} disabled={patch.isPending}>
          Отмена
        </Button>
        <Button
          view="action"
          size="s"
          loading={patch.isPending}
          disabled={!dirty || tooLong || patch.isPending}
          onClick={save}
          qa="imbox-note-save"
        >
          Сохранить
        </Button>
      </div>
    </div>
  );
}

/* -------------------------------------------------------------------------------------------------
 * Link form
 * ------------------------------------------------------------------------------------------------ */

function LinkEntityForm({
  conversationId,
  canLink,
}: {
  conversationId: number;
  canLink: boolean;
}) {
  const [linkType, setLinkType] = useState<ImboxLinkEntityType>('deal');
  const [search, setSearch] = useState('');
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [selectedName, setSelectedName] = useState<string | null>(null);
  const debouncedSearch = useDebouncedValue(search, 300);
  const querySearch =
    debouncedSearch.trim().length >= ASYNC_SELECT_MIN_SEARCH ? debouncedSearch.trim() : '';

  const dealsQuery = useDealsQuery(
    { page: 1, perPage: ASYNC_SELECT_PAGE_SIZE, search: querySearch },
    { enabled: linkType === 'deal' && canLink },
  );
  const contactsQuery = useContactsQuery(
    { page: 1, perPage: ASYNC_SELECT_PAGE_SIZE, search: querySearch },
    linkType === 'contact' && canLink,
  );
  const counterpartiesQuery = useCounterpartiesQuery(
    { page: 1, perPage: ASYNC_SELECT_PAGE_SIZE, search: querySearch },
    linkType === 'counterparty' && canLink,
  );
  const linkMutation = useImboxLinkMutation(conversationId);

  const items = useMemo(() => {
    if (linkType === 'deal') {
      return (dealsQuery.data?.items ?? []).map((deal) => ({ id: deal.id, name: deal.title }));
    }
    if (linkType === 'contact') {
      return (contactsQuery.data?.items ?? []).map((contact) => ({
        id: contact.id,
        name: contact.fullName,
      }));
    }
    return (counterpartiesQuery.data?.items ?? []).map((counterparty) => ({
      id: counterparty.id,
      name: counterparty.name,
    }));
  }, [linkType, dealsQuery.data, contactsQuery.data, counterpartiesQuery.data]);

  const activeQuery =
    linkType === 'deal'
      ? dealsQuery
      : linkType === 'contact'
        ? contactsQuery
        : counterpartiesQuery;
  const error = activeQuery.isError ? errorToMessage(activeQuery.error) : null;

  const resetSelection = (): void => {
    setSelectedId(null);
    setSelectedName(null);
    setSearch('');
  };

  return (
    <div className={styles.entityForm}>
      <div className={styles.entityFormHead}>
        <Text variant="subheader-3">Связи</Text>
        {!canLink ? (
          <Text color="complementary" variant="caption-2">
            {LINK_PERMISSION_REASON}
          </Text>
        ) : null}
      </div>
      <Select
        aria-label="Тип сущности для привязки"
        size="s"
        width="max"
        value={[linkType]}
        options={LINK_TYPE_OPTIONS}
        disabled={!canLink}
        onUpdate={(values) => {
          const next = values[0];
          if (next === 'deal' || next === 'contact' || next === 'counterparty') {
            setLinkType(next);
            resetSelection();
          }
        }}
        qa="imbox-link-type"
      />
      <AsyncEntitySelect
        value={selectedId}
        onChange={(value, name) => {
          setSelectedId(value);
          setSelectedName(name);
        }}
        items={items}
        selectedName={selectedName}
        search={search}
        onSearchChange={setSearch}
        ariaLabel="Найти сущность для привязки"
        placeholder="Найти сущность"
        filterPlaceholder="Название или ИНН"
        loading={activeQuery.isLoading}
        error={error}
        emptyText={querySearch === '' ? 'Начните вводить название' : 'Ничего не найдено'}
        disabled={!canLink}
        size="s"
        qa="imbox-link-entity"
      />
      <Button
        view="action"
        size="s"
        disabled={!canLink || selectedId === null}
        loading={linkMutation.isPending}
        onClick={() => {
          if (selectedId === null) return;
          linkMutation.mutate(
            { entityType: linkType, entityId: selectedId },
            {
              onSuccess: () => {
                notifySuccess('Связь добавлена');
                resetSelection();
              },
              onError: (mutationError) =>
                notifyError('Не удалось привязать', errorToMessage(mutationError)),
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

/* -------------------------------------------------------------------------------------------------
 * Properties panel
 * ------------------------------------------------------------------------------------------------ */

function PropertiesPanel({
  conversation,
  messagesCount,
  responsibleName,
  onClose,
  variant = 'column',
}: {
  conversation: ImboxConversation;
  messagesCount: number;
  responsibleName: string | null;
  onClose?: () => void;
  variant?: 'column' | 'drawer';
}) {
  const canEditContact = useRoutePermission('contact/update');
  const canLink = useRoutePermission('imbox/conversation/link');
  const contactQuery = useContactQuery(conversation.contactId);
  const contact = contactQuery.data ?? null;
  const companyId = contact?.counterpartyId ?? conversation.counterpartyId;
  const counterpartyQuery = useCounterpartyQuery(companyId);
  const counterparty = counterpartyQuery.data ?? null;
  const unlinkMutation = useImboxUnlinkMutation(conversation.id);
  const [unlinkTarget, setUnlinkTarget] = useState<{
    type: ImboxLinkEntityType;
    label: string;
  } | null>(null);

  const contactName = contact?.fullName ?? conversation.contactName;
  const companyName = counterparty?.name ?? conversation.counterpartyName;
  const clientStatus = contact?.statusLabel ?? null;
  const contactTheme = contact?.status === 'archived' ? 'unknown' : 'success';
  const companyStatus = counterparty ? COUNTERPARTY_STATUS_LABELS[counterparty.status] : null;

  const confirmUnlink = (): void => {
    if (!unlinkTarget) return;
    unlinkMutation.mutate(unlinkTarget.type, {
      onSuccess: () => {
        notifySuccess('Связь удалена');
        setUnlinkTarget(null);
      },
      onError: (error) => notifyError('Не удалось отвязать', errorToMessage(error)),
    });
  };

  const clientLoading = conversation.contactId !== null && contactQuery.isLoading && !contact;

  return (
    <div
      className={`${styles.propertiesPanel} ${variant === 'drawer' ? styles.drawerPanel : ''}`}
      aria-labelledby="imbox-properties-title"
    >
      <div className={styles.panelHeader}>
        <div className={styles.panelHeading}>
          <Text id="imbox-properties-title" variant="subheader-2" as="h2">
            Свойства
          </Text>
          <Text color="complementary" variant="caption-2">
            {conversation.channelLabel}
            {conversation.providerLabel && conversation.providerLabel !== conversation.channelLabel
              ? ` · ${conversation.providerLabel}`
              : ''}
          </Text>
        </div>
        {onClose ? (
          <Button view="flat" size="s" onClick={onClose} aria-label="Закрыть свойства">
            <Icon data={Xmark} size={16} aria-hidden="true" />
          </Button>
        ) : null}
      </div>

      <div
        className={styles.panelScroll}
        tabIndex={0}
        aria-label="Прокрутка свойств обращения"
      >
        <section className={styles.panelSection} aria-labelledby="imbox-client-title">
          <Text id="imbox-client-title" variant="subheader-3" as="h3" className={styles.sectionTitle}>
            Клиент
          </Text>

          {clientLoading && !contactName ? (
            <div className={styles.clientSkeleton} aria-hidden="true">
              <Skeleton width={40} height={40} variant="circle" />
              <div className={styles.skeletonLines}>
                <Skeleton width="72%" height={14} />
                <Skeleton width="48%" height={10} />
              </div>
            </div>
          ) : null}

          {conversation.contactId !== null && contactQuery.isError ? (
            <InlineError
              message={`Не удалось загрузить контакт: ${errorToMessage(contactQuery.error)}`}
              onRetry={() => void contactQuery.refetch()}
            />
          ) : null}

          {contactName ? (
            <div className={styles.clientCard}>
              <Avatar
                size="m"
                text={initialsFromName(contactName)}
                theme="brand"
                aria-label={contactName}
              />
              <div className={styles.clientInfo}>
                <div className={styles.clientNameRow}>
                  {conversation.contactId !== null ? (
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => navigateToContact(conversation.contactId as number)}
                      className={styles.clientNameButton}
                    >
                      {contactName}
                    </Button>
                  ) : (
                    <Text variant="subheader-3">{contactName}</Text>
                  )}
                  {clientStatus ? (
                    <Label size="xs" theme={contactTheme}>
                      {clientStatus}
                    </Label>
                  ) : null}
                </div>
                {contact?.position ? (
                  <Text color="complementary" variant="caption-1">
                    {contact.position}
                  </Text>
                ) : null}
                {conversation.contactId !== null ? (
                  <div className={styles.clientMetaActions}>
                    <UnlinkButton
                      label="контакт"
                      disabled={!canLink}
                      disabledReason={LINK_PERMISSION_REASON}
                      onClick={() =>
                        setUnlinkTarget({
                          type: 'contact',
                          label: contactName,
                        })
                      }
                    />
                  </div>
                ) : null}
              </div>
            </div>
          ) : !clientLoading && conversation.contactId === null ? (
            <Text color="complementary" variant="caption-1">
              Контакт не привязан.
            </Text>
          ) : null}

          {contact?.phone ? (
            <div className={styles.propertyRow}>
              <span className={styles.propertyLabel}>
                <Icon data={Handset} size={14} aria-hidden="true" /> Телефон
              </span>
              <Link href={`tel:${contact.phone}`} view="primary">
                {contact.phone}
              </Link>
            </div>
          ) : null}
          {contact?.email ? (
            <div className={styles.propertyRow}>
              <span className={styles.propertyLabel}>
                <Icon data={Envelope} size={14} aria-hidden="true" /> Email
              </span>
              <Link href={`mailto:${contact.email}`} view="primary">
                {contact.email}
              </Link>
            </div>
          ) : null}

          {companyId !== null ? (
            <div className={styles.companyBlock}>
              <div className={styles.companyHeader}>
                <span className={styles.propertyLabel}>
                  <Icon data={OfficeBadge} size={14} aria-hidden="true" /> Компания
                </span>
                {companyStatus ? (
                  <Label size="xs" theme={counterpartyStatusTheme(counterparty?.status ?? 'active')}>
                    {companyStatus}
                  </Label>
                ) : null}
              </div>
              {counterpartyQuery.isLoading && !counterparty && !companyName ? (
                <Skeleton width="70%" height={14} />
              ) : null}
              {counterpartyQuery.isError && !counterparty ? (
                <InlineError
                  message={`Не удалось загрузить компанию: ${errorToMessage(counterpartyQuery.error)}`}
                  onRetry={() => void counterpartyQuery.refetch()}
                />
              ) : null}
              {companyName ? (
                <div className={styles.companyNameRow}>
                  {companyId ? (
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => navigateToCounterparty(companyId)}
                      className={styles.clientNameButton}
                    >
                      {companyName}
                    </Button>
                  ) : (
                    <Text>{companyName}</Text>
                  )}
                  {conversation.counterpartyId !== null ? (
                    <UnlinkButton
                      label="компанию"
                      disabled={!canLink}
                      disabledReason={LINK_PERMISSION_REASON}
                      onClick={() =>
                        setUnlinkTarget({
                          type: 'counterparty',
                          label: companyName,
                        })
                      }
                    />
                  ) : null}
                </div>
              ) : null}
              {counterparty?.inn ? (
                <PropertyRow label="ИНН">
                  <Text variant="caption-1">{counterparty.inn}</Text>
                </PropertyRow>
              ) : null}
            </div>
          ) : null}

          {conversation.dealId !== null ? (
            <div className={styles.dealRow}>
              <span className={styles.propertyLabel}>
                <Icon data={Comment} size={14} aria-hidden="true" /> Сделка
              </span>
              <div className={styles.dealValue}>
                <Button
                  view="flat"
                  size="s"
                  onClick={() => navigateToDeal(conversation.dealId as number)}
                  className={styles.clientNameButton}
                >
                  {conversation.dealTitle ?? `Сделка #${conversation.dealId}`}
                </Button>
                <UnlinkButton
                  label="сделку"
                  disabled={!canLink}
                  disabledReason={LINK_PERMISSION_REASON}
                  onClick={() =>
                    setUnlinkTarget({
                      type: 'deal',
                      label: conversation.dealTitle ?? `Сделка #${conversation.dealId}`,
                    })
                  }
                />
              </div>
            </div>
          ) : null}

          <LinkEntityForm conversationId={conversation.id} canLink={canLink} />
        </section>

        <section className={styles.panelSection} aria-labelledby="imbox-request-title">
          <Text id="imbox-request-title" variant="subheader-3" as="h3" className={styles.sectionTitle}>
            Обращение
          </Text>
          <PropertyRow label="Статус">
            <Label size="s" theme={statusTheme(conversation.status)}>
              {conversation.statusLabel}
            </Label>
          </PropertyRow>
          <PropertyRow label="Канал">
            <Label size="s" theme="info" icon={<Icon data={channelIcon(conversation.channel)} size={12} />}>
              {conversation.channelLabel}
            </Label>
          </PropertyRow>
          <PropertyRow label="Ответственный">
            <Tooltip content={RESPONSIBLE_REASON}>
              <span className={styles.valueWithHint} tabIndex={0}>
                {responsibleName ?? 'Не назначен'}
              </span>
            </Tooltip>
          </PropertyRow>
          <UnsupportedField label="Категория" reason={CATEGORY_REASON} qa="imbox-category" />
          <UnsupportedField label="Приоритет" reason={PRIORITY_REASON} qa="imbox-priority" />
          <PropertyRow label="Открыт">
            <Text variant="caption-1">{formatDateDisplay(conversation.createdAt)}</Text>
          </PropertyRow>
          <PropertyRow label="Последнее сообщение">
            <Text variant="caption-1">{formatDateTimeDisplay(conversation.lastMessageAt)}</Text>
          </PropertyRow>
          <PropertyRow label="Сообщений">
            <Text variant="caption-1">{messagesCount}</Text>
          </PropertyRow>
        </section>

        <section className={styles.panelSection} aria-labelledby="imbox-note-title">
          <Text id="imbox-note-title" variant="subheader-3" as="h3" className={styles.sectionTitle}>
            Заметка по клиенту
          </Text>
          {contact ? (
            <ClientNote
              key={`${contact.id}:${contact.updatedAt ?? ''}`}
              contact={contact}
              canEdit={canEditContact}
            />
          ) : contactQuery.isLoading ? (
            <div className={styles.noteSkeleton} aria-hidden="true">
              <Skeleton width="100%" height={12} />
              <Skeleton width="82%" height={12} />
              <Skeleton width="58%" height={12} />
            </div>
          ) : contactQuery.isError ? (
            <InlineError
              message={`Не удалось загрузить заметку: ${errorToMessage(contactQuery.error)}`}
              onRetry={() => void contactQuery.refetch()}
            />
          ) : (
            <div className={styles.noteDisabled} tabIndex={0}>
              <Text color="complementary" variant="caption-1">
                Заметки хранятся в карточке контакта. У обращения нет привязанного контакта,
                поэтому заметку здесь изменить нельзя.
              </Text>
            </div>
          )}
        </section>
        <section className={styles.panelSection} aria-labelledby="imbox-deals-title">
          <Text id="imbox-deals-title" variant="subheader-3" as="h3" className={styles.sectionTitle}>
            Сделки
          </Text>
          <ImboxDealsPanel conversation={conversation} canLink={canLink} />
        </section>
      </div>

      <ConfirmDialog
        open={unlinkTarget !== null}
        title="Отвязать сущность?"
        message={
          unlinkTarget
            ? `Связь с «${unlinkTarget.label}» будет удалена из обращения. Данные в CRM не изменятся.`
            : ''
        }
        confirmLabel="Отвязать"
        danger
        loading={unlinkMutation.isPending}
        onConfirm={confirmUnlink}
        onClose={() => setUnlinkTarget(null)}
      />
    </div>
  );
}

/* -------------------------------------------------------------------------------------------------
 * Page
 * ------------------------------------------------------------------------------------------------ */

export function ImboxPage() {
  const enabled = useModuleEnabled('imbox');
  const [urlState, updateUrlState] = useHashFilters(DEFAULT_IMBOX_URL_STATE, parseImboxUrlState);
  const [visibleLimit, setVisibleLimit] = useState(LIST_PAGE_STEP);
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set());
  const [propertiesOpen, setPropertiesOpen] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [listCollapsed, setListCollapsed] = useState(urlState.conversation !== null);
  const rowRefs = useRef(new Map<number, HTMLButtonElement>());
  const lastReadRequest = useRef<string | null>(null);
  const messagesRef = useRef<HTMLDivElement | null>(null);
  const wasNearBottom = useRef(true);
  const previousConversationId = useRef<number | null>(null);
  const previousSelectedId = useRef<number | null>(urlState.conversation);

  const currentUserId = useAuthStore((state) => state.userId);
  const canListUsers = useAuthStore((state) => state.grants.users === true);
  const myUserId =
    currentUserId !== null && /^\d+$/.test(currentUserId) ? Number(currentUserId) : null;

  const canManage = usePermission(PERMISSIONS.imboxManage);
  const canFavorite = useRoutePermission('imbox/conversation/favorite');
  const canRead = useRoutePermission('imbox/conversation/read');

  const isNarrow = useMediaQuery('(max-width: 1279px)');
  const isMobile = useMediaQuery('(max-width: 767px)');

  const selectedId = urlState.conversation;
  const debouncedSearch = useDebouncedValue(urlState.q.trim(), 300);
  const perPage = Math.min(visibleLimit, 200);
  const mineUnavailable = urlState.scope === 'mine' && myUserId === null;

  const lowLevelFilters = useMemo<ImboxConversationFilters>(() => {
    const scopeFilter: Pick<ImboxConversationFilters, 'status' | 'responsibleUserId'> =
      urlState.scope === 'inbox'
        ? { status: 'needs_reply', responsibleUserId: null }
        : urlState.scope === 'mine'
          ? { status: null, responsibleUserId: myUserId }
          : // The API can filter by only one status, so «Другое» intentionally
            // shows the full remaining stream (including closed conversations).
            { status: null, responsibleUserId: null };

    return {
      ...scopeFilter,
      search: debouncedSearch === '' ? null : debouncedSearch,
      sort: SORT_TO_API[urlState.sort],
      page: 1,
      perPage,
    };
  }, [urlState.scope, urlState.sort, myUserId, debouncedSearch, perPage]);

  const conversationsQuery = useImboxConversationsQuery(lowLevelFilters, {
    enabled: enabled && !mineUnavailable,
    refetchInterval: 5000,
  });

  const conversations = useMemo(
    () => conversationsQuery.data?.items ?? [],
    [conversationsQuery.data],
  );
  const total = conversationsQuery.data?.total ?? 0;
  const listConversation = conversations.find((item) => item.id === selectedId) ?? null;

  const conversationQuery = useImboxConversationQuery(enabled ? selectedId : null);
  const messagesQuery = useImboxMessagesQuery(enabled ? selectedId : null, {
    refetchInterval: 5000,
  });
  const statusMutation = useImboxStatusMutation(selectedId ?? 0);
  const favoriteMutation = useImboxFavoriteMutation(selectedId ?? 0);
  const readMutation = useImboxReadMutation(selectedId ?? 0);
  const bulkMutation = useImboxBulkStatusMutation();

  const conversation = conversationQuery.data ?? listConversation;
  const messages = useMemo(
    () =>
      [...(messagesQuery.data ?? [])].sort((left, right) =>
        left.createdAt.localeCompare(right.createdAt),
      ),
    [messagesQuery.data],
  );

  const usersQuery = useUsersQuery(canListUsers);
  const responsibleUserId = conversation?.responsibleUserId ?? null;
  const responsibleUser =
    responsibleUserId === null
      ? null
      : (usersQuery.data ?? []).find((user) => Number(user.userId) === responsibleUserId) ?? null;
  const responsibleName =
    responsibleUserId === null
      ? null
      : myUserId !== null && responsibleUserId === myUserId
        ? 'Вы'
        : responsibleUser
          ? userDisplayName(responsibleUser)
          : `ID ${responsibleUserId}`;

  const groupedMessages = useMemo(() => {
    const groups: Array<{ key: string; label: string; items: ImboxMessage[] }> = [];
    for (const message of messages) {
      const key = messageGroupKey(message.createdAt);
      const last = groups[groups.length - 1];
      if (last && last.key === key) {
        last.items.push(message);
      } else {
        groups.push({ key, label: messageGroupLabel(key), items: [message] });
      }
    }
    return groups;
  }, [messages]);

  useEffect(() => {
    if (!conversation || conversation.unreadCount <= 0 || !canRead) return;
    const requestKey = `${conversation.id}:${conversation.unreadCount}`;
    if (lastReadRequest.current === requestKey) return;
    lastReadRequest.current = requestKey;
    readMutation.mutate();
  }, [conversation, canRead, readMutation]);

  useEffect(() => {
    const container = messagesRef.current;
    if (!container) return;
    const conversationChanged = previousConversationId.current !== selectedId;
    previousConversationId.current = selectedId;
    if (conversationChanged || wasNearBottom.current) {
      container.scrollTop = container.scrollHeight;
    }
  }, [selectedId, messages.length]);

  useEffect(() => {
    if (previousSelectedId.current === selectedId) return;
    previousSelectedId.current = selectedId;
    setListCollapsed(selectedId !== null);
  }, [selectedId]);

  if (!enabled) {
    return (
      <EmptyState
        title="Модуль Imbox выключен"
        description="Включите модуль в настройках модулей."
      />
    );
  }

  const setScope = (scope: ImboxScope): void => {
    setVisibleLimit(LIST_PAGE_STEP);
    setSelectedIds(new Set());
    updateUrlState({ scope, conversation: null });
  };

  const setSort = (sort: ImboxSort): void => {
    setVisibleLimit(LIST_PAGE_STEP);
    setSelectedIds(new Set());
    updateUrlState({ sort });
  };

  const setSearch = (q: string): void => {
    setVisibleLimit(LIST_PAGE_STEP);
    setSelectedIds(new Set());
    updateUrlState({ q });
  };

  const resetFilters = (): void => {
    setVisibleLimit(LIST_PAGE_STEP);
    setSelectedIds(new Set());
    updateUrlState({
      q: DEFAULT_IMBOX_URL_STATE.q,
      scope: DEFAULT_IMBOX_URL_STATE.scope,
      sort: DEFAULT_IMBOX_URL_STATE.sort,
      conversation: null,
    });
  };

  const selectConversation = (id: number): void => {
    updateUrlState({ conversation: id }, 'push');
    setPropertiesOpen(false);
    setListCollapsed(true);
    if (!isMobile) {
      requestAnimationFrame(() => document.getElementById('imbox-list-toggle')?.focus());
    }
  };

  const clearSelection = (): void => {
    updateUrlState({ conversation: null });
    setPropertiesOpen(false);
    setListCollapsed(false);
  };

  const focusConversation = (id: number): void => {
    selectConversation(id);
  };

  const handleListKeyDown = (event: React.KeyboardEvent<HTMLDivElement>): void => {
    if (event.target instanceof HTMLInputElement) return;
    if (
      event.key !== 'ArrowDown' &&
      event.key !== 'ArrowUp' &&
      event.key !== 'Home' &&
      event.key !== 'End'
    ) {
      return;
    }
    if (conversations.length === 0) return;

    const focusedId =
      [...rowRefs.current.entries()].find(([, node]) => node === document.activeElement)?.[0] ??
      null;
    const currentIndex = conversations.findIndex((item) => item.id === (selectedId ?? focusedId));
    let nextIndex = currentIndex;
    if (event.key === 'ArrowDown') {
      nextIndex = currentIndex < 0 ? 0 : Math.min(currentIndex + 1, conversations.length - 1);
    } else if (event.key === 'ArrowUp') {
      nextIndex = currentIndex < 0 ? conversations.length - 1 : Math.max(currentIndex - 1, 0);
    } else if (event.key === 'Home') {
      nextIndex = 0;
    } else {
      nextIndex = conversations.length - 1;
    }

    const next = conversations[nextIndex];
    if (!next) return;
    event.preventDefault();
    focusConversation(next.id);
  };

  const toggleSelected = (id: number): void => {
    setSelectedIds((previous) => {
      const next = new Set(previous);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  };

  const bulkStatus = (nextStatus: ImboxConversationStatus): void => {
    if (!canManage || selectedIds.size === 0) return;
    bulkMutation.mutate(
      { ids: [...selectedIds], status: nextStatus },
      {
        onSuccess: (result) => {
          notifySuccess(`Обновлено обращений: ${result.updated}`);
          setSelectedIds(new Set());
        },
        onError: (error) => notifyError('Не удалось обновить обращения', errorToMessage(error)),
      },
    );
  };

  const changeStatus = (nextStatus: ImboxConversationStatus): void => {
    if (!canManage || !conversation) return;
    statusMutation.mutate(nextStatus, {
      onSuccess: () => notifySuccess('Статус обращения обновлён'),
      onError: (error) => notifyError('Не удалось изменить статус', errorToMessage(error)),
    });
  };

  const toggleFavorite = (): void => {
    if (!canFavorite || !conversation) return;
    favoriteMutation.mutate(!conversation.isFavorite, {
      onSuccess: () =>
        notifySuccess(conversation.isFavorite ? 'Убрано из избранного' : 'Добавлено в избранное'),
      onError: (error) => notifyError('Не удалось изменить избранное', errorToMessage(error)),
    });
  };

  const refresh = async (): Promise<void> => {
    setRefreshing(true);
    try {
      await Promise.all([
        conversationsQuery.refetch(),
        selectedId !== null ? conversationQuery.refetch() : Promise.resolve(),
        selectedId !== null ? messagesQuery.refetch() : Promise.resolve(),
      ]);
    } finally {
      setRefreshing(false);
    }
  };

  const hasActiveFilters =
    urlState.q.trim() !== '' ||
    urlState.scope !== DEFAULT_IMBOX_URL_STATE.scope ||
    urlState.sort !== DEFAULT_IMBOX_URL_STATE.sort;

  let listContent: React.ReactNode;
  if (mineUnavailable) {
    listContent = (
      <div className={styles.state}>
        <EmptyState
          title="Не удалось определить пользователя"
          description="Для фильтра «Мои» нужен идентификатор текущего пользователя."
          action={
            <Button view="outlined" onClick={() => setScope('inbox')}>
              Перейти во «Входящие»
            </Button>
          }
        />
      </div>
    );
  } else if (conversationsQuery.isLoading && !conversationsQuery.data) {
    listContent = <ConversationListSkeleton />;
  } else if (conversationsQuery.isError && !conversationsQuery.data) {
    listContent = (
      <div className={styles.state}>
        <ErrorState
          message={errorToMessage(conversationsQuery.error)}
          onRetry={() => void conversationsQuery.refetch()}
        />
      </div>
    );
  } else if (conversations.length === 0) {
    listContent = (
      <div className={styles.state}>
        <EmptyState
          title="Обращений нет"
          description={
            hasActiveFilters
              ? 'По выбранным фильтрам ничего не найдено. Сбросьте поиск или измените срез.'
              : 'Новые обращения появятся после синхронизации с amoCRM.'
          }
          action={
            <Button
              view="outlined"
              onClick={hasActiveFilters ? resetFilters : () => void conversationsQuery.refetch()}
            >
              {hasActiveFilters ? 'Сбросить фильтры' : 'Обновить'}
            </Button>
          }
        />
      </div>
    );
  } else {
    const canLoadMore = conversations.length < total && perPage < 200;
    listContent = (
      <>
        {conversationsQuery.isError ? (
          <div className={styles.listInlineError}>
            <InlineError
              message="Не удалось обновить список."
              onRetry={() => void conversationsQuery.refetch()}
            />
          </div>
        ) : null}
        <div className={styles.listScroll}>
          <div
            className={styles.list}
            role="list"
            aria-label="Список обращений"
            onKeyDown={handleListKeyDown}
          >
            {conversations.map((item) => {
              const active = item.id === selectedId;
              const title = conversationTitle(item);
              const subject = conversationSubject(item);
              const primary = subject || title;
              const context = subject ? title : '';
              const rowTabIndex = active || (selectedId === null && item.id === conversations[0]?.id) ? 0 : -1;

              return (
                <div key={item.id} className={styles.listItem} role="listitem">
                  <div className={`${styles.row} ${active ? styles.rowActive : ''}`}>
                    <div className={styles.rowCheck}>
                      <Checkbox
                        size="m"
                        checked={selectedIds.has(item.id)}
                        onUpdate={() => toggleSelected(item.id)}
                        controlProps={{
                          'aria-label': `Выбрать обращение «${title}»`,
                        }}
                        qa={`imbox-select-${item.id}`}
                      />
                    </div>
                    <button
                      type="button"
                      ref={(node) => {
                        if (node) rowRefs.current.set(item.id, node);
                        else rowRefs.current.delete(item.id);
                      }}
                      className={styles.rowButton}
                      tabIndex={rowTabIndex}
                      aria-current={active ? 'true' : undefined}
                      aria-label={`${primary}. ${context ? `${context}. ` : ''}Канал: ${
                        item.channelLabel
                      }. Статус: ${item.statusLabel}.${
                        item.unreadCount > 0 ? ` Непрочитанных: ${item.unreadCount}.` : ''
                      }`}
                      onClick={() => selectConversation(item.id)}
                      data-qa={`imbox-conversation-${item.id}`}
                    >
                      <span className={styles.rowTop}>
                        {item.unreadCount > 0 ? (
                          <span className={styles.unreadDot} aria-hidden="true" />
                        ) : null}
                        <Tooltip content={primary} placement="top">
                          <span
                            className={`${styles.rowTitle} ${item.unreadCount > 0 ? styles.rowTitleUnread : ''}`}
                          >
                            {primary}
                          </span>
                        </Tooltip>
                        <time className={styles.rowTime} dateTime={item.lastMessageAt ?? undefined}>
                          {formatListTimestamp(item.lastMessageAt)}
                        </time>
                      </span>
                      {context ? (
                        <Tooltip content={context} placement="top">
                          <span className={styles.rowSubject}>{context}</span>
                        </Tooltip>
                      ) : null}
                      <span className={styles.rowMetaLine}>
                        <span className={styles.rowLabels}>
                          <Label
                            size="xs"
                            theme="info"
                            icon={<Icon data={channelIcon(item.channel)} size={12} aria-hidden="true" />}
                          >
                            {item.channelLabel}
                          </Label>
                          <Label size="xs" theme={statusTheme(item.status)}>
                            {item.statusLabel}
                          </Label>
                        </span>
                        {item.isFavorite ? (
                          <span className={styles.favoriteMark} title="В избранном" aria-label="В избранном">
                            <Icon data={StarFill} size={12} aria-hidden="true" />
                          </span>
                        ) : null}
                      </span>
                      <span className={styles.rowPreview}>
                        {item.lastMessagePreview ?? 'Нет сообщений'}
                      </span>
                    </button>
                  </div>
                </div>
              );
            })}
          </div>
          {canLoadMore ? (
            <div className={styles.loadMore}>
              <Button
                view="outlined"
                width="max"
                loading={conversationsQuery.isFetching && conversations.length < perPage}
                onClick={() => setVisibleLimit((previous) => Math.min(200, previous + LIST_PAGE_STEP))}
                qa="imbox-load-more"
              >
                Показать ещё
              </Button>
            </div>
          ) : conversations.length < total ? (
            <div className={styles.listFooterNote}>
              <Text color="complementary" variant="caption-2">
                Показаны первые {conversations.length} из {total}
              </Text>
            </div>
          ) : null}
        </div>
      </>
    );
  }

  let threadContent: React.ReactNode;
  if (selectedId === null) {
    threadContent = (
      <div className={styles.state}>
        <EmptyState
          title="Выберите обращение"
          description="Слева собраны диалоги из подключённых каналов. Выберите обращение, чтобы прочитать историю."
        />
      </div>
    );
  } else if (!conversation && (conversationQuery.isLoading || messagesQuery.isLoading)) {
    threadContent = <ThreadMessagesSkeleton />;
  } else if (!conversation) {
    threadContent = (
      <div className={styles.state}>
        <ErrorState
          message={
            conversationQuery.error
              ? errorToMessage(conversationQuery.error)
              : 'Обращение не найдено или недоступно.'
          }
          onRetry={() => void conversationQuery.refetch()}
        />
      </div>
    );
  } else {
    const threadFavorite = conversation.isFavorite;
    const menuItems = [
      STATUS_ACTIONS.map((action) => ({
        text: action.content,
        action: () => changeStatus(action.value),
        disabled: !canManage || conversation.status === action.value,
        title: canManage ? undefined : STATUS_PERMISSION_REASON,
        qa: `imbox-status-${action.value}`,
      })),
      [
        {
          text: 'Отметить прочитанным',
          action: () => readMutation.mutate(),
          disabled: !canRead || conversation.unreadCount === 0,
          title: canRead ? undefined : READ_PERMISSION_REASON,
          qa: 'imbox-mark-read',
        },
        {
          text: threadFavorite ? 'Убрать из избранного' : 'В избранное',
          action: toggleFavorite,
          disabled: !canFavorite,
          title: canFavorite ? undefined : FAVORITE_PERMISSION_REASON,
          qa: 'imbox-favorite-menu',
        },
      ],
    ];

    threadContent = (
      <>
        <header className={styles.threadHeader}>
          <div className={styles.threadTitleRow}>
            <Button
              view="flat"
              size="s"
              className={styles.backButton}
              onClick={clearSelection}
              aria-label="Назад к списку обращений"
            >
              <Icon data={ArrowLeft} size={16} aria-hidden="true" />
            </Button>
            <div className={styles.threadTitleBlock}>
              <Text
                as="h2"
                variant="subheader-2"
                className={styles.threadTitle}
                title={conversationTitle(conversation)}
              >
                {conversationTitle(conversation)}
              </Text>
              {conversationSubject(conversation) ? (
                <Text color="complementary" variant="caption-1" className={styles.threadSubject}>
                  {conversationSubject(conversation)}
                </Text>
              ) : null}
              <div className={styles.threadMeta}>
                <span className={styles.threadMetaItem}>
                  <Icon data={Person} size={14} aria-hidden="true" />
                  Ответственный:
                  <span className={styles.threadMetaValue}>{responsibleName ?? 'не назначен'}</span>
                </span>
                <span className={styles.threadMetaItem}>
                  Открыт:
                  <span className={styles.threadMetaValue}>
                    {formatDateDisplay(conversation.createdAt)}
                  </span>
                </span>
                <span className={styles.threadMetaItem}>
                  Последнее:
                  <span className={styles.threadMetaValue}>
                    {formatDateTimeDisplay(conversation.lastMessageAt)}
                  </span>
                </span>
              </div>
            </div>
            <div className={styles.threadActions}>
              <Tooltip content={listCollapsed ? 'Показать список' : 'Скрыть список'}>
                <span className={styles.tooltipAnchor}>
                  <Button
                    id="imbox-list-toggle"
                    view="flat"
                    size="s"
                    className={styles.listToggleButton}
                    onClick={() => setListCollapsed((collapsed) => !collapsed)}
                    aria-label={listCollapsed ? 'Показать список обращений' : 'Скрыть список обращений'}
                    aria-expanded={!listCollapsed}
                    aria-controls="imbox-conversation-list"
                    qa="imbox-list-toggle"
                  >
                    <Icon data={LayoutColumns3} size={16} aria-hidden="true" />
                  </Button>
                </span>
              </Tooltip>
              <Tooltip content={FAVORITE_PERMISSION_REASON} disabled={canFavorite}>
                <span className={styles.tooltipAnchor}>
                  <Button
                    view="flat"
                    size="s"
                    disabled={!canFavorite}
                    loading={favoriteMutation.isPending}
                    onClick={toggleFavorite}
                    aria-label={threadFavorite ? 'Убрать из избранного' : 'В избранное'}
                    aria-pressed={threadFavorite}
                    qa="imbox-favorite"
                  >
                    <Icon
                      data={threadFavorite ? StarFill : Star}
                      size={16}
                      aria-hidden="true"
                      className={threadFavorite ? styles.favoriteActive : undefined}
                    />
                  </Button>
                </span>
              </Tooltip>
              <Tooltip
                content={!canManage && !canRead ? 'Нет прав на действия с обращением.' : ''}
                disabled={canManage || canRead}
              >
                <span className={styles.tooltipAnchor}>
                  <DropdownMenu
                    size="s"
                    items={menuItems}
                    disabled={!canManage && !canRead}
                    renderSwitcher={(props) => (
                      <Button
                        {...props}
                        view="flat"
                        size="s"
                        aria-label="Действия с обращением"
                        qa="imbox-thread-actions"
                      >
                        <Icon data={EllipsisVertical} size={16} aria-hidden="true" />
                      </Button>
                    )}
                  />
                </span>
              </Tooltip>
              <Button
                view="outlined"
                size="s"
                className={styles.propertiesButton}
                onClick={() => setPropertiesOpen(true)}
                aria-label="Открыть свойства обращения"
              >
                <Icon data={Sliders} size={14} aria-hidden="true" />
                Свойства
              </Button>
            </div>
          </div>
          <div className={styles.threadStatusRow}>
            <Label
              size="s"
              theme="info"
              icon={<Icon data={channelIcon(conversation.channel)} size={12} aria-hidden="true" />}
            >
              {conversation.channelLabel}
            </Label>
            <Label size="s" theme={statusTheme(conversation.status)}>
              {conversation.statusLabel}
            </Label>
            {conversation.unreadCount > 0 ? (
              <Label size="s" theme="warning">
                Непрочитанных: {conversation.unreadCount}
              </Label>
            ) : null}
            {conversation.isFavorite ? (
              <Label size="s" theme="unknown" icon={<Icon data={StarFill} size={12} aria-hidden="true" />}>
                В избранном
              </Label>
            ) : null}
          </div>
        </header>

        {conversationQuery.isError ? (
          <div className={styles.threadInlineError}>
            <InlineError
              message={`Не удалось обновить обращение: ${errorToMessage(conversationQuery.error)}`}
              onRetry={() => void conversationQuery.refetch()}
            />
          </div>
        ) : null}

        {messagesQuery.isLoading && !messagesQuery.data ? (
          <ThreadMessagesSkeleton />
        ) : messagesQuery.isError && messages.length === 0 ? (
          <div className={styles.state}>
            <ErrorState
              message={errorToMessage(messagesQuery.error)}
              onRetry={() => void messagesQuery.refetch()}
            />
          </div>
        ) : (
          <>
            {messagesQuery.isError ? (
              <div className={styles.threadInlineError}>
                <InlineError
                  message="Не удалось обновить историю сообщений."
                  onRetry={() => void messagesQuery.refetch()}
                />
              </div>
            ) : null}
            <div
              className={styles.messagesScroll}
              ref={messagesRef}
              role="log"
              aria-label="История сообщений"
              aria-live="polite"
              aria-relevant="additions"
              tabIndex={0}
              onScroll={(event) => {
                const element = event.currentTarget;
                wasNearBottom.current =
                  element.scrollHeight - element.scrollTop - element.clientHeight < 120;
              }}
            >
              {groupedMessages.length === 0 ? (
                <div className={styles.messagesEmpty}>
                  <Text color="complementary">Сообщений нет</Text>
                </div>
              ) : (
                groupedMessages.map((group) => (
                  <section key={group.key} className={styles.messageGroup} aria-label={group.label}>
                    <div className={styles.dateSeparator} role="separator">
                      <span>{group.label}</span>
                    </div>
                    {group.items.map((message) => (
                      <MessageBubble
                        key={message.id}
                        message={message}
                        channelLabel={conversation.channelLabel}
                      />
                    ))}
                  </section>
                ))
              )}
            </div>
          </>
        )}

        <ReplyPanel key={conversation.id} conversation={conversation} />
      </>
    );
  }

  const propertiesEmpty = (
    <div className={styles.state}>
      <EmptyState
        title="Свойства недоступны"
        description="Выберите обращение, чтобы увидеть клиента, ответственного и заметку."
      />
    </div>
  );

  const propertiesError =
    selectedId !== null && conversationQuery.isError ? (
      <div className={styles.state}>
        <ErrorState
          message={
            conversationQuery.error
              ? errorToMessage(conversationQuery.error)
              : 'Не удалось загрузить свойства обращения.'
          }
          onRetry={() => void conversationQuery.refetch()}
        />
      </div>
    ) : null;

  return (
    <div className={styles.page}>
      <PageHeader
        title="Imbox"
        subtitle="Единая лента диалогов из внешних каналов"
        actions={
          <>
            {selectedId !== null ? (
              <Button
                view="flat"
                onClick={clearSelection}
                className={styles.pageHeaderReset}
                qa="imbox-clear-selection"
              >
                <Icon data={Xmark} size={16} aria-hidden="true" />
                Сбросить выбор
              </Button>
            ) : null}
            <Button
              view="outlined"
              onClick={() => void refresh()}
              loading={refreshing}
              qa="imbox-refresh"
            >
              <Icon data={ArrowRotateRight} size={16} aria-hidden="true" />
              Обновить
            </Button>
          </>
        }
      />

      <ImboxAmoOAuthNotice />

      <div
        className={`${styles.layout} ${selectedId !== null ? styles.hasSelection : ''} ${
          listCollapsed ? styles.listCollapsed : ''
        }`}
      >
        <ContentCard
          id="imbox-conversation-list"
          className={`${styles.column} ${styles.listColumn}`}
          role="region"
          ariaLabel="Список обращений"
        >
          <div className={styles.listHeader}>
            <TextInput
              value={urlState.q}
              onUpdate={setSearch}
              placeholder="Поиск по обращениям"
              hasClear
              startContent={<Icon data={Magnifier} size={16} aria-hidden="true" />}
              controlProps={{ 'aria-label': 'Поиск обращений' }}
              qa="imbox-search"
            />

            <SegmentedRadioGroup
              value={urlState.scope}
              onUpdate={(value) => {
                if (isImboxScope(value)) setScope(value);
              }}
              size="m"
              width="max"
              aria-label="Срез обращений"
              qa="imbox-scope"
            >
              {SCOPE_OPTIONS.map((option) => (
                <SegmentedRadioGroup.Option key={option.value} value={option.value}>
                  {option.content}
                </SegmentedRadioGroup.Option>
              ))}
            </SegmentedRadioGroup>

            <div className={styles.listTools}>
              <Select
                aria-label="Сортировка обращений"
                size="s"
                width={170}
                value={[urlState.sort]}
                options={SORT_OPTIONS}
                onUpdate={(values) => {
                  const next = values[0];
                  if (isImboxSort(next ?? null)) setSort(next as ImboxSort);
                }}
                qa="imbox-sort"
              />
              <div className={styles.resultsMeta} aria-live="polite">
                <Text color="complementary" variant="caption-1" className={styles.resultsCount}>
                  {mineUnavailable ? 'Найдено: —' : `Найдено: ${total}`}
                </Text>
              </div>
            </div>

            {selectedIds.size > 0 ? (
              <div className={styles.bulkBar} role="region" aria-label="Массовые действия">
                <Text variant="caption-1">Выбрано: {selectedIds.size}</Text>
                <div className={styles.bulkActions}>
                  <Tooltip content={STATUS_PERMISSION_REASON} disabled={canManage}>
                    <span className={styles.tooltipAnchor}>
                      <DropdownMenu
                        size="s"
                        items={STATUS_ACTIONS.map((action) => ({
                          text: action.content,
                          action: () => bulkStatus(action.value),
                          disabled: !canManage,
                        }))}
                        disabled={!canManage}
                        renderSwitcher={(props) => (
                          <Button {...props} view="flat" size="s" disabled={!canManage}>
                            Статус
                          </Button>
                        )}
                      />
                    </span>
                  </Tooltip>
                  <Button view="flat" size="s" onClick={() => setSelectedIds(new Set())}>
                    Снять
                  </Button>
                </div>
              </div>
            ) : null}
          </div>
          {listContent}
        </ContentCard>

        <ContentCard
          className={`${styles.column} ${styles.threadColumn}`}
          role="region"
          ariaLabel="Диалог"
        >
          {threadContent}
        </ContentCard>

        {!isNarrow ? (
          <ContentCard
            className={`${styles.column} ${styles.propertiesColumn}`}
            role="complementary"
            ariaLabel="Свойства обращения"
          >
            {conversation ? (
              <PropertiesPanel
                conversation={conversation}
                messagesCount={messages.length}
                responsibleName={responsibleName}
              />
            ) : selectedId !== null && conversationQuery.isLoading ? (
              <div className={styles.panelSkeletonWrap}>
                <PanelSkeleton />
              </div>
            ) : propertiesError !== null ? (
              propertiesError
            ) : (
              propertiesEmpty
            )}
          </ContentCard>
        ) : null}
      </div>

      {isNarrow ? (
        <Drawer
          open={propertiesOpen}
          onOpenChange={(open) => {
            if (!open) setPropertiesOpen(false);
          }}
          placement="right"
          size={320}
          contentOverflow="visible"
          contentClassName={styles.drawerContent}
          qa="imbox-properties-drawer"
        >
          {conversation ? (
            <PropertiesPanel
              conversation={conversation}
              messagesCount={messages.length}
              responsibleName={responsibleName}
              variant="drawer"
              onClose={() => setPropertiesOpen(false)}
            />
          ) : selectedId !== null && conversationQuery.isLoading ? (
            <div className={styles.panelSkeletonWrap}>
              <PanelSkeleton />
            </div>
          ) : propertiesError !== null ? (
            propertiesError
          ) : (
            <div className={styles.drawerEmpty}>{propertiesEmpty}</div>
          )}
        </Drawer>
      ) : null}
    </div>
  );
}
