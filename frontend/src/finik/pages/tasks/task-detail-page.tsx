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

import { useMemo, useState, type ReactNode } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Avatar, Button, DropdownMenu, Flex, Icon, Label, Select, Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import {
  ArrowLeft,
  ArrowRotateLeft,
  Calendar,
  CircleCheck,
  CirclePlay,
  Clock,
  Comment,
  Copy,
  EllipsisVertical,
  ListCheck,
  Pencil,
  Plus,
  TrashBin,
} from '@gravity-ui/icons';
import { DatePicker } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { ConfirmDialog, ContentCard, ErrorState, SectionLoader } from '../../shared/ui';
import { formatDateRu, fromApiDate, toApiDate, today, UI_DATE_FORMAT } from '../../shared/lib/date';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { currentTaskId, navigate, navigateToTask } from '../../app/router';
import {
  TASK_PRIORITY_LABELS,
  TASK_STATUS_LABELS,
  taskAssigneesOf,
  taskTypeIdOf,
  type Task,
  type TaskPriority,
} from '../../entities/task';
import { useMeQuery } from '../../features/auth/api/auth-api';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { useProjectMembersQuery, useProjectNameMap } from '../../features/projects/api/projects-api';
import { ProjectSelect } from '../../features/projects/ui/project-select';
import {
  useCompleteTaskMutation,
  useCreateSubtaskMutation,
  useDeleteTaskMutation,
  useMoveTaskMutation,
  useReopenTaskMutation,
  useSubtasksQuery,
  useTaskQuery,
  useTaskStagesQuery,
  useTaskUserOptionsQuery,
  useTaskWorkspacesQuery,
  useUpdateTaskMutation,
} from '../../features/tasks/api/tasks-api';
import { canManageTask } from '../../shared/lib/permissions';
import { TaskAssignees, TaskManager, TaskObservers } from '../../features/tasks/ui/task-assignees';
import {
  TaskAssigneesSelect,
  TaskManagerSelect,
  type TaskAssigneeOption,
} from '../../features/tasks/ui/task-assignees-select';
import { TaskDescription } from '../../features/tasks/ui/task-description';
import { TaskChecklist } from '../../features/tasks/ui/task-checklist';
import { TaskComments } from '../../features/tasks/ui/task-comments';
import { TaskHistory } from '../../features/tasks/ui/task-history';
import { TaskStageBadge } from '../../features/tasks/ui/task-stage-badge';
import { TaskTypeBadge } from '../../features/tasks/ui/task-type-badge';
import { TaskTypeSelect } from '../../features/tasks/ui/task-type-select';
import styles from './task-detail-page.module.css';


const PRIORITY_THEME: Record<
  TaskPriority,
  'normal' | 'info' | 'warning' | 'danger'
> = {
  low: 'normal',
  normal: 'info',
  high: 'warning',
  urgent: 'danger',
};

const LINK_LABELS: Record<string, string> = {
  deal: 'Сделка',
  project: 'Проект',
  document: 'Документ',
  counterparty: 'Контрагент',
  contract: 'Договор',
  'legal-entity': 'Юрлицо',
};

type TaskWithLink = Task & { entityType?: string | null; entityId?: number | null };

function userDisplayName(user: {
  firstName: string | null;
  lastName: string | null;
  email: string;
}): string {
  const name = [user.lastName, user.firstName].filter(Boolean).join(' ').trim();
  return name || user.email;
}

function initials(name: string): string {
  const letters = name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join('');
  return letters || '?';
}

/** DATE_ATOM (`2026-11-11T13:13:51+00:00`) -> `11.11.2026 13:13`. */
function formatIsoDateTime(value: string): string {
  if (!value) return '—';
  const date = value.slice(0, 10);
  const time = value.length > 11 ? value.slice(11, 16) : '';
  return time ? `${formatDateRu(date)} ${time}` : formatDateRu(date);
}

function SidebarField({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className={styles.field}>
      <Text variant="caption-1" color="secondary">
        {label}
      </Text>
      <div className={styles.fieldValue}>{children}</div>
    </div>
  );
}

export function TaskDetailPage() {
  const id = currentTaskId();
  const projectEnabled = useModuleEnabled('project');
  const queryClient = useQueryClient();
  const query = useTaskQuery(id);
  const meQuery = useMeQuery(true);
  const userOptionsQuery = useTaskUserOptionsQuery(true);
  const projectMembersQuery = useProjectMembersQuery(query.data?.projectId ?? null);
  const projectNames = useProjectNameMap(
    query.data?.projectId ? [query.data.projectId] : [],
    projectEnabled,
  );
  const update = useUpdateTaskMutation();
  const move = useMoveTaskMutation();
  const complete = useCompleteTaskMutation();
  const reopen = useReopenTaskMutation();
  const remove = useDeleteTaskMutation();
  const subtasksQuery = useSubtasksQuery(id);
  const createSubtask = useCreateSubtaskMutation(id ?? 0);
  const workspacesQuery = useTaskWorkspacesQuery();
  const workspaces = workspacesQuery.data ?? [];
  const stagesQuery = useTaskStagesQuery(query.data?.workspaceId ?? null, {
    enabled: query.data?.workspaceId != null,
  });
  const stages = stagesQuery.data ?? [];

  const [titleEditing, setTitleEditing] = useState(false);
  const [titleDraft, setTitleDraft] = useState('');
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [subtaskOpen, setSubtaskOpen] = useState(false);
  const [subtaskTitle, setSubtaskTitle] = useState('');
  const [subtaskPriority, setSubtaskPriority] = useState<TaskPriority>('normal');
  const [subtaskTypeId, setSubtaskTypeId] = useState<number | null>(null);
  const [subtaskDue, setSubtaskDue] = useState<DateTime | null>(null);

  const task = query.data;
  const link = task as TaskWithLink | undefined;

  const userNameById = useMemo(() => {
    const map = new Map<number, string>();
    const me = meQuery.data;
    if (me) map.set(Number(me.userId), userDisplayName(me));
    for (const user of userOptionsQuery.data ?? []) {
      if (user.name.trim() !== '') map.set(user.id, user.name);
    }
    return map;
  }, [meQuery.data, userOptionsQuery.data]);

  const userOptions = useMemo<TaskAssigneeOption[]>(
    () =>
      (userOptionsQuery.data ?? [])
        .filter((user) => user.name.trim() !== '')
        .map((user) => ({ value: user.id, label: user.name })),
    [userOptionsQuery.data],
  );

  const isProjectManager = useMemo(() => {
    const me = meQuery.data;
    const projectId = query.data?.projectId ?? null;
    if (!me || projectId === null) return false;
    const uid = Number(me.userId);
    return (projectMembersQuery.data ?? []).some(
      (member) => Number(member.userId) === uid && member.role === 'manager',
    );
  }, [meQuery.data, projectMembersQuery.data, query.data?.projectId]);

  const canEdit =
    task && meQuery.data
      ? canManageTask(
          meQuery.data,
          {
            authorId: task.authorId,
            assigneeId: task.assigneeId,
            managerId: task.managerId ?? null,
          },
          Number(meQuery.data.userId),
          isProjectManager,
        )
      : false;

  const openTitleEditor = () => {
    if (!canEdit) return;
    setTitleDraft(query.data?.title ?? '');
    setTitleEditing(true);
  };

  const projectName = task?.projectId ? (projectNames.get(task.projectId) ?? null) : null;
  const linkLabel = link?.entityType ? LINK_LABELS[link.entityType] ?? link.entityType : null;
  const groupLabel = projectName ?? (linkLabel ? `${linkLabel} #${link?.entityId ?? ''}` : 'Без проекта');
  const authorName =
    task?.authorId !== null && task?.authorId !== undefined
      ? userNameById.get(task.authorId) ?? `User #${task.authorId}`
      : 'Не назначен';

  if (id === null)
    return (
      <ErrorState
        message="Некорректный идентификатор задачи"
        onRetry={() => navigate('tasks')}
      />
    );
  if (query.isLoading) return <SectionLoader />;
  if (query.isError || !task)
    return (
      <ErrorState
        message={query.error?.message ?? 'Задача не найдена'}
        onRetry={() => void query.refetch()}
      />
    );

  const saveTitle = () => {
    if (!canEdit) return;
    const next = titleDraft.trim();
    if (next === '') return;
    update.mutate(
      { id: task.id, payload: { title: next } },
      {
        onSuccess: () => {
          setTitleEditing(false);
          notifySuccess('Название обновлено');
        },
        onError: (error) => notifyError('Не удалось обновить задачу', error.message),
      },
    );
  };

  const startTask = () => {
    const currentIndex = stages.findIndex((stage) => stage.id === task.stageId);
    const nextStage = stages[currentIndex + 1] ?? stages[0];
    if (!nextStage) return;
    move.mutate(
      { id: task.id, stageId: nextStage.id },
      {
        onSuccess: () => notifySuccess('Задача взята в работу'),
        onError: (error) => notifyError('Не удалось начать выполнение', error.message),
      },
    );
  };

  const completeTask = () => {
    const early = task.dueDate !== null && task.dueDate > today();
    complete.mutate(task.id, {
      onSuccess: (updated) => {
        // эндпоинт завершения не принимает фактическую дату.
        // Для досрочного завершения показываем сегодняшнюю дату в кеше задачи.
        if (early) {
          queryClient.setQueryData(['task', task.id], { ...updated, dueDate: today() });
        }
        notifySuccess('Задача завершена');
      },
      onError: (error) => notifyError('Не удалось завершить задачу', error.message),
    });
  };

  const reopenTask = () => {
    reopen.mutate(task.id, {
      onSuccess: () => notifySuccess('Задача возвращена в работу'),
      onError: (error) => notifyError('Не удалось переоткрыть задачу', error.message),
    });
  };

  const openSubtaskDialog = () => {
    if (!canEdit) return;
    setSubtaskTitle('');
    setSubtaskPriority('normal');
    setSubtaskTypeId(null);
    setSubtaskDue(null);
    setSubtaskOpen(true);
  };

  const submitSubtask = () => {
    const title = subtaskTitle.trim();
    if (title === '') return;
    createSubtask.mutate(
      {
        title,
        priority: subtaskPriority,
        due_date: subtaskDue ? toApiDate(subtaskDue) : null,
        typeId: subtaskTypeId,
      },
      {
        onSuccess: () => {
          setSubtaskOpen(false);
          notifySuccess('Подзадача создана');
        },
        onError: (error) => notifyError('Не удалось создать подзадачу', error.message),
      },
    );
  };

  const copyLink = () => {
    void navigator.clipboard.writeText(window.location.href);
    notifySuccess('Ссылка скопирована');
  };

  const moreItems: DropdownMenuItem[] = [
    ...(canEdit
      ? [
          {
            text: 'Изменить',
            iconStart: <Pencil width={16} height={16} />,
            action: openTitleEditor,
          },
        ]
      : []),
    {
      text: 'Копировать ссылку',
      iconStart: <Copy width={16} height={16} />,
      action: copyLink,
    },
  ];

  const addItems: DropdownMenuItem[] = [
    {
      text: 'Добавить подзадачу',
      iconStart: <ListCheck width={16} height={16} />,
      action: openSubtaskDialog,
    },
    {
      text: 'Добавить из шаблона',
      iconStart: <Copy width={16} height={16} />,
      disabled: true,
      action: () => undefined,
    },
    {
      text: 'Добавить связанную задачу',
      iconStart: <Plus width={16} height={16} />,
      disabled: true,
      action: () => undefined,
    },
  ];

  const taskWorkspace = workspaces.find((workspace) => workspace.id === task.workspaceId) ?? null;
  const taskDone =
    task.status === 'done' ||
    (taskWorkspace?.doneStageId != null && task.stageId === taskWorkspace.doneStageId);
  const taskCancelled =
    task.status === 'cancelled' ||
    (taskWorkspace?.cancelledStageId != null && task.stageId === taskWorkspace.cancelledStageId);
  const isFirstStage = stages.length > 0 && task.stageId === stages[0].id;

  return (
    <div className={styles.page} data-qa="task-detail">
      <nav className={styles.breadcrumbs} aria-label="Хлебные крошки">
        <button type="button" className={styles.crumbLink} onClick={() => navigate('tasks')}>
          Задачи
        </button>
        <span className={styles.crumbSeparator}>/</span>
        <span className={styles.crumbCurrent}>{task.title}</span>
      </nav>

      <header className={styles.header}>
        <div className={styles.titleBlock}>
          {titleEditing ? (
            <Flex gap="2" alignItems="center">
              <TextInput
                size="l"
                value={titleDraft}
                onUpdate={setTitleDraft}
                qa="task-title-input"
              />
              <Button
                view="action"
                onClick={saveTitle}
                loading={update.isPending}
                qa="task-title-save"
              >
                Сохранить
              </Button>
              <Button
                view="flat"
                onClick={() => {
                  setTitleDraft(task.title);
                  setTitleEditing(false);
                }}
              >
                Отмена
              </Button>
            </Flex>
          ) : (
            <h1 className={styles.title}>{task.title}</h1>
          )}
          <Flex gap="2" wrap alignItems="center" className={styles.meta}>
            <TaskStageBadge
              stage={task.stage}
              fallback={TASK_STATUS_LABELS[task.status]}
              qa="task-status-badge"
            />
            <Label size="m" theme={PRIORITY_THEME[task.priority]}>
              {TASK_PRIORITY_LABELS[task.priority]}
            </Label>
            {task.taskType ? (
              <TaskTypeBadge type={task.taskType} qa="task-type-badge" />
            ) : null}
            <Text variant="body-1" color="secondary">
              {groupLabel}
            </Text>
          </Flex>
        </div>

        <div className={styles.actions}>
          {canEdit ? (
            <DropdownMenu
              items={addItems}
              renderSwitcher={(props) => (
                <Button {...props} view="action" size="m" qa="task-add">
                  <Plus width={16} height={16} />
                  Добавить
                </Button>
              )}
            />
          ) : null}

          {canEdit && !taskDone && !taskCancelled && isFirstStage && stages.length > 1 ? (
            <Button view="outlined" size="m" onClick={startTask} loading={move.isPending} qa="task-start">
              <CirclePlay width={16} height={16} />
              Начать выполнение
            </Button>
          ) : null}
          {canEdit && !taskDone && !taskCancelled ? (
            <Button
              view="action"
              size="m"
              className={styles.buttonSuccess}
              onClick={completeTask}
              loading={complete.isPending}
              qa="task-complete"
            >
              <CircleCheck width={16} height={16} />
              Завершить
            </Button>
          ) : null}
          {canEdit && taskDone ? (
            <Button view="outlined" size="m" onClick={reopenTask} loading={reopen.isPending} qa="task-reopen">
              <ArrowRotateLeft width={16} height={16} />
              Переоткрыть
            </Button>
          ) : null}

          {canEdit ? (
            <Button
              view="outlined-danger"
              size="m"
              onClick={() => setDeleteOpen(true)}
              qa="task-delete"
            >
              <TrashBin width={16} height={16} />
              Удалить
            </Button>
          ) : null}

          <span data-qa="task-more-actions">
            <DropdownMenu
              icon={<EllipsisVertical width={16} height={16} />}
              size="m"
              items={moreItems}
            />
          </span>

          <Button view="flat" size="m" onClick={() => navigate('tasks')} qa="task-back">
            <ArrowLeft width={16} height={16} />
            К доске
          </Button>
        </div>
      </header>

      <div className={styles.layout}>
        <main className={styles.main}>
          <TaskDescription
            description={task.description}
            saving={update.isPending}
            readOnly={!canEdit}
            onSave={(value) =>
              update.mutate(
                { id: task.id, payload: { description: value } },
                {
                  onSuccess: () => notifySuccess('Описание сохранено'),
                  onError: (error) => notifyError('Не удалось сохранить описание', error.message),
                },
              )
            }
          />

          <TaskChecklist key={`checklist-${task.id}`} taskId={task.id} readOnly={!canEdit} />

          <ContentCard ariaLabel="Подзадачи" className={styles.sectionCard}>
            <Flex alignItems="center" justifyContent="space-between" gap="2">
              <Text as="h2" variant="subheader-2">
                Подзадачи
              </Text>
              {canEdit ? (
                <Button view="outlined" size="s" onClick={openSubtaskDialog} qa="task-subtask-add">
                  <Plus width={14} height={14} />
                  Добавить подзадачу
                </Button>
              ) : null}
            </Flex>

            {subtasksQuery.isLoading ? (
              <Text variant="body-1" color="secondary">
                Загрузка подзадач…
              </Text>
            ) : subtasksQuery.isError ? (
              <Text variant="body-1" color="danger">
                Не удалось загрузить подзадачи
              </Text>
            ) : (subtasksQuery.data ?? []).length === 0 ? (
              <div className={styles.emptyBlock}>
                <Icon data={ListCheck} size={24} />
                <Text variant="body-1">Подзадач нет</Text>
                <Text variant="caption-1" color="secondary">
                  Создайте подзадачу — она будет привязана к текущей задаче.
                </Text>
              </div>
            ) : (
              <div className={styles.subtaskList} data-qa="task-subtasks">
                {(subtasksQuery.data ?? []).map((subtask) => {
                  return (
                    <button
                      key={subtask.id}
                      type="button"
                      className={styles.subtaskRow}
                      onClick={() => navigateToTask(subtask.id)}
                      data-qa={`task-subtask-${subtask.id}`}
                    >
                      <span className={styles.subtaskTitle}>{subtask.title}</span>
                      <TaskStageBadge
                        stage={subtask.stage}
                        fallback={TASK_STATUS_LABELS[subtask.status]}
                      />
                      {subtask.taskType ? (
                        <TaskTypeBadge type={subtask.taskType} qa={`task-subtask-type-${subtask.id}`} />
                      ) : null}
                      <span className={styles.subtaskMeta}>
                        <Icon data={Calendar} size={14} />
                        {subtask.dueDate ? formatDateRu(subtask.dueDate) : 'Без срока'}
                      </span>
                      <span className={styles.subtaskAssignee}>
                        <TaskAssignees
                          task={subtask}
                          assigneeNames={userNameById}
                          mode="names"
                        />
                      </span>
                    </button>
                  );
                })}
              </div>
            )}
            {/* Подзадачи связаны через entity_type=task/entity_id, отдельного parent_id в API нет. */}
          </ContentCard>

          <ContentCard ariaLabel="История задачи" className={styles.sectionCard}>
            <Flex alignItems="center" gap="2" className={styles.cardHeader}>
              <Icon data={Clock} size={16} />
              <Text as="h2" variant="subheader-2">
                История
              </Text>
            </Flex>
            <TaskHistory taskId={task.id} />
          </ContentCard>

          <ContentCard ariaLabel="Комментарии" className={styles.sectionCard}>
            <Flex alignItems="center" gap="2" className={styles.cardHeader}>
              <Icon data={Comment} size={16} />
              <Text as="h2" variant="subheader-2">
                Комментарии
              </Text>
            </Flex>
            <TaskComments
              key={`comments-${task.id}`}
              taskId={task.id}
              authorName={meQuery.data ? userDisplayName(meQuery.data) : 'Вы'}
            />
          </ContentCard>
        </main>

        <aside className={styles.sidebar} data-qa="task-sidebar">
          <ContentCard ariaLabel="Свойства задачи" className={styles.sidebarCard}>
            <Text as="h2" variant="subheader-2">
              Свойства
            </Text>

            <Text variant="caption-2" color="secondary" className={styles.groupTitle}>
              Основные
            </Text>

            <SidebarField label="Стадия">
              <Select
                width="max"
                value={task.stageId ? [String(task.stageId)] : []}
                onUpdate={(values) => {
                  const next = values[0] ? Number(values[0]) : null;
                  if (next === null || next === task.stageId) return;
                  update.mutate(
                    { id: task.id, payload: { stageId: next } },
                    {
                      onSuccess: () => notifySuccess('Стадия обновлена'),
                      onError: (error) =>
                        notifyError('Не удалось обновить стадию', error.message),
                    },
                  );
                }}
                placeholder={task.stage?.name ?? 'Стадия'}
                disabled={!canEdit || stagesQuery.isLoading || stages.length === 0}
                qa="task-stage-select"
              >
                {stages.map((stage) => (
                  <Select.Option key={stage.id} value={String(stage.id)}>
                    {stage.name}
                  </Select.Option>
                ))}
              </Select>
            </SidebarField>

            <SidebarField label="Приоритет">
              <Select
                width="max"
                value={[task.priority]}
                onUpdate={(values) => {
                  const next = values[0] as TaskPriority | undefined;
                  if (!next || next === task.priority) return;
                  update.mutate(
                    { id: task.id, payload: { priority: next } },
                    {
                      onSuccess: () => notifySuccess('Приоритет обновлён'),
                      onError: (error) => notifyError('Не удалось обновить приоритет', error.message),
                    },
                  );
                }}
                disabled={!canEdit}
                qa="task-priority-select"
              >
                {(Object.keys(TASK_PRIORITY_LABELS) as TaskPriority[]).map((value) => (
                  <Select.Option key={value} value={value}>
                    {TASK_PRIORITY_LABELS[value]}
                  </Select.Option>
                ))}
              </Select>
            </SidebarField>

            <SidebarField label="Тип задачи">
              <TaskTypeSelect
                value={taskTypeIdOf(task)}
                current={task.taskType ?? null}
                onChange={(typeId) => {
                  if (typeId === taskTypeIdOf(task)) return;
                  update.mutate(
                    { id: task.id, payload: { typeId } },
                    {
                      onSuccess: () => notifySuccess('Тип задачи обновлён'),
                      onError: (error) =>
                        notifyError('Не удалось обновить тип задачи', error.message),
                    },
                  );
                }}
                disabled={!canEdit}
                qa="task-type-select"
              />
            </SidebarField>

            <SidebarField label="Пространство">
              <Select
                width="max"
                value={task.workspaceId ? [String(task.workspaceId)] : []}
                onUpdate={(values) => {
                  const next = values[0] ? Number(values[0]) : null;
                  if (next === null || next === task.workspaceId) return;
                  update.mutate(
                    { id: task.id, payload: { workspaceId: next } },
                    {
                      onSuccess: () => notifySuccess('Пространство обновлено'),
                      onError: (error) =>
                        notifyError('Не удалось обновить пространство', error.message),
                    },
                  );
                }}
                placeholder={task.workspaceName ?? 'Пространство'}
                disabled={!canEdit || workspacesQuery.isLoading}
                qa="task-workspace-select"
              >
                {workspaces.map((workspace) => (
                  <Select.Option key={workspace.id} value={String(workspace.id)}>
                    {workspace.name}
                  </Select.Option>
                ))}
              </Select>
            </SidebarField>

            <SidebarField label="Срок">
              <DatePicker
                value={task.dueDate ? fromApiDate(task.dueDate) : null}
                onUpdate={(value) =>
                  update.mutate(
                    { id: task.id, payload: { due_date: value ? toApiDate(value) : null } },
                    {
                      onSuccess: () => notifySuccess('Срок обновлён'),
                      onError: (error) => notifyError('Не удалось обновить срок', error.message),
                    },
                  )
                }
                format={UI_DATE_FORMAT}
                placeholder="Без срока"
                disabled={!canEdit}
                hasClear
              />
            </SidebarField>

            <SidebarField label="Исполнитель">
              {canEdit ? (
                <TaskAssigneesSelect
                  value={taskAssigneesOf(task, userNameById).map((assignee) => assignee.id)}
                  onChange={(assigneeIds) =>
                    update.mutate(
                      { id: task.id, payload: { assigneeIds } },
                      {
                        onSuccess: () => notifySuccess('Исполнители обновлены'),
                        onError: (error) =>
                          notifyError('Не удалось обновить исполнителей', error.message),
                      },
                    )
                  }
                  options={userOptions}
                  disabled={!canEdit}
                  qa="task-assignee-select"
                />
              ) : (
                <TaskAssignees task={task} assigneeNames={userNameById} mode="names" />
              )}
            </SidebarField>

            <SidebarField label="Руководитель">
              {canEdit ? (
                <TaskManagerSelect
                  value={task.managerId ?? null}
                  onChange={(managerId) =>
                    update.mutate(
                      { id: task.id, payload: { managerId } },
                      {
                        onSuccess: () => notifySuccess('Руководитель обновлён'),
                        onError: (error) =>
                          notifyError('Не удалось обновить руководителя', error.message),
                      },
                    )
                  }
                  options={userOptions}
                  disabled={!canEdit}
                  qa="task-manager-select"
                />
              ) : (
                <TaskManager
                  task={task}
                  userNames={userNameById}
                  mode="names"
                  emptyLabel="Не назначен"
                />
              )}
            </SidebarField>

            <SidebarField label="Наблюдатели">
              {canEdit ? (
                <TaskAssigneesSelect
                  value={(task.observers ?? []).map((observer) => observer.id)}
                  onChange={(observerIds) =>
                    update.mutate(
                      { id: task.id, payload: { observerIds } },
                      {
                        onSuccess: () => notifySuccess('Наблюдатели обновлены'),
                        onError: (error) =>
                          notifyError('Не удалось обновить наблюдателей', error.message),
                      },
                    )
                  }
                  options={userOptions}
                  placeholder="Нет наблюдателей"
                  disabled={!canEdit}
                  qa="task-observers-select"
                />
              ) : (
                <TaskObservers
                  task={task}
                  userNames={userNameById}
                  mode="names"
                  emptyLabel="Нет наблюдателей"
                />
              )}
            </SidebarField>

            {projectEnabled ? (
              <SidebarField label="Проект">
                <ProjectSelect
                  value={task.projectId ?? null}
                  onChange={(value) => {
                    update.mutate(
                      { id: task.id, payload: { project_id: value } },
                      {
                        onSuccess: () => notifySuccess('Проект обновлён'),
                        onError: (error) =>
                          notifyError('Не удалось обновить проект', error.message),
                      },
                    );
                  }}
                  placeholder="Без проекта"
                  disabled={!canEdit}
                  qa="task-project-select"
                />
              </SidebarField>
            ) : null}

            <Text variant="caption-2" color="secondary" className={styles.groupTitle}>
              Дополнительно
            </Text>

            <SidebarField label="Постановщик">
              <Flex alignItems="center" gap="2">
                {authorName !== 'Не назначен' ? (
                  <Avatar size="xs" text={initials(authorName)} />
                ) : null}
                <Text variant="body-1" color={authorName === 'Не назначен' ? 'secondary' : undefined}>
                  {authorName}
                </Text>
              </Flex>
            </SidebarField>

            <SidebarField label="Создана">
              <Text variant="caption-2" color="secondary">
                {formatIsoDateTime(task.createdAt)}
              </Text>
            </SidebarField>

            {task.completedAt ? (
              <SidebarField label="Завершена">
                <Text variant="caption-2" color="secondary">
                  {formatIsoDateTime(task.completedAt)}
                </Text>
              </SidebarField>
            ) : null}

            {canEdit ? (
              <Button view="outlined" width="max" onClick={openTitleEditor} qa="task-edit">
                <Pencil width={16} height={16} />
                Редактировать
              </Button>
            ) : null}

            <div className={styles.sidebarActions}>
              <Text variant="subheader-3">Действия</Text>
              <Button view="outlined" width="max" onClick={copyLink} qa="task-copy-link">
                <Copy width={16} height={16} />
                Копировать ссылку
              </Button>
            </div>
          </ContentCard>
        </aside>
      </div>

      <Dialog
        open={subtaskOpen}
        onClose={() => setSubtaskOpen(false)}
        size="m"
        aria-label="Новая подзадача"
        qa="task-subtask-dialog"
      >
        <Dialog.Header caption="Новая подзадача" />
        <Dialog.Body>
          <div className={styles.dialogForm}>
            <TextInput
              label="Название"
              size="l"
              value={subtaskTitle}
              onUpdate={setSubtaskTitle}
              qa="task-subtask-title"
            />
            <div className={styles.field}>
              <Text variant="caption-1" color="secondary">
                Приоритет
              </Text>
              <Select
                width="max"
                value={[subtaskPriority]}
                onUpdate={(values) => setSubtaskPriority((values[0] as TaskPriority) ?? 'normal')}
                qa="task-subtask-priority"
              >
                {(Object.keys(TASK_PRIORITY_LABELS) as TaskPriority[]).map((value) => (
                  <Select.Option key={value} value={value}>
                    {TASK_PRIORITY_LABELS[value]}
                  </Select.Option>
                ))}
              </Select>
            </div>
            <div className={styles.field}>
              <Text variant="caption-1" color="secondary">
                Тип задачи
              </Text>
              <TaskTypeSelect
                value={subtaskTypeId}
                onChange={setSubtaskTypeId}
                emptyLabel="Без типа"
                width="max"
                qa="task-subtask-type"
              />
            </div>
            <div className={styles.field}>
              <Text variant="caption-1" color="secondary">
                Срок
              </Text>
              <DatePicker
                value={subtaskDue}
                onUpdate={setSubtaskDue}
                format={UI_DATE_FORMAT}
                placeholder="Без срока"
                hasClear
              />
            </div>
            <Text variant="caption-1" color="secondary">
              Подзадача будет привязана к этой задаче.
            </Text>
          </div>
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonCancel={() => setSubtaskOpen(false)}
          onClickButtonApply={submitSubtask}
          textButtonApply="Создать"
          textButtonCancel="Отмена"
        />
      </Dialog>

      <ConfirmDialog
        open={deleteOpen}
        title="Удалить задачу?"
        message={`Задача «${task.title}» будет удалена.`}
        confirmLabel="Удалить"
        danger
        loading={remove.isPending}
        onConfirm={() =>
          remove.mutate(task.id, {
            onSuccess: () => {
              notifySuccess('Задача удалена');
              navigate('tasks');
            },
            onError: (error) => notifyError('Не удалось удалить задачу', error.message),
          })
        }
        onClose={() => setDeleteOpen(false)}
      />
    </div>
  );
}
