/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useEffect, useMemo, useRef, useState } from 'react';
import { Checkbox, Select, TextInput, Tooltip } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { Counterparty } from '../../../entities/counterparty';
import { isCustomFieldVisible } from '../../../entities/custom-field';
import type { User } from '../../../entities/user';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useUsersQuery } from '../../auth/api/auth-api';
import { useAuthStore } from '../../auth/model/auth-store';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { useCustomFieldsQuery } from '../../custom-fields/api/custom-fields-api';
import {
  buildCustomFieldPayload,
  customFieldServerErrors,
  initialCustomFieldFormValues,
} from '../../custom-fields/lib/custom-fields';
import { useCustomReferenceData } from '../../custom-fields/lib/use-custom-reference-data';
import { CustomFieldsSection } from '../../custom-fields/ui/custom-fields-section';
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

  const counterpartyEnabled = useModuleEnabled('counterparty');
  const customFieldsQuery = useCustomFieldsQuery('counterparty', { enabled: counterpartyEnabled });
  const customFieldDefinitions = useMemo(
    () =>
      (customFieldsQuery.data ?? []).filter((field) => isCustomFieldVisible(field, 'form')),
    [customFieldsQuery.data],
  );
  const [customFieldValues, setCustomFieldValues] = useState<Record<string, unknown>>({});
  const [customFieldErrors, setCustomFieldErrors] = useState<Record<string, string>>({});
  const [customFieldsRootError, setCustomFieldsRootError] = useState<string | null>(null);
  const customFieldsInitializedRef = useRef(false);
  const customReferenceData = useCustomReferenceData(
    customFieldDefinitions,
    counterparty.customFields,
  );

  useEffect(() => {
    if (!counterpartyEnabled || !customFieldsQuery.data) return;
    if (customFieldsInitializedRef.current) return;
    setCustomFieldValues(
      initialCustomFieldFormValues(
        customFieldDefinitions,
        counterparty.customFields,
        false,
      ),
    );
    customFieldsInitializedRef.current = true;
  }, [
    counterpartyEnabled,
    customFieldsQuery.data,
    customFieldDefinitions,
    counterparty.customFields,
  ]);

  const showCustomFields =
    counterpartyEnabled &&
    (customFieldsQuery.isLoading ||
      customFieldsQuery.isError ||
      customFieldDefinitions.length > 0);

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

    const customResult = buildCustomFieldPayload(
      customFieldDefinitions,
      customFieldValues,
      counterparty.customFields,
      'edit',
    );
    if (Object.keys(customResult.errors).length > 0) {
      setCustomFieldErrors(customResult.errors);
      setCustomFieldsRootError(null);
      return;
    }
    setCustomFieldErrors({});
    setCustomFieldsRootError(null);
    if (Object.keys(customResult.payload).length > 0) {
      payload.customFields = customResult.payload;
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
      if (error instanceof ApiError && error.isValidationError) {
        const customErrors = customFieldServerErrors(error.errorData);
        if (Object.keys(customErrors.fields).length > 0 || customErrors.root) {
          setCustomFieldErrors(customErrors.fields);
          setCustomFieldsRootError(customErrors.root);
          return;
        }
      }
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
          {showCustomFields ? (
            <CustomFieldsSection
              entityType="counterparty"
              fields={customFieldDefinitions}
              values={customFieldValues}
              errors={customFieldErrors}
              rootError={customFieldsRootError}
              onChange={(code, value) => {
                setCustomFieldValues((previous) => ({ ...previous, [code]: value }));
                setCustomFieldErrors((previous) => {
                  if (!(code in previous)) return previous;
                  const next = { ...previous };
                  delete next[code];
                  return next;
                });
                setCustomFieldsRootError(null);
              }}
              referenceData={customReferenceData}
              currency="RUB"
              loading={customFieldsQuery.isLoading}
              loadError={
                customFieldsQuery.isError ? customFieldsQuery.error.message : null
              }
              onRetry={() => void customFieldsQuery.refetch()}
            />
          ) : null}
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
