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

/** Отображает имя человека в задачах как «Фамилия Имя» (первые два слова). */
export function formatTaskPersonName(name: string | null | undefined): string {
  return (name ?? '')
    .trim()
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .join(' ');
}

export function TaskUserList(props: {
  users: TaskAssignee[];
  /** Оставлено для обратной совместимости: имена всегда выводятся текстом. */
  mode?: 'avatars' | 'names';
  emptyLabel?: string;
  qa?: string;
}) {
  const { users, emptyLabel = '—', qa } = props;
  if (users.length === 0) {
    return (
      <Text color="secondary" qa={qa}>
        {emptyLabel}
      </Text>
    );
  }
  const fullName = (user: TaskAssignee) => user.name ?? `Пользователь #${user.id}`;
  const title = users.map(fullName).join(', ');

  return (
    <span className={styles.names} title={title} data-qa={qa}>
      {users.map((user) => (
        <span key={user.id} className={styles.name}>
          {formatTaskPersonName(user.name) || `Пользователь #${user.id}`}
        </span>
      ))}
    </span>
  );
}

export function TaskAssignees({
  task,
  assigneeNames,
  mode = 'names',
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
  mode = 'names',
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
