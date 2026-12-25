/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

/* eslint-disable react-hooks/set-state-in-effect -- форма сбрасывается при открытии модалки */

import { useEffect, useState } from 'react';
import { Checkbox, NumberInput, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyConflict, notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { type AbsenceType } from '../../../entities/absence';
import {
  useCreateAbsenceTypeMutation,
  useUpdateAbsenceTypeMutation,
} from '../api/absences-api';
import styles from './absences.module.css';

const DEFAULT_COLOR = '#4f8cff';

function suggestedCode(): string {
  return `custom_${Math.random().toString(36).slice(2, 8)}`;
}

/** Создание/редактирование типа отсутствия (admin-only). */
export function AbsenceTypeFormModal({
  open,
  type,
  onClose,
}: {
  open: boolean;
  type: AbsenceType | null;
  onClose: () => void;
}) {
  const createMutation = useCreateAbsenceTypeMutation();
  const updateMutation = useUpdateAbsenceTypeMutation();

  const [name, setName] = useState('');
  const [code, setCode] = useState('');
  const [color, setColor] = useState(DEFAULT_COLOR);
  const [sortOrder, setSortOrder] = useState<number | null>(null);
  const [isActive, setIsActive] = useState(true);
  const [nameError, setNameError] = useState<string | null>(null);
  const [codeError, setCodeError] = useState<string | null>(null);

  useEffect(() => {
    if (!open) return;
    setName(type?.name ?? '');
    setCode(type?.code ?? suggestedCode());
    setColor(type?.color ?? DEFAULT_COLOR);
    setSortOrder(type?.sortOrder ?? null);
    setIsActive(type?.isActive ?? true);
    setNameError(null);
    setCodeError(null);
  }, [open, type]);

  const save = async () => {
    const trimmedName = name.trim();
    const trimmedCode = code.trim().toLowerCase();
    setNameError(null);
    setCodeError(null);

    if (trimmedName === '') {
      setNameError('Укажите название типа.');
      return;
    }
    if (!/^[a-z][a-z0-9_]{0,31}$/.test(trimmedCode)) {
      setCodeError('Код: латинские буквы, цифры и _, начинается с буквы (до 32 символов).');
      return;
    }

    const payload = {
      name: trimmedName,
      code: trimmedCode,
      color,
      isActive,
      ...(sortOrder !== null ? { sortOrder } : {}),
    };

    try {
      if (type !== null) {
        await updateMutation.mutateAsync({ id: type.id, payload });
        notifySuccess('Тип обновлён', trimmedName);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Тип создан', trimmedName);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 409) {
          setCodeError('Тип с таким кодом уже существует.');
          notifyConflict(error.message);
          return;
        }
        if (error.status === 422) {
          const nameMessages = error.errorData['name'];
          const codeMessages = error.errorData['code'];
          if (nameMessages && nameMessages.length > 0) setNameError(nameMessages.join(' '));
          if (codeMessages && codeMessages.length > 0) setCodeError(codeMessages.join(' '));
          if ((nameMessages?.length ?? 0) > 0 || (codeMessages?.length ?? 0) > 0) return;
        }
      }
      notifyError('Не удалось сохранить тип', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="s" qa="absence-type-dialog">
      <Dialog.Header caption={type ? 'Изменить тип отсутствия' : 'Новый тип отсутствия'} />
      <Dialog.Body>
        <div className={styles.formGrid}>
          <div className={styles.formFieldFull}>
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
              qa="absence-type-name"
            />
          </div>

          <div className={styles.formFieldFull}>
            <TextInput
              label="Код"
              value={code}
              onUpdate={(value) => {
                setCode(value);
                setCodeError(null);
              }}
              controlProps={{ maxLength: 32 }}
              validationState={codeError ? 'invalid' : undefined}
              errorMessage={codeError ?? undefined}
              qa="absence-type-code"
            />
          </div>

          <div className={styles.colorField}>
            <input
              type="color"
              className={styles.colorInput}
              value={color}
              onChange={(event) => setColor(event.target.value)}
              aria-label="Цвет типа"
              data-qa="absence-type-color"
            />
            <span className={styles.colorValue}>{color}</span>
          </div>

          <NumberInput
            label="Порядок"
            value={sortOrder}
            onUpdate={(value) => setSortOrder(value)}
            min={0}
            step={10}
            allowDecimal={false}
            qa="absence-type-sort-order"
          />

          <div className={styles.formFieldFull}>
            <Checkbox
              checked={isActive}
              onUpdate={setIsActive}
              content="Активный"
              qa="absence-type-active"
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
          disabled: name.trim() === '' || code.trim() === '',
          view: 'action',
          qa: 'absence-type-submit',
        }}
      />
    </Dialog>
  );
}
