/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useMemo, useState } from 'react';
import { Checkbox, Dialog, Select, TextInput, Tooltip } from '@gravity-ui/uikit';
import type { Counterparty } from '../../../entities/counterparty';
import type { User } from '../../../entities/user';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useUsersQuery } from '../../auth/api/auth-api';
import { useAuthStore } from '../../auth/model/auth-store';
import {
  useUpdateCounterpartyMutation,
  type UpdateCounterpartyPayload,
} from './counterparty-mutations';
import styles from './counterparty-sections.module.css';

type FieldKey =
  | 'name'
  | 'inn'
  | 'kpp'
  | 'ogrn'
  | 'accountNumber'
  | 'bankName'
  | 'bik'
  | 'correspondentAccount';

const TEXT_FIELDS: Array<{ key: FieldKey; label: string; placeholder?: string }> = [
  { key: 'name', label: 'Название', placeholder: 'ООО «Ромашка»' },
  { key: 'inn', label: 'ИНН', placeholder: '10 или 12 цифр' },
  { key: 'kpp', label: 'КПП', placeholder: '9 цифр' },
  { key: 'ogrn', label: 'ОГРН', placeholder: '13 или 15 цифр' },
  { key: 'accountNumber', label: 'Расчётный счёт', placeholder: '20 цифр' },
  { key: 'bankName', label: 'Банк', placeholder: 'Название банка' },
  { key: 'bik', label: 'БИК', placeholder: '9 цифр' },
  { key: 'correspondentAccount', label: 'Корр. счёт', placeholder: '20 цифр' },
];

function userDisplayName(user: User): string {
  const name = [user.lastName, user.firstName, user.middleName]
    .filter((part): part is string => Boolean(part && part.trim() !== ''))
    .join(' ')
    .trim();
  return name !== '' ? name : user.email;
}

interface CounterpartyEditDialogProps {
  open: boolean;
  counterparty: Counterparty;
  onClose: () => void;
}

/** Редактирование реквизитов контрагента через PATCH /counterparties/{id}. */
export function CounterpartyEditDialog({ open, counterparty, onClose }: CounterpartyEditDialogProps) {
  if (!open) return null;
  return <CounterpartyEditDialogContent counterparty={counterparty} onClose={onClose} />;
}

function CounterpartyEditDialogContent({
  counterparty,
  onClose,
}: {
  counterparty: Counterparty;
  onClose: () => void;
}) {
  const update = useUpdateCounterpartyMutation(counterparty.id);
  const canReadUsers = useAuthStore((state) => state.grants.users === true);
  const users = useUsersQuery(canReadUsers);
  const [responsibleUserId, setResponsibleUserId] = useState<number | null>(
    counterparty.responsibleUserId ?? null,
  );
  const [availableForAll, setAvailableForAll] = useState(counterparty.isAvailableForAll ?? true);
  const responsibleLocked = !canReadUsers || users.isError;
  const responsibleDisabled = responsibleLocked || availableForAll;
  const responsibleTooltip = responsibleLocked
    ? 'Доступно только администратору.'
    : availableForAll
      ? 'Не требуется, если доступен для всех'
      : undefined;
  const responsibleOptions = useMemo(
    () => [
      { value: 'none', content: 'Не назначен' },
      ...(users.data ?? []).map((user) => ({ value: user.userId, content: userDisplayName(user) })),
    ],
    [users.data],
  );
  const [values, setValues] = useState<Record<FieldKey, string>>({
    name: counterparty.name,
    inn: counterparty.inn ?? '',
    kpp: counterparty.kpp ?? '',
    ogrn: counterparty.ogrn ?? '',
    accountNumber: counterparty.accountNumber ?? '',
    bankName: counterparty.bankName ?? '',
    bik: counterparty.bik ?? '',
    correspondentAccount: counterparty.correspondentAccount ?? '',
  });
  const [nameError, setNameError] = useState<string | null>(null);

  const setField = (key: FieldKey, value: string) => {
    setValues((previous) => ({ ...previous, [key]: value }));
    if (key === 'name' && nameError) setNameError(null);
  };

  const submit = async () => {
    const name = values.name.trim();
    if (name === '') {
      setNameError('Укажите название контрагента');
      return;
    }

    const payload: UpdateCounterpartyPayload = {};
    if (name !== counterparty.name) payload.name = name;
    for (const { key } of TEXT_FIELDS) {
      if (key === 'name') continue;
      const next = values[key].trim();
      const current = counterparty[key] ?? '';
      if (next !== current) payload[key] = next === '' ? null : next;
    }
    const nextResponsibleId = availableForAll ? null : responsibleUserId;
    if (nextResponsibleId !== counterparty.responsibleUserId) {
      payload.responsibleUserId = nextResponsibleId;
    }
    if (availableForAll !== counterparty.isAvailableForAll) {
      payload.isAvailableForAll = availableForAll;
    }

    if (Object.keys(payload).length === 0) {
      onClose();
      return;
    }

    try {
      await update.mutateAsync(payload);
      notifySuccess('Контрагент сохранён');
      onClose();
    } catch (error) {
      notifyError(
        'Не удалось сохранить контрагента',
        error instanceof Error ? error.message : undefined,
      );
    }
  };

  return (
    <Dialog
      open
      onClose={onClose}
      size="l"
      aria-label="Редактировать контрагента"
      qa="counterparty-edit-dialog"
    >
      <Dialog.Header caption="Редактировать контрагента" />
      <Dialog.Body>
        <div className={styles.stack} data-qa="counterparty-edit-form">
          <TextInput
            label="Название"
            placeholder="ООО «Ромашка»"
            value={values.name}
            onUpdate={(value) => setField('name', value)}
            qa="counterparty-edit-name"
            validationState={nameError ? 'invalid' : undefined}
            errorMessage={nameError ?? undefined}
          />
          <div className={styles.formGrid}>
            <div className={styles.legalEntityField}>
              <Tooltip content={responsibleTooltip} disablePortal>
                <div>
                  <Select
                    label="Ответственный пользователь"
                    size="m"
                    width="max"
                    value={[responsibleLocked || responsibleUserId === null ? 'none' : String(responsibleUserId)]}
                    options={responsibleOptions}
                    onUpdate={(value) => {
                      const next = value[0] ?? 'none';
                      setResponsibleUserId(next === 'none' ? null : Number(next));
                    }}
                    placeholder="Выберите ответственного"
                    disabled={responsibleDisabled}
                    qa="counterparty-edit-responsible"
                  />
                </div>
              </Tooltip>
            </div>
            <div className={styles.legalEntityField}>
              <Tooltip content={responsibleLocked ? 'Доступно только администратору.' : undefined} disablePortal>
                <div>
                  <Checkbox
                    checked={availableForAll}
                    onUpdate={setAvailableForAll}
                    disabled={responsibleLocked}
                    content="Доступен для всех пользователей"
                    qa="counterparty-edit-available-all"
                  />
                </div>
              </Tooltip>
            </div>
            {TEXT_FIELDS.filter(({ key }) => key !== 'name').map(({ key, label, placeholder }) => (
              <TextInput
                key={key}
                label={label}
                placeholder={placeholder}
                value={values[key]}
                onUpdate={(value) => setField(key, value)}
                qa={`counterparty-edit-${key}`}
              />
            ))}
          </div>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        propsButtonApply={{ view: 'action', loading: update.isPending, qa: 'counterparty-edit-submit' }}
        textButtonApply="Сохранить"
        textButtonCancel="Отмена"
      />
    </Dialog>
  );
}
