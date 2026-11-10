'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Flex, Label, Text } from '@gravity-ui/uikit';
import { ArrowLeft } from '@gravity-ui/icons';
import { ContentCard, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import { formatDateRu } from '../../shared/lib/date';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { currentTaskId, navigate } from '../../app/router';
import {
  TASK_PRIORITY_LABELS,
  TASK_STATUS_LABELS,
  type TaskPriority,
  type TaskStatus,
} from '../../entities/task';
import {
  useCompleteTaskMutation,
  useDeleteTaskMutation,
  useTaskQuery,
} from '../../features/tasks/api/tasks-api';
import { TaskDescription } from '../../features/tasks/ui/task-description';
import { TaskHistory } from '../../features/tasks/ui/task-history';
import styles from './task-detail-page.module.css';

const STATUS_THEME: Record<
  TaskStatus,
  'unknown' | 'info' | 'warning' | 'success' | 'danger'
> = {
  todo: 'unknown',
  in_progress: 'info',
  review: 'warning',
  done: 'success',
  cancelled: 'danger',
};

const PRIORITY_THEME: Record<
  TaskPriority,
  'normal' | 'info' | 'warning' | 'danger'
> = {
  low: 'normal',
  normal: 'info',
  high: 'warning',
  urgent: 'danger',
};

export function TaskDetailPage() {
  const id = currentTaskId();
  const query = useTaskQuery(id);
  const complete = useCompleteTaskMutation();
  const remove = useDeleteTaskMutation();

  if (id === null)
    return (
      <ErrorState
        message="Некорректный идентификатор задачи"
        onRetry={() => navigate('tasks')}
      />
    );
  if (query.isLoading) return <SectionLoader />;
  if (query.isError || !query.data)
    return (
      <ErrorState
        message={query.error?.message ?? 'Задача не найдена'}
        onRetry={() => void query.refetch()}
      />
    );
  const task = query.data;

  return (
    <div className={styles.page} data-qa="task-detail">
      <PageHeader
        title={task.title}
        subtitle={TASK_STATUS_LABELS[task.status]}
        actions={
          <Flex gap="2" wrap alignItems="center">
            {task.status !== 'done' && (
              <Button
                view="action"
                disabled={complete.isPending}
                onClick={() =>
                  complete.mutate(task.id, {
                    onSuccess: () => notifySuccess('Задача завершена'),
                    onError: (error) =>
                      notifyError('Не удалось завершить задачу', error.message),
                  })
                }
              >
                Завершить
              </Button>
            )}
            <Button
              view="outlined"
              disabled={remove.isPending}
              onClick={() =>
                remove.mutate(task.id, {
                  onSuccess: () => {
                    notifySuccess('Задача удалена');
                    navigate('tasks');
                  },
                  onError: (error) =>
                    notifyError('Не удалось удалить задачу', error.message),
                })
              }
            >
              Удалить
            </Button>
            <Button view="flat" onClick={() => navigate('tasks')}>
              <ArrowLeft width={16} height={16} aria-hidden /> К доске
            </Button>
          </Flex>
        }
      />

      <TaskDescription description={task.description} />

      <ContentCard ariaLabel="Задача" className={styles.fieldsCard}>
        <div className={styles.fieldsGrid}>
          <div className={styles.field}>
            <Text variant="caption-1" color="secondary">
              Статус
            </Text>
            <div>
              <Label size="xs" theme={STATUS_THEME[task.status]}>
                {TASK_STATUS_LABELS[task.status]}
              </Label>
            </div>
          </div>
          <div className={styles.field}>
            <Text variant="caption-1" color="secondary">
              Приоритет
            </Text>
            <div>
              <Label size="xs" theme={PRIORITY_THEME[task.priority]}>
                {TASK_PRIORITY_LABELS[task.priority]}
              </Label>
            </div>
          </div>
          <div className={styles.field}>
            <Text variant="caption-1" color="secondary">
              Срок
            </Text>
            <Text variant="body-1" className={styles.fieldValue}>
              {task.dueDate ? formatDateRu(task.dueDate) : '—'}
            </Text>
          </div>
          <div className={styles.field}>
            <Text variant="caption-1" color="secondary">
              Исполнитель
            </Text>
            <Text variant="body-1" className={styles.fieldValue}>
              {task.assigneeId ?? '—'}
            </Text>
          </div>
          <div className={styles.field}>
            <Text variant="caption-1" color="secondary">
              Проект
            </Text>
            <Text variant="body-1" className={styles.fieldValue}>
              {task.projectId ?? '—'}
            </Text>
          </div>
          <div className={styles.field}>
            <Text variant="caption-1" color="secondary">
              Контрагент
            </Text>
            <Text variant="body-1" className={styles.fieldValue}>
              {task.counterpartyId ?? '—'}
            </Text>
          </div>
        </div>
      </ContentCard>

      <ContentCard ariaLabel="История задачи" className={styles.historyCard}>
        <div className={styles.historyHeader}>
          <Text as="h2" variant="subheader-2">
            История
          </Text>
        </div>
        <TaskHistory taskId={task.id} />
      </ContentCard>
    </div>
  );
}
