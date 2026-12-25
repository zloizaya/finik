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
import {
  Button,
  DropdownMenu,
  Label,
  Select,
  Table,
  type DropdownMenuItem,
} from '@gravity-ui/uikit';
import { Pencil, Plus, Power, TrashBin } from '@gravity-ui/icons';
import { asKopecks, formatKopecks } from '../../shared/lib/money';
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
  type NotificationChannel,
  type NotificationEvent,
  type NotificationRule,
} from '../../entities/notification';
import {
  useDeleteNotificationRuleMutation,
  useNotificationRulesQuery,
  useUpdateNotificationRuleMutation,
} from '../../features/notifications/api/notifications-api';
import { NotificationRuleFormModal } from '../../features/notifications/ui/notification-rule-form-modal';
import styles from './notification-rules-page.module.css';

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

const CHANNEL_LABEL: Record<NotificationChannel, string> = {
  in_app: 'В приложении',
  email: 'Email',
  telegram: 'Telegram',
  webhook: 'Webhook',
};

/** Человекочитаемая сводка условий правила. */
function conditionsLabel(rule: NotificationRule): string {
  const parts: string[] = [];
  const { conditions } = rule;
  if (typeof conditions.percentAtLeast === 'number') {
    parts.push(`от ${conditions.percentAtLeast}% лимита`);
  }
  if (typeof conditions.balanceBelow === 'number') {
    parts.push(`остаток ниже ${formatKopecks(asKopecks(conditions.balanceBelow))}`);
  }
  if (typeof conditions.daysLeftBelow === 'number') {
    parts.push(`менее ${conditions.daysLeftBelow} дн.`);
  }
  for (const [key, value] of Object.entries(conditions)) {
    if (key === 'throttleHours') continue;
    if (key === 'percentAtLeast' || key === 'balanceBelow' || key === 'daysLeftBelow') continue;
    parts.push(`${key} = ${value === null ? '—' : String(value)}`);
  }
  if (parts.length === 0) return 'Любое событие';
  return parts.join(' · ');
}

function throttleLabel(rule: NotificationRule): string {
  const hours = rule.conditions.throttleHours;
  if (hours === undefined) return '24 ч (по умолчанию)';
  if (hours === 0) return 'Без троттлинга';
  return `Не чаще ${hours} ч`;
}

function RowActions({
  rule,
  onToggle,
  onEdit,
  onDelete,
}: {
  rule: NotificationRule;
  onToggle: (rule: NotificationRule) => void;
  onEdit: (rule: NotificationRule) => void;
  onDelete: (rule: NotificationRule) => void;
}) {
  const items: DropdownMenuItem[] = [
    {
      action: () => onToggle(rule),
      text: rule.isActive ? 'Выключить' : 'Включить',
      iconStart: <Power width={16} height={16} />,
    },
    {
      action: () => onEdit(rule),
      text: 'Изменить',
      iconStart: <Pencil width={16} height={16} />,
    },
    {
      action: () => onDelete(rule),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} />,
    },
  ];

  return <DropdownMenu aria-label={`Действия с правилом «${rule.name}»`} items={items} />;
}

/** Правила уведомлений: CRUD + вкл/выкл (раздел доступен только admin). */
export function NotificationRulesPage() {
  const [event, setEvent] = useState<'all' | NotificationEvent>('all');
  const [channel, setChannel] = useState<'all' | NotificationChannel>('all');
  const [activity, setActivity] = useState<'all' | 'active' | 'inactive'>('all');
  const [creating, setCreating] = useState(false);
  const [editing, setEditing] = useState<NotificationRule | null>(null);
  const [deleting, setDeleting] = useState<NotificationRule | null>(null);

  const page = usePageState();
  const updateMutation = useUpdateNotificationRuleMutation();
  const deleteMutation = useDeleteNotificationRuleMutation();

  const filters = useMemo(
    () => ({
      event: event === 'all' ? undefined : [event],
      channel: channel === 'all' ? undefined : [channel],
      isActive: activity === 'all' ? null : activity === 'active',
      page: page.params.page,
      perPage: page.params.perPage,
    }),
    [event, channel, activity, page.params],
  );

  const query = useNotificationRulesQuery(filters);

  const handleToggle = (rule: NotificationRule) => {
    updateMutation.mutate(
      { id: rule.id, payload: { isActive: !rule.isActive } },
      {
        onSuccess: () => notifySuccess(rule.isActive ? 'Правило выключено' : 'Правило включено', rule.name),
        onError: (error) => notifyError('Не удалось изменить правило', errorToMessage(error)),
      },
    );
  };

  const handleDelete = () => {
    if (!deleting) return;
    const target = deleting;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Правило удалено', target.name);
        setDeleting(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить правило', errorToMessage(error));
        setDeleting(null);
      },
    });
  };

  const columns: TableColumn<NotificationRule>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (rule) => rule.name,
    },
    {
      id: 'event',
      name: 'Событие',
      template: (rule) => (
        <span className={styles.nowrap}>{EVENT_LABEL[rule.event] ?? rule.event}</span>
      ),
    },
    {
      id: 'channel',
      name: 'Канал',
      template: (rule) => (
        <div className={styles.channel}>
          <span className={styles.nowrap}>{CHANNEL_LABEL[rule.channel]}</span>
          {rule.recipients.length > 0 ? (
            <span className={styles.context}>
              {rule.recipients.length} получател{rule.recipients.length === 1 ? 'ь' : 'я'}
            </span>
          ) : rule.channel === 'in_app' ? (
            <span className={styles.context}>все пользователи</span>
          ) : null}
        </div>
      ),
    },
    {
      id: 'conditions',
      name: 'Условия',
      template: (rule) => (
        <div className={styles.channel}>
          <span>{conditionsLabel(rule)}</span>
          <span className={styles.context}>{throttleLabel(rule)}</span>
        </div>
      ),
    },
    {
      id: 'subject',
      name: 'Тема',
      template: (rule) =>
        rule.subject ? <span className={styles.nowrap}>{rule.subject}</span> : <span>По умолчанию</span>,
    },
    {
      id: 'isActive',
      name: 'Статус',
      template: (rule) => (
        <Label size="xs" theme={rule.isActive ? 'success' : 'normal'} qa={`notification-rule-status-${rule.id}`}>
          {rule.isActive ? 'Активно' : 'Выключено'}
        </Label>
      ),
    },
    {
      id: 'updatedAt',
      name: 'Изменено',
      template: (rule) => (
        <span className={styles.nowrap}>
          {formatDateTimeRu(rule.updatedAt ?? rule.createdAt)}
        </span>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      template: (rule) => (
        <RowActions rule={rule} onToggle={handleToggle} onEdit={setEditing} onDelete={setDeleting} />
      ),
    },
  ];

  const items = query.data?.items ?? [];
  const hasActiveFilters = event !== 'all' || channel !== 'all' || activity !== 'all';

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
        title="Правил уведомлений пока нет"
        description="Создайте правило, чтобы получать сообщения о превышении бюджета, просрочках и низком остатке"
        action={
          <Button view="outlined" onClick={() => setCreating(true)} qa="notification-rule-create-empty">
            <Plus width={16} height={16} aria-hidden />
            Создать правило
          </Button>
        }
      />
    );
  } else {
    content = (
      <Table columns={columns} data={items} qa="notification-rules-table" width="max" />
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Правила уведомлений"
        subtitle="Какие события и в какие каналы отправлять"
        actions={
          <Button view="outlined" onClick={() => setCreating(true)} qa="notification-rule-create">
            <Plus width={16} height={16} aria-hidden />
            Создать правило
          </Button>
        }
      />

      <FilterBar>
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
            qa="notification-rules-event-filter"
          />
        </div>
        <div className={styles.filterField}>
          <Select
            label="Канал"
            width="max"
            value={[channel]}
            options={[
              { value: 'all', content: 'Любой канал' },
              ...(Object.keys(CHANNEL_LABEL) as NotificationChannel[]).map((value) => ({
                value,
                content: CHANNEL_LABEL[value],
              })),
            ]}
            onUpdate={(value) => {
              const next = value[0] ?? 'all';
              setChannel(next as 'all' | NotificationChannel);
              page.reset();
            }}
            qa="notification-rules-channel-filter"
          />
        </div>
        <div className={styles.filterField}>
          <Select
            label="Статус"
            width="max"
            value={[activity]}
            options={[
              { value: 'all', content: 'Все' },
              { value: 'active', content: 'Активные' },
              { value: 'inactive', content: 'Выключенные' },
            ]}
            onUpdate={(value) => {
              const next = value[0] ?? 'all';
              if (next === 'all' || next === 'active' || next === 'inactive') setActivity(next);
              page.reset();
            }}
            qa="notification-rules-activity-filter"
          />
        </div>
      </FilterBar>

      <ContentCard className={styles.tableCard} ariaLabel="Список правил уведомлений">
        {content}
        <DataPagination page={query.data} onPageChange={page.onPageChange} />
      </ContentCard>

      <NotificationRuleFormModal open={creating} mode="create" rule={null} onClose={() => setCreating(false)} />

      <NotificationRuleFormModal
        open={editing !== null}
        mode="edit"
        rule={editing}
        onClose={() => setEditing(null)}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить правило"
        message={`Правило «${deleting?.name ?? ''}» перестанет создавать уведомления. Уже созданные уведомления останутся во «Входящих».`}
        confirmLabel="Удалить"
        danger
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
        loading={deleteMutation.isPending}
      />
    </div>
  );
}
