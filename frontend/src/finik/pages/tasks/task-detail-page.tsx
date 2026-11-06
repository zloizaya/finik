'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Label, Text } from '@gravity-ui/uikit';
import { ArrowLeft } from '@gravity-ui/icons';
import { ContentCard, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import { formatDateRu } from '../../shared/lib/date';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { currentTaskId, navigate } from '../../app/router';
import { AuditHistoryTab } from '../../features/audit/ui/audit-history-tab';
import { TASK_PRIORITY_LABELS, TASK_STATUS_LABELS } from '../../entities/task';
import { useCompleteTaskMutation, useDeleteTaskMutation, useTaskQuery } from '../../features/tasks/api/tasks-api';

export function TaskDetailPage() {
  const id = currentTaskId();
  const query = useTaskQuery(id);
  const complete = useCompleteTaskMutation();
  const remove = useDeleteTaskMutation();

  if (id === null) return <ErrorState message="Некорректный идентификатор задачи" onRetry={() => navigate('tasks')} />;
  if (query.isLoading) return <SectionLoader />;
  if (query.isError || !query.data) return <ErrorState message={query.error?.message ?? 'Задача не найдена'} onRetry={() => void query.refetch()} />;
  const task = query.data;

  return (
    <div>
      <PageHeader
        title={task.title}
        subtitle={TASK_STATUS_LABELS[task.status]}
        actions={
          <div style={{ display: 'flex', gap: 8 }}>
            {task.status !== 'done' && (
              <Button view="action" onClick={() => complete.mutate(task.id, { onSuccess: () => notifySuccess('Задача завершена') })}>
                Завершить
              </Button>
            )}
            <Button view="outlined" onClick={() => remove.mutate(task.id, {
              onSuccess: () => { notifySuccess('Задача удалена'); navigate('tasks'); },
              onError: (error) => notifyError('Не удалось удалить задачу', error.message),
            })}>Удалить</Button>
            <Button view="flat" onClick={() => navigate('tasks')}><ArrowLeft width={16} height={16} aria-hidden /> К доске</Button>
          </div>
        }
      />
      <ContentCard ariaLabel="Задача">
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(220px, 1fr))', gap: 16 }}>
          <div><Text color="secondary" variant="caption-1">Статус</Text><div><Label size="xs" theme="info">{TASK_STATUS_LABELS[task.status]}</Label></div></div>
          <div><Text color="secondary" variant="caption-1">Приоритет</Text><div><Label size="xs" theme="warning">{TASK_PRIORITY_LABELS[task.priority]}</Label></div></div>
          <div><Text color="secondary" variant="caption-1">Срок</Text><div>{task.dueDate ? formatDateRu(task.dueDate) : '—'}</div></div>
          <div><Text color="secondary" variant="caption-1">Исполнитель</Text><div>{task.assigneeId ?? '—'}</div></div>
          <div><Text color="secondary" variant="caption-1">Проект</Text><div>{task.projectId ?? '—'}</div></div>
          <div><Text color="secondary" variant="caption-1">Контрагент</Text><div>{task.counterpartyId ?? '—'}</div></div>
        </div>
        {task.description ? <p>{task.description}</p> : null}
      </ContentCard>
      <ContentCard ariaLabel="История задачи"><AuditHistoryTab entityType="task" entityId={String(task.id)} /></ContentCard>
    </div>
  );
}
