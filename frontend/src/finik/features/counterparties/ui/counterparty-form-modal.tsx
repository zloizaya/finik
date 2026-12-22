'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { useEffect, useMemo, useRef, useState } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Checkbox, Select, TextInput, Tooltip } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { CreateCounterpartyPayload } from '../../../entities/counterparty';
import { isCustomFieldVisible } from '../../../entities/custom-field';
import type { User } from '../../../entities/user';
import { applyServerErrors } from '../../../shared/lib/form';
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
  withoutCustomFieldErrors,
} from '../../custom-fields/lib/custom-fields';
import { useCustomReferenceData } from '../../custom-fields/lib/use-custom-reference-data';
import { CustomFieldsSection } from '../../custom-fields/ui/custom-fields-section';
import { useCreateCounterpartyMutation } from '../api/counterparties-api';
import styles from './counterparty-form-modal.module.css';

function userDisplayName(user: User): string {
  const name = [user.lastName, user.firstName, user.middleName]
    .filter((part): part is string => Boolean(part && part.trim() !== ''))
    .join(' ')
    .trim();
  return name !== '' ? name : user.email;
}

const schema = z.object({
  name: z.string().trim().min(1, 'Введите название').max(500, 'Не больше 500 символов'),
  inn: z.string().trim().max(32, 'Не больше 32 символов'),
  kpp: z.string().trim().max(32, 'Не больше 32 символов'),
  ogrn: z.string().trim().max(32, 'Не больше 32 символов'),
  accountNumber: z.string().trim().max(50, 'Не больше 50 символов'),
  bankName: z.string().trim().max(255, 'Не больше 255 символов'),
  bik: z.string().trim().max(32, 'Не больше 32 символов'),
  correspondentAccount: z.string().trim().max(32, 'Не больше 32 символов'),
});

type CounterpartyFormValues = z.infer<typeof schema>;

export interface CounterpartyFormModalProps {
  open: boolean;
  onClose: () => void;
}

/** Create counterparty dialog: POST /counterparties (ручная карточка справочника). */
export function CounterpartyFormModal({ open, onClose }: CounterpartyFormModalProps) {
  const createMutation = useCreateCounterpartyMutation();
  const canReadUsers = useAuthStore((state) => state.grants.users === true);
  const users = useUsersQuery(canReadUsers);
  const [responsibleUserId, setResponsibleUserId] = useState<number | null>(null);
  const [availableForAll, setAvailableForAll] = useState(true);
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

  const form = useForm<CounterpartyFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: {
      name: '',
      inn: '',
      kpp: '',
      ogrn: '',
      accountNumber: '',
      bankName: '',
      bik: '',
      correspondentAccount: '',
    },
  });

  const counterpartyEnabled = useModuleEnabled('counterparty');
  const customFieldsQuery = useCustomFieldsQuery('counterparty', {
    enabled: open && counterpartyEnabled,
  });
  const customFieldDefinitions = useMemo(
    () =>
      (customFieldsQuery.data ?? []).filter((field) => isCustomFieldVisible(field, 'form')),
    [customFieldsQuery.data],
  );
  const [customFieldValues, setCustomFieldValues] = useState<Record<string, unknown>>({});
  const [customFieldErrors, setCustomFieldErrors] = useState<Record<string, string>>({});
  const [customFieldsRootError, setCustomFieldsRootError] = useState<string | null>(null);
  const customFieldsInitializedRef = useRef(false);
  const customReferenceData = useCustomReferenceData(customFieldDefinitions);

  useEffect(() => {
    if (!open) {
      customFieldsInitializedRef.current = false;
      return;
    }
    if (!counterpartyEnabled || !customFieldsQuery.data) return;
    if (customFieldsInitializedRef.current) return;
    setCustomFieldValues(
      initialCustomFieldFormValues(customFieldDefinitions, null, true),
    );
    customFieldsInitializedRef.current = true;
  }, [open, counterpartyEnabled, customFieldsQuery.data, customFieldDefinitions]);

  const showCustomFields =
    counterpartyEnabled &&
    open &&
    (customFieldsQuery.isLoading ||
      customFieldsQuery.isError ||
      customFieldDefinitions.length > 0);

  const submit = form.handleSubmit(async (values) => {
    const emptyToNull = (value: string): string | null => (value === '' ? null : value);
    const customResult = buildCustomFieldPayload(
      customFieldDefinitions,
      customFieldValues,
      null,
      'create',
    );
    if (Object.keys(customResult.errors).length > 0) {
      setCustomFieldErrors(customResult.errors);
      setCustomFieldsRootError(null);
      return;
    }
    setCustomFieldErrors({});
    setCustomFieldsRootError(null);

    const payload: CreateCounterpartyPayload = {
      name: values.name,
      inn: emptyToNull(values.inn),
      kpp: emptyToNull(values.kpp),
      ogrn: emptyToNull(values.ogrn),
      accountNumber: emptyToNull(values.accountNumber),
      bankName: emptyToNull(values.bankName),
      bik: emptyToNull(values.bik),
      correspondentAccount: emptyToNull(values.correspondentAccount),
      responsibleUserId: availableForAll ? null : responsibleUserId,
      isAvailableForAll: availableForAll,
      ...(Object.keys(customResult.payload).length > 0
        ? { customFields: customResult.payload }
        : {}),
    };
    try {
      await createMutation.mutateAsync(payload);
      notifySuccess('Контрагент создан', values.name);
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        const customErrors = customFieldServerErrors(error.errorData);
        if (Object.keys(customErrors.fields).length > 0 || customErrors.root) {
          setCustomFieldErrors(customErrors.fields);
          setCustomFieldsRootError(customErrors.root);
        }
        const otherErrors = withoutCustomFieldErrors(error.errorData);
        if (Object.keys(otherErrors).length > 0) {
          applyServerErrors(
            new ApiError(error.status, error.message, otherErrors, error.details),
            form.setError,
          );
        }
        return;
      }
      notifyError('Не удалось создать контрагента', error instanceof Error ? error.message : undefined);
    }
  });

  const fieldProps = (field: keyof CounterpartyFormValues) => ({
    // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
    value: form.watch(field),
    onUpdate: (value: string) => form.setValue(field, value),
    validationState: form.formState.errors[field] ? ('invalid' as const) : undefined,
    errorMessage: form.formState.errors[field]?.message,
  });

  return (
    <Dialog open={open} onClose={onClose} qa="counterparty-form-dialog" size="l">
      <Dialog.Header caption="Новый контрагент" />
      <Dialog.Body>
        <form
          onSubmit={submit}
          noValidate
          aria-label="Форма создания контрагента"
        >
          <div className={styles.stack}>
            <TextInput
              label="Название"
              placeholder="ООО «Ромашка»"
              {...fieldProps('name')}
              qa="counterparty-name-input"
            />
            {/*
             * Counterparty API не поддерживает «ответственного пользователя»
             * (`responsibleUserId`) и флаг «доступен для всех» (`isAvailableForAll`).
             * Поля показаны как заглушки; включаем после появления в бэкенде.
             */}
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
                  qa="counterparty-responsible"
                />
              </div>
            </Tooltip>
            <Tooltip content={responsibleLocked ? 'Доступно только администратору.' : undefined} disablePortal>
              <div>
                <Checkbox
                  checked={availableForAll}
                  onUpdate={setAvailableForAll}
                  disabled={responsibleLocked}
                  content="Доступен для всех пользователей"
                  qa="counterparty-available-all"
                />
              </div>
            </Tooltip>
            <div className={styles.grid}>
              <TextInput label="ИНН" placeholder="7701234567" {...fieldProps('inn')} qa="counterparty-inn-input" />
              <TextInput label="КПП" placeholder="770101001" {...fieldProps('kpp')} qa="counterparty-kpp-input" />
              <TextInput label="ОГРН" placeholder="1027700132195" {...fieldProps('ogrn')} qa="counterparty-ogrn-input" />
              <TextInput
                label="Расчётный счёт"
                placeholder="40702810000000000000"
                {...fieldProps('accountNumber')}
                qa="counterparty-account-input"
              />
              <TextInput label="Банк" placeholder="ПАО Сбербанк" {...fieldProps('bankName')} qa="counterparty-bank-input" />
              <TextInput label="БИК" placeholder="044525225" {...fieldProps('bik')} qa="counterparty-bik-input" />
              <TextInput
                label="Корр. счёт банка"
                placeholder="30101810400000000225"
                {...fieldProps('correspondentAccount')}
                qa="counterparty-correspondent-account-input"
              />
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
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply="Создать"
        loading={form.formState.isSubmitting}
        propsButtonApply={{ view: 'action', qa: 'counterparty-submit' }}
      />
    </Dialog>
  );
}