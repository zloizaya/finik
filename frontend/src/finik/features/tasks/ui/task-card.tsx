/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Icon, Label, Text } from '@gravity-ui/uikit';
import { Briefcase, Calendar, FileCheck, Folder, ListCheck, Persons } from '@gravity-ui/icons';
import { dateTime } from '@gravity-ui/date-utils';
import { API_DATE_FORMAT, formatDateRu } from '../../../shared/lib/date';
import { navigateToTask } from '../../../app/router';
import {
  TASK_PRIORITY_LABELS,
  type Task,
  type TaskPriority,
} from '../../../entities/task';
import { TaskTypeBadge } from './task-type-badge';
import styles from './task-card.module.css';

const PRIORITY_THEME: Record<TaskPriority, 'normal' | 'info' | 'warning' | 'danger'> = {
  low: 'normal',
  normal: 'info',
  high: 'warning',
  urgent: 'danger',
};

/** API возвращает entityType/entityId, но сущность Task их пока не описывает. */
type TaskWithLink = Task & { entityType?: string | null; entityId?: number | null };

const LINK_META: Record<string, { label: string; icon: typeof Briefcase }> = {
  deal: { label: 'Сделка', icon: Briefcase },
  project: { label: 'Проект', icon: Folder },
  document: { label: 'Документ', icon: FileCheck },
  counterparty: { label: 'Контрагент', icon: Persons },
};

function daysUntil(value: string): number | null {
  const parsed = dateTime({ input: value, format: API_DATE_FORMAT });
  if (!parsed.isValid()) return null;
  return parsed.startOf('day').diff(dateTime().startOf('day'), 'day');
}

function dueLabel(task: Task, days: number | null): string {
  if (days === 0) return 'Сегодня';
  if (days === 1) return 'Завтра';
  return task.dueDate ? formatDateRu(task.dueDate) : '';
}

function dueTone(task: Task, days: number | null): 'danger' | 'warning' | 'muted' {
  if (task.status === 'done' || task.status === 'cancelled' || days === null) return 'muted';
  if (days < 0) return 'danger';
  if (days === 0) return 'warning';
  return 'muted';
}

function initials(name: string | undefined): string {
  if (!name) return '—';
  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join('');
}

export function TaskCard({
  task,
  assigneeNames,
  isDragging,
  onDragStart,
  onDragEnd,
}: {
  task: Task;
  assigneeNames: ReadonlyMap<number, string>;
  isDragging: boolean;
  onDragStart: (id: number) => void;
  onDragEnd: () => void;
}) {
  const days = task.dueDate ? daysUntil(task.dueDate) : null;
  const isFinished = task.status === 'done' || task.status === 'cancelled';
  const tone = dueTone(task, days);
  const toneClass =
    tone === 'danger' ? styles.dueDanger : tone === 'warning' ? styles.dueWarning : styles.dueMuted;
  const link = task as TaskWithLink;
  const linkMeta = link.entityType ? LINK_META[link.entityType] : undefined;
  const assigneeName = task.assigneeId ? assigneeNames.get(task.assigneeId) : undefined;

  const openTask = () => {
    navigateToTask(task.id);
  };

  return (
    <div
      role="button"
      tabIndex={0}
      draggable
      aria-label={`Открыть задачу «${task.title}»`}
      data-qa={`task-card-${task.id}`}
      className={[
        styles.card,
        isDragging ? styles.dragging : '',
        isFinished ? styles.finished : '',
      ]
        .filter(Boolean)
        .join(' ')}
      onClick={openTask}
      onKeyDown={(event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        event.preventDefault();
        openTask();
      }}
      onDragStart={(event) => {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/task-id', String(task.id));
        onDragStart(task.id);
      }}
      onDragEnd={onDragEnd}
    >
      <div className={styles.cardHeader}>
        <h3 className={styles.title}>{task.title}</h3>
        <span data-qa={`task-card-priority-${task.id}`}>
          <Label size="s" theme={PRIORITY_THEME[task.priority]}>
            {TASK_PRIORITY_LABELS[task.priority]}
          </Label>
        </span>
      </div>

      {task.description ? <p className={styles.description}>{task.description}</p> : null}

      <div className={styles.cardMeta}>
        <div className={styles.metaGroup}>
          {task.taskType ? (
            <TaskTypeBadge type={task.taskType} qa={`task-card-type-${task.id}`} />
          ) : null}
          {linkMeta ? (
            <span className={styles.linkBadge}>
              <Icon data={linkMeta.icon} size={12} />
              {linkMeta.label}
            </span>
          ) : (
            <span className={styles.linkBadge}>
              <Icon data={ListCheck} size={12} />
              Задача
            </span>
          )}
        </div>
        {task.dueDate ? (
          <span className={`${styles.due} ${toneClass}`} data-qa={`task-card-due-${task.id}`}>
            <Icon data={Calendar} size={12} />
            <Text variant="caption-1">{dueLabel(task, days)}</Text>
          </span>
        ) : (
          <span className={styles.dueMuted}>Без срока</span>
        )}
      </div>

      <div className={styles.cardFooter}>
        <span className={styles.cardId}>#{task.id}</span>
        <span className={styles.avatar} title={assigneeName ?? 'Без исполнителя'}>
          {initials(assigneeName)}
        </span>
      </div>
    </div>
  );
}
