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
import type { TableColumnConfig as TableColumn } from '@gravity-ui/uikit';
import { Button, DropdownMenu, Label, Select, Table, type DropdownMenuItem } from '@gravity-ui/uikit';
import { Check, Eye, TrashBin } from '@gravity-ui/icons';
import { formatDateTimeRu } from '../../shared/lib/date';
import { errorToMessage } from '../../shared/lib/form';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { usePageState } from '../../shared/lib/use-pagination';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import {
  NOTIFICATION_EVENTS,
  NOTIFICATION_STATUSES,
  type Notification,
  type NotificationEvent,
  type NotificationStatus,
} from '../../entities/notification';
import {
  useDeleteNotificationMutation,
  useMarkAllNotificationsReadMutation,
  useMarkNotificationReadMutation,
  useNotificationsQuery,
  useRetryNotificationMutation,
} from '../../features/notifications/api/notifications-api';
import styles from './notifications-page.module.css';

const STATUS_LABEL: Record<NotificationStatus, string> = {
  pending: 'В очереди',
  sent: 'Отправлено',
  failed: 'Ошибка',
};

const EVENT_LABEL: Record<NotificationEvent, string> = {
  'budget.threshold': 'Бюджет: порог расхода',
  'invoice.overdue': 'Счёт: просрочен',
  'balance.low': 'Кошелёк: низкий остаток',
  'scheduled.due': 'Плановый платёж: просрочен',
  'contract.expiring': 'Договор: истекает',
  'employee.document_expiring': 'Сотрудник: истекает документ',
  'employee.contract_expiring': 'Сотрудник: истекает договор',
  'employee.probation_ending': 'Сотрудник: конец испытательного срока',
  'employee.birthday': 'Сотрудник: день рождения',
};

/** Значения, которые есть в контексте события, — для компактных подсказок в строке. */
const CONTEXT_LABEL: Record<string, string> = {
  budgetName: 'Бюджет',
  budgetId: 'Бюджет #',
  categoryId: 'Категория #',
  percent: 'Расход, %',
  thresholdPercent: 'Порог, %',
  limit: 'Лимит',
  spent: 'Израсходовано',
  invoiceNumber: 'Счёт',
  invoiceId: 'Счёт #',
  kind: 'Тип',
  status: 'Статус',
  dueAt: 'Срок',
  amount: 'Сумма',
  outstanding: 'Остаток',
  currency: 'Валюта',
  counterpartyName: 'Контрагент',
  counterpartyId: 'Контрагент #',
  walletName: 'Кошелёк',
  walletId: 'Кошелёк #',
  balance: 'Остаток',
  description: 'Описание',
  paymentId: 'Платёж #',
  direction: 'Направление',
  contractNumber: 'Договор',
  contractId: 'Договор #',
  subject: 'Предмет',
  validTo: 'Действует до',
  daysLeft: 'Дней осталось',
  invoiceIdRef: 'Счёт #',
  overdue: 'Просрочка',
  employeeId: 'Сотрудник #',
  employeeName: 'Сотрудник',
  date: 'Дата',
  title: 'Событие',
  age: 'Возраст',
  years: 'Стаж',
};

function contextSummary(notification: Notification): string {
  const parts: string[] = [];
  for (const [key, value] of Object.entries(notification.payload)) {
    if (value === null || value === '') continue;
    const label = CONTEXT_LABEL[key] ?? key;
    parts.push(`${label}: ${value}`);
  }
  return parts.join(' · ');
}

function RowActions({
  notification,
  onRead,
  onRetry,
  onDelete,
}: {
  notification: Notification;
  onRead: (notification: Notification) => void;
  onRetry: (notification: Notification) => void;
  onDelete: (notification: Notification) => void;
}) {
  const items: DropdownMenuItem[] = [];
  if (!notification.read) {
    items.push({
      action: () => onRead(notification),
      text: 'Прочитано',
      iconStart: <Check width={16} height={16} />,
    });
  }
  if (notification.status === 'failed') {
    items.push({
      action: () => onRetry(notification),
      text: 'Повторить доставку',
      iconStart: <Eye width={16} height={16} />,
    });
  }
  items.push({
    action: () => onDelete(notification),
    text: 'Удалить',
    theme: 'danger',
    iconStart: <TrashBin width={16} height={16} />,
  });

  return (
    <DropdownMenu
      aria-label={`Действия с уведомлением «${notification.subject ?? notification.event}»`}
      items={items}
    />
  );
}

/** Уведомления: inbox (личные + broadcast), фильтры, чтение, повтор доставки, удаление. */
export function NotificationsPage() {
  const [status, setStatus] = useState<'all' | NotificationStatus>('all');
  const [event, setEvent] = useState<'all' | NotificationEvent>('all');
  const [onlyUnread, setOnlyUnread] = useState(false);
  const [deleting, setDeleting] = useState<Notification | null>(null);
  const [confirmReadAll, setConfirmReadAll] = useState(false);

  const page = usePageState(20);
  const markRead = useMarkNotificationReadMutation();
  const markAllRead = useMarkAllNotificationsReadMutation();
  const retry = useRetryNotificationMutation();
  const remove = useDeleteNotificationMutation();

  const filters = useMemo(
    () => ({
      status: status === 'all' ? undefined : [status],
      event: event === 'all' ? null : event,
      unread: onlyUnread ? true : null,
      page: page.params.page,
      perPage: page.params.perPage,
    }),
    [status, event, onlyUnread, page.params],
  );

  const query = useNotificationsQuery(filters);

  const handleRead = (notification: Notification) => {
    markRead.mutate(notification.id, {
      onError: (error) => notifyError('Не удалось отметить прочитанным', errorToMessage(error)),
    });
  };

  const handleRetry = (notification: Notification) => {
    retry.mutate(notification.id, {
      onSuccess: () =>
        notifySuccess(
          'Уведомление возвращено в очередь',
          'Фактическую отправку выполнит notification:process',
        ),
      onError: (error) => notifyError('Не удалось повторить доставку', errorToMessage(error)),
    });
  };

  const handleDelete = () => {
    if (!deleting) return;
    const target = deleting;
    remove.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Уведомление удалено');
        setDeleting(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить уведомление', errorToMessage(error));
        setDeleting(null);
      },
    });
  };

  const handleReadAll = () => {
    markAllRead.mutate(undefined, {
      onSuccess: (result) => {
        notifySuccess('Все уведомления отмечены прочитанными', `Отмечено: ${result.marked}`);
        setConfirmReadAll(false);
      },
      onError: (error) => notifyError('Не удалось отметить прочитанными', errorToMessage(error)),
    });
  };

  const columns: TableColumn<Notification>[] = [
    {
      id: 'read',
      name: '',
      width: 32,
      template: (notification) =>
        notification.read ? null : <span className={styles.unreadDot} aria-label="Не прочитано" />,
    },
    {
      id: 'createdAt',
      name: 'Дата',
      template: (notification) => (
        <span className={styles.nowrap}>{formatDateTimeRu(notification.createdAt)}</span>
      ),
    },
    {
      id: 'event',
      name: 'Событие',
      template: (notification) => (
        <span className={styles.nowrap}>{EVENT_LABEL[notification.event] ?? notification.event}</span>
      ),
    },
    {
      id: 'subject',
      name: 'Уведомление',
      template: (notification) => (
        <div className={styles.message}>
          <span className={notification.read ? styles.subjectRead : styles.subject}>
            {notification.subject ?? notification.event}
          </span>
          <span className={styles.body}>{notification.body}</span>
          {contextSummary(notification) ? (
            <span className={styles.context}>{contextSummary(notification)}</span>
          ) : null}
          {notification.error ? (
            <span className={styles.error}>Ошибка доставки: {notification.error}</span>
          ) : null}
        </div>
      ),
    },
    {
      id: 'status',
      name: 'Статус',
      template: (notification) => (
        <Label
          size="xs"
          qa={`notification-status-${notification.id}`}
          theme={
            notification.status === 'failed'
              ? 'danger'
              : notification.status === 'sent'
                ? 'success'
                : 'normal'
          }
        >
          {STATUS_LABEL[notification.status]}
        </Label>
      ),
    },
    {
      id: 'channel',
      name: 'Канал',
      template: (notification) => (
        <div className={styles.channel}>
          <span className={styles.nowrap}>{notification.channel}</span>
          {notification.recipient ? (
            <span className={styles.context}>{notification.recipient}</span>
          ) : null}
        </div>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      template: (notification) => (
        <RowActions
          notification={notification}
          onRead={handleRead}
          onRetry={handleRetry}
          onDelete={setDeleting}
        />
      ),
    },
  ];

  const items = query.data?.items ?? [];
  const hasActiveFilters = status !== 'all' || event !== 'all' || onlyUnread;

  let content: React.ReactNode;
  if (query.isLoading) {
    content = <SectionLoader />;
  } else if (query.isError) {
    content = <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  } else if (items.length === 0) {
    content = hasActiveFilters ? (
      <EmptyState title="Ничего не найдено" description="Попробуйте изменить фильтры" />
    ) : (
      <EmptyState
        title="Уведомлений пока нет"
        description="Здесь появятся сообщения о превышении бюджета, просроченных счетах и договорах"
      />
    );
  } else {
    content = <Table columns={columns} data={items} qa="notifications-table" width="max" />;
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Уведомления"
        subtitle="Сообщения о событиях, на которые подписаны правила"
        actions={
          <Button
            view="outlined"
            onClick={() => setConfirmReadAll(true)}
            disabled={items.length === 0}
            qa="notifications-read-all"
          >
            <Check width={16} height={16} aria-hidden />
            Прочитать все
          </Button>
        }
      />

      <FilterBar>
        <div className={styles.filterField}>
          <Select
            label="Статус"
            width="max"
            value={[status]}
            options={[
              { value: 'all', content: 'Любой статус' },
              ...NOTIFICATION_STATUSES.map((value) => ({ value, content: STATUS_LABEL[value] })),
            ]}
            onUpdate={(value) => {
              const next = value[0] ?? 'all';
              if (next === 'all' || NOTIFICATION_STATUSES.includes(next as NotificationStatus)) {
                setStatus(next as 'all' | NotificationStatus);
                page.reset();
              }
            }}
            qa="notifications-status-filter"
          />
        </div>
        <div className={styles.filterField}>
          <Select
            label="Событие"
            width="max"
            value={[event]}
            options={[
              { value: 'all', content: 'Любое событие' },
              ...NOTIFICATION_EVENTS.map((value) => ({ value, content: EVENT_LABEL[value] })),
            ]}
            onUpdate={(value) => {
              const next = value[0] ?? 'all';
              if (next === 'all' || NOTIFICATION_EVENTS.includes(next as NotificationEvent)) {
                setEvent(next as 'all' | NotificationEvent);
                page.reset();
              }
            }}
            qa="notifications-event-filter"
          />
        </div>
        <label className={styles.unreadOnly}>
          <input
            type="checkbox"
            checked={onlyUnread}
            onChange={(event) => {
              setOnlyUnread(event.target.checked);
              page.reset();
            }}
            data-qa="notifications-unread-filter"
          />
          Только непрочитанные
        </label>
      </FilterBar>

      <ContentCard className={styles.tableCard} ariaLabel="Список уведомлений">
        {content}
        <DataPagination page={query.data} onPageChange={page.onPageChange} />
      </ContentCard>

      <ConfirmDialog
        open={confirmReadAll}
        title="Отметить прочитанными"
        message="Будут отмечены все непрочитанные уведомления, включая общие для всех пользователей."
        confirmLabel="Отметить"
        onConfirm={handleReadAll}
        onClose={() => setConfirmReadAll(false)}
        loading={markAllRead.isPending}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить уведомление"
        message={deleting?.subject ?? deleting?.event ?? ''}
        confirmLabel="Удалить"
        danger
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
        loading={remove.isPending}
      />
    </div>
  );
}
