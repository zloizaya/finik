/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Label, Table, Text } from '@gravity-ui/uikit';
import { AppTabs as Tabs } from '@/finik/shared/ui/app-tabs';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { CirclePause, CirclePlay, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyConflict, notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import {
  TASK_TYPE_DEFAULT_COLOR,
  type TaskType,
} from '../../../entities/task-type';
import {
  useDeleteTaskTypeMutation,
  useTaskTypesQuery,
  useUpdateTaskTypeMutation,
} from '../api/tasks-api';
import { TaskStageSettingsTab } from './task-stage-settings-tab';
import { TaskTypeFormModal } from './task-type-form-modal';
import { TaskWorkspaceSettingsTab } from './task-workspace-settings-tab';
import styles from './task-types-settings.module.css';

type TaskSettingsSubtab = 'types' | 'workspaces' | 'stages';

/** Настройки → Задачи: типы задач и рабочие пространства. */
export function TaskSettingsTab() {
  const [subtab, setSubtab] = useState<TaskSettingsSubtab>('types');

  return (
    <div className={styles.page}>
      <Tabs
        size="m"
        activeTab={subtab}
        items={[
          { id: 'types', title: 'Типы задач' },
          { id: 'workspaces', title: 'Пространства' },
          { id: 'stages', title: 'Стадии' },
        ]}
        onSelectTab={(tabId) => setSubtab(tabId as TaskSettingsSubtab)}
        qa="task-settings-subtabs"
      />
      {subtab === 'types' ? (
        <TaskTypesSettings />
      ) : subtab === 'workspaces' ? (
        <TaskWorkspaceSettingsTab />
      ) : (
        <TaskStageSettingsTab />
      )}
    </div>
  );
}

/** Настройки → Задачи → «Типы задач»: CRUD, цвет, порядок, активность, usageCount. */
function TaskTypesSettings() {
  const query = useTaskTypesQuery();
  const deleteMutation = useDeleteTaskTypeMutation();
  const updateMutation = useUpdateTaskTypeMutation();
  const canCreate = usePermission(PERMISSIONS.taskTypeCreate);
  const canUpdate = usePermission(PERMISSIONS.taskTypeUpdate);
  const canDelete = usePermission(PERMISSIONS.taskTypeDelete);
  const canMutate = canUpdate || canDelete;

  const [modal, setModal] = useState<{ open: boolean; type: TaskType | null }>({
    open: false,
    type: null,
  });
  const [deleting, setDeleting] = useState<TaskType | null>(null);

  const toggleActive = (type: TaskType) => {
    updateMutation.mutate(
      { id: type.id, payload: { isActive: !type.isActive } },
      {
        onSuccess: () =>
          notifySuccess(type.isActive ? 'Тип выключен' : 'Тип активирован', type.name),
        onError: (error) => notifyError('Не удалось изменить тип', errorToMessage(error)),
      },
    );
  };

  const columns: TableColumnConfig<TaskType>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (type) => (
        <span className={styles.inline}>
          <span
            className={styles.stageColor}
            style={{ background: type.color ?? TASK_TYPE_DEFAULT_COLOR }}
            aria-hidden
          />
          <span>{type.name}</span>
        </span>
      ),
    },
    {
      id: 'color',
      name: 'Цвет',
      width: 120,
      template: (type) =>
        type.color ? (
          <span className={styles.inline}>
            <span className={styles.colorSwatch} style={{ background: type.color }} aria-hidden />
            <span className={styles.mono}>{type.color}</span>
          </span>
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
    {
      id: 'sortOrder',
      name: 'Порядок',
      width: 100,
      template: (type) => type.sortOrder,
    },
    {
      id: 'usage',
      name: 'Использований',
      width: 130,
      template: (type) => type.usageCount,
    },
    {
      id: 'active',
      name: 'Активность',
      width: 120,
      template: (type) => (
        <Label size="xs" theme={type.isActive ? 'success' : 'normal'}>
          {type.isActive ? 'активный' : 'выключен'}
        </Label>
      ),
    },
    ...(canMutate
      ? [
          {
            id: 'actions',
            name: '',
            align: 'end' as const,
            template: (type: TaskType) => (
              <div className={styles.rowActions}>
                {canUpdate ? (
                  <>
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => setModal({ open: true, type })}
                      aria-label={`Изменить тип «${type.name}»`}
                      title="Изменить"
                      qa={`task-type-edit-${type.id}`}
                    >
                      <Pencil width={16} height={16} />
                    </Button>
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => toggleActive(type)}
                      loading={
                        updateMutation.isPending &&
                        updateMutation.variables?.id === type.id
                      }
                      aria-label={
                        type.isActive
                          ? `Выключить тип «${type.name}»`
                          : `Активировать тип «${type.name}»`
                      }
                      title={type.isActive ? 'Выключить' : 'Активировать'}
                      qa={`task-type-toggle-${type.id}`}
                    >
                      {type.isActive ? (
                        <CirclePause width={16} height={16} />
                      ) : (
                        <CirclePlay width={16} height={16} />
                      )}
                    </Button>
                  </>
                ) : null}
                {canDelete ? (
                  <Button
                    view="flat-danger"
                    size="s"
                    onClick={() => setDeleting(type)}
                    aria-label={`Удалить тип «${type.name}»`}
                    title="Удалить"
                    qa={`task-type-delete-${type.id}`}
                  >
                    <TrashBin width={16} height={16} />
                  </Button>
                ) : null}
              </div>
            ),
          },
        ]
      : []),
  ];

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return <ErrorState message={errorToMessage(query.error)} onRetry={() => void query.refetch()} />;
  }

  const types = query.data ?? [];

  const confirmDelete = async () => {
    if (!deleting) return;
    try {
      await deleteMutation.mutateAsync(deleting.id);
      notifySuccess('Тип удалён', deleting.name);
      setDeleting(null);
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) {
        notifyConflict(error.message);
      } else {
        notifyError('Не удалось удалить тип', errorToMessage(error));
      }
    }
  };

  return (
    <div className={styles.page}>
      <ContentCard className={styles.section}>
        <div className={styles.sectionHeader}>
          <div>
            <Text className={styles.sectionTitle}>Типы задач</Text>
            <div className={styles.hint}>
              {canMutate
                ? 'Используемый тип удалить нельзя — сервер вернёт 409. Выключенный тип остаётся у уже привязанных задач, но не предлагается в новых.'
                : 'Типы задач доступны только для чтения: изменять справочник может администратор.'}
            </div>
          </div>
          {canCreate ? (
            <Button
              view="action"
              onClick={() => setModal({ open: true, type: null })}
              qa="task-type-create"
            >
              <Plus width={16} height={16} />
              Новый тип
            </Button>
          ) : null}
        </div>

        {types.length === 0 ? (
          <EmptyState
            title="Типов пока нет"
            action={
              canCreate ? (
                <Button view="action" onClick={() => setModal({ open: true, type: null })}>
                  Создать тип
                </Button>
              ) : undefined
            }
          />
        ) : (
          <Table
            width="max"
            data={types}
            columns={columns}
            getRowId={(type) => String(type.id)}
            qa="task-types-table"
          />
        )}
      </ContentCard>

      <TaskTypeFormModal
        open={modal.open}
        type={modal.type}
        onClose={() => setModal({ open: false, type: null })}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить тип задачи?"
        message={<>Тип «{deleting?.name ?? ''}» будет удалён.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void confirmDelete()}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
