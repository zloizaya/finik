'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* eslint-disable react-hooks/set-state-in-effect -- форма сбрасывается при открытии модалки/загрузке данных */

import { useEffect, useState } from 'react';
import { Checkbox, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { DealType } from '@/finik/entities/deal';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { useCreateDealTypeMutation, useUpdateDealTypeMutation } from '@/finik/features/deals/api/deals-api';
import styles from '@/finik/shared/ui/crm-dictionaries.module.css';

export function DealTypeFormModal({
  open,
  type,
  onClose,
}: {
  open: boolean;
  type: DealType | null;
  onClose: () => void;
}) {
  const createMutation = useCreateDealTypeMutation();
  const updateMutation = useUpdateDealTypeMutation();
  const [name, setName] = useState('');
  const [color, setColor] = useState('#4f8cff');
  const [isActive, setIsActive] = useState(true);

  useEffect(() => {
    if (!open) return;
    setName(type?.name ?? '');
    setColor(type?.color ?? '#4f8cff');
    setIsActive(type?.isActive ?? true);
  }, [open, type]);

  const save = async () => {
    if (name.trim() === '') return;
    try {
      if (type) {
        await updateMutation.mutateAsync({ id: type.id, payload: { name: name.trim(), color, isActive } });
        notifySuccess('Тип обновлён', name.trim());
      } else {
        await createMutation.mutateAsync({ name: name.trim(), color, isActive });
        notifySuccess('Тип создан', name.trim());
      }
      onClose();
    } catch (error) {
      notifyError('Не удалось сохранить тип', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="s" qa="crm-deal-type-dialog">
      <Dialog.Header caption={type ? 'Изменить тип' : 'Новый тип сделки'} />
      <Dialog.Body>
        <div className={styles.formGrid}>
          <div className={styles.span2}>
            <TextInput label="Название" value={name} onUpdate={setName} qa="crm-deal-type-name" />
          </div>
          <div className={styles.colorField}>
            <input
              type="color"
              className={styles.colorInput}
              value={color}
              onChange={(event) => setColor(event.target.value)}
              aria-label="Цвет типа"
            />
            <span className={styles.colorValue}>{color}</span>
          </div>
          <div className={styles.span2}>
            <Checkbox checked={isActive} onUpdate={setIsActive} content="Активный" qa="crm-deal-type-active" />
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
          qa: 'crm-deal-type-submit',
        }}
      />
    </Dialog>
  );
}
