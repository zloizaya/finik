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

import { useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Checkbox, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { UseFormSetError } from 'react-hook-form';
import type { Wallet } from '../../../entities/wallet';
import type { CreateWalletPayload } from '../api/wallet-api';
import { applyServerErrors } from '../../../shared/lib/form';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError } from '../../../shared/lib/toasts';
import styles from './wallet-form-modal.module.css';

const createSchema = z.object({
  name: z.string().trim().min(1, 'Введите название').max(255, 'Не больше 255 символов'),
  currency: z
    .string()
    .trim()
    .length(3, 'Три буквы, например RUB')
    .regex(/^[a-zA-Z]{3}$/, 'Только латинские буквы'),
  isActive: z.boolean(),
});

const renameSchema = z.object({
  name: z.string().trim().min(1, 'Введите название').max(255, 'Не больше 255 символов'),
});

type CreateFormValues = z.infer<typeof createSchema>;
type RenameFormValues = z.infer<typeof renameSchema>;

/** Applies 422 error_data or shows a toast. */
function reportSubmitError(
  error: unknown,
  setError: UseFormSetError<CreateFormValues> | UseFormSetError<RenameFormValues>,
): void {
  if (error instanceof ApiError && error.isValidationError) {
    applyServerErrors(error, setError as UseFormSetError<CreateFormValues>);
    return;
  }
  notifyError('Не удалось сохранить кошелёк', error instanceof Error ? error.message : undefined);
}

export interface WalletFormModalProps {
  open: boolean;
  mode: 'create' | 'edit';
  wallet?: Wallet | null;
  onClose: () => void;
  /** Create: POST /wallets; Edit: PATCH /wallets/{id}. */
  onSubmit: (values: CreateWalletPayload) => Promise<void>;
}

/** Create/edit wallet dialog (create also manages currency and active flag). */
export function WalletFormModal({ open, mode, wallet, onClose, onSubmit }: WalletFormModalProps) {
  const isCreate = mode === 'create';

  const createForm = useForm<CreateFormValues>({
    resolver: standardSchemaResolver(createSchema),
    defaultValues: { name: '', currency: 'RUB', isActive: true },
  });
  const renameForm = useForm<RenameFormValues>({
    resolver: standardSchemaResolver(renameSchema),
    defaultValues: { name: '' },
  });

  useEffect(() => {
    if (!open) return;
    if (isCreate) createForm.reset({ name: '', currency: 'RUB', isActive: true });
    else if (wallet) renameForm.reset({ name: wallet.name });
  }, [open, isCreate, wallet, createForm, renameForm]);

  const submitCreate = createForm.handleSubmit(async (values) => {
    try {
      await onSubmit({
        name: values.name,
        currency: values.currency.toUpperCase(),
        isActive: values.isActive,
      });
      createForm.reset();
    } catch (error) {
      reportSubmitError(error, createForm.setError);
    }
  });

  const submitRename = renameForm.handleSubmit(async (values) => {
    try {
      await onSubmit({
        name: values.name,
        currency: wallet?.currency ?? 'RUB',
        isActive: wallet?.isActive,
      });
      renameForm.reset();
    } catch (error) {
      reportSubmitError(error, renameForm.setError);
    }
  });

  const submitting = isCreate
    ? createForm.formState.isSubmitting
    : renameForm.formState.isSubmitting;

  return (
    <Dialog open={open} onClose={onClose} qa="wallet-form-dialog">
      <Dialog.Header caption={isCreate ? 'Новый кошелёк' : 'Переименовать кошелёк'} />
      <Dialog.Body>
        {isCreate ? (
          <form onSubmit={submitCreate} noValidate aria-label="Форма создания кошелька">
            <div className={styles.stack}>
              <TextInput
                label="Название"
                placeholder="Основной счёт"
                value={createForm.watch('name') /* eslint-disable-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately. */}
                onUpdate={(value) => createForm.setValue('name', value)}
                validationState={createForm.formState.errors.name ? 'invalid' : undefined}
                errorMessage={createForm.formState.errors.name?.message}
                qa="wallet-name-input"
              />
              <TextInput
                label="Валюта (ISO-4217)"
                placeholder="RUB"
                value={createForm.watch('currency')}
                onUpdate={(value) => createForm.setValue('currency', value.toUpperCase())}
                validationState={createForm.formState.errors.currency ? 'invalid' : undefined}
                errorMessage={createForm.formState.errors.currency?.message}
                controlProps={{ maxLength: 3 }}
                qa="wallet-currency-input"
              />
              <Checkbox
                checked={createForm.watch('isActive')}
                onUpdate={(value) => createForm.setValue('isActive', value)}
                content="Кошелёк активен"
                qa="wallet-active-checkbox"
              />
            </div>
          </form>
        ) : (
          <form onSubmit={submitRename} noValidate aria-label="Форма переименования кошелька">
            <div className={styles.stack}>
              <TextInput
                label="Название"
                value={renameForm.watch('name')}
                onUpdate={(value) => renameForm.setValue('name', value)}
                validationState={renameForm.formState.errors.name ? 'invalid' : undefined}
                errorMessage={renameForm.formState.errors.name?.message}
                qa="wallet-name-input"
              />
            </div>
          </form>
        )}
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void (isCreate ? submitCreate() : submitRename())}
        textButtonCancel="Отмена"
        textButtonApply={isCreate ? 'Создать' : 'Сохранить'}
        loading={submitting}
        propsButtonApply={{ view: 'action', qa: 'wallet-submit' }}
      />
    </Dialog>
  );
}
