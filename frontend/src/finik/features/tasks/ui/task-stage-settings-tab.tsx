/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Label, Text } from '@gravity-ui/uikit';
import { ArrowDown, ArrowUp, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import type { TaskStage } from '../../../entities/task-stage';
import type { TaskWorkspace } from '../../../entities/task-workspace';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyConflict, notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import {
  useDeleteTaskStageMutation,
  useReorderTaskStagesMutation,
  useTaskStagesQuery,
  useTaskWorkspacesQuery,
} from '../api/tasks-api';
import { TaskStageFormModal } from './task-stage-form-modal';
import styles from '../../../shared/ui/crm-dictionaries.module.css';

/** Настройки → Задачи → «Стадии»: стадии канбана отдельно для каждого пространства. */
export function TaskStageSettingsTab() {
  const workspacesQuery = useTaskWorkspacesQuery();
  const canCreate = usePermission(PERMISSIONS.taskStageCreate);
  const canUpdate = usePermission(PERMISSIONS.taskStageUpdate);
  const canDelete = usePermission(PERMISSIONS.taskStageDelete);
  const canReorder = usePermission(PERMISSIONS.taskStageReorder);
  const canMutate = canCreate || canUpdate || canDelete || canReorder;

  if (workspacesQuery.isLoading) return <SectionLoader />;
  if (workspacesQuery.isError) {
    return (
      <ErrorState
        message={errorToMessage(workspacesQuery.error)}
        onRetry={() => void workspacesQuery.refetch()}
      />
    );
  }
  const workspaces = workspacesQuery.data ?? [];

  return (
    <div className={styles.page}>
      <ContentCard className={styles.section}>
        <div className={styles.sectionHeader}>
          <div>
            <Text className={styles.sectionTitle}>Стадии задач</Text>
            <div className={styles.hint}>
              {canMutate
                ? 'У каждого рабочего пространства свой набор стадий и колонок канбана. Стадию с задачами удалить нельзя — сервер вернёт 409.'
                : 'Стадии задач доступны только для чтения: изменять их может администратор.'}
            </div>
          </div>
        </div>

        {workspaces.length === 0 ? (
          <EmptyState title="Пространств пока нет" description="Сначала создайте рабочее пространство" />
        ) : (
          <div className={styles.pipelineList}>
            {workspaces.map((workspace) => (
              <WorkspaceStagesSection
                key={workspace.id}
                workspace={workspace}
                canCreate={canCreate}
                canUpdate={canUpdate}
                canDelete={canDelete}
                canReorder={canReorder}
              />
            ))}
          </div>
        )}
      </ContentCard>
    </div>
  );
}

function WorkspaceStagesSection({
  workspace,
  canCreate,
  canUpdate,
  canDelete,
  canReorder,
}: {
  workspace: TaskWorkspace;
  canCreate: boolean;
  canUpdate: boolean;
  canDelete: boolean;
  canReorder: boolean;
}) {
  const stagesQuery = useTaskStagesQuery(workspace.id);
  const deleteMutation = useDeleteTaskStageMutation();
  const reorderMutation = useReorderTaskStagesMutation();
  const [modal, setModal] = useState<{ open: boolean; stage: TaskStage | null }>({
    open: false,
    stage: null,
  });
  const [deleting, setDeleting] = useState<TaskStage | null>(null);

  const stages = stagesQuery.data ?? [];

  const moveStage = async (stageId: number, direction: -1 | 1) => {
    const ids = stages.map((stage) => stage.id);
    const index = ids.indexOf(stageId);
    const target = index + direction;
    if (index < 0 || target < 0 || target >= ids.length) return;
    const next = [...ids];
    const [moved] = next.splice(index, 1);
    next.splice(target, 0, moved);
    try {
      await reorderMutation.mutateAsync({ workspaceId: workspace.id, stageIds: next });
      notifySuccess('Порядок стадий сохранён');
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) notifyConflict(error.message);
      else notifyError('Не удалось изменить порядок стадий', errorToMessage(error));
    }
  };

  const confirmDelete = async () => {
    if (!deleting) return;
    try {
      await deleteMutation.mutateAsync(deleting.id);
      notifySuccess('Стадия удалена', deleting.name);
      setDeleting(null);
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) notifyConflict(error.message);
      else notifyError('Не удалось удалить стадию', errorToMessage(error));
    }
  };

  return (
    <section className={styles.pipeline} data-qa={`task-stage-workspace-${workspace.id}`}>
      <div className={styles.pipelineHeader}>
        <span className={styles.pipelineName}>{workspace.name}</span>
        {workspace.isDefault ? (
          <Label size="xs" theme="info">
            по умолчанию
          </Label>
        ) : null}
        <Label size="xs">{workspace.tasksCount} задач</Label>
        <span className={styles.pipelineSpacer} />
        {canCreate ? (
          <Button
            view="outlined"
            size="s"
            onClick={() => setModal({ open: true, stage: null })}
            qa={`task-stage-create-${workspace.id}`}
          >
            <Plus width={14} height={14} />
            Добавить стадию
          </Button>
        ) : null}
      </div>

      {stagesQuery.isLoading ? (
        <SectionLoader />
      ) : stagesQuery.isError ? (
        <ErrorState
          message={errorToMessage(stagesQuery.error)}
          onRetry={() => void stagesQuery.refetch()}
        />
      ) : stages.length === 0 ? (
        <div className={styles.emptyStage}>Стадий нет</div>
      ) : (
        <div className={styles.stageList}>
          {stages.map((stage, index) => (
            <div key={stage.id} className={styles.stageRow} data-qa={`task-stage-${stage.id}`}>
              <span
                className={styles.stageColor}
                style={{ background: stage.color ?? 'var(--g-color-base-brand)' }}
                aria-hidden
              />
              <span className={styles.stageName}>{stage.name}</span>
              {workspace.doneStageId === stage.id ? (
                <Label size="xs" theme="success">
                  завершение
                </Label>
              ) : null}
              {workspace.cancelledStageId === stage.id ? (
                <Label size="xs" theme="danger">
                  отмена
                </Label>
              ) : null}
              <span className={styles.stageMeta}>{stage.tasksCount} задач</span>
              {canReorder || canUpdate || canDelete ? (
                <div className={styles.rowActions}>
                  {canReorder ? (
                    <>
                      <Button
                        view="flat"
                        size="s"
                        disabled={index === 0 || reorderMutation.isPending}
                        onClick={() => void moveStage(stage.id, -1)}
                        aria-label={`Поднять стадию «${stage.name}»`}
                        qa={`task-stage-up-${stage.id}`}
                      >
                        <ArrowUp width={14} height={14} />
                      </Button>
                      <Button
                        view="flat"
                        size="s"
                        disabled={index === stages.length - 1 || reorderMutation.isPending}
                        onClick={() => void moveStage(stage.id, 1)}
                        aria-label={`Опустить стадию «${stage.name}»`}
                        qa={`task-stage-down-${stage.id}`}
                      >
                        <ArrowDown width={14} height={14} />
                      </Button>
                    </>
                  ) : null}
                  {canUpdate ? (
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => setModal({ open: true, stage })}
                      aria-label={`Изменить стадию «${stage.name}»`}
                      title="Изменить"
                      qa={`task-stage-edit-${stage.id}`}
                    >
                      <Pencil width={14} height={14} />
                    </Button>
                  ) : null}
                  {canDelete ? (
                    <Button
                      view="flat-danger"
                      size="s"
                      onClick={() => setDeleting(stage)}
                      aria-label={`Удалить стадию «${stage.name}»`}
                      title="Удалить"
                      qa={`task-stage-delete-${stage.id}`}
                    >
                      <TrashBin width={14} height={14} />
                    </Button>
                  ) : null}
                </div>
              ) : null}
            </div>
          ))}
        </div>
      )}

      <TaskStageFormModal
        open={modal.open}
        workspaceId={workspace.id}
        stage={modal.stage}
        onClose={() => setModal({ open: false, stage: null })}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить стадию?"
        message={<>Стадия «{deleting?.name ?? ''}» будет удалена.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void confirmDelete()}
        onClose={() => setDeleting(null)}
      />
    </section>
  );
}
