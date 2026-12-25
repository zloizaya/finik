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

import { useEffect, useMemo, useState } from 'react';
import { useForm, useWatch } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Checkbox, Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { CreateBankConnectionPayload } from '../../../entities/bank';
import type { BankConnection } from '../../../entities/bank';
import type { BankSettingField } from '../../../entities/bank';
import type { Wallet } from '../../../entities/wallet';
import { applyServerErrors } from '../../../shared/lib/form';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useWalletsQuery } from '../../../features/wallets/api/wallet-api';
import {
  useBankProvidersQuery,
  useCreateBankConnectionMutation,
  useUpdateBankConnectionMutation,
} from '../api/bank-api';
import styles from './bank-connection-form-modal.module.css';

const schema = z.object({
  providerCode: z.string().min(1, 'Выберите банк'),
  walletId: z.number().min(1, 'Выберите кошелёк'),
  externalAccountNumber: z.string().trim().min(1, 'Введите номер счёта').max(32, 'Не больше 32 символов'),
  displayName: z.string().trim().max(255, 'Не больше 255 символов'),
  isActive: z.boolean(),
});

type FormValues = z.infer<typeof schema>;

export interface BankConnectionFormModalProps {
  open: boolean;
  onClose: () => void;
  /** Редактирование существующего подключения, null — создание нового. */
  connection: BankConnection | null;
}

function walletLabel(wallet: Wallet): string {
  return `${wallet.name} · ${wallet.currency}`;
}

/**
 * Создание/изменение банковского подключения.
 * Поля учётных данных строятся динамически из GET /bank/providers.
 */
export function BankConnectionFormModal({ open, onClose, connection }: BankConnectionFormModalProps) {
  const createMutation = useCreateBankConnectionMutation();
  const updateMutation = useUpdateBankConnectionMutation();
  const providersQuery = useBankProvidersQuery();
  const walletsQuery = useWalletsQuery(undefined, { enabled: open });

  const isEdit = connection !== null;

  const providers = useMemo(() => providersQuery.data ?? [], [providersQuery.data]);
  const wallets = useMemo(() => walletsQuery.data?.items ?? [], [walletsQuery.data]);

  const [credentials, setCredentials] = useState<Record<string, string>>({});

  const form = useForm<FormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: {
      providerCode: '',
      walletId: 0,
      externalAccountNumber: '',
      displayName: '',
      isActive: true,
    },
  });

  const providerCode = useWatch({ control: form.control, name: 'providerCode' });
  const selectedProvider = useMemo(
    () => providers.find((provider) => provider.code === providerCode) ?? null,
    [providers, providerCode],
  );

  const editingProvider = useMemo(
    () => providers.find((provider) => provider.code === connection?.providerCode) ?? null,
    [providers, connection],
  );

  const providerFields = isEdit ? editingProvider?.fields ?? [] : selectedProvider?.fields ?? [];

  useEffect(() => {
    if (!open) return;
    setCredentials({});
    form.reset({
      providerCode: connection?.providerCode ?? '',
      walletId: connection?.walletId ?? 0,
      externalAccountNumber: connection?.externalAccountNumber ?? '',
      displayName: connection?.displayName ?? '',
      isActive: connection?.isActive ?? true,
    });
    if (isEdit) {
      const initial: Record<string, string> = {};
      for (const field of editingProvider?.fields ?? []) {
        const value = connection.credentials[field.key];
        if (typeof value === 'string') initial[field.key] = value;
      }
      setCredentials(initial);
    }
  }, [open, connection, editingProvider, form, isEdit]);

  const setCredential = (key: string, value: string) => {
    setCredentials((previous) => ({ ...previous, [key]: value }));
  };

  const submit = form.handleSubmit(async (values) => {
    const emptyToNull = (value: string): string | null => (value === '' ? null : value);

    const credentialPayload: Record<string, string> = {};
    for (const field of providerFields) {
      const value = credentials[field.key];
      if (value === undefined || value === '') continue;
      credentialPayload[field.key] = value;
    }

    try {
      if (isEdit && connection) {
        await updateMutation.mutateAsync({
          id: connection.id,
          payload: {
            displayName: emptyToNull(values.displayName),
            isActive: values.isActive,
            externalAccountNumber: values.externalAccountNumber,
            ...(Object.keys(credentialPayload).length > 0
              ? { credentials: credentialPayload }
              : {}),
          },
        });
        notifySuccess('Подключение обновлено', connection.displayName ?? connection.externalAccountNumber);
      } else {
        const payload: CreateBankConnectionPayload = {
          providerCode: values.providerCode,
          walletId: values.walletId,
          externalAccountNumber: values.externalAccountNumber,
          displayName: emptyToNull(values.displayName),
          isActive: values.isActive,
          ...(Object.keys(credentialPayload).length > 0 ? { credentials: credentialPayload } : {}),
        };
        await createMutation.mutateAsync(payload);
        notifySuccess('Подключение создано', values.externalAccountNumber);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось обновить подключение' : 'Не удалось создать подключение',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  const credFieldProps = (field: BankSettingField) => ({
    value: credentials[field.key] ?? '',
    onUpdate: (value: string) => setCredential(field.key, value),
  });

  const fieldProps = (field: 'externalAccountNumber' | 'displayName') => ({
    // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
    value: form.watch(field),
    onUpdate: (value: string) => form.setValue(field, value),
    validationState: form.formState.errors[field] ? ('invalid' as const) : undefined,
    errorMessage: form.formState.errors[field]?.message,
  });

  return (
    <Dialog open={open} onClose={onClose} qa="bank-connection-form-dialog" size="l">
      <Dialog.Header caption={isEdit ? 'Изменить подключение' : 'Новое подключение'} />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма банковского подключения">
          <div className={styles.stack}>
            <div className={styles.grid}>
              <Select
                label="Банк"
                width="max"
                placeholder="Выберите банк"
                value={isEdit ? [connection.providerCode] : form.watch('providerCode') ? [form.watch('providerCode')] : []}
                onUpdate={(values) => {
                  if (!isEdit) form.setValue('providerCode', values[0] ?? '');
                }}
                disabled={isEdit || providers.length === 0}
                qa="bank-connection-provider-select"
              >
                {providers.map((provider) => (
                  <Select.Option key={provider.code} value={provider.code}>
                    {provider.displayName}
                  </Select.Option>
                ))}
              </Select>
              <Select
                label="Кошелёк"
                width="max"
                placeholder="Выберите кошелёк"
                value={form.watch('walletId') ? [String(form.watch('walletId'))] : []}
                onUpdate={(values) => form.setValue('walletId', Number(values[0] ?? 0))}
                disabled={wallets.length === 0}
                error={form.formState.errors.walletId?.message}
                validationState={form.formState.errors.walletId ? 'invalid' : undefined}
                qa="bank-connection-wallet-select"
              >
                {wallets.map((wallet) => (
                  <Select.Option key={wallet.id} value={String(wallet.id)}>
                    {walletLabel(wallet)}
                  </Select.Option>
                ))}
              </Select>
            </div>

            <div className={styles.grid}>
              <TextInput
                label="Номер счёта"
                placeholder="40702810000000000000"
                {...fieldProps('externalAccountNumber')}
                qa="bank-connection-account-input"
              />
              <TextInput
                label="Название (отображаемое)"
                placeholder="Расчётный счёт в Сбербанке"
                {...fieldProps('displayName')}
                qa="bank-connection-display-name-input"
              />
            </div>

            <Checkbox
              checked={form.watch('isActive')}
              onUpdate={(checked) => form.setValue('isActive', checked)}
              content="Активно (синхронизация разрешена)"
              qa="bank-connection-active-checkbox"
            />

            {providerFields.length > 0 ? (
              <div className={styles.credentials}>
                <div className={styles.credentialsTitle}>Учётные данные</div>
                <div className={styles.grid}>
                  {providerFields.map((field) =>
                    field.type === 'boolean' ? (
                      <Checkbox
                        key={field.key}
                        checked={(credentials[field.key] ?? field.default ?? '0') === '1'}
                        onUpdate={(checked) => setCredential(field.key, checked ? '1' : '0')}
                        content={field.label}
                        qa={`bank-credential-${field.key}`}
                      />
                    ) : (
                      <TextInput
                        key={field.key}
                        label={`${field.label}${field.required ? ' *' : ''}`}
                        type={field.type === 'password' ? 'password' : 'text'}
                        placeholder={
                          field.placeholder ??
                          (isEdit && field.secret ? 'Оставьте пустым, чтобы сохранить текущее' : '')
                        }
                        {...credFieldProps(field)}
                        qa={`bank-credential-${field.key}`}
                      />
                    ),
                  )}
                </div>
                {isEdit ? (
                  <div className={styles.credentialsHint}>
                    Заполните только меняемые поля. Секретные поля при пустом значении сохраняются
                    без изменений.
                  </div>
                ) : null}
              </div>
            ) : null}
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        loading={form.formState.isSubmitting}
        propsButtonApply={{ view: 'action', qa: 'bank-connection-submit' }}
      />
    </Dialog>
  );
}