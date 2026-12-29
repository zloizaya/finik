'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Spin, Text, Tooltip } from '@gravity-ui/uikit';
import type { DealPipeline, DealStage } from '../../../entities/deal';
import styles from './deal-detail.module.css';

export interface DealProgressStepsProps {
  pipeline: DealPipeline | null;
  stageId: number;
  disabled: boolean;
  /** Причина недоступности для tooltip (нет прав / идёт сохранение). */
  disabledReason?: string | null;
  /** Этап, на который сейчас сохраняется переход. */
  pendingStageId?: number | null;
  onChangeStage: (stage: DealStage) => void;
}

/**
 * Горизонтальная шкала стадий воронки: текущий этап выделен,
 * клик по другому этапу инициирует смену стадии.
 */
export function DealProgressSteps({
  pipeline,
  stageId,
  disabled,
  disabledReason,
  pendingStageId = null,
  onChangeStage,
}: DealProgressStepsProps) {
  if (!pipeline || pipeline.stages.length === 0) {
    return <Text color="secondary">Стадии не настроены</Text>;
  }

  const stages = [...pipeline.stages].sort((a, b) => a.sortOrder - b.sortOrder);

  return (
    <div className={styles.stageProgress} data-qa="deal-stage-progress">
      <div
        className={styles.stageTrack}
        data-qa="deal-progress"
        role="group"
        aria-label="Этапы сделки"
        aria-busy={pendingStageId !== null || undefined}
      >
        {stages.map((stage, index) => {
          const current = stage.id === stageId;
          const isPending = stage.id === pendingStageId;
          const isAuto =
            (stage.group === 'won' && pipeline.autoWonStageId === stage.id) ||
            (stage.group === 'lost' && pipeline.autoLostStageId === stage.id);
          const groupClass =
            stage.group === 'won'
              ? styles.stageButtonWon
              : stage.group === 'lost'
                ? styles.stageButtonLost
                : styles.stageButtonOpen;
          const buttonDisabled = disabled || current || pendingStageId !== null;
          const tooltip =
            !current && disabled && disabledReason
              ? disabledReason
              : undefined;

          const button = (
            <button
              type="button"
              className={[
                styles.stageButton,
                groupClass,
                current ? styles.stageButtonCurrent : '',
                isPending ? styles.stageButtonPending : '',
              ]
                .filter(Boolean)
                .join(' ')}
              disabled={buttonDisabled}
              onClick={() => onChangeStage(stage)}
              aria-current={current ? 'step' : undefined}
              title={isAuto ? 'Стадия автоматизации' : undefined}
              data-qa={`deal-progress-stage-${stage.id}`}
            >
              {isPending ? (
                <Spin size="xs" className={styles.stageSpin} />
              ) : (
                <span className={styles.stageDot} aria-hidden />
              )}
              <span className={styles.stageName}>{stage.name}</span>
              {isAuto ? <span className={styles.stageAuto}>авто</span> : null}
            </button>
          );

          return (
            <div key={stage.id} className={styles.stageItem}>
              {index > 0 ? <span className={styles.stageConnector} aria-hidden /> : null}
              {tooltip ? (
                <Tooltip content={tooltip} placement="top">
                  <span className={styles.stageTooltipAnchor} tabIndex={0}>
                    {button}
                  </span>
                </Tooltip>
              ) : (
                button
              )}
            </div>
          );
        })}
      </div>
    </div>
  );
}
