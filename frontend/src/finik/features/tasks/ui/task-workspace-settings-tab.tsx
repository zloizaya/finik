/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import type { TaskWorkspace } from '../../../entities/task-workspace';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyConflict, notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import {
  useDeleteTaskWorkspaceMutation,
  useTaskWorkspacesQuery,
} from '../api/tasks-api';
import { TaskWorkspaceFormModal } from './task-workspace-form-modal';
import styles from './task-types-settings.module.css';

const DEFAULT_COLOR = '#2563EB';

/** Настройки → Задачи → «Пространства»: CRUD общих рабочих пространств. */
export function TaskWorkspaceSettingsTab() {
  const query = useTaskWorkspacesQuery();
  const deleteMutation = useDeleteTaskWorkspaceMutation();
  const canCreate = usePermission(PERMISSIONS.taskWorkspaceCreate);
  const canUpdate = usePermission(PERMISSIONS.taskWorkspaceUpdate);
  const canDelete = usePermission(PERMISSIONS.taskWorkspaceDelete);
  const canMutate = canUpdate || canDelete;

  const [modal, setModal] = useState<{ open: boolean; workspace: TaskWorkspace | null }>({
    open: false,
    workspace: null,
  });
  const [deleting, setDeleting] = useState<TaskWorkspace | null>(null);

  const columns: TableColumnConfig<TaskWorkspace>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (workspace) => (
        <span className={styles.inline}>
          <span
            className={styles.stageColor}
            style={{ background: workspace.color ?? DEFAULT_COLOR }}
            aria-hidden
          />
          <span>{workspace.name}</span>
          {workspace.isDefault ? (
            <Label size="xs" theme="info" qa={`task-workspace-default-${workspace.id}`}>
              по умолчанию
            </Label>
          ) : null}
        </span>
      ),
    },
    {
      id: 'description',
      name: 'Описание',
      template: (workspace) =>
        workspace.description ? (
          workspace.description
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
    {
      id: 'sortOrder',
      name: 'Порядок',
      width: 100,
      template: (workspace) => workspace.sortOrder,
    },
    {
      id: 'tasksCount',
      name: 'Задач',
      width: 100,
      template: (workspace) => workspace.tasksCount,
    },
    ...(canMutate
      ? [
          {
            id: 'actions',
            name: '',
            align: 'end' as const,
            template: (workspace: TaskWorkspace) => (
              <div className={styles.rowActions}>
                {canUpdate ? (
                  <Button
                    view="flat"
                    size="s"
                    onClick={() => setModal({ open: true, workspace })}
                    aria-label={`Изменить пространство «${workspace.name}»`}
                    title="Изменить"
                    qa={`task-workspace-edit-${workspace.id}`}
                  >
                    <Pencil width={16} height={16} />
                  </Button>
                ) : null}
                {canDelete && !workspace.isDefault ? (
                  <Button
                    view="flat-danger"
                    size="s"
                    onClick={() => setDeleting(workspace)}
                    aria-label={`Удалить пространство «${workspace.name}»`}
                    title="Удалить"
                    qa={`task-workspace-delete-${workspace.id}`}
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

  const workspaces = query.data ?? [];

  const confirmDelete = async () => {
    if (!deleting) return;
    try {
      await deleteMutation.mutateAsync(deleting.id);
      notifySuccess('Пространство удалено', deleting.name);
      setDeleting(null);
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) {
        notifyConflict(error.message);
      } else {
        notifyError('Не удалось удалить пространство', errorToMessage(error));
      }
    }
  };

  return (
    <div className={styles.page}>
      <ContentCard className={styles.section}>
        <div className={styles.sectionHeader}>
          <div>
            <Text className={styles.sectionTitle}>Пространства задач</Text>
            <div className={styles.hint}>
              {canMutate
                ? 'Пространства общие для всей компании. Пространство по умолчанию удалить нельзя; пространство с задачами удалить нельзя — сервер вернёт 409.'
                : 'Пространства задач доступны только для чтения: изменять их может администратор.'}
            </div>
          </div>
          {canCreate ? (
            <Button
              view="action"
              onClick={() => setModal({ open: true, workspace: null })}
              qa="task-workspace-create"
            >
              <Plus width={16} height={16} />
              Новое пространство
            </Button>
          ) : null}
        </div>

        {workspaces.length === 0 ? (
          <EmptyState
            title="Пространств пока нет"
            action={
              canCreate ? (
                <Button
                  view="action"
                  onClick={() => setModal({ open: true, workspace: null })}
                >
                  Создать пространство
                </Button>
              ) : undefined
            }
          />
        ) : (
          <Table
            width="max"
            data={workspaces}
            columns={columns}
            getRowId={(workspace) => String(workspace.id)}
            qa="task-workspaces-table"
          />
        )}
      </ContentCard>

      <TaskWorkspaceFormModal
        open={modal.open}
        workspace={modal.workspace}
        onClose={() => setModal({ open: false, workspace: null })}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить пространство?"
        message={<>Пространство «{deleting?.name ?? ''}» будет удалено.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void confirmDelete()}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
