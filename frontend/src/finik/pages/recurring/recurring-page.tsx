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
import { Button, DropdownMenu, Label, Select, Table } from '@gravity-ui/uikit';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import type { TableColumnConfig as TableColumn } from '@gravity-ui/uikit';
import { Pencil, Play, Plus, Power, TrashBin } from '@gravity-ui/icons';
import { formatDateRu } from '../../shared/lib/date';
import { formatKopecks, formatSignedKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ContentCard,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  SectionLoader,
  ConfirmDialog,
} from '../../shared/ui';
import type {
  RecurrenceFrequency,
  RecurringRule,
  TemplateTransactionType,
} from '../../entities/recurring';
import {
  useDeleteRecurringRuleMutation,
  useRecurringRulesQuery,
  useRunRecurringRuleNowMutation,
  useToggleRecurringRuleMutation,
} from '../../features/recurring/api/recurring-api';
import { useWalletsQuery } from '../../features/wallets/api/wallet-api';
import { RecurringFormModal } from '../../features/recurring/ui/recurring-form-modal';
import styles from './recurring-page.module.css';

const FREQUENCY_LABEL: Record<RecurrenceFrequency, string> = {
  daily: 'Ежедневно',
  weekly: 'Еженедельно',
  monthly: 'Ежемесячно',
  quarterly: 'Ежеквартально',
  yearly: 'Ежегодно',
};

const FREQUENCY_UNIT: Record<RecurrenceFrequency, [string, string]> = {
  // [для 2..4, для 5+]
  daily: ['дня', 'дней'],
  weekly: ['недели', 'недель'],
  monthly: ['месяца', 'месяцев'],
  quarterly: ['квартала', 'кварталов'],
  yearly: ['года', 'лет'],
};

const WEEKDAYS_RU: Record<number, string> = {
  1: 'Понедельник',
  2: 'Вторник',
  3: 'Среда',
  4: 'Четверг',
  5: 'Пятница',
  6: 'Суббота',
  7: 'Воскресенье',
};

const WEEKDAYS_SHORT: Record<number, string> = {
  1: 'Пн',
  2: 'Вт',
  3: 'Ср',
  4: 'Чт',
  5: 'Пт',
  6: 'Сб',
  7: 'Вс',
};

function capitalize(value: string): string {
  return value.charAt(0).toUpperCase() + value.slice(1);
}

/** Человекочитаемое описание расписания: «Каждые 2 недели (Ср)», «Ежемесячно (5-го числа)». */
function scheduleLabel(rule: RecurringRule): string {
  const meta = FREQUENCY_LABEL[rule.frequency];
  let text: string;
  if (rule.interval > 1) {
    const word = rule.interval % 10 === 1 && rule.interval % 100 !== 11 ? 'каждый' : 'каждые';
    const units = FREQUENCY_UNIT[rule.frequency];
    const unit = rule.interval >= 2 && rule.interval <= 4 ? units[0] : units[1];
    text = `${capitalize(word)} ${rule.interval} ${unit}`;
  } else {
    text = meta;
  }
  if (rule.frequency === 'weekly' && rule.dayOfWeek !== null) {
    text += ` (${WEEKDAYS_RU[rule.dayOfWeek]})`;
  }
  if (
    (rule.frequency === 'monthly' || rule.frequency === 'quarterly' || rule.frequency === 'yearly') &&
    rule.dayOfMonth !== null
  ) {
    text += ` (${rule.dayOfMonth}-го числа)`;
  }
  return text;
}

function RowActions({
  rule,
  onRunNow,
  onToggle,
  onEdit,
  onDelete,
}: {
  rule: RecurringRule;
  onRunNow: (rule: RecurringRule) => void;
  onToggle: (rule: RecurringRule) => void;
  onEdit: (rule: RecurringRule) => void;
  onDelete: (rule: RecurringRule) => void;
}) {
  const withRunNow = Boolean(rule.isActive);

  const items: DropdownMenuItem[] = [];
  if (withRunNow) {
    items.push({
      action: () => onRunNow(rule),
      text: 'Запустить сейчас',
      iconStart: <Play width={16} height={16} />,
    });
  }
  items.push(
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
  );

  return (
    <DropdownMenu
      aria-label={`Действия с правилом «${rule.name}»`}
      items={items}
    />
  );
}

/** Повторяющиеся операции: правила повторов (CRUD, ручной запуск, вкл/выкл). */
export function RecurringPage() {
  const walletsQuery = useWalletsQuery();
  const deleteMutation = useDeleteRecurringRuleMutation();
  const runNowMutation = useRunRecurringRuleNowMutation();
  const toggleMutation = useToggleRecurringRuleMutation();

  const [frequency, setFrequency] = useState<string>('all');
  const [activity, setActivity] = useState<'all' | 'active' | 'inactive'>('all');

  const [creating, setCreating] = useState(false);
  const [editing, setEditing] = useState<RecurringRule | null>(null);
  const [deleting, setDeleting] = useState<RecurringRule | null>(null);

  const filters = useMemo(
    () => ({
      frequency: frequency === 'all' ? null : frequency,
      isActive: activity === 'all' ? null : activity === 'active',
    }),
    [frequency, activity],
  );

  const rulesQuery = useRecurringRulesQuery(filters);

  const walletName = useMemo(() => {
    const map = new Map<number, string>();
    for (const wallet of walletsQuery.data?.items ?? []) {
      map.set(wallet.id, wallet.name);
    }
    return (id: number): string => map.get(id) ?? `#${id}`;
  }, [walletsQuery.data]);

  const handleRunNow = (rule: RecurringRule) => {
    runNowMutation.mutate(
      { id: rule.id, payload: {} },
      {
        onSuccess: () => {
          notifySuccess('Транзакция создана', rule.name);
        },
        onError: (error) => {
          notifyError('Не удалось создать транзакцию', error.message);
        },
      },
    );
  };

  const handleToggle = (rule: RecurringRule) => {
    toggleMutation.mutate(
      { id: rule.id, isActive: !rule.isActive },
      {
        onSuccess: () => {
          notifySuccess(rule.isActive ? 'Правило выключено' : 'Правило включено', rule.name);
        },
        onError: (error) => {
          notifyError('Не удалось изменить правило', error.message);
        },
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
        notifyError('Не удалось удалить правило', error.message);
        setDeleting(null);
      },
    });
  };

  const columns: TableColumn<RecurringRule>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (rule) => rule.name,
    },
    {
      id: 'schedule',
      name: 'Периодичность',
      template: (rule) => <span className={styles.nowrap}>{scheduleLabel(rule)}</span>,
    },
    {
      id: 'template',
      name: 'Шаблон',
      template: (rule) => (
        <span className={styles.nowrap}>
          <span
            className={
              rule.template.type === 'income' ? styles.amountIncome : styles.amountExpense
            }
          >
            {formatSignedKopecks(rule.template.amount, rule.template.type)}
          </span>
          <span className={styles.walletSuffix}> · {walletName(rule.template.walletId)}</span>
        </span>
      ),
    },
    {
      id: 'nextRunAt',
      name: 'Следующий запуск',
      template: (rule) => <span className={styles.nowrap}>{formatDateRu(rule.nextRunAt)}</span>,
    },
    {
      id: 'autoCreate',
      name: 'Автосоздание',
      template: (rule) =>
        rule.autoCreate ? (
          <Label size="xs" theme="utility" qa={`recurring-autocreate-${rule.id}`}>
            Да
          </Label>
        ) : (
          '—'
        ),
    },
    {
      id: 'status',
      name: 'Статус',
      template: (rule) => (
        <Label
          size="xs"
          theme={rule.isActive ? 'success' : 'normal'}
          qa={`recurring-status-${rule.id}`}
        >
          {rule.isActive ? 'Активно' : 'Выключено'}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      template: (rule) => (
        <RowActions
          rule={rule}
          onRunNow={handleRunNow}
          onToggle={handleToggle}
          onEdit={setEditing}
          onDelete={setDeleting}
        />
      ),
    },
  ];

  const hasActiveFilters = frequency !== 'all' || activity !== 'all';

  let content: React.ReactNode;
  if (rulesQuery.isLoading) {
    content = <SectionLoader />;
  } else if (rulesQuery.isError) {
    content = (
      <ErrorState
        message={rulesQuery.error.message}
        onRetry={() => void rulesQuery.refetch()}
      />
    );
  } else if ((rulesQuery.data ?? []).length === 0) {
    content = hasActiveFilters ? (
      <EmptyState
        title="Ничего не найдено"
        description="Попробуйте изменить фильтры"
      />
    ) : (
      <EmptyState
        title="Правил повторов пока нет"
        description="Создайте правило, чтобы автоматически заводить регулярные доходы и расходы"
        action={
          <Button view="outlined" onClick={() => setCreating(true)} qa="recurring-create-empty">
            <Plus width={16} height={16} aria-hidden />
            Создать правило
          </Button>
        }
      />
    );
  } else {
    content = (
      <Table columns={columns} data={rulesQuery.data ?? []} qa="recurring-rules-table" width="max" />
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Повторяющиеся операции"
        subtitle="Регулярные доходы и расходы по расписанию"
        actions={
          <Button view="outlined" onClick={() => setCreating(true)} qa="recurring-create">
            <Plus width={16} height={16} aria-hidden />
            Создать правило
          </Button>
        }
      />

      <FilterBar>
        <div className={styles.filterField}>
          <Select
            label="Периодичность"
            width="max"
            value={[frequency]}
            options={[
              { value: 'all', content: 'Любая' },
              ...Object.entries(FREQUENCY_LABEL).map(([value, content]) => ({ value, content })),
            ]}
            onUpdate={(value) => {
              const next = value[0] ?? 'all';
              if (next in FREQUENCY_LABEL || next === 'all') setFrequency(next);
            }}
            qa="recurring-frequency-filter"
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
              const next = value[0];
              if (next === 'all' || next === 'active' || next === 'inactive') setActivity(next);
            }}
            qa="recurring-activity-filter"
          />
        </div>
      </FilterBar>

      <ContentCard className={styles.tableCard} ariaLabel="Список правил повторов">
        {content}
      </ContentCard>

      <RecurringFormModal
        open={creating}
        mode="create"
        rule={null}
        onClose={() => setCreating(false)}
      />

      <RecurringFormModal
        open={editing !== null}
        mode="edit"
        rule={editing}
        onClose={() => setEditing(null)}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить правило?"
        message={
          <>
            Правило «{deleting?.name ?? ''}» будет удалено безвозвратно. Уже созданные по нему
            транзакции останутся.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}