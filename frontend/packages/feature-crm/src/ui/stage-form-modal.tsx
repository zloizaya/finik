'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* eslint-disable react-hooks/set-state-in-effect -- форма сбрасывается при открытии модалки/загрузке данных */

import { useEffect, useState } from 'react';
import { Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DEAL_STAGE_GROUP_LABELS, DEAL_STAGE_GROUPS, type DealStage, type DealStageGroup } from '@/finik/entities/deal';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { useCreateDealStageMutation, useUpdateDealStageMutation } from '@/finik/features/deals/api/deals-api';
import styles from '@/finik/shared/ui/crm-dictionaries.module.css';

export interface StageFormModalProps {
  open: boolean;
  pipelineId: number | null;
  stage: DealStage | null;
  onClose: () => void;
}

/** Форма стадии: имя, цвет, группа («В работе/Успех/Провал»). */
export function StageFormModal({ open, pipelineId, stage, onClose }: StageFormModalProps) {
  const createMutation = useCreateDealStageMutation();
  const updateMutation = useUpdateDealStageMutation();
  const [name, setName] = useState('');
  const [color, setColor] = useState('#4f8cff');
  const [group, setGroup] = useState<DealStageGroup>('open');

  useEffect(() => {
    if (!open) return;
    setName(stage?.name ?? '');
    setColor(stage?.color ?? '#4f8cff');
    setGroup(stage?.group ?? 'open');
  }, [open, stage]);

  const save = async () => {
    if (name.trim() === '' || pipelineId === null) return;
    try {
      if (stage) {
        await updateMutation.mutateAsync({ id: stage.id, payload: { name: name.trim(), color, group } });
        notifySuccess('Стадия обновлена', name.trim());
      } else {
        await createMutation.mutateAsync({ pipelineId, name: name.trim(), color, group });
        notifySuccess('Стадия создана', name.trim());
      }
      onClose();
    } catch (error) {
      notifyError('Не удалось сохранить стадию', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="m" qa="crm-stage-dialog">
      <Dialog.Header caption={stage ? 'Изменить стадию' : 'Новая стадия'} />
      <Dialog.Body>
        <div className={styles.formGrid}>
          <div className={styles.span2}>
            <TextInput label="Название" value={name} onUpdate={setName} qa="crm-stage-name" />
          </div>
          <div>
            <div className={styles.colorField}>
              <input
                type="color"
                className={styles.colorInput}
                value={color}
                onChange={(event) => setColor(event.target.value)}
                aria-label="Цвет стадии"
              />
              <span className={styles.colorValue}>{color}</span>
            </div>
          </div>
          <Select
            label="Группа"
            width="max"
            value={[group]}
            onUpdate={(values) => setGroup((values[0] as DealStageGroup) ?? 'open')}
            qa="crm-stage-group"
          >
            {DEAL_STAGE_GROUPS.map((value) => (
              <Select.Option key={value} value={value}>
                {DEAL_STAGE_GROUP_LABELS[value]}
              </Select.Option>
            ))}
          </Select>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Отмена"
        textButtonApply="Сохранить"
        onClickButtonApply={() => void save()}
        propsButtonApply={{
          loading: createMutation.isPending || updateMutation.isPending,
          disabled: name.trim() === '',
          qa: 'crm-stage-submit',
        }}
      />
    </Dialog>
  );
}
