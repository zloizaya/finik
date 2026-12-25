'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* eslint-disable react-hooks/set-state-in-effect -- форма сбрасывается при открытии модалки/загрузке данных */

import { useEffect, useState } from 'react';
import { Checkbox, Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { DealPipeline } from '@/finik/entities/deal';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { useCreateDealPipelineMutation, useUpdateDealPipelineMutation } from '@/finik/features/deals/api/deals-api';
import styles from '@/finik/shared/ui/crm-dictionaries.module.css';

export interface PipelineFormModalProps {
  open: boolean;
  pipeline: DealPipeline | null;
  onClose: () => void;
}

/** Форма воронки: имя, default, auto-won/auto-lost стадии. */
export function PipelineFormModal({ open, pipeline, onClose }: PipelineFormModalProps) {
  const createMutation = useCreateDealPipelineMutation();
  const updateMutation = useUpdateDealPipelineMutation();
  const [name, setName] = useState('');
  const [isDefault, setIsDefault] = useState(false);
  const [autoWon, setAutoWon] = useState('');
  const [autoLost, setAutoLost] = useState('');

  useEffect(() => {
    if (!open) return;
    setName(pipeline?.name ?? '');
    setIsDefault(pipeline?.isDefault ?? false);
    setAutoWon(pipeline?.autoWonStageId ? String(pipeline.autoWonStageId) : '');
    setAutoLost(pipeline?.autoLostStageId ? String(pipeline.autoLostStageId) : '');
  }, [open, pipeline]);

  const wonStages = (pipeline?.stages ?? []).filter((stage) => stage.group === 'won');
  const lostStages = (pipeline?.stages ?? []).filter((stage) => stage.group === 'lost');

  const save = async () => {
    if (name.trim() === '') return;
    const payload = {
      name: name.trim(),
      isDefault,
      autoWonStageId: autoWon === '' ? null : Number(autoWon),
      autoLostStageId: autoLost === '' ? null : Number(autoLost),
    };
    try {
      if (pipeline) {
        await updateMutation.mutateAsync({ id: pipeline.id, payload });
        notifySuccess('Воронка обновлена', payload.name);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Воронка создана', payload.name);
      }
      onClose();
    } catch (error) {
      notifyError('Не удалось сохранить воронку', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="m" qa="crm-pipeline-dialog">
      <Dialog.Header caption={pipeline ? 'Изменить воронку' : 'Новая воронка'} />
      <Dialog.Body>
        <div className={styles.formGrid}>
          <div className={styles.span2}>
            <TextInput label="Название" value={name} onUpdate={setName} qa="crm-pipeline-name" />
          </div>
          <div className={styles.span2}>
            <Checkbox
              checked={isDefault}
              onUpdate={setIsDefault}
              content="Воронка по умолчанию"
              qa="crm-pipeline-default"
            />
          </div>
          <Select
            label="Стадия авто-успеха"
            width="max"
            value={autoWon === '' ? [] : [autoWon]}
            onUpdate={(values) => setAutoWon(values[0] ?? '')}
            placeholder="Выключено"
            disabled={!pipeline || wonStages.length === 0}
            qa="crm-pipeline-auto-won"
          >
            {wonStages.map((stage) => (
              <Select.Option key={stage.id} value={String(stage.id)}>
                {stage.name}
              </Select.Option>
            ))}
          </Select>
          <Select
            label="Стадия авто-провала"
            width="max"
            value={autoLost === '' ? [] : [autoLost]}
            onUpdate={(values) => setAutoLost(values[0] ?? '')}
            placeholder="Выключено"
            disabled={!pipeline || lostStages.length === 0}
            qa="crm-pipeline-auto-lost"
          >
            {lostStages.map((stage) => (
              <Select.Option key={stage.id} value={String(stage.id)}>
                {stage.name}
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
          qa: 'crm-pipeline-submit',
        }}
      />
    </Dialog>
  );
}
