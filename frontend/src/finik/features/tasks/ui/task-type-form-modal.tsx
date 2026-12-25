/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* eslint-disable react-hooks/set-state-in-effect -- форма сбрасывается при открытии модалки/смене типа */

import { useEffect, useState } from 'react';
import { Checkbox, NumberInput, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { TaskType } from '../../../entities/task-type';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyConflict, notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useCreateTaskTypeMutation,
  useUpdateTaskTypeMutation,
} from '../api/tasks-api';
import styles from './task-types-settings.module.css';

const DEFAULT_COLOR = '#4f8cff';

export function TaskTypeFormModal({
  open,
  type,
  onClose,
}: {
  open: boolean;
  type: TaskType | null;
  onClose: () => void;
}) {
  const createMutation = useCreateTaskTypeMutation();
  const updateMutation = useUpdateTaskTypeMutation();
  const [name, setName] = useState('');
  const [color, setColor] = useState(DEFAULT_COLOR);
  const [sortOrder, setSortOrder] = useState<number | null>(null);
  const [isActive, setIsActive] = useState(true);
  const [nameError, setNameError] = useState<string | null>(null);

  useEffect(() => {
    if (!open) return;
    setName(type?.name ?? '');
    setColor(type?.color ?? DEFAULT_COLOR);
    setSortOrder(type?.sortOrder ?? null);
    setIsActive(type?.isActive ?? true);
    setNameError(null);
  }, [open, type]);

  const save = async () => {
    const trimmed = name.trim();
    if (trimmed === '') return;

    const payload = {
      name: trimmed,
      color,
      isActive,
      ...(sortOrder !== null ? { sortOrder } : {}),
    };

    try {
      if (type) {
        await updateMutation.mutateAsync({ id: type.id, payload });
        notifySuccess('Тип обновлён', trimmed);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Тип создан', trimmed);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 409) {
          const message = 'Тип с таким названием уже существует.';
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
      notifyError('Не удалось сохранить тип', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="s" qa="task-type-dialog">
      <Dialog.Header caption={type ? 'Изменить тип задачи' : 'Новый тип задачи'} />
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
              qa="task-type-name"
            />
          </div>

          <div className={styles.colorField}>
            <input
              type="color"
              className={styles.colorInput}
              value={color}
              onChange={(event) => setColor(event.target.value)}
              aria-label="Цвет типа"
              data-qa="task-type-color"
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
            qa="task-type-sort-order"
          />

          <div className={styles.span2}>
            <Checkbox
              checked={isActive}
              onUpdate={setIsActive}
              content="Активный"
              qa="task-type-active"
            />
          </div>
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
          qa: 'task-type-submit',
        }}
      />
    </Dialog>
  );
}
