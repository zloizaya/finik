'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Text } from '@gravity-ui/uikit';
import type { DealPipeline, DealStage } from '../../../entities/deal';
import styles from './deal-detail.module.css';

export interface DealProgressStepsProps {
  pipeline: DealPipeline | null;
  stageId: number;
  disabled: boolean;
  onChangeStage: (stage: DealStage) => void;
}

/**
 * Компактная горизонтальная шкала стадий воронки.
 * Прокручивается по горизонтали без видимой полосы прокрутки.
 */
export function DealProgressSteps({ pipeline, stageId, disabled, onChangeStage }: DealProgressStepsProps) {
  if (!pipeline || pipeline.stages.length === 0) {
    return <Text color="secondary">Стадии не настроены</Text>;
  }

  const stages = [...pipeline.stages].sort((a, b) => a.sortOrder - b.sortOrder);

  return (
    <div className={styles.stageProgress} data-qa="deal-stage-progress">
      <div className={styles.stageTrack} data-qa="deal-progress">
        {stages.map((stage, index) => {
          const current = stage.id === stageId;
          const isAuto =
            (stage.group === 'won' && pipeline.autoWonStageId === stage.id) ||
            (stage.group === 'lost' && pipeline.autoLostStageId === stage.id);
          const groupClass =
            stage.group === 'won'
              ? styles.stageButtonWon
              : stage.group === 'lost'
                ? styles.stageButtonLost
                : styles.stageButtonOpen;

          return (
            <div key={stage.id} className={styles.stageItem}>
              {index > 0 ? <span className={styles.stageConnector} aria-hidden /> : null}
              <button
                type="button"
                className={[styles.stageButton, groupClass, current ? styles.stageButtonCurrent : '']
                  .filter(Boolean)
                  .join(' ')}
                disabled={disabled || current}
                onClick={() => onChangeStage(stage)}
                aria-pressed={current}
                title={isAuto ? 'Стадия автоматизации' : undefined}
                data-qa={`deal-progress-stage-${stage.id}`}
              >
                <span className={styles.stageDot} aria-hidden />
                <span className={styles.stageName}>{stage.name}</span>
                {isAuto ? <span className={styles.stageAuto}>авто</span> : null}
              </button>
            </div>
          );
        })}
      </div>
    </div>
  );
}
