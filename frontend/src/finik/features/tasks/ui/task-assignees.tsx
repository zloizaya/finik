/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Text } from '@gravity-ui/uikit';
import { taskAssigneesOf, type Task } from '../../../entities/task';
import styles from './task-assignees.module.css';

function initials(name: string | null): string {
  if (!name) return '?';
  const letters = name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join('');
  return letters || '?';
}

export function TaskAssignees({
  task,
  assigneeNames,
  mode = 'avatars',
  emptyLabel = '—',
}: {
  task: Pick<Task, 'id' | 'assignees' | 'assigneeId' | 'assigneeName'>;
  assigneeNames?: ReadonlyMap<number, string>;
  mode?: 'avatars' | 'names';
  emptyLabel?: string;
}) {
  const assignees = taskAssigneesOf(task, assigneeNames);
  if (assignees.length === 0) {
    return <Text color="secondary">{emptyLabel}</Text>;
  }
  const title = assignees.map((assignee) => assignee.name ?? `Пользователь #${assignee.id}`).join(', ');

  if (mode === 'names') {
    return (
      <span className={styles.names} title={title} data-qa={`task-assignees-${task.id}`}>
        {assignees.map((assignee) => (
          <span key={assignee.id} className={styles.name}>
            {assignee.name ?? `Пользователь #${assignee.id}`}
          </span>
        ))}
      </span>
    );
  }

  const visible = assignees.slice(0, 2);
  const rest = assignees.length - visible.length;
  return (
    <span className={styles.stack} title={title} data-qa={`task-assignees-${task.id}`}>
      {visible.map((assignee) => (
        <span key={assignee.id} className={styles.avatar}>
          {initials(assignee.name)}
        </span>
      ))}
      {rest > 0 ? <span className={styles.rest}>+{rest}</span> : null}
    </span>
  );
}
