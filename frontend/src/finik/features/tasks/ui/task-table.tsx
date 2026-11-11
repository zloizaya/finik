/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Icon, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Calendar, ChevronDown, ChevronUp } from '@gravity-ui/icons';
import {
  TASK_PRIORITY_LABELS,
  TASK_STATUS_LABELS,
  type Task,
  type TaskPriority,
  type TaskStatus,
} from '../../../entities/task';
import { formatDateRu } from '../../../shared/lib/date';
import { isInteractiveRowClick } from '../../../shared/lib/table';
import { LegalEntityName } from '../../../shared/ui';
import styles from './task-table.module.css';

export type TaskSortKey = 'title' | 'dueDate';

const STATUS_THEME: Record<TaskStatus, 'normal' | 'info' | 'warning' | 'success' | 'danger'> = {
  todo: 'normal',
  in_progress: 'info',
  review: 'warning',
  done: 'success',
  cancelled: 'danger',
};

const PRIORITY_THEME: Record<TaskPriority, 'normal' | 'info' | 'warning' | 'danger'> = {
  low: 'normal',
  normal: 'info',
  high: 'warning',
  urgent: 'danger',
};

type TaskWithLink = Task & { entityType?: string | null; entityId?: number | null };

const LINK_LABELS: Record<string, string> = {
  deal: 'Сделка',
  project: 'Проект',
  document: 'Документ',
  counterparty: 'Контрагент',
  contract: 'Договор',
  'legal-entity': 'Юрлицо',
};

function typeLabel(task: Task): string {
  const link = task as TaskWithLink;
  return link.entityType ? LINK_LABELS[link.entityType] ?? link.entityType : 'Задача';
}

export function TaskTable({
  tasks,
  assigneeNames,
  sortKey,
  sortDirection,
  onSort,
  onOpen,
}: {
  tasks: Task[];
  assigneeNames: ReadonlyMap<number, string>;
  sortKey: TaskSortKey;
  sortDirection: 'asc' | 'desc';
  onSort: (key: TaskSortKey) => void;
  onOpen: (id: number) => void;
}) {
  const sortIcon = (key: TaskSortKey) => {
    if (sortKey !== key) return null;
    return <Icon data={sortDirection === 'asc' ? ChevronUp : ChevronDown} size={14} />;
  };

  const sortHeader = (label: string, key: TaskSortKey) => () => (
    <button type="button" className={styles.sortButton} onClick={() => onSort(key)}>
      {label}
      {sortIcon(key)}
    </button>
  );

  const columns: TableColumnConfig<Task>[] = [
    {
      id: 'title',
      name: sortHeader('Заголовок', 'title'),
      width: '32%',
      template: (task) => <span className={styles.titleCell}>{task.title}</span>,
    },
    {
      id: 'status',
      name: 'Статус',
      width: 130,
      template: (task) => (
        <Label size="s" theme={STATUS_THEME[task.status]}>
          {TASK_STATUS_LABELS[task.status]}
        </Label>
      ),
    },
    {
      id: 'priority',
      name: 'Приоритет',
      width: 120,
      template: (task) => (
        <Label size="s" theme={PRIORITY_THEME[task.priority]}>
          {TASK_PRIORITY_LABELS[task.priority]}
        </Label>
      ),
    },
    {
      id: 'type',
      name: 'Тип',
      width: 120,
      template: (task) => typeLabel(task),
    },
    {
      id: 'dueDate',
      name: sortHeader('Срок', 'dueDate'),
      width: 140,
      template: (task) =>
        task.dueDate ? (
          <span className={styles.dueCell}>
            <Icon data={Calendar} size={14} />
            {formatDateRu(task.dueDate)}
          </span>
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
    {
      id: 'legalEntity',
      name: 'Юрлицо',
      width: 150,
      template: (task) => <LegalEntityName legalEntityId={task.legalEntityId} />,
    },
    {
      id: 'assignee',
      name: 'Исполнитель',
      width: 180,
      template: (task) =>
        (task.assigneeId ? assigneeNames.get(task.assigneeId) : undefined) ?? (
          <Text color="secondary">—</Text>
        ),
    },
  ];

  return (
    <Table
      width="max"
      data={tasks}
      columns={columns}
      getRowId={(task) => String(task.id)}
      onRowClick={(task, _index, event) => {
        if (isInteractiveRowClick(event)) return;
        onOpen(task.id);
      }}
      qa="tasks-table"
    />
  );
}
