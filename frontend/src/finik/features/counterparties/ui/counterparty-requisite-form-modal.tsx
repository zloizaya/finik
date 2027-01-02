'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Checkbox, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { CounterpartyRequisite } from '../../../entities/counterparty';
import { applyServerErrors } from '../../../shared/lib/form';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useCreateCounterpartyRequisiteMutation,
  useUpdateCounterpartyRequisiteMutation,
} from '../api/counterparties-api';
import styles from './counterparty-requisite-form-modal.module.css';

const schema = z.object({
  name: z.string().trim().max(255, 'Не больше 255 символов'),
  bankName: z
    .string()
    .trim()
    .min(1, 'Укажите банк')
    .max(255, 'Не больше 255 символов'),
  bankBik: z.string().trim().regex(/^\d{9}$/, 'БИК должен состоять из 9 цифр'),
  bankAccount: z
    .string()
    .trim()
    .regex(/^\d{20}$/, 'Расчётный счёт должен состоять из 20 цифр'),
  bankCorrespondentAccount: z
    .string()
    .trim()
    .regex(/^\d{20}$/, 'Корреспондентский счёт должен состоять из 20 цифр'),
  isDefault: z.boolean(),
});

type RequisiteFormValues = z.infer<typeof schema>;

function emptyValues(hasRequisites: boolean): RequisiteFormValues {
  return {
    name: 'Основные реквизиты',
    bankName: '',
    bankBik: '',
    bankAccount: '',
    bankCorrespondentAccount: '',
    isDefault: !hasRequisites,
  };
}

function fromRequisite(requisite: CounterpartyRequisite): RequisiteFormValues {
  return {
    name: requisite.name,
    bankName: requisite.bankName ?? '',
    bankBik: requisite.bankBik ?? '',
    bankAccount: requisite.bankAccount ?? '',
    bankCorrespondentAccount: requisite.bankCorrespondentAccount ?? '',
    isDefault: requisite.isDefault,
  };
}

export interface CounterpartyRequisiteFormModalProps {
  open: boolean;
  counterpartyId: number;
  requisite?: CounterpartyRequisite | null;
  hasRequisites?: boolean;
  onClose: () => void;
}

/** Диалог добавления и редактирования банковского реквизита контрагента. */
export function CounterpartyRequisiteFormModal({
  open,
  counterpartyId,
  requisite = null,
  hasRequisites = false,
  onClose,
}: CounterpartyRequisiteFormModalProps) {
  const isEdit = requisite !== null;
  const createMutation = useCreateCounterpartyRequisiteMutation();
  const updateMutation = useUpdateCounterpartyRequisiteMutation();
  const form = useForm<RequisiteFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: emptyValues(hasRequisites),
  });

  useEffect(() => {
    if (!open) return;
    form.reset(requisite ? fromRequisite(requisite) : emptyValues(hasRequisites));
  }, [open, requisite, hasRequisites, form]);

  const submit = form.handleSubmit(async (values) => {
    const payload = {
      name: values.name.trim() || 'Основные реквизиты',
      bankName: values.bankName.trim(),
      bankBik: values.bankBik.trim(),
      bankAccount: values.bankAccount.trim(),
      bankCorrespondentAccount: values.bankCorrespondentAccount.trim(),
      isDefault: values.isDefault,
    };

    try {
      if (isEdit && requisite) {
        await updateMutation.mutateAsync({
          counterpartyId,
          requisiteId: requisite.id,
          payload,
        });
        notifySuccess('Банковские реквизиты обновлены', payload.name);
      } else {
        await createMutation.mutateAsync({ counterpartyId, payload });
        notifySuccess('Банковские реквизиты добавлены', payload.name);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        if (Object.keys(error.errorData ?? {}).length === 0) {
          notifyError(
            isEdit ? 'Не удалось обновить реквизиты' : 'Не удалось добавить реквизиты',
            error.message,
          );
        }
        return;
      }
      notifyError(
        isEdit ? 'Не удалось обновить реквизиты' : 'Не удалось добавить реквизиты',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  const fieldProps = (
    field: 'name' | 'bankName' | 'bankBik' | 'bankAccount' | 'bankCorrespondentAccount',
  ) => ({
    // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
    value: form.watch(field),
    onUpdate: (value: string) => form.setValue(field, value, { shouldValidate: true }),
    validationState: form.formState.errors[field] ? ('invalid' as const) : undefined,
    errorMessage: form.formState.errors[field]?.message,
  });

  const loading = form.formState.isSubmitting || createMutation.isPending || updateMutation.isPending;

  return (
    <Dialog
      open={open}
      onClose={onClose}
      size="l"
      qa="counterparty-requisite-form-dialog"
    >
      <Dialog.Header caption={isEdit ? 'Изменить банковские реквизиты' : 'Новые банковские реквизиты'} />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма банковских реквизитов">
          <div className={styles.stack}>
            <TextInput
              label="Название реквизитов"
              placeholder="Основные реквизиты"
              {...fieldProps('name')}
              qa="counterparty-requisite-name-input"
            />
            <TextInput
              label="Банк"
              placeholder="ПАО «Сбербанк»"
              {...fieldProps('bankName')}
              qa="counterparty-requisite-bank-name-input"
            />
            <div className={styles.row}>
              <div className={styles.field}>
                <TextInput
                  label="БИК"
                  placeholder="044525225"
                  controlProps={{ maxLength: 9 }}
                  {...fieldProps('bankBik')}
                  qa="counterparty-requisite-bank-bik-input"
                />
              </div>
              <div className={styles.field}>
                <TextInput
                  label="Расчётный счёт"
                  placeholder="40702810000000000000"
                  controlProps={{ maxLength: 20 }}
                  {...fieldProps('bankAccount')}
                  qa="counterparty-requisite-bank-account-input"
                />
              </div>
            </div>
            <TextInput
              label="Корреспондентский счёт"
              placeholder="30101810400000000225"
              controlProps={{ maxLength: 20 }}
              {...fieldProps('bankCorrespondentAccount')}
              qa="counterparty-requisite-bank-corr-account-input"
            />
            <div>
              <Checkbox
                checked={form.watch('isDefault')}
                onUpdate={(checked) => form.setValue('isDefault', checked, { shouldValidate: true })}
                qa="counterparty-requisite-is-default-checkbox"
              >
                Использовать по умолчанию для документов
              </Checkbox>
            </div>
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        loading={loading}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Добавить'}
        propsButtonApply={{ view: 'action', qa: 'counterparty-requisite-submit' }}
      />
    </Dialog>
  );
}
