'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { useState } from 'react';
import { Button, Dialog, Flex, Icon, TextInput } from '@gravity-ui/uikit';
import { Magnifier, Plus } from '@gravity-ui/icons';
import { ErrorState, SectionLoader } from '../../shared/ui';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { navigateToTask } from '../../app/router';
import { TASK_PRIORITY_LABELS, type TaskStatus } from '../../entities/task';
import {
  useCreateTaskMutation,
  useMoveTaskMutation,
  useTaskBoardQuery,
} from '../../features/tasks/api/tasks-api';
import { TaskColumn } from '../../features/tasks/ui/task-column';
import styles from './tasks-page.module.css';

const COLUMNS: TaskStatus[] = ['todo', 'in_progress', 'review', 'done', 'cancelled'];

export function TasksPage() {
  const [q, setQ] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const [draggingId, setDraggingId] = useState<number | null>(null);
  const [dragOverStatus, setDragOverStatus] = useState<TaskStatus | null>(null);
  const query = useTaskBoardQuery({ q });
  const move = useMoveTaskMutation();
  const create = useCreateTaskMutation();
  const board = query.data;

  const resetDrag = () => {
    setDraggingId(null);
    setDragOverStatus(null);
  };

  const handleDrop = (status: TaskStatus, id: number) => {
    resetDrag();
    if (!board) return;

    const sourceStatus = COLUMNS.find((column) =>
      (board.columns[column] ?? []).some((task) => task.id === id),
    );
    if (sourceStatus === status) return;

    move.mutate(
      { id, status },
      {
        onSuccess: () => notifySuccess('Задача перемещена'),
        onError: (error) => notifyError('Не удалось переместить задачу', error.message),
      },
    );
  };

  return (
    <div className={styles.page} data-qa="tasks-page">
      <header className={styles.header}>
        <div className={styles.headerRow}>
          <div className={styles.titleBlock}>
            <h1 className={styles.title}>Задачи</h1>
            <p className={styles.subtitle}>Канбан-доска</p>
          </div>
          <Flex className={styles.actions} alignItems="center" gap="3">
            <div className={styles.search} data-qa="tasks-search">
              <TextInput
                size="m"
                value={q}
                onUpdate={setQ}
                hasClear
                placeholder="Поиск по задачам"
                aria-label="Поиск по задачам"
                startContent={<Icon data={Magnifier} size={16} />}
                qa="task-search"
              />
            </div>
            <span className={styles.createAction} data-qa="tasks-create-button">
              <Button
                view="action"
                size="m"
                onClick={() => setCreateOpen(true)}
                qa="task-create"
                aria-label="Новая задача"
              >
                <Icon data={Plus} size={16} />
                <span className={styles.createText}>Новая задача</span>
              </Button>
            </span>
          </Flex>
        </div>
      </header>

      {query.isLoading ? (
        <div className={styles.state}>
          <SectionLoader />
        </div>
      ) : query.isError ? (
        <div className={styles.state}>
          <ErrorState
            message={query.error.message}
            onRetry={() => void query.refetch()}
          />
        </div>
      ) : (
        <div className={styles.board} data-qa="tasks-board">
          {COLUMNS.map((status) => (
            <TaskColumn
              key={status}
              status={status}
              tasks={board?.columns[status] ?? []}
              draggingId={draggingId}
              isDragOver={draggingId !== null && dragOverStatus === status}
              onDragStart={(id) => {
                setDraggingId(id);
                setDragOverStatus(null);
              }}
              onDragEnd={resetDrag}
              onDragOver={() => {
                if (dragOverStatus !== status) setDragOverStatus(status);
              }}
              onDrop={(id) => handleDrop(status, id)}
              onEmptyClick={() => setCreateOpen(true)}
            />
          ))}
        </div>
      )}

      <CreateTaskDialog
        open={createOpen}
        onClose={() => setCreateOpen(false)}
        onCreate={(payload) =>
          create.mutate(payload, {
            onSuccess: (task) => {
              notifySuccess('Задача создана');
              setCreateOpen(false);
              navigateToTask(task.id);
            },
            onError: (error) => notifyError('Не удалось создать задачу', error.message),
          })
        }
      />
    </div>
  );
}

function CreateTaskDialog({
  open,
  onClose,
  onCreate,
}: {
  open: boolean;
  onClose: () => void;
  onCreate: (payload: {
    title: string;
    description?: string | null;
    priority?: string;
    due_date?: string | null;
  }) => void;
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
          <TextInput
            label="Описание"
            value={description}
            onUpdate={setDescription}
            qa="task-description"
          />
          <label>
            Приоритет{' '}
            <select value={priority} onChange={(event) => setPriority(event.target.value)}>
              {Object.entries(TASK_PRIORITY_LABELS).map(([value, label]) => (
                <option key={value} value={value}>
                  {label}
                </option>
              ))}
            </select>
          </label>
          <TextInput
            label="Срок (ГГГГ-ММ-ДД)"
            value={dueDate}
            onUpdate={setDueDate}
            qa="task-due-date"
          />
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() =>
          onCreate({ title, description: description || null, priority, due_date: dueDate || null })
        }
        textButtonApply="Создать"
        textButtonCancel="Отмена"
      />
    </Dialog>
  );
}
