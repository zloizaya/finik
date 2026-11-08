'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Dialog, Label, Text, TextInput } from '@gravity-ui/uikit';
import { Plus } from '@gravity-ui/icons';
import { ContentCard, EmptyState, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import { formatDateRu, today } from '../../shared/lib/date';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { navigateToTask } from '../../app/router';
import { TASK_PRIORITY_LABELS, TASK_STATUS_LABELS, type Task, type TaskStatus } from '../../entities/task';
import { useCreateTaskMutation, useMoveTaskMutation, useTaskBoardQuery } from '../../features/tasks/api/tasks-api';

const COLUMNS: TaskStatus[] = ['todo', 'in_progress', 'review', 'done', 'cancelled'];

export function TasksPage() {
  const [q, setQ] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const query = useTaskBoardQuery({ q });
  const move = useMoveTaskMutation();
  const create = useCreateTaskMutation();

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;

  const board = query.data;

  return (
    <div>
      <PageHeader
        title="Задачи"
        subtitle="Канбан-доска"
        actions={
          <>
            <Button view="action" onClick={() => setCreateOpen(true)} qa="task-create">
              <Plus width={16} height={16} aria-hidden /> Новая задача
            </Button>
            <TextInput label="Поиск" value={q} onUpdate={setQ} hasClear qa="task-search" />
          </>
        }
      />
      {!board || board.total === 0 ? (
        <EmptyState title="Задач пока нет" description="Создайте первую задачу" />
      ) : (
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(5, minmax(200px, 1fr))', gap: 12, alignItems: 'start' }}>
          {COLUMNS.map((status) => (
            <ContentCard key={status} ariaLabel={TASK_STATUS_LABELS[status]}>
              <Text variant="subheader-2">{TASK_STATUS_LABELS[status]} ({board.columns[status]?.length ?? 0})</Text>
              <div
                style={{ display: 'grid', gap: 8, minHeight: 80, marginTop: 8 }}
                onDragOver={(event) => event.preventDefault()}
                onDrop={(event) => {
                  event.preventDefault();
                  const id = Number(event.dataTransfer.getData('text/task-id'));
                  if (!id) return;
                  move.mutate({ id, status }, {
                    onSuccess: () => notifySuccess('Задача перемещена'),
                    onError: (error) => notifyError('Не удалось переместить задачу', error.message),
                  });
                }}
              >
                {(board.columns[status] ?? []).map((task) => <TaskCard key={task.id} task={task} />)}
              </div>
            </ContentCard>
          ))}
        </div>
      )}
      <CreateTaskDialog open={createOpen} onClose={() => setCreateOpen(false)} onCreate={(payload) => create.mutate(payload, {
        onSuccess: (task) => { notifySuccess('Задача создана'); setCreateOpen(false); navigateToTask(task.id); },
        onError: (error) => notifyError('Не удалось создать задачу', error.message),
      })} />
    </div>
  );
}

function TaskCard({ task }: { task: Task }) {
  const overdue = task.dueDate !== null && task.dueDate < today() && task.status !== 'done' && task.status !== 'cancelled';

  return (
    <div
      draggable
      onDragStart={(event) => event.dataTransfer.setData('text/task-id', String(task.id))}
      onClick={() => navigateToTask(task.id)}
      style={{ border: '1px solid var(--g-color-line-generic)', borderRadius: 8, padding: 8, cursor: 'grab', background: 'var(--g-color-base-background)' }}
    >
      <Text>{task.title}</Text>
      <div style={{ display: 'flex', gap: 4, flexWrap: 'wrap', marginTop: 6 }}>
        <Label size="xs" theme={task.priority === 'urgent' ? 'danger' : task.priority === 'high' ? 'warning' : 'info'}>
          {TASK_PRIORITY_LABELS[task.priority]}
        </Label>
        {task.dueDate && <Label size="xs" theme={overdue ? 'danger' : 'normal'}>{formatDateRu(task.dueDate)}</Label>}
      </div>
    </div>
  );
}

function CreateTaskDialog({ open, onClose, onCreate }: {
  open: boolean;
  onClose: () => void;
  onCreate: (payload: { title: string; description?: string | null; priority?: string; due_date?: string | null }) => void;
}) {
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [priority, setPriority] = useState('normal');
  const [dueDate, setDueDate] = useState('');

  return (
    <Dialog open={open} onClose={onClose} size="m" aria-label="Новая задача">
      <Dialog.Header caption="Новая задача" />
      <Dialog.Body>
        <div style={{ display: 'grid', gap: 12 }}>
          <TextInput label="Название" value={title} onUpdate={setTitle} qa="task-title" />
          <TextInput label="Описание" value={description} onUpdate={setDescription} qa="task-description" />
          <label>
            Приоритет{' '}
            <select value={priority} onChange={(event) => setPriority(event.target.value)}>
              {Object.entries(TASK_PRIORITY_LABELS).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
            </select>
          </label>
          <TextInput label="Срок (ГГГГ-ММ-ДД)" value={dueDate} onUpdate={setDueDate} qa="task-due-date" />
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => onCreate({ title, description: description || null, priority, due_date: dueDate || null })}
        textButtonApply="Создать"
        textButtonCancel="Отмена"
      />
    </Dialog>
  );
}
