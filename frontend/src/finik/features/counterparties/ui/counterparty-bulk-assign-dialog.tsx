/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useMemo, useState } from 'react';
import { Select, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { User } from '../../../entities/user';

function userDisplayName(user: User): string {
  const name = [user.lastName, user.firstName, user.middleName]
    .filter((part): part is string => Boolean(part && part.trim() !== ''))
    .join(' ')
    .trim();
  return name !== '' ? name : user.email;
}

export interface CounterpartyBulkAssignDialogProps {
  open: boolean;
  selectedCount: number;
  users: User[];
  loading?: boolean;
  onClose: () => void;
  onConfirm: (responsibleUserId: number | null, isAvailableForAll: boolean) => Promise<void> | void;
}

/** Назначение ответственного выбранным контрагентам. */
export function CounterpartyBulkAssignDialog({
  open,
  selectedCount,
  users,
  loading = false,
  onClose,
  onConfirm,
}: CounterpartyBulkAssignDialogProps) {
  const [value, setValue] = useState('all');

  const options = useMemo(
    () => [
      { value: 'all', content: 'Доступен для всех' },
      ...users.map((user) => ({ value: user.userId, content: userDisplayName(user) })),
    ],
    [users],
  );

  const confirm = async () => {
    if (value === 'all') {
      await onConfirm(null, true);
      return;
    }
    const id = Number(value);
    if (Number.isFinite(id) && id > 0) {
      await onConfirm(id, false);
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="m" qa="counterparty-bulk-assign-dialog">
      <Dialog.Header caption="Назначить ответственного" subtitle={`Выбрано контрагентов: ${selectedCount}`} />
      <Dialog.Body>
        <div style={{ display: 'grid', gap: 'var(--g-spacing-3)' }}>
          <Text color="secondary">
            Выберите ответственного или откройте доступ для всех пользователей. Изменения применятся к
            каждой выбранной карточке.
          </Text>
          <Select
            label="Ответственный"
            width="max"
            value={[value]}
            options={options}
            onUpdate={(values) => setValue(values[0] ?? 'all')}
            qa="counterparty-bulk-assign-select"
          />
          {users.length === 0 ? (
            <Text color="secondary" variant="caption-1">
              Список пользователей недоступен — можно открыть доступ для всех.
            </Text>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void confirm()}
        loading={loading}
        textButtonCancel="Отмена"
        textButtonApply="Назначить"
        propsButtonApply={{ qa: 'counterparty-bulk-assign-confirm' }}
        propsButtonCancel={{ qa: 'counterparty-bulk-assign-cancel' }}
      />
    </Dialog>
  );
}
