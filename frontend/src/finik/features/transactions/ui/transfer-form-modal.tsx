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

import { useEffect, useMemo } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import type { UseFormSetError } from 'react-hook-form';
import { z } from 'zod';
import { Dialog, Select, TextInput } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import { ApiError } from '../../../shared/api/http-client';
import { asKopecks, parseRublesInput } from '../../../shared/lib/money';
import { fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { applyServerErrors } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput } from '../../../shared/ui';
import { useCreateTransferMutation } from '../api/transaction-api';
import type { CreateTransferPayload } from '../api/transaction-api';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import styles from './transfer-form-modal.module.css';

const MAX_DESCRIPTION_LENGTH = 500;
const AMOUNT_HINT = 'Введите сумму в рублях, например 1500 или 1500,50';

const transferSchema = z
  .object({
    fromWalletId: z.string().min(1, 'Выберите кошелёк списания'),
    toWalletId: z.string().min(1, 'Выберите кошелёк зачисления'),
    amount: z
      .string()
      .trim()
      .min(1, 'Введите сумму')
      .refine((value) => parseRublesInput(value) !== null, AMOUNT_HINT),
    date: z.string().min(1, 'Укажите дату'),
    description: z
      .string()
      .max(MAX_DESCRIPTION_LENGTH, `Не больше ${MAX_DESCRIPTION_LENGTH} символов`),
  })
  .refine((values) => values.fromWalletId !== values.toWalletId, {
    message: 'Кошелёк списания и кошелёк зачисления должны различаться',
    path: ['toWalletId'],
  });

type TransferFormValues = z.infer<typeof transferSchema>;

/** Applies 422 error_data; falls back to the toWalletId field (e.g. transfer to the same wallet). */
function reportSubmitError(error: unknown, setError: UseFormSetError<TransferFormValues>): void {
  if (error instanceof ApiError && error.isValidationError) {
    applyServerErrors(error, setError);
    if (Object.keys(error.errorData ?? {}).length === 0) {
      setError('toWalletId', { type: 'server', message: error.message });
    }
    return;
  }
  notifyError('Не удалось создать перевод', error instanceof Error ? error.message : undefined);
}

export interface TransferFormModalProps {
  open: boolean;
  onClose: () => void;
}

/** Transfer dialog: POST /transactions/transfer — creates a transfer group (two rows). */
export function TransferFormModal({ open, onClose }: TransferFormModalProps) {
  const walletsQuery = useWalletsQuery();
  const createTransferMutation = useCreateTransferMutation();

  const form = useForm<TransferFormValues>({
    resolver: standardSchemaResolver(transferSchema),
    defaultValues: {
      fromWalletId: '',
      toWalletId: '',
      amount: '',
      date: today(),
      description: '',
    },
  });

  useEffect(() => {
    if (!open) return;
    form.reset({ fromWalletId: '', toWalletId: '', amount: '', date: today(), description: '' });
  }, [open, form]);

  const wallets = useMemo(() => walletsQuery.data?.items ?? [], [walletsQuery.data]);

  const walletOptions = useMemo(
    () => wallets.map((wallet) => ({ value: String(wallet.id), content: wallet.name })),
    [wallets],
  );

  const submit = form.handleSubmit(async (values) => {
    const parsed = parseRublesInput(values.amount);
    if (parsed === null) {
      form.setError('amount', { type: 'manual', message: AMOUNT_HINT });
      return;
    }
    // parseRublesInput already returns integer kopecks — no further conversion
    const amount = asKopecks(parsed);
    const description = values.description.trim();

    try {
      const payload: CreateTransferPayload = {
        fromWalletId: Number(values.fromWalletId),
        toWalletId: Number(values.toWalletId),
        amount,
        date: values.date,
        description: description === '' ? null : description,
      };
      await createTransferMutation.mutateAsync(payload);
      const fromName = wallets.find((wallet) => wallet.id === payload.fromWalletId)?.name ?? '';
      const toName = wallets.find((wallet) => wallet.id === payload.toWalletId)?.name ?? '';
      notifySuccess('Перевод создан', `${fromName} → ${toName}`);
      onClose();
    } catch (error) {
      reportSubmitError(error, form.setError);
    }
  });

  const fromWalletId = form.watch('fromWalletId');
  const toWalletId = form.watch('toWalletId');
  const date = form.watch('date');
  const dateValue = useMemo(() => (date ? fromApiDate(date) : null), [date]);

  return (
    <Dialog open={open} onClose={onClose} aria-labelledby="transfer-form-title">
      <Dialog.Header id="transfer-form-title" caption="Перевод между кошельками" />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма перевода между кошельками">
          <div className={styles.stack}>
            <Select
              label="Кошелёк списания"
              placeholder="Выберите кошелёк"
              value={fromWalletId === '' ? [] : [fromWalletId]}
              options={walletOptions}
              loading={walletsQuery.isLoading}
              onUpdate={(value) => {
                const next = value[0] ?? '';
                form.setValue('fromWalletId', next, { shouldValidate: true });
              }}
              validationState={form.formState.errors.fromWalletId ? 'invalid' : undefined}
              errorMessage={form.formState.errors.fromWalletId?.message}
              width="max"
              qa="transfer-from-select"
            />

            <Select
              label="Кошелёк зачисления"
              placeholder="Выберите кошелёк"
              value={toWalletId === '' ? [] : [toWalletId]}
              options={walletOptions}
              loading={walletsQuery.isLoading}
              onUpdate={(value) => {
                const next = value[0] ?? '';
                form.setValue('toWalletId', next, { shouldValidate: true });
              }}
              validationState={form.formState.errors.toWalletId ? 'invalid' : undefined}
              errorMessage={form.formState.errors.toWalletId?.message}
              width="max"
              qa="transfer-to-select"
            />

            <MoneyInput
              label="Сумма"
              placeholder="0,00"
              value={form.watch('amount')}
              onUpdate={(value) => form.setValue('amount', value, { shouldValidate: true })}
              validationState={form.formState.errors.amount ? 'invalid' : undefined}
              errorMessage={form.formState.errors.amount?.message}
              qa="transfer-amount-input"
            />

            <div className={styles.dateField} data-qa="transfer-date-picker">
              <DatePicker
                label="Дата"
                format="DD.MM.YYYY"
                className={styles.stretch}
                value={dateValue}
                onUpdate={(value) =>
                  form.setValue('date', value ? toApiDate(value) : '', { shouldValidate: true })
                }
                validationState={form.formState.errors.date ? 'invalid' : undefined}
                errorMessage={form.formState.errors.date?.message}
              />
            </div>

            <TextInput
              label="Описание"
              placeholder="Например, пополнение карты"
              controlProps={{ maxLength: MAX_DESCRIPTION_LENGTH }}
              value={form.watch('description')}
              onUpdate={(value) => form.setValue('description', value)}
              validationState={form.formState.errors.description ? 'invalid' : undefined}
              errorMessage={form.formState.errors.description?.message}
              qa="transfer-description-input"
            />
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Отмена"
        textButtonApply="Создать перевод"
        onClickButtonApply={() => void submit()}
        loading={form.formState.isSubmitting}
        propsButtonApply={{ qa: 'transfer-submit' }}
      />
    </Dialog>
  );
}
