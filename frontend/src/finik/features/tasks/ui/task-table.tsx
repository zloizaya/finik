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
  type Task,
  type TaskPriority,
} from '../../../entities/task';
import { formatDateRu } from '../../../shared/lib/date';
import { isInteractiveRowClick } from '../../../shared/lib/table';
import {
  ColumnsSettingsPopover,
  LegalEntityName,
  useVisibleColumns,
  type ColumnOption,
} from '../../../shared/ui';
import { TaskStageBadge } from './task-stage-badge';
import { TaskAssignees, TaskManager, TaskObservers } from './task-assignees';
import { TaskTypeBadge } from './task-type-badge';
import styles from './task-table.module.css';

export type TaskSortKey = 'title' | 'dueDate';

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

const TASK_COLUMN_OPTIONS: ColumnOption[] = [
  { key: 'title', label: 'Заголовок', required: true },
  { key: 'status', label: 'Статус' },
  { key: 'priority', label: 'Приоритет' },
  { key: 'taskType', label: 'Тип задачи' },
  { key: 'type', label: 'Связь' },
  { key: 'dueDate', label: 'Срок' },
  { key: 'legalEntity', label: 'Юрлицо' },
  { key: 'assignee', label: 'Исполнитель' },
  { key: 'manager', label: 'Руководитель' },
  { key: 'observers', label: 'Наблюдатели' },
];

const TASK_COLUMN_KEYS = TASK_COLUMN_OPTIONS.map((option) => option.key);
const TASK_REQUIRED_KEYS = TASK_COLUMN_OPTIONS
  .filter((option) => option.required === true)
  .map((option) => option.key);
const TASKS_COLUMNS_STORAGE_KEY = 'finik.tasks.table.visibleColumns';

export function TaskTable({
  tasks,
  assigneeNames,
  legalEntityNames,
  sortKey,
  sortDirection,
  onSort,
  onOpen,
}: {
  tasks: Task[];
  assigneeNames: ReadonlyMap<number, string>;
  legalEntityNames?: Map<number, string>;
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

  const {
    visibleColumns,
    setVisibleColumns,
    reset: resetColumns,
    isVisible,
  } = useVisibleColumns(TASK_COLUMN_KEYS, TASK_REQUIRED_KEYS, TASKS_COLUMNS_STORAGE_KEY);

  const allColumns: TableColumnConfig<Task>[] = [
    {
      id: 'title',
      name: sortHeader('Заголовок', 'title'),
      width: '32%',
      template: (task) => <span className={styles.titleCell}>{task.title}</span>,
    },
    {
      id: 'status',
      name: 'Стадия',
      width: 170,
      template: (task) => (
        <TaskStageBadge
          stage={task.stage}
          fallback={task.stageId === null || task.stageId === undefined ? 'Без стадии' : undefined}
          qa={`task-stage-${task.id}`}
        />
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
      id: 'taskType',
      name: 'Тип задачи',
      width: 150,
      template: (task) => (
        <TaskTypeBadge type={task.taskType} emptyLabel="—" qa={`task-type-${task.id}`} />
      ),
    },
    {
      id: 'type',
      name: 'Связь',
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
      template: (task) => (
        <LegalEntityName
          legalEntityId={task.legalEntityId}
          name={
            task.legalEntityId === null
              ? null
              : legalEntityNames?.get(task.legalEntityId)
          }
        />
      ),
    },
    {
      id: 'assignee',
      name: 'Исполнитель',
      width: 180,
      template: (task) => <TaskAssignees task={task} assigneeNames={assigneeNames} />,
    },
    {
      id: 'manager',
      name: 'Руководитель',
      width: 160,
      template: (task) => <TaskManager task={task} userNames={assigneeNames} />,
    },
    {
      id: 'observers',
      name: 'Наблюдатели',
      width: 180,
      template: (task) => <TaskObservers task={task} userNames={assigneeNames} />,
    },
  ];

  const columns = allColumns.filter((column) => isVisible(column.id));

  return (
    <div className={styles.tableShell}>
      <div className={styles.tableToolbar}>
        <ColumnsSettingsPopover
          columns={TASK_COLUMN_OPTIONS}
          visibleColumns={visibleColumns}
          onChange={setVisibleColumns}
          onReset={resetColumns}
          qa="tasks-columns-settings"
        />
      </div>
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
    </div>
  );
}
