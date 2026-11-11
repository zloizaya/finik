'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Select } from '@gravity-ui/uikit';
import { TrashBin, Xmark } from '@gravity-ui/icons';
import type { DealStage, DealType } from '../../../entities/deal';
import styles from './deals.module.css';

export interface DealBulkBarProps {
  count: number;
  stages: DealStage[];
  types: DealType[];
  busy: boolean;
  onMoveStage: (stageId: number) => void;
  onChangeType: (typeId: number) => void;
  onDelete: () => void;
  onClear: () => void;
}

/** Панель массовых действий над выделенными сделками. */
export function DealBulkBar({
  count,
  stages,
  types,
  busy,
  onMoveStage,
  onChangeType,
  onDelete,
  onClear,
}: DealBulkBarProps) {
  return (
    <div className={styles.bulkBar} role="region" aria-label="Массовые действия" data-qa="deals-bulk-bar">
      <span className={styles.bulkCount}>Выбрано: {count}</span>
      <div className={styles.bulkActions}>
        <div className={styles.bulkStage}>
          <Select
            width="max"
            size="s"
            placeholder="Сменить стадию"
            value={[]}
            onUpdate={(values) => {
              const stageId = Number(values[0]);
              if (Number.isInteger(stageId) && stageId > 0) onMoveStage(stageId);
            }}
            disabled={busy}
            qa="deals-bulk-stage"
          >
            {stages.map((stage) => (
              <Select.Option key={stage.id} value={String(stage.id)}>
                {stage.name}
              </Select.Option>
            ))}
          </Select>
        </div>
        <div className={styles.bulkStage}>
          <Select
            width="max"
            size="s"
            placeholder="Сменить тип"
            value={[]}
            onUpdate={(values) => {
              const typeId = Number(values[0]);
              if (Number.isInteger(typeId) && typeId > 0) onChangeType(typeId);
            }}
            disabled={busy}
            qa="deals-bulk-type"
          >
            {types
              .filter((type) => type.isActive)
              .map((type) => (
                <Select.Option key={type.id} value={String(type.id)}>
                  {type.name}
                </Select.Option>
              ))}
          </Select>
        </div>
        <Button view="outlined-danger" size="s" onClick={onDelete} loading={busy} qa="deals-bulk-delete">
          <TrashBin width={14} height={14} />
          Удалить
        </Button>
        <Button view="flat" size="s" onClick={onClear} disabled={busy} qa="deals-bulk-clear">
          <Xmark width={14} height={14} />
          Снять выбор
        </Button>
      </div>
    </div>
  );
}
