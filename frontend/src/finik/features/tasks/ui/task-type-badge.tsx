/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Text } from '@gravity-ui/uikit';
import {
  TASK_TYPE_DEFAULT_COLOR,
  type TaskTypeRef,
} from '../../../entities/task-type';
import styles from './task-type-badge.module.css';

/** Компактный бейдж типа задачи: цветная точка + название. */
export function TaskTypeBadge({
  type,
  emptyLabel,
  qa,
}: {
  type: TaskTypeRef | null | undefined;
  emptyLabel?: string;
  qa?: string;
}) {
  if (!type || type.id === null) {
    return emptyLabel ? <Text color="secondary">{emptyLabel}</Text> : null;
  }

  return (
    <span className={styles.badge} data-qa={qa} title={type.isActive ? undefined : 'Тип выключен'}>
      <span
        className={styles.dot}
        style={{ backgroundColor: type.color ?? TASK_TYPE_DEFAULT_COLOR }}
        aria-hidden
      />
      <span className={styles.name}>{type.name}</span>
      {!type.isActive ? <span className={styles.inactive}>неактивен</span> : null}
    </span>
  );
}
