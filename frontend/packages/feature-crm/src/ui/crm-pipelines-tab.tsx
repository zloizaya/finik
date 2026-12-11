'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Label, Text } from '@gravity-ui/uikit';
import { ArrowDown, ArrowUp, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import {
  DEAL_STAGE_GROUP_LABELS,
  type DealPipeline,
  type DealStage,
} from '@/finik/entities/deal';
import { ApiError } from '@/finik/shared/api/http-client';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyConflict, notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, SectionLoader } from '@/finik/shared/ui';
import {
  useDealPipelinesQuery,
  useDeleteDealPipelineMutation,
  useDeleteDealStageMutation,
  useReorderDealStagesMutation,
} from '@/finik/features/deals/api/deals-api';
import { PipelineFormModal } from './pipeline-form-modal';
import { StageFormModal } from './stage-form-modal';
import { DealAutomationPreviewModal } from './deal-automation-preview-modal';
import styles from '@/finik/shared/ui/crm-dictionaries.module.css';

type PendingDelete =
  | { kind: 'pipeline'; pipeline: DealPipeline }
  | { kind: 'stage'; stage: DealStage };

/** Вкладка «Воронки и стадии»: CRUD, reorder, группы, auto-won/auto-lost, preview. */
export function CrmPipelinesTab() {
  const pipelinesQuery = useDealPipelinesQuery();
  const deletePipeline = useDeleteDealPipelineMutation();
  const deleteStage = useDeleteDealStageMutation();
  const reorderStages = useReorderDealStagesMutation();

  const [pipelineModal, setPipelineModal] = useState<{ open: boolean; pipeline: DealPipeline | null }>({
    open: false,
    pipeline: null,
  });
  const [stageModal, setStageModal] = useState<{
    open: boolean;
    pipelineId: number | null;
    stage: DealStage | null;
  }>({ open: false, pipelineId: null, stage: null });
  const [pendingDelete, setPendingDelete] = useState<PendingDelete | null>(null);
  const [previewPipelineId, setPreviewPipelineId] = useState<number | null>(null);

  const handleError = (error: unknown, fallback: string) => {
    if (error instanceof ApiError && error.status === 409) notifyConflict(error.message);
    else notifyError(fallback, errorToMessage(error));
  };

  const confirmDelete = async () => {
    if (!pendingDelete) return;
    try {
      if (pendingDelete.kind === 'pipeline') {
        await deletePipeline.mutateAsync(pendingDelete.pipeline.id);
        notifySuccess('Воронка удалена', pendingDelete.pipeline.name);
      } else {
        await deleteStage.mutateAsync(pendingDelete.stage.id);
        notifySuccess('Стадия удалена', pendingDelete.stage.name);
      }
      setPendingDelete(null);
    } catch (error) {
      handleError(error, 'Не удалось удалить');
    }
  };

  const moveStage = async (pipeline: DealPipeline, stageId: number, direction: -1 | 1) => {
    const ids = pipeline.stages.map((stage) => stage.id);
    const index = ids.indexOf(stageId);
    const target = index + direction;
    if (index < 0 || target < 0 || target >= ids.length) return;
    const next = [...ids];
    const [moved] = next.splice(index, 1);
    next.splice(target, 0, moved);
    try {
      await reorderStages.mutateAsync({ pipelineId: pipeline.id, stageIds: next });
      notifySuccess('Порядок стадий сохранён');
    } catch (error) {
      handleError(error, 'Не удалось изменить порядок стадий');
    }
  };

  if (pipelinesQuery.isLoading) return <SectionLoader />;
  if (pipelinesQuery.isError) {
    return (
      <ErrorState
        message={errorToMessage(pipelinesQuery.error)}
        onRetry={() => void pipelinesQuery.refetch()}
      />
    );
  }

  const pipelines = pipelinesQuery.data ?? [];

  return (
    <div className={styles.page}>
      <ContentCard className={styles.section}>
        <div className={styles.sectionHeader}>
          <div>
            <Text className={styles.sectionTitle}>Воронки и стадии</Text>
            <div className={styles.hint}>
              Группы стадий: «В работе», «Успех», «Провал». В каждой группе может быть любое число стадий.
            </div>
          </div>
          <Button
            view="action"
            onClick={() => setPipelineModal({ open: true, pipeline: null })}
            qa="crm-pipeline-create"
          >
            <Plus width={16} height={16} />
            Новая воронка
          </Button>
        </div>

        {pipelines.length === 0 ? (
          <EmptyState title="Воронок пока нет" description="Создайте первую воронку и стадии" />
        ) : (
          <div className={styles.pipelineList}>
            {pipelines.map((pipeline) => {
              const autoWon = pipeline.stages.find((stage) => stage.id === pipeline.autoWonStageId);
              const autoLost = pipeline.stages.find((stage) => stage.id === pipeline.autoLostStageId);
              return (
                <section key={pipeline.id} className={styles.pipeline} data-qa={`crm-pipeline-${pipeline.id}`}>
                  <div className={styles.pipelineHeader}>
                    <span className={styles.pipelineName}>{pipeline.name}</span>
                    {pipeline.isDefault ? <Label size="xs" theme="info">по умолчанию</Label> : null}
                    <Label size="xs">{pipeline.dealsCount} сделок</Label>
                    {autoWon ? <Label size="xs" theme="success">Авто-успех: {autoWon.name}</Label> : null}
                    {autoLost ? <Label size="xs" theme="danger">Авто-провал: {autoLost.name}</Label> : null}
                    <span className={styles.pipelineSpacer} />
                    <div className={styles.rowActions}>
                      <Button
                        view="flat"
                        size="s"
                        onClick={() => setPreviewPipelineId(pipeline.id)}
                        qa={`crm-pipeline-preview-${pipeline.id}`}
                      >
                        Проверить авто-провал
                      </Button>
                      <Button
                        view="flat"
                        size="s"
                        onClick={() => setPipelineModal({ open: true, pipeline })}
                        aria-label="Изменить воронку"
                        qa={`crm-pipeline-edit-${pipeline.id}`}
                      >
                        <Pencil width={16} height={16} />
                      </Button>
                      <Button
                        view="flat-danger"
                        size="s"
                        onClick={() => setPendingDelete({ kind: 'pipeline', pipeline })}
                        aria-label="Удалить воронку"
                        qa={`crm-pipeline-delete-${pipeline.id}`}
                      >
                        <TrashBin width={16} height={16} />
                      </Button>
                    </div>
                  </div>

                  <div className={styles.stageList}>
                    {pipeline.stages.length === 0 ? (
                      <div className={styles.emptyStage}>Стадий нет</div>
                    ) : (
                      pipeline.stages.map((stage, index) => (
                        <div key={stage.id} className={styles.stageRow} data-qa={`crm-stage-${stage.id}`}>
                          <span
                            className={styles.stageColor}
                            style={{ background: stage.color ?? 'var(--g-color-base-brand)' }}
                            aria-hidden
                          />
                          <span className={styles.stageName}>{stage.name}</span>
                          <Label size="xs" theme={stage.group === 'won' ? 'success' : stage.group === 'lost' ? 'danger' : 'normal'}>
                            {DEAL_STAGE_GROUP_LABELS[stage.group]}
                          </Label>
                          <span className={styles.stageMeta}>{stage.dealsCount ?? 0} сделок</span>
                          <div className={styles.rowActions}>
                            <Button
                              view="flat"
                              size="s"
                              disabled={index === 0 || reorderStages.isPending}
                              onClick={() => void moveStage(pipeline, stage.id, -1)}
                              aria-label="Выше"
                            >
                              <ArrowUp width={14} height={14} />
                            </Button>
                            <Button
                              view="flat"
                              size="s"
                              disabled={index === pipeline.stages.length - 1 || reorderStages.isPending}
                              onClick={() => void moveStage(pipeline, stage.id, 1)}
                              aria-label="Ниже"
                            >
                              <ArrowDown width={14} height={14} />
                            </Button>
                            <Button
                              view="flat"
                              size="s"
                              onClick={() => setStageModal({ open: true, pipelineId: pipeline.id, stage })}
                              aria-label="Изменить стадию"
                              qa={`crm-stage-edit-${stage.id}`}
                            >
                              <Pencil width={14} height={14} />
                            </Button>
                            <Button
                              view="flat-danger"
                              size="s"
                              onClick={() => setPendingDelete({ kind: 'stage', stage })}
                              aria-label="Удалить стадию"
                              qa={`crm-stage-delete-${stage.id}`}
                            >
                              <TrashBin width={14} height={14} />
                            </Button>
                          </div>
                        </div>
                      ))
                    )}
                  </div>

                  <div>
                    <Button
                      view="outlined"
                      size="s"
                      onClick={() => setStageModal({ open: true, pipelineId: pipeline.id, stage: null })}
                      qa={`crm-stage-create-${pipeline.id}`}
                    >
                      <Plus width={14} height={14} />
                      Добавить стадию
                    </Button>
                  </div>
                </section>
              );
            })}
          </div>
        )}
      </ContentCard>

      <PipelineFormModal
        open={pipelineModal.open}
        pipeline={pipelineModal.pipeline}
        onClose={() => setPipelineModal({ open: false, pipeline: null })}
      />
      <StageFormModal
        open={stageModal.open}
        pipelineId={stageModal.pipelineId}
        stage={stageModal.stage}
        onClose={() => setStageModal({ open: false, pipelineId: null, stage: null })}
      />
      <DealAutomationPreviewModal
        open={previewPipelineId !== null}
        pipelineId={previewPipelineId}
        onClose={() => setPreviewPipelineId(null)}
      />
      <ConfirmDialog
        open={pendingDelete !== null}
        title={pendingDelete?.kind === 'pipeline' ? 'Удалить воронку?' : 'Удалить стадию?'}
        message={
          pendingDelete?.kind === 'pipeline'
            ? `Воронка «${pendingDelete.pipeline.name}» будет удалена. Если в ней есть сделки, сервер вернёт 409.`
            : `Стадия «${pendingDelete?.stage.name ?? ''}» будет удалена. Если она используется, сервер вернёт 409.`
        }
        confirmLabel="Удалить"
        danger
        loading={deletePipeline.isPending || deleteStage.isPending}
        onConfirm={() => void confirmDelete()}
        onClose={() => setPendingDelete(null)}
      />
    </div>
  );
}
