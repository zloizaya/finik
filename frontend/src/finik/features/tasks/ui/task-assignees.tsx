/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Text } from '@gravity-ui/uikit';
import {
  taskAssigneesOf,
  taskManagerOf,
  taskObserversOf,
  type Task,
  type TaskAssignee,
} from '../../../entities/task';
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

export function TaskUserList({
  users,
  mode = 'avatars',
  emptyLabel = '—',
  qa,
}: {
  users: TaskAssignee[];
  mode?: 'avatars' | 'names';
  emptyLabel?: string;
  qa?: string;
}) {
  if (users.length === 0) {
    return (
      <Text color="secondary" qa={qa}>
        {emptyLabel}
      </Text>
    );
  }
  const title = users.map((user) => user.name ?? `Пользователь #${user.id}`).join(', ');

  if (mode === 'names') {
    return (
      <span className={styles.names} title={title} data-qa={qa}>
        {users.map((user) => (
          <span key={user.id} className={styles.name}>
            {user.name ?? `Пользователь #${user.id}`}
          </span>
        ))}
      </span>
    );
  }

  const visible = users.slice(0, 2);
  const rest = users.length - visible.length;
  return (
    <span className={styles.stack} title={title} data-qa={qa}>
      {visible.map((user) => (
        <span key={user.id} className={styles.avatar}>
          {initials(user.name)}
        </span>
      ))}
      {rest > 0 ? <span className={styles.rest}>+{rest}</span> : null}
    </span>
  );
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
  return (
    <TaskUserList
      users={taskAssigneesOf(task, assigneeNames)}
      mode={mode}
      emptyLabel={emptyLabel}
      qa={`task-assignees-${task.id}`}
    />
  );
}

export function TaskManager({
  task,
  userNames,
  mode = 'names',
  emptyLabel = '—',
}: {
  task: Pick<Task, 'id' | 'managerId' | 'managerName'>;
  userNames?: ReadonlyMap<number, string>;
  mode?: 'avatars' | 'names';
  emptyLabel?: string;
}) {
  const manager = taskManagerOf(task, userNames);
  return (
    <TaskUserList
      users={manager ? [manager] : []}
      mode={mode}
      emptyLabel={emptyLabel}
      qa={`task-manager-${task.id}`}
    />
  );
}

export function TaskObservers({
  task,
  userNames,
  mode = 'avatars',
  emptyLabel = '—',
}: {
  task: Pick<Task, 'id' | 'observers'>;
  userNames?: ReadonlyMap<number, string>;
  mode?: 'avatars' | 'names';
  emptyLabel?: string;
}) {
  return (
    <TaskUserList
      users={taskObserversOf(task, userNames)}
      mode={mode}
      emptyLabel={emptyLabel}
      qa={`task-observers-${task.id}`}
    />
  );
}
