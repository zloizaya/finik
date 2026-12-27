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

import { useEffect, useMemo, useState } from 'react';
import { Button, Checkbox, Divider, Flex, Icon, Label, SegmentedRadioGroup, Select, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ArrowDownToLine, Magnifier, Plus } from '@gravity-ui/icons';
import { DatePicker } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import {
  BoardScroll,
  ContentCard,
  EmptyState,
  ErrorState,
  SectionLoader,
} from '../../shared/ui';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { triggerBlobDownload } from '../../shared/lib/download';
import { toApiDate, UI_DATE_FORMAT } from '../../shared/lib/date';
import { hashSearchParams, navigateToTask, navigateToTasks } from '../../app/router';
import { useMeQuery } from '../../features/auth/api/auth-api';
import { useLegalEntityNameMap } from '../../features/legal-entity/api/legal-entity-api';
import { useLegalEntityScopeStore } from '../../features/legal-entity/model/legal-entity-scope-store';
import {
  TASK_PRIORITY_LABELS,
  TASK_STATUS_LABELS,
  taskAssigneesOf,
  taskManagerOf,
  taskObserversOf,
  type TaskPriority,
} from '../../entities/task';
import type { TaskWorkspace } from '../../entities/task-workspace';
import {
  useCreateTaskMutation,
  useMoveTaskMutation,
  useTaskBoardQuery,
  useTaskStagesQuery,
  useTaskUserOptionsQuery,
  useTaskWorkspacesQuery,
} from '../../features/tasks/api/tasks-api';
import {
  useTasksWorkspaceStore,
  type TasksWorkspaceSelection,
} from '../../features/tasks/model/tasks-workspace-store';
import {
  TaskAssigneesSelect,
  TaskManagerSelect,
  type TaskAssigneeOption,
} from '../../features/tasks/ui/task-assignees-select';
import { formatTaskPersonName } from '../../features/tasks/ui/task-assignees';
import { TaskColumn } from '../../features/tasks/ui/task-column';
import { TaskTable, type TaskSortKey } from '../../features/tasks/ui/task-table';
import { TaskTypeSelect } from '../../features/tasks/ui/task-type-select';
import styles from './tasks-page.module.css';

type TasksView = 'kanban' | 'table';

function errorMessage(error: unknown): string {
  return error instanceof Error ? error.message : 'Не удалось загрузить стадии';
}

function taskCountLabel(count: number): string {
  const mod10 = count % 10;
  const mod100 = count % 100;
  if (mod10 === 1 && mod100 !== 11) return `${count} задача`;
  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return `${count} задачи`;
  return `${count} задач`;
}

function csvCell(value: string): string {
  return `"${value.replace(/"/g, '""')}"`;
}

export function TasksPage() {
  const [view, setView] = useState<TasksView>('kanban');
  const [showDone, setShowDone] = useState(false);
  const [showCancelled, setShowCancelled] = useState(false);
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [typeFilter, setTypeFilter] = useState<number | null>(null);
  const [sortKey, setSortKey] = useState<TaskSortKey>('dueDate');
  const [sortDirection, setSortDirection] = useState<'asc' | 'desc'>('asc');
  const [createOpen, setCreateOpen] = useState(false);
  const [draggingId, setDraggingId] = useState<number | null>(null);
  const [dragOverStageId, setDragOverStageId] = useState<number | null>(null);
  const legalEntityId = useLegalEntityScopeStore((s) => s.legalEntityId);
  const selectedWorkspace = useTasksWorkspaceStore((s) => s.selected);
  const setSelectedWorkspace = useTasksWorkspaceStore((s) => s.setSelected);
  const workspacesQuery = useTaskWorkspacesQuery();
  const workspaces = useMemo(() => workspacesQuery.data ?? [], [workspacesQuery.data]);

  // URL `?workspace=mine|{id}` is the source of truth on first render.
  useEffect(() => {
    const raw = hashSearchParams(window.location.hash).get('workspace');
    if (raw === 'mine') {
      setSelectedWorkspace('mine');
      return;
    }
    if (raw !== null && /^\d+$/.test(raw)) {
      const id = Number(raw);
      if (Number.isInteger(id) && id > 0) setSelectedWorkspace(id);
    }
  }, [setSelectedWorkspace]);

  const activeWorkspace: TasksWorkspaceSelection = useMemo(() => {
    if (selectedWorkspace === 'mine') return 'mine';
    if (workspacesQuery.data === undefined) return selectedWorkspace;
    return workspaces.some((workspace) => workspace.id === selectedWorkspace)
      ? selectedWorkspace
      : 'mine';
  }, [selectedWorkspace, workspacesQuery.data, workspaces]);

  useEffect(() => {
    if (activeWorkspace !== selectedWorkspace) {
      setSelectedWorkspace(activeWorkspace);
      navigateToTasks({ workspace: activeWorkspace });
    }
  }, [activeWorkspace, selectedWorkspace, setSelectedWorkspace]);

  const isMyTasks = activeWorkspace === 'mine';
  const currentWorkspace = isMyTasks
    ? null
    : (workspaces.find((workspace) => workspace.id === activeWorkspace) ?? null);
  const defaultWorkspaceId =
    currentWorkspace?.id ??
    workspaces.find((workspace) => workspace.isDefault)?.id ??
    workspaces[0]?.id ??
    null;

  const handleWorkspaceChange = (raw: string) => {
    if (raw === 'mine') {
      setSelectedWorkspace('mine');
      navigateToTasks({ workspace: 'mine' });
      return;
    }
    const id = Number(raw);
    if (!Number.isInteger(id) || id <= 0) return;
    setSelectedWorkspace(id);
    navigateToTasks({ workspace: id });
  };

  const stagesQuery = useTaskStagesQuery(isMyTasks ? null : currentWorkspace?.id ?? null, {
    enabled: !isMyTasks && currentWorkspace !== null,
  });
  const stages = stagesQuery.data ?? [];
  const effectiveView: TasksView = isMyTasks ? 'table' : view;

  const query = useTaskBoardQuery({
    q: search,
    typeId: typeFilter,
    legalEntityId,
    workspaceId: isMyTasks ? undefined : activeWorkspace,
    mine: isMyTasks ? 'assignee' : undefined,
  });
  const meQuery = useMeQuery(true);
  const userOptionsQuery = useTaskUserOptionsQuery(true);
  const canPickAssignees = (userOptionsQuery.data?.length ?? 0) > 0;
  const move = useMoveTaskMutation();
  const create = useCreateTaskMutation();
  const board = query.data;

  useEffect(() => {
    const timer = window.setTimeout(() => setSearch(searchInput.trim()), 300);
    return () => window.clearTimeout(timer);
  }, [searchInput]);

  const assigneeNames = useMemo(() => {
    const map = new Map<number, string>();
    const me = meQuery.data;
    if (me) {
      const name = [me.lastName, me.firstName].filter(Boolean).join(' ').trim() || me.email;
      map.set(Number(me.userId), name);
    }
    for (const user of userOptionsQuery.data ?? []) {
      if (user.name.trim() !== '') map.set(user.id, user.name);
    }
    return map;
  }, [meQuery.data, userOptionsQuery.data]);

  const assigneeOptions = useMemo<TaskAssigneeOption[]>(
    () =>
      Array.from(assigneeNames.entries()).map(([value, label]) => ({
        value,
        label,
      })),
    [assigneeNames],
  );

  const allTasks = useMemo(
    () => Object.values(board?.columns ?? {}).flat(),
    [board],
  );

  const sortedTasks = useMemo(() => {
    const sign = sortDirection === 'asc' ? 1 : -1;
    return [...allTasks].sort((a, b) => {
      if (sortKey === 'title') return a.title.localeCompare(b.title, 'ru') * sign;
      return (a.dueDate ?? '9999-12-31').localeCompare(b.dueDate ?? '9999-12-31') * sign;
    });
  }, [allTasks, sortKey, sortDirection]);

  const legalEntityNames = useLegalEntityNameMap(
    allTasks
      .map((task) => task.legalEntityId)
      .filter((id): id is number => id !== null),
  );

  const visibleColumns = stages.filter((stage) => {
    if (currentWorkspace?.doneStageId === stage.id && !showDone) return false;
    if (currentWorkspace?.cancelledStageId === stage.id && !showCancelled) return false;
    return true;
  });

  const resetDrag = () => {
    setDraggingId(null);
    setDragOverStageId(null);
  };

  const handleDrop = (stageId: number, id: number) => {
    resetDrag();
    if (!board) return;

    const sourceStageId = Object.keys(board.columns).find((column) =>
      (board.columns[column] ?? []).some((task) => task.id === id),
    );
    if (sourceStageId === undefined || Number(sourceStageId) === stageId) return;

    move.mutate(
      { id, stageId },
      {
        onSuccess: () => notifySuccess('Задача перемещена'),
        onError: (error) => notifyError('Не удалось переместить задачу', error.message),
      },
    );
  };

  const handleSort = (key: TaskSortKey) => {
    if (sortKey === key) {
      setSortDirection((value) => (value === 'asc' ? 'desc' : 'asc'));
      return;
    }
    setSortKey(key);
    setSortDirection('asc');
  };

  const exportTasks = () => {
    if (allTasks.length === 0) {
      notifyError('Нечего экспортировать', 'На доске нет задач');
      return;
    }
    const header = [
      'ID',
      'Заголовок',
      'Статус',
      'Приоритет',
      'Срок',
      'Исполнитель',
      'Руководитель',
      'Наблюдатели',
    ];
    const rows = allTasks.map((task) => {
      const manager = taskManagerOf(task, assigneeNames);
      return [
        String(task.id),
        task.title,
        task.stage?.name ?? TASK_STATUS_LABELS[task.status],
        TASK_PRIORITY_LABELS[task.priority],
        task.dueDate ?? '',
        taskAssigneesOf(task, assigneeNames)
          .map((assignee) => formatTaskPersonName(assignee.name) || `Пользователь #${assignee.id}`)
          .join(', '),
        manager ? (formatTaskPersonName(manager.name) || `Пользователь #${manager.id}`) : '',
        taskObserversOf(task, assigneeNames)
          .map((observer) => formatTaskPersonName(observer.name) || `Пользователь #${observer.id}`)
          .join(', '),
      ];
    });
    const csv = [header, ...rows].map((row) => row.map(csvCell).join(';')).join('\r\n');
    triggerBlobDownload(
      new Blob([`\uFEFF${csv}`], { type: 'text/csv;charset=utf-8' }),
      'tasks.csv',
    );
    notifySuccess('Экспорт задач', `${allTasks.length} задач выгружено`);
  };

  return (
    <div className={styles.page} data-qa="tasks-page">
      <header className={styles.header}>
        <div className={styles.headerRow}>
          <div className={styles.titleBlock}>
            <h1 className={styles.title}>Задачи</h1>
            <p className={styles.subtitle}>
              Канбан-доска задач: статусы, сроки и исполнители
            </p>
          </div>
          <div className={styles.actions}>
            <Button view="outlined" size="m" onClick={exportTasks} qa="tasks-export">
              <Icon data={ArrowDownToLine} size={16} />
              Экспорт
            </Button>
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
          </div>
        </div>
      </header>

      <div className={styles.toolbar}>
        <div className={styles.workspaceSelect}>
          <Select
            size="m"
            width="max"
            value={[String(activeWorkspace)]}
            onUpdate={(values) => handleWorkspaceChange(values[0] ?? 'mine')}
            options={[
              { value: 'mine', content: 'Мои задачи', text: 'Мои задачи' },
              ...workspaces.map((workspace) => ({
                value: String(workspace.id),
                content: workspace.name,
                text: workspace.name,
              })),
            ]}
            aria-label="Пространство задач"
            qa="tasks-workspace-select"
          />
        </div>

        {!isMyTasks ? (
          <div className={styles.toolbarGroup} role="group" aria-label="Режим отображения">
            <SegmentedRadioGroup
              size="m"
              value={view}
              onUpdate={(value) => setView(value as TasksView)}
              qa="tasks-view-switch"
            >
              <SegmentedRadioGroup.Option value="kanban" content="Канбан" />
              <SegmentedRadioGroup.Option value="table" content="Таблица" />
            </SegmentedRadioGroup>
          </div>
        ) : null}

        <div className={styles.search}>
          <TextInput
            size="m"
            value={searchInput}
            onUpdate={setSearchInput}
            hasClear
            placeholder="Поиск по задачам"
            aria-label="Поиск по задачам"
            startContent={<Icon data={Magnifier} size={16} />}
            qa="task-search"
          />
        </div>

        <div className={styles.typeFilter}>
          <TaskTypeSelect
            value={typeFilter}
            onChange={setTypeFilter}
            emptyLabel="Все типы"
            includeInactive
            size="m"
            width="max"
            qa="task-type-filter"
          />
        </div>

        {effectiveView === 'kanban' ? (
          <div className={styles.toolbarGroup} role="group" aria-label="Видимость колонок">
            {currentWorkspace?.doneStageId ? (
              <Checkbox
                checked={showDone}
                onUpdate={setShowDone}
                content="Показывать завершённые"
                qa="tasks-toggle-done"
              />
            ) : null}
            {currentWorkspace?.cancelledStageId ? (
              <Checkbox
                checked={showCancelled}
                onUpdate={setShowCancelled}
                content="Показывать отменённые"
                qa="tasks-toggle-cancelled"
              />
            ) : null}
          </div>
        ) : null}

        <span className={styles.toolbarSpacer} />
        <Label size="s" theme="normal" qa="tasks-total">
          {taskCountLabel(board?.total ?? 0)}
        </Label>
      </div>

      {query.isLoading || (!isMyTasks && stagesQuery.isLoading) ? (
        <div className={styles.state}>
          <SectionLoader />
        </div>
      ) : query.isError || (!isMyTasks && stagesQuery.isError) ? (
        <div className={styles.state}>
          <ErrorState
            message={
              query.isError
                ? query.error.message
                : errorMessage(stagesQuery.error)
            }
            onRetry={() => {
              if (query.isError) void query.refetch();
              if (!isMyTasks && stagesQuery.isError) void stagesQuery.refetch();
            }}
          />
        </div>
      ) : effectiveView === 'kanban' ? (
        <BoardScroll
          qaPrefix="tasks"
          step={316}
          refreshKey={`${activeWorkspace}-${showDone}-${showCancelled}-${visibleColumns.map((stage) => stage.id).join('-')}-${typeFilter ?? 0}-${board?.total ?? 0}`}
        >
          <div className={styles.board} data-qa="tasks-board">
            {visibleColumns.map((stage) => (
              <TaskColumn
                key={stage.id}
                stage={stage}
                tasks={board?.columns[String(stage.id)] ?? []}
                assigneeNames={assigneeNames}
                draggingId={draggingId}
                isDragOver={draggingId !== null && dragOverStageId === stage.id}
                onDragStart={(id) => {
                  setDraggingId(id);
                  setDragOverStageId(null);
                }}
                onDragEnd={resetDrag}
                onDragOver={() => {
                  if (dragOverStageId !== stage.id) setDragOverStageId(stage.id);
                }}
                onDrop={(id) => handleDrop(stage.id, id)}
                onEmptyClick={() => setCreateOpen(true)}
              />
            ))}
          </div>
        </BoardScroll>
      ) : (
        <div className={styles.tableArea}>
          <ContentCard className={styles.tableCard}>
            {sortedTasks.length === 0 ? (
              <div className={styles.tableState}>
                <EmptyState
                  title="Задач нет"
                  description="Создайте первую задачу или измените поиск"
                  action={
                    <Button view="action" onClick={() => setCreateOpen(true)}>
                      Создать задачу
                    </Button>
                  }
                />
              </div>
            ) : (
              <TaskTable
                tasks={sortedTasks}
                assigneeNames={assigneeNames}
                legalEntityNames={legalEntityNames}
                sortKey={sortKey}
                sortDirection={sortDirection}
                onSort={handleSort}
                onOpen={navigateToTask}
              />
            )}
          </ContentCard>
        </div>
      )}

      <CreateTaskDialog
        key={`${legalEntityId ?? 'all'}-${activeWorkspace}`}
        open={createOpen}
        creating={create.isPending}
        workspaces={workspaces}
        defaultWorkspaceId={defaultWorkspaceId}
        assigneeOptions={assigneeOptions}
        canPickAssignees={canPickAssignees}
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

const CREATE_PRIORITY_DOT: Record<TaskPriority, string> = {
  low: 'var(--g-color-base-generic-medium)',
  normal: 'var(--g-color-base-info-medium)',
  high: 'var(--g-color-base-warning-medium)',
  urgent: 'var(--g-color-base-danger-medium)',
};

function priorityOption(value: TaskPriority) {
  return (
    <span className={styles.priorityOption}>
      <span
        className={styles.priorityDot}
        style={{ backgroundColor: CREATE_PRIORITY_DOT[value] }}
        aria-hidden
      />
      {TASK_PRIORITY_LABELS[value]}
    </span>
  );
}

function CreateTaskDialog({
  open,
  creating,
  workspaces,
  defaultWorkspaceId,
  assigneeOptions,
  canPickAssignees,
  onClose,
  onCreate,
}: {
  open: boolean;
  creating?: boolean;
  workspaces: TaskWorkspace[];
  defaultWorkspaceId: number | null;
  assigneeOptions: TaskAssigneeOption[];
  canPickAssignees: boolean;
  onClose: () => void;
  onCreate: (payload: {
    title: string;
    description?: string | null;
    priority?: TaskPriority;
    due_date?: string | null;
    typeId?: number | null;
    workspaceId?: number | null;
    stageId?: number | null;
    assigneeIds?: number[];
    managerId?: number | null;
    observerIds?: number[];
  }) => void;
}) {
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [priority, setPriority] = useState<TaskPriority>('normal');
  const [typeId, setTypeId] = useState<number | null>(null);
  const [workspaceId, setWorkspaceId] = useState<number | null>(defaultWorkspaceId);
  const [stageId, setStageId] = useState<number | null>(null);
  const [dueDate, setDueDate] = useState<DateTime | null>(null);
  const [assigneeIds, setAssigneeIds] = useState<number[]>([]);
  const [managerId, setManagerId] = useState<number | null>(null);
  const [observerIds, setObserverIds] = useState<number[]>([]);
  // Справочник пространств может догрузиться уже после открытия диалога.
  const effectiveWorkspaceId =
    workspaceId !== null && workspaces.some((workspace) => workspace.id === workspaceId)
      ? workspaceId
      : defaultWorkspaceId;
  const stagesQuery = useTaskStagesQuery(effectiveWorkspaceId, {
    enabled: open && effectiveWorkspaceId !== null,
  });
  const stages = stagesQuery.data ?? [];
  const effectiveStageId =
    stageId !== null && stages.some((stage) => stage.id === stageId)
      ? stageId
      : (stages[0]?.id ?? null);

  const close = () => {
    setTitle('');
    setDescription('');
    setPriority('normal');
    setTypeId(null);
    setWorkspaceId(defaultWorkspaceId);
    setStageId(null);
    setDueDate(null);
    setAssigneeIds([]);
    setManagerId(null);
    setObserverIds([]);
    onClose();
  };

  const submit = () => {
    const trimmed = title.trim();
    if (trimmed === '') return;
    onCreate({
      title: trimmed,
      description: description.trim() === '' ? null : description,
      priority,
      typeId,
      workspaceId: effectiveWorkspaceId,
      stageId: effectiveStageId,
      due_date: dueDate ? toApiDate(dueDate) : null,
      assigneeIds,
      managerId,
      observerIds,
    });
  };

  return (
    <Dialog
      open={open}
      onClose={close}
      size="l"
      className={styles.createDialog}
      aria-label="Новая задача"
      qa="task-create-dialog"
    >
      <Dialog.Header caption="Новая задача" />
      <Dialog.Body>
        <div className={styles.createForm}>
          <TextInput
            size="l"
            label="Название"
            placeholder="Например: Подготовить коммерческое предложение"
            value={title}
            onUpdate={setTitle}
            qa="task-title"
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
              qa="task-description"
            />
          </div>
          <Divider />
          <Flex gap="3" wrap>
            <div className={styles.createField}>
              <Text variant="caption-2" color="secondary">
                Приоритет
              </Text>
              <Select
                size="m"
                width="max"
                value={[priority]}
                onUpdate={(values) =>
                  setPriority((values[0] as TaskPriority | undefined) ?? 'normal')
                }
                renderSelectedOption={(option) => priorityOption(option.value as TaskPriority)}
                qa="task-priority"
              >
                {(Object.keys(TASK_PRIORITY_LABELS) as TaskPriority[]).map((value) => (
                  <Select.Option key={value} value={value}>
                    {priorityOption(value)}
                  </Select.Option>
                ))}
              </Select>
            </div>
            <div className={styles.createField}>
              <Text variant="caption-2" color="secondary">
                Тип задачи
              </Text>
              <TaskTypeSelect
                value={typeId}
                onChange={setTypeId}
                enabled={open}
                size="m"
                qa="task-type"
              />
            </div>
            {canPickAssignees ? (
              <>
                <div className={styles.createField}>
                  <Text variant="caption-2" color="secondary">
                    Исполнители
                  </Text>
                  <TaskAssigneesSelect
                    value={assigneeIds}
                    onChange={setAssigneeIds}
                    options={assigneeOptions}
                    qa="task-create-assignees"
                  />
                </div>
                <div className={styles.createField}>
                  <Text variant="caption-2" color="secondary">
                    Руководитель
                  </Text>
                  <TaskManagerSelect
                    value={managerId}
                    onChange={setManagerId}
                    options={assigneeOptions}
                    qa="task-create-manager"
                  />
                </div>
                <div className={styles.createField}>
                  <Text variant="caption-2" color="secondary">
                    Наблюдатели
                  </Text>
                  <TaskAssigneesSelect
                    value={observerIds}
                    onChange={setObserverIds}
                    options={assigneeOptions}
                    placeholder="Нет наблюдателей"
                    qa="task-create-observers"
                  />
                </div>
              </>
            ) : null}
            <div className={styles.createField}>
              <Text variant="caption-2" color="secondary">
                Пространство
              </Text>
              <Select
                size="m"
                width="max"
                value={effectiveWorkspaceId === null ? [] : [String(effectiveWorkspaceId)]}
                onUpdate={(values) => {
                  setWorkspaceId(values[0] ? Number(values[0]) : null);
                  setStageId(null);
                }}
                placeholder="По умолчанию"
                qa="task-create-workspace"
              >
                {workspaces.map((workspace) => (
                  <Select.Option key={workspace.id} value={String(workspace.id)}>
                    {workspace.name}
                  </Select.Option>
                ))}
              </Select>
            </div>
            <div className={styles.createField}>
              <Text variant="caption-2" color="secondary">
                Стадия
              </Text>
              <Select
                size="m"
                width="max"
                value={effectiveStageId === null ? [] : [String(effectiveStageId)]}
                onUpdate={(values) =>
                  setStageId(values[0] ? Number(values[0]) : null)
                }
                placeholder={stages.length === 0 ? 'Нет стадий' : 'Выберите стадию'}
                disabled={stagesQuery.isLoading || stages.length === 0}
                qa="task-stage"
              >
                {stages.map((stage) => (
                  <Select.Option key={stage.id} value={String(stage.id)}>
                    {stage.name}
                  </Select.Option>
                ))}
              </Select>
            </div>
            <div className={styles.createField}>
              <Text variant="caption-2" color="secondary">
                Срок
              </Text>
              <div data-qa="task-due-date">
                <DatePicker
                  className={styles.datePicker}
                  value={dueDate}
                  onUpdate={setDueDate}
                  format={UI_DATE_FORMAT}
                  placeholder="Выберите дату"
                  hasClear
                />
              </div>
            </div>
          </Flex>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        renderButtons={() => (
          <Flex justifyContent="flex-end" gap="2">
            <Button view="flat" onClick={close}>
              Отмена
            </Button>
            <Button
              view="action"
              onClick={submit}
              loading={creating}
              disabled={title.trim() === ''}
              qa="task-create-submit"
            >
              <Plus width={16} height={16} />
              Создать
            </Button>
          </Flex>
        )}
      />
    </Dialog>
  );
}
