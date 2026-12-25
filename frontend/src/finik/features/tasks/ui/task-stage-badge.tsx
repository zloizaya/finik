/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Text } from '@gravity-ui/uikit';
import { TASK_STAGE_DEFAULT_COLOR, type TaskStageRef } from '../../../entities/task-stage';
import styles from './task-type-badge.module.css';

/** Бейдж стадии задачи: цветная точка + название стадии. */
export function TaskStageBadge({
  stage,
  fallback,
  emptyLabel,
  qa,
}: {
  stage: TaskStageRef | null | undefined;
  fallback?: string | null;
  emptyLabel?: string;
  qa?: string;
}) {
  const name = stage?.name ?? fallback ?? null;
  if (!name) {
    return emptyLabel ? <Text color="secondary">{emptyLabel}</Text> : null;
  }

  return (
    <span className={styles.badge} data-qa={qa}>
      <span
        className={styles.dot}
        style={{ backgroundColor: stage?.color ?? TASK_STAGE_DEFAULT_COLOR }}
        aria-hidden
      />
      <span className={styles.name}>{name}</span>
    </span>
  );
}
