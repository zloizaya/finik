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
import type { DealTag } from '@/finik/entities/deal';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { useCreateDealTagMutation, useUpdateDealTagMutation } from '@/finik/features/deals/api/deals-api';
import styles from '@/finik/shared/ui/crm-dictionaries.module.css';

export function DealTagFormModal({
  open,
  tag,
  onClose,
}: {
  open: boolean;
  tag: DealTag | null;
  onClose: () => void;
}) {
  const createMutation = useCreateDealTagMutation();
  const updateMutation = useUpdateDealTagMutation();
  const [name, setName] = useState('');
  const [color, setColor] = useState('#8f5cff');
  const [isActive, setIsActive] = useState(true);

  useEffect(() => {
    if (!open) return;
    setName(tag?.name ?? '');
    setColor(tag?.color ?? '#8f5cff');
    setIsActive(tag?.isActive ?? true);
  }, [open, tag]);

  const save = async () => {
    if (name.trim() === '') return;
    try {
      if (tag) {
        await updateMutation.mutateAsync({ id: tag.id, payload: { name: name.trim(), color, isActive } });
        notifySuccess('Тег обновлён', name.trim());
      } else {
        await createMutation.mutateAsync({ name: name.trim(), color, isActive });
        notifySuccess('Тег создан', name.trim());
      }
      onClose();
    } catch (error) {
      notifyError('Не удалось сохранить тег', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="s" qa="crm-deal-tag-dialog">
      <Dialog.Header caption={tag ? 'Изменить тег' : 'Новый тег'} />
      <Dialog.Body>
        <div className={styles.formGrid}>
          <div className={styles.span2}>
            <TextInput label="Название" value={name} onUpdate={setName} qa="crm-deal-tag-name" />
          </div>
          <div className={styles.colorField}>
            <input
              type="color"
              className={styles.colorInput}
              value={color}
              onChange={(event) => setColor(event.target.value)}
              aria-label="Цвет тега"
            />
            <span className={styles.colorValue}>{color}</span>
          </div>
          <div className={styles.span2}>
            <Checkbox checked={isActive} onUpdate={setIsActive} content="Активный" qa="crm-deal-tag-active" />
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
          qa: 'crm-deal-tag-submit',
        }}
      />
    </Dialog>
  );
}
