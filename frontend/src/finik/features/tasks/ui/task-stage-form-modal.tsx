/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* eslint-disable react-hooks/set-state-in-effect -- форма сбрасывается при открытии модалки/смене стадии */

import { useEffect, useState } from 'react';
import { NumberInput, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { TaskStage } from '../../../entities/task-stage';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyConflict, notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useCreateTaskStageMutation,
  useUpdateTaskStageMutation,
} from '../api/tasks-api';
import styles from './task-types-settings.module.css';

const DEFAULT_COLOR = '#2563EB';

export function TaskStageFormModal({
  open,
  workspaceId,
  stage,
  onClose,
}: {
  open: boolean;
  workspaceId: number;
  stage: TaskStage | null;
  onClose: () => void;
}) {
  const createMutation = useCreateTaskStageMutation();
  const updateMutation = useUpdateTaskStageMutation();
  const [name, setName] = useState('');
  const [color, setColor] = useState(DEFAULT_COLOR);
  const [sortOrder, setSortOrder] = useState<number | null>(null);
  const [nameError, setNameError] = useState<string | null>(null);

  useEffect(() => {
    if (!open) return;
    setName(stage?.name ?? '');
    setColor(stage?.color ?? DEFAULT_COLOR);
    setSortOrder(stage?.sortOrder ?? null);
    setNameError(null);
  }, [open, stage]);

  const save = async () => {
    const trimmed = name.trim();
    if (trimmed === '') return;
    const payload = {
      name: trimmed,
      color,
      ...(sortOrder !== null ? { sortOrder } : {}),
    };

    try {
      if (stage) {
        await updateMutation.mutateAsync({ id: stage.id, payload });
        notifySuccess('Стадия обновлена', trimmed);
      } else {
        await createMutation.mutateAsync({ workspaceId, ...payload });
        notifySuccess('Стадия создана', trimmed);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 409) {
          const message = 'Стадия с таким названием уже есть в этом пространстве.';
          setNameError(message);
          notifyConflict(error.message || message);
          return;
        }
        if (error.status === 422) {
          const nameMessages = error.errorData['name'];
          if (nameMessages && nameMessages.length > 0) {
            setNameError(nameMessages.join(' '));
            return;
          }
        }
      }
      notifyError('Не удалось сохранить стадию', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="s" qa="task-stage-dialog">
      <Dialog.Header caption={stage ? 'Изменить стадию' : 'Новая стадия'} />
      <Dialog.Body>
        <div className={styles.formGrid}>
          <div className={styles.span2}>
            <TextInput
              label="Название"
              value={name}
              onUpdate={(value) => {
                setName(value);
                setNameError(null);
              }}
              controlProps={{ maxLength: 128 }}
              validationState={nameError ? 'invalid' : undefined}
              errorMessage={nameError ?? undefined}
              qa="task-stage-name"
            />
          </div>
          <div className={styles.colorField}>
            <input
              type="color"
              className={styles.colorInput}
              value={color}
              onChange={(event) => setColor(event.target.value)}
              aria-label="Цвет стадии"
              data-qa="task-stage-color"
            />
            <span className={styles.colorValue}>{color}</span>
          </div>
          <NumberInput
            label="Порядок"
            value={sortOrder}
            onUpdate={(value) => setSortOrder(value)}
            min={0}
            step={1}
            allowDecimal={false}
            qa="task-stage-sort-order"
          />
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
          qa: 'task-stage-submit',
        }}
      />
    </Dialog>
  );
}
