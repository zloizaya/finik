'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useState } from 'react';
import { Button, DropdownMenu, Flex, Icon, Label, SegmentedRadioGroup, Select, Skeleton, Table, Text, TextArea, TextInput, Tooltip } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import {
  ArrowDown,
  ArrowRotateLeft,
  ArrowUp,
  ChevronDown,
  ChevronUp,
  EllipsisVertical,
  Lock,
  Magnifier,
  Plus,
  TrashBin,
} from '@gravity-ui/icons';
import { hashSearchParams, navigateToTask } from '../../../app/router';
import {
  TASK_DUE_LABELS,
  TASK_PRIORITY_LABELS,
  TASK_PRIORITIES,
  TASK_SORT_LABELS,
  TASK_STATUSES,
  TASK_STATUS_LABELS,
  taskAssigneesOf,
  type ProjectTaskSortKey,
  type Task,
  type TaskDueFilter,
  type TaskPriority,
  type TaskStatus,
} from '../../../entities/task';
import type { ProjectMember } from '../../../entities/project';
import { useMeQuery } from '../../auth/api/auth-api';
import { ConfirmDialog, DataPagination, EmptyState, ErrorState } from '../../../shared/ui';
import { usePageState } from '../../../shared/lib/use-pagination';
import { isInteractiveRowClick } from '../../../shared/lib/table';
import { formatDateRu, toApiDate, today, UI_DATE_FORMAT } from '../../../shared/lib/date';
import { canManageTask, canViewAllTasks } from '../../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useProjectMembersQuery } from '../api/projects-api';
import {
  useCompleteTaskMutation,
  useCreateTaskMutation,
  useDeleteTaskMutation,
  useMoveTaskMutation,
  useProjectTasksQuery,
  useReopenTaskMutation,
  useUpdateTaskMutation,
} from '../../tasks/api/tasks-api';
import { TaskAssignees, TaskManager, TaskObservers, formatTaskPersonName } from '../../tasks/ui/task-assignees';
import { TaskAssigneesSelect, TaskManagerSelect } from '../../tasks/ui/task-assignees-select';
import { TaskStageBadge } from '../../tasks/ui/task-stage-badge';
import { TaskTypeBadge } from '../../tasks/ui/task-type-badge';
import { TaskTypeSelect } from '../../tasks/ui/task-type-select';
import {
  DEFAULT_PROJECT_TASK_VIEW,
  PROJECT_TASK_ALL,
  readProjectTaskViewState,
  writeProjectTaskViewState,
  type ProjectTaskScope,
  type ProjectTaskViewState,
} from '../../tasks/lib/project-task-view';
import styles from './project-tasks-tab.module.css';

const PRIORITY_THEME: Record<TaskPriority, 'normal' | 'info' | 'warning' | 'danger'> = {
  low: 'normal',
  normal: 'info',
  high: 'warning',
  urgent: 'danger',
};

const READ_ONLY_HINT =
  'Только просмотр: изменять задачу может её автор, исполнитель, руководитель задачи, руководитель проекта или администратор.';

const SCOPE_OPTIONS = [
  { value: 'mine', content: 'Мои задачи' },
  { value: 'all', content: 'Все задачи' },
] as const;

interface ProjectTasksTabProps {
  projectId: number;
  projectName?: string;
  onOpenTask?: (id: number) => void;
}

function userName(user: {
  firstName: string | null;
  lastName: string | null;
  middleName?: string | null;
  email: string;
}): string {
  const name = [user.lastName, user.firstName, user.middleName]
    .filter((part): part is string => typeof part === 'string' && part.trim() !== '')
    .join(' ')
    .trim();

  return name === '' ? user.email : name;
}

function memberName(member: ProjectMember): string {
  const name = [member.lastName, member.firstName, member.middleName]
    .filter((part): part is string => typeof part === 'string' && part.trim() !== '')
    .join(' ')
    .trim();

  return name === '' ? member.email ?? `Пользователь #${member.userId}` : name;
}

function isOverdue(task: Task): boolean {
  if (task.dueDate === null || task.status === 'done' || task.status === 'cancelled') {
    return false;
  }

  return task.dueDate < today();
}

function numericUserId(value: string | null | undefined): number | null {
  if (value === null || value === undefined || !/^\d+$/.test(value)) return null;
  const id = Number(value);

  return Number.isInteger(id) && id > 0 ? id : null;
}

function defaultScopeFor(viewAll: boolean, scope: ProjectTaskScope | null): ProjectTaskScope {
  if (!viewAll) return 'mine';

  return scope ?? 'all';
}

function initialProjectTaskView(): ProjectTaskViewState {
  if (typeof window === 'undefined') return DEFAULT_PROJECT_TASK_VIEW;

  return readProjectTaskViewState(hashSearchParams(window.location.hash));
}

/**
 * Вкладка «Задачи» карточки проекта: серверные фильтры, сортировка,
 * пагинация, «Мои/Все задачи» и действия с учётом RBAC.
 */
export function ProjectTasksTab({ projectId, projectName, onOpenTask }: ProjectTasksTabProps) {
  const meQuery = useMeQuery(true);
  const me = meQuery.data ?? null;
  const userId = numericUserId(me?.userId);
  const viewAll = canViewAllTasks(me);

  const [view, setView] = useState<ProjectTaskViewState>(initialProjectTaskView);
  const [searchInput, setSearchInput] = useState(view.search);

  const [createOpen, setCreateOpen] = useState(false);
  const [assigning, setAssigning] = useState<Task | null>(null);
  const [deleting, setDeleting] = useState<Task | null>(null);
  const [assignValue, setAssignValue] = useState<number[]>([]);

  const paging = usePageState(20);
  const resetPaging = paging.reset;
  const scope = defaultScopeFor(viewAll, view.scope);

  const membersQuery = useProjectMembersQuery(meQuery.isLoading ? null : projectId);
  const isProjectManager = useMemo(
    () =>
      userId !== null &&
      (membersQuery.data ?? []).some(
        (member) => numericUserId(member.userId) === userId && member.role === 'manager',
      ),
    [membersQuery.data, userId],
  );
  const tasksQuery = useProjectTasksQuery(
    {
      projectId,
      status: view.status,
      priority: view.priority,
      assigneeId: view.assigneeId,
      due: view.due,
      q: view.search,
      scope,
      sort: view.sort,
      direction: view.direction,
    },
    paging.params,
    !meQuery.isLoading,
  );

  const createTask = useCreateTaskMutation();
  const updateTask = useUpdateTaskMutation();
  const moveTask = useMoveTaskMutation();
  const completeTask = useCompleteTaskMutation();
  const reopenTask = useReopenTaskMutation();
  const deleteTask = useDeleteTaskMutation();

  const updateView = (patch: Partial<ProjectTaskViewState>) => {
    const next = { ...view, ...patch };
    setView(next);
    writeProjectTaskViewState(next);
  };

  useEffect(() => {
    const onHashChange = () => {
      const next = readProjectTaskViewState(hashSearchParams(window.location.hash));
      setView(next);
      setSearchInput(next.search);
    };
    window.addEventListener('hashchange', onHashChange);

    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  useEffect(() => {
    const timer = window.setTimeout(() => {
      const nextSearch = searchInput.trim();
      setView((current) => {
        if (current.search === nextSearch) return current;
        const next = { ...current, search: nextSearch };
        writeProjectTaskViewState(next);

        return next;
      });
    }, 300);

    return () => window.clearTimeout(timer);
  }, [searchInput]);

  useEffect(() => {
    resetPaging();
  }, [
    view.status,
    view.priority,
    view.assigneeId,
    view.due,
    view.search,
    view.sort,
    view.direction,
    scope,
    resetPaging,
  ]);

  const userNames = useMemo(() => {
    const names = new Map<number, string>();
    if (me && userId !== null) names.set(userId, userName(me));
    for (const member of membersQuery.data ?? []) {
      const id = numericUserId(member.userId);
      if (id !== null) names.set(id, memberName(member));
    }
    for (const task of tasksQuery.data?.items ?? []) {
      if (task.assigneeId !== null) {
        names.set(task.assigneeId, task.assigneeName ?? names.get(task.assigneeId) ?? `Пользователь #${task.assigneeId}`);
      }
      if (task.managerId != null) {
        names.set(task.managerId, task.managerName ?? names.get(task.managerId) ?? `Пользователь #${task.managerId}`);
      }
      for (const observer of task.observers ?? []) {
        if (observer.id > 0) {
          names.set(observer.id, observer.name ?? names.get(observer.id) ?? `Пользователь #${observer.id}`);
        }
      }
      if (task.authorId !== null) {
        names.set(task.authorId, task.authorName ?? names.get(task.authorId) ?? `Пользователь #${task.authorId}`);
      }
    }
    if (view.assigneeId !== null && !names.has(view.assigneeId)) {
      names.set(view.assigneeId, `Пользователь #${view.assigneeId}`);
    }
    return names;
  }, [me, userId, membersQuery.data, tasksQuery.data, view.assigneeId]);

  const assigneeOptions = useMemo(
    () =>
      [...userNames.entries()]
        .sort((left, right) => left[1].localeCompare(right[1], 'ru'))
        .map(([id, name]) => ({ value: String(id), content: name })),
    [userNames],
  );

  const total = tasksQuery.data?.total ?? 0;
  const tasks = tasksQuery.data?.items ?? [];
  const hasFilters =
    view.status !== null ||
    view.priority !== null ||
    view.assigneeId !== null ||
    view.due !== null ||
    view.search !== '' ||
    searchInput.trim() !== '';

  const openTask = (id: number) => {
    if (onOpenTask) onOpenTask(id);
    else navigateToTask(id);
  };

  const openAssign = (task: Task) => {
    setAssigning(task);
    setAssignValue(taskAssigneesOf(task).map((assignee) => assignee.id));
  };

  const resetFilters = () => {
    setSearchInput('');
    updateView({ status: null, priority: null, assigneeId: null, due: null, search: '' });
  };

  const toggleSort = (sort: ProjectTaskSortKey) => {
    if (view.sort === sort) {
      updateView({ direction: view.direction === 'asc' ? 'desc' : 'asc' });

      return;
    }
    updateView({ sort, direction: sort === 'priority' ? 'desc' : 'asc' });
  };

  const changeScope = (next: ProjectTaskScope) => {
    if (!viewAll) return;
    updateView({ scope: next });
  };

  const complete = (task: Task) => {
    completeTask.mutate(task.id, {
      onSuccess: () => notifySuccess('Задача завершена', task.title),
      onError: (error) => notifyError('Не удалось завершить задачу', error.message),
    });
  };

  const changeStatus = (task: Task, status: TaskStatus) => {
    if (task.status === status) return;
    if (status === 'done') {
      complete(task);

      return;
    }
    if (task.status === 'done' && status === 'todo') {
      reopenTask.mutate(task.id, {
        onSuccess: () => notifySuccess('Задача возвращена в работу', task.title),
        onError: (error) => notifyError('Не удалось изменить статус', error.message),
      });

      return;
    }
    moveTask.mutate(
      { id: task.id, status },
      {
        onSuccess: () => notifySuccess('Статус обновлён', TASK_STATUS_LABELS[status]),
        onError: (error) => notifyError('Не удалось изменить статус', error.message),
      },
    );
  };

  const submitAssign = () => {
    if (assigning === null) return;
    updateTask.mutate(
      { id: assigning.id, payload: { assigneeIds: assignValue } },
      {
        onSuccess: () => {
          notifySuccess(
            assignValue.length === 0 ? 'Исполнители сняты' : 'Исполнители назначены',
            assigning.title,
          );
          setAssigning(null);
        },
        onError: (error) => notifyError('Не удалось назначить исполнителей', error.message),
      },
    );
  };

  const confirmDelete = () => {
    if (deleting === null) return;
    const target = deleting;
    deleteTask.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Задача удалена', target.title);
        setDeleting(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить задачу', error.message);
        setDeleting(null);
      },
    });
  };

  const sortButton = (label: string, sort: ProjectTaskSortKey) => {
    const active = view.sort === sort;

    return (
      <button
        type="button"
        className={active ? styles.sortButtonActive : styles.sortButton}
        onClick={() => toggleSort(sort)}
        aria-label={`Сортировать: ${label}`}
        aria-pressed={active}
      >
        {label}
        {active ? (
          <Icon
            data={view.direction === 'asc' ? ChevronUp : ChevronDown}
            size={14}
            aria-hidden
          />
        ) : null}
      </button>
    );
  };

  const rowMenu = (task: Task) => {
    const manageable = canManageTask(me, task, userId, isProjectManager);
    const items: DropdownMenuItem[] = [
      { text: 'Открыть', action: () => openTask(task.id) },
    ];

    if (manageable) {
      items.push(
        { text: 'Назначить', action: () => openAssign(task) },
        {
          text: 'Изменить статус',
          items: TASK_STATUSES.map((status) => ({
            text: TASK_STATUS_LABELS[status],
            disabled: status === task.status,
            action: () => changeStatus(task, status),
          })),
        },
        {
          text: 'Завершить',
          disabled: task.status === 'done' || task.status === 'cancelled',
          title:
            task.status === 'done'
              ? 'Задача уже завершена'
              : task.status === 'cancelled'
                ? 'Отменённую задачу нельзя завершить'
                : 'Завершить задачу',
          action: () => complete(task),
        },
        {
          text: 'Удалить',
          theme: 'danger',
          iconStart: <TrashBin width={16} height={16} aria-hidden />,
          action: () => setDeleting(task),
        },
      );
    }

    return (
      <Flex gap="2" justifyContent="flex-end" alignItems="center">
        {!manageable ? (
          <Tooltip content={READ_ONLY_HINT} openDelay={200}>
            <span
              className={styles.readOnly}
              tabIndex={0}
              role="note"
              aria-label={READ_ONLY_HINT}
            >
              <Icon data={Lock} size={14} aria-hidden />
            </span>
          </Tooltip>
        ) : null}
        <DropdownMenu
          aria-label={`Действия по задаче «${task.title}»`}
          items={items}
          renderSwitcher={(props) => (
            <Button {...props} view="flat" size="s" qa={`project-task-actions-${task.id}`}>
              <Icon data={EllipsisVertical} size={16} aria-hidden />
            </Button>
          )}
        />
      </Flex>
    );
  };

  const columns: TableColumnConfig<Task>[] = [
    {
      id: 'title',
      name: 'Задача и описание',
      width: '38%',
      template: (task) => (
        <span className={styles.titleCell}>
          <span className={styles.titleText}>{task.title}</span>
          {task.description ? (
            <span className={styles.description}>{task.description}</span>
          ) : (
            <span className={styles.descriptionMuted}>Без описания</span>
          )}
        </span>
      ),
    },
    {
      id: 'status',
      name: 'Стадия',
      width: 150,
      template: (task) => (
        <TaskStageBadge stage={task.stage} fallback={TASK_STATUS_LABELS[task.status]} />
      ),
    },
    {
      id: 'taskType',
      name: 'Тип',
      width: 150,
      template: (task) => (
        <TaskTypeBadge
          type={task.taskType}
          emptyLabel="—"
          qa={`project-task-type-${task.id}`}
        />
      ),
    },
    {
      id: 'priority',
      name: () => sortButton('Приоритет', 'priority'),
      width: 132,
      template: (task) => (
        <Label size="xs" theme={PRIORITY_THEME[task.priority]}>
          {TASK_PRIORITY_LABELS[task.priority]}
        </Label>
      ),
    },
    {
      id: 'assignee',
      name: 'Исполнитель',
      width: 190,
      template: (task) => (
        <TaskAssignees task={task} assigneeNames={userNames} emptyLabel="Не назначен" />
      ),
    },
    {
      id: 'manager',
      name: 'Руководитель',
      width: 170,
      template: (task) => (
        <TaskManager task={task} userNames={userNames} emptyLabel="Не назначен" />
      ),
    },
    {
      id: 'observers',
      name: 'Наблюдатели',
      width: 180,
      template: (task) => (
        <TaskObservers task={task} userNames={userNames} mode="names" emptyLabel="—" />
      ),
    },
    {
      id: 'dueDate',
      name: () => sortButton('Срок', 'dueDate'),
      width: 154,
      template: (task) =>
        task.dueDate === null ? (
          <Text color="secondary">—</Text>
        ) : (
          <span className={isOverdue(task) ? styles.dateOverdue : styles.date}>
            {formatDateRu(task.dueDate)}
          </span>
        ),
    },
    {
      id: 'actions',
      name: 'Действия',
      width: 104,
      align: 'end',
      template: rowMenu,
    },
  ];

  const sortMenuItems: DropdownMenuItem[] = (
    Object.keys(TASK_SORT_LABELS) as ProjectTaskSortKey[]
  ).map((sort) => ({
    text: TASK_SORT_LABELS[sort],
    active: view.sort === sort,
    iconEnd:
      view.sort === sort ? (
        <Icon data={view.direction === 'asc' ? ArrowUp : ArrowDown} size={14} aria-hidden />
      ) : undefined,
    action: () => updateView({ sort }),
  }));

  let content: React.ReactNode;
  if (tasksQuery.isLoading) {
    content = <TaskTableSkeleton />;
  } else if (tasksQuery.isError) {
    content = (
      <ErrorState
        message={tasksQuery.error.message}
        onRetry={() => void tasksQuery.refetch()}
      />
    );
  } else if (tasks.length === 0) {
    content = (
      <EmptyState
        title={
          hasFilters
            ? 'Задачи не найдены'
            : scope === 'mine'
              ? 'У вас нет задач в этом проекте'
              : 'В проекте пока нет задач'
        }
        description={
          hasFilters
            ? 'Измените фильтры или сбросьте поиск — задачи могли не попасть в выборку.'
            : scope === 'mine'
              ? viewAll
                ? 'Вы не назначены исполнителем, руководителем или наблюдателем и не создавали задачи. Переключитесь на «Все задачи», чтобы увидеть задачи команды.'
                : 'Вы не назначены исполнителем, руководителем или наблюдателем и не создавали задачи. Задачи коллег появятся здесь, когда вас назначат или вы создадите свою.'
              : 'Создайте первую задачу, чтобы отслеживать сроки, приоритеты, исполнителей и руководителей.'
        }
        action={
          <Flex gap="2" wrap justifyContent="center">
            {hasFilters ? (
              <Button view="outlined" onClick={resetFilters} qa="project-tasks-empty-reset">
                Сбросить фильтры
              </Button>
            ) : (
              <Button view="action" onClick={() => setCreateOpen(true)} qa="project-tasks-empty-create">
                <Plus width={16} height={16} aria-hidden />
                Новая задача
              </Button>
            )}
            {!hasFilters && scope === 'mine' && viewAll ? (
              <Button
                view="outlined"
                onClick={() => changeScope('all')}
                qa="project-tasks-empty-show-all"
              >
                Показать все задачи
              </Button>
            ) : null}
          </Flex>
        }
      />
    );
  } else {
    content = (
      <>
        <div className={styles.tableShell}>
          <Table
            width="max"
            columns={columns}
            data={tasks}
            getRowId={(task) => String(task.id)}
            onRowClick={(task, _index, event) => {
              if (isInteractiveRowClick(event)) return;
              openTask(task.id);
            }}
            qa="project-tasks-table"
          />
        </div>
        <div className={styles.footer}>
          <DataPagination
            page={tasksQuery.data}
            onPageChange={paging.onPageChange}
            showTotal={false}
          />
        </div>
      </>
    );
  }

  return (
    <div className={styles.root} data-qa="project-tasks-tab">
      <div className={styles.tabHeader}>
        <div>
          <Text variant="subheader-2">Задачи проекта</Text>
          <Text variant="body-1" color="secondary">
            {projectName ? `${projectName}: ` : ''}
            сроки, приоритеты и исполнители
          </Text>
        </div>
        <Button
          view="action"
          onClick={() => setCreateOpen(true)}
          loading={createTask.isPending}
          qa="project-task-create"
        >
          <Plus width={16} height={16} aria-hidden />
          Новая задача
        </Button>
      </div>

      <div className={styles.toolbar}>
        {viewAll ? (
          <SegmentedRadioGroup
            size="m"
            value={scope}
            onUpdate={(value) => changeScope(value as ProjectTaskScope)}
            aria-label="Область задач проекта"
            qa="project-tasks-scope"
          >
            {SCOPE_OPTIONS.map((option) => (
              <SegmentedRadioGroup.Option
                key={option.value}
                value={option.value}
                content={option.content}
              />
            ))}
          </SegmentedRadioGroup>
        ) : null}

        <div className={styles.search}>
          <TextInput
            size="m"
            value={searchInput}
            onUpdate={setSearchInput}
            hasClear
            placeholder="Поиск по задачам"
            aria-label="Поиск по задачам"
            startContent={<Icon data={Magnifier} size={16} aria-hidden />}
            qa="project-tasks-search"
          />
        </div>

        <span
          className={styles.foundCount}
          role="status"
          aria-live="polite"
          data-qa="project-tasks-found"
        >
          {tasksQuery.isLoading ? 'Загрузка…' : `Найдено: ${total}`}
        </span>
      </div>

      <div className={styles.filters} role="group" aria-label="Фильтры задач">
        <Select
          width={170}
          size="m"
          value={[view.status ?? PROJECT_TASK_ALL]}
          options={[
            { value: PROJECT_TASK_ALL, content: 'Все статусы' },
            ...TASK_STATUSES.map((status) => ({
              value: status,
              content: TASK_STATUS_LABELS[status],
            })),
          ]}
          onUpdate={(values) =>
            updateView({
              status:
                values[0] === undefined || values[0] === PROJECT_TASK_ALL
                  ? null
                  : (values[0] as TaskStatus),
            })
          }
          aria-label="Статус задачи"
          qa="project-tasks-status"
        />

        <Select
          width={170}
          size="m"
          value={[view.priority ?? PROJECT_TASK_ALL]}
          options={[
            { value: PROJECT_TASK_ALL, content: 'Все приоритеты' },
            ...TASK_PRIORITIES.map((priority) => ({
              value: priority,
              content: TASK_PRIORITY_LABELS[priority],
            })),
          ]}
          onUpdate={(values) =>
            updateView({
              priority:
                values[0] === undefined || values[0] === PROJECT_TASK_ALL
                  ? null
                  : (values[0] as TaskPriority),
            })
          }
          aria-label="Приоритет задачи"
          qa="project-tasks-priority"
        />

        <Select
          width={190}
          size="m"
          value={[view.due ?? PROJECT_TASK_ALL]}
          options={[
            { value: PROJECT_TASK_ALL, content: 'Все сроки' },
            ...(Object.keys(TASK_DUE_LABELS) as TaskDueFilter[]).map((due) => ({
              value: due,
              content: TASK_DUE_LABELS[due],
            })),
          ]}
          onUpdate={(values) =>
            updateView({
              due:
                values[0] === undefined || values[0] === PROJECT_TASK_ALL
                  ? null
                  : (values[0] as TaskDueFilter),
            })
          }
          aria-label="Срок задачи"
          qa="project-tasks-due"
        />

        <Select
          width={210}
          size="m"
          value={[view.assigneeId === null ? PROJECT_TASK_ALL : String(view.assigneeId)]}
          options={[
            { value: PROJECT_TASK_ALL, content: 'Все исполнители' },
            ...assigneeOptions,
          ]}
          onUpdate={(values) =>
            updateView({
              assigneeId:
                values[0] === undefined || values[0] === PROJECT_TASK_ALL
                  ? null
                  : Number(values[0]),
            })
          }
          aria-label="Исполнитель задачи"
          qa="project-tasks-assignee"
        />

        <Button
          view="flat"
          onClick={resetFilters}
          disabled={!hasFilters}
          qa="project-tasks-reset"
        >
          <Icon data={ArrowRotateLeft} size={16} aria-hidden />
          Сбросить
        </Button>

        <span className={styles.filtersSpacer} />

        <DropdownMenu
          aria-label="Сортировка задач"
          items={sortMenuItems}
          renderSwitcher={(props) => (
            <Button {...props} view="outlined" qa="project-tasks-sort">
              <Icon
                data={view.direction === 'asc' ? ArrowUp : ArrowDown}
                size={16}
                aria-hidden
              />
              {TASK_SORT_LABELS[view.sort]}
              <Icon data={ChevronDown} size={14} aria-hidden />
            </Button>
          )}
        />
        <Button
          view="outlined"
          onClick={() => updateView({ direction: view.direction === 'asc' ? 'desc' : 'asc' })}
          aria-label={
            view.direction === 'asc'
              ? 'Сортировка по возрастанию. Переключить на убывание'
              : 'Сортировка по убыванию. Переключить на возрастание'
          }
          qa="project-tasks-sort-direction"
        >
          <Icon data={view.direction === 'asc' ? ArrowUp : ArrowDown} size={16} aria-hidden />
        </Button>
      </div>

      {content}

      <ProjectTaskCreateDialog
        key={createOpen ? 'open' : 'closed'}
        open={createOpen}
        creating={createTask.isPending}
        projectName={projectName}
        assigneeOptions={assigneeOptions}
        onClose={() => setCreateOpen(false)}
        onCreate={(payload) =>
          createTask.mutate(
            { ...payload, project_id: projectId },
            {
              onSuccess: (task) => {
                notifySuccess('Задача создана', task.title);
                setCreateOpen(false);
              },
              onError: (error) => notifyError('Не удалось создать задачу', error.message),
            },
          )
        }
      />

      <AssignTaskDialog
        task={assigning}
        value={assignValue}
        options={assigneeOptions}
        saving={updateTask.isPending}
        onChange={setAssignValue}
        onClose={() => setAssigning(null)}
        onSubmit={submitAssign}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить задачу?"
        message={
          <>
            Задача «{deleting?.title ?? ''}» будет удалена. Действие можно отменить только
            восстановлением из архива.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteTask.isPending}
        onConfirm={confirmDelete}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}

function TaskTableSkeleton() {
  return (
    <div
      className={styles.skeleton}
      role="status"
      aria-label="Загрузка задач проекта"
      aria-busy="true"
    >
      {Array.from({ length: 6 }, (_, index) => (
        <div className={styles.skeletonRow} key={index}>
          <Skeleton className={styles.skeletonTitle} />
          <Skeleton className={styles.skeletonBadge} />
          <Skeleton className={styles.skeletonBadge} />
          <Skeleton className={styles.skeletonBadge} />
          <Skeleton className={styles.skeletonPerson} />
          <Skeleton className={styles.skeletonDate} />
          <Skeleton className={styles.skeletonAction} />
        </div>
      ))}
    </div>
  );
}

interface CreateTaskPayload {
  title: string;
  description?: string | null;
  priority?: TaskPriority;
  due_date?: string | null;
  assigneeIds?: number[];
  managerId?: number | null;
  observerIds?: number[];
  typeId?: number | null;
}

function ProjectTaskCreateDialog({
  open,
  creating,
  projectName,
  assigneeOptions,
  onClose,
  onCreate,
}: {
  open: boolean;
  creating: boolean;
  projectName?: string;
  assigneeOptions: Array<{ value: string; content: string }>;
  onClose: () => void;
  onCreate: (payload: CreateTaskPayload) => void;
}) {
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [priority, setPriority] = useState<TaskPriority>('normal');
  const [typeId, setTypeId] = useState<number | null>(null);
  const [dueDate, setDueDate] = useState<DateTime | null>(null);
  const [assigneeIds, setAssigneeIds] = useState<number[]>([]);
  const [managerId, setManagerId] = useState<number | null>(null);
  const [observerIds, setObserverIds] = useState<number[]>([]);

  const submit = () => {
    const trimmed = title.trim();
    if (trimmed === '') return;
    onCreate({
      title: trimmed,
      description: description.trim() === '' ? null : description.trim(),
      priority,
      typeId,
      due_date: dueDate === null ? null : toApiDate(dueDate),
      assigneeIds,
      managerId,
      observerIds,
    });
  };

  return (
    <Dialog
      open={open}
      onClose={onClose}
      size="l"
      aria-label="Новая задача проекта"
      qa="project-task-create-dialog"
    >
      <Dialog.Header caption="Новая задача" />
      <Dialog.Body>
        <div className={styles.createForm}>
          {projectName ? (
            <Text variant="body-1" color="secondary">
              Проект: {projectName}
            </Text>
          ) : null}
          <TextInput
            size="l"
            label="Название"
            placeholder="Например: Подготовить отчёт для заказчика"
            value={title}
            onUpdate={setTitle}
            qa="project-task-title"
          />
          <div className={styles.formField}>
            <Text variant="caption-2" color="secondary">
              Описание
            </Text>
            <TextArea
              placeholder="Что нужно сделать и какие детали важны"
              value={description}
              onUpdate={setDescription}
              minRows={3}
              maxRows={6}
              qa="project-task-description"
            />
          </div>
          <Flex gap="3" wrap>
            <div className={styles.formField}>
              <Text variant="caption-2" color="secondary">
                Приоритет
              </Text>
              <Select
                width="max"
                value={[priority]}
                options={TASK_PRIORITIES.map((value) => ({
                  value,
                  content: TASK_PRIORITY_LABELS[value],
                }))}
                onUpdate={(values) =>
                  setPriority((values[0] as TaskPriority | undefined) ?? 'normal')
                }
                qa="project-task-priority"
              />
            </div>
            <div className={styles.formField}>
              <Text variant="caption-2" color="secondary">
                Тип задачи
              </Text>
              <TaskTypeSelect
                value={typeId}
                onChange={setTypeId}
                emptyLabel="Без типа"
                size="m"
                qa="project-task-type"
              />
            </div>
            <div className={styles.formField}>
              <Text variant="caption-2" color="secondary">
                Исполнитель
              </Text>
              <TaskAssigneesSelect
                value={assigneeIds}
                onChange={setAssigneeIds}
                options={assigneeOptions.map((option) => ({
                  value: Number(option.value),
                  label: option.content,
                }))}
                qa="project-task-assignee"
              />
            </div>
            <div className={styles.formField}>
              <Text variant="caption-2" color="secondary">
                Руководитель
              </Text>
              <TaskManagerSelect
                value={managerId}
                onChange={setManagerId}
                options={assigneeOptions.map((option) => ({
                  value: Number(option.value),
                  label: option.content,
                }))}
                qa="project-task-manager"
              />
            </div>
            <div className={styles.formField}>
              <Text variant="caption-2" color="secondary">
                Наблюдатели
              </Text>
              <TaskAssigneesSelect
                value={observerIds}
                onChange={setObserverIds}
                options={assigneeOptions.map((option) => ({
                  value: Number(option.value),
                  label: option.content,
                }))}
                placeholder="Нет наблюдателей"
                qa="project-task-observers"
              />
            </div>
            <div className={styles.formField}>
              <Text variant="caption-2" color="secondary">
                Срок
              </Text>
              <DatePicker
                value={dueDate}
                onUpdate={setDueDate}
                format={UI_DATE_FORMAT}
                placeholder="Выберите дату"
                hasClear
              />
            </div>
          </Flex>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        renderButtons={() => (
          <Flex justifyContent="flex-end" gap="2">
            <Button view="flat" onClick={onClose}>
              Отмена
            </Button>
            <Button
              view="action"
              onClick={submit}
              loading={creating}
              disabled={title.trim() === ''}
              qa="project-task-create-submit"
            >
              <Plus width={16} height={16} aria-hidden />
              Создать
            </Button>
          </Flex>
        )}
      />
    </Dialog>
  );
}

function AssignTaskDialog({
  task,
  value,
  options,
  saving,
  onChange,
  onClose,
  onSubmit,
}: {
  task: Task | null;
  value: number[];
  options: Array<{ value: string; content: string }>;
  saving: boolean;
  onChange: (value: number[]) => void;
  onClose: () => void;
  onSubmit: () => void;
}) {
  const current = task === null ? [] : taskAssigneesOf(task);
  const currentName =
    current.length === 0
      ? 'Не назначен'
      : current.map((assignee) => formatTaskPersonName(assignee.name) || `Пользователь #${assignee.id}`).join(', ');

  return (
    <Dialog
      open={task !== null}
      onClose={onClose}
      size="s"
      aria-label="Назначить исполнителя"
      qa="project-task-assign-dialog"
    >
      <Dialog.Header caption="Назначить исполнителя" />
      <Dialog.Body>
        <div className={styles.formField}>
          <Text variant="body-1">{task?.title}</Text>
          <Text variant="body-1" color="secondary">
            Сейчас: {currentName}
          </Text>
          <TaskAssigneesSelect
            value={value}
            onChange={onChange}
            options={options.map((option) => ({
              value: Number(option.value),
              label: option.content,
            }))}
            qa="project-task-assign-select"
          />
        </div>
      </Dialog.Body>
      <Dialog.Footer
        renderButtons={() => (
          <Flex justifyContent="flex-end" gap="2">
            <Button view="flat" onClick={onClose}>
              Отмена
            </Button>
            <Button view="action" onClick={onSubmit} loading={saving} qa="project-task-assign-submit">
              Назначить
            </Button>
          </Flex>
        )}
      />
    </Dialog>
  );
}
