'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { Checkbox, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { applyServerErrors } from '../../../shared/lib/form';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type { LegalEntityRequisite } from '../../../entities/legal-entity';
import {
  useCreateLegalEntityRequisiteMutation,
  useUpdateLegalEntityRequisiteMutation,
} from '../api/legal-entity-api';
import { LegalEntitySelect } from './legal-entity-select';
import styles from './legal-entity-form-modal.module.css';

interface RequisiteFormValues {
  legalEntityId: number | null;
  name: string;
  bankName: string;
  bankBik: string;
  bankAccount: string;
  bankCorrespondentAccount: string;
  isDefault: boolean;
}

function emptyValues(legalEntityId: number | null): RequisiteFormValues {
  return {
    legalEntityId,
    name: 'Основные реквизиты',
    bankName: '',
    bankBik: '',
    bankAccount: '',
    bankCorrespondentAccount: '',
    isDefault: true,
  };
}

function fromRequisite(requisite: LegalEntityRequisite): RequisiteFormValues {
  return {
    legalEntityId: requisite.legalEntityId,
    name: requisite.name,
    bankName: requisite.bankName ?? '',
    bankBik: requisite.bankBik ?? '',
    bankAccount: requisite.bankAccount ?? '',
    bankCorrespondentAccount: requisite.bankCorrespondentAccount ?? '',
    isDefault: requisite.isDefault,
  };
}

export function LegalEntityRequisiteFormModal({
  open,
  requisite = null,
  defaultLegalEntityId = null,
  onClose,
}: {
  open: boolean;
  requisite?: LegalEntityRequisite | null;
  defaultLegalEntityId?: number | null;
  onClose: () => void;
}) {
  const isEdit = requisite !== null;
  const createMutation = useCreateLegalEntityRequisiteMutation();
  const updateMutation = useUpdateLegalEntityRequisiteMutation();

  const form = useForm<RequisiteFormValues>({
    defaultValues: emptyValues(defaultLegalEntityId),
  });

  useEffect(() => {
    if (!open) return;
    form.reset(requisite ? fromRequisite(requisite) : emptyValues(defaultLegalEntityId));
  }, [open, requisite, defaultLegalEntityId, form]);

  const submit = form.handleSubmit(async (values) => {
    if (values.legalEntityId === null) {
      form.setError('legalEntityId', { message: 'Выберите юрлицо' });
      return;
    }
    if (values.name.trim() === '') {
      form.setError('name', { message: 'Введите название реквизитов' });
      return;
    }

    const payload = {
      name: values.name.trim(),
      bankName: values.bankName.trim() || null,
      bankBik: values.bankBik.trim() || null,
      bankAccount: values.bankAccount.trim() || null,
      bankCorrespondentAccount: values.bankCorrespondentAccount.trim() || null,
      isDefault: values.isDefault,
    };

    try {
      if (isEdit && requisite) {
        await updateMutation.mutateAsync({
          legalEntityId: requisite.legalEntityId,
          requisiteId: requisite.id,
          payload,
        });
        notifySuccess('Реквизиты обновлены', payload.name);
      } else {
        await createMutation.mutateAsync({
          legalEntityId: values.legalEntityId,
          payload,
        });
        notifySuccess('Реквизиты добавлены', payload.name);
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
    value: form.watch(field),
    onUpdate: (value: string) => form.setValue(field, value, { shouldValidate: true }),
    validationState: form.formState.errors[field] ? ('invalid' as const) : undefined,
    errorMessage: form.formState.errors[field]?.message,
  });

  return (
    <Dialog open={open} onClose={onClose} qa="legal-entity-requisite-form-dialog" size="l">
      <Dialog.Header caption={isEdit ? 'Изменить реквизиты' : 'Новые реквизиты'} />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма банковских реквизитов">
          <div className={styles.field}>
            <LegalEntitySelect
              value={form.watch('legalEntityId')}
              onChange={(value) => form.setValue('legalEntityId', value, { shouldValidate: true })}
              emptyLabel={null}
              label="Юрлицо"
              placeholder="Выберите юрлицо"
              disabled={isEdit}
              enabled={open}
              qa="legal-entity-requisite-entity-select"
              validationState={form.formState.errors.legalEntityId ? 'invalid' : undefined}
              errorMessage={form.formState.errors.legalEntityId?.message}
            />
          </div>
          <div className={styles.spacing}>
            <TextInput
              label="Название реквизитов"
              placeholder="Основные реквизиты"
              {...fieldProps('name')}
              qa="legal-entity-requisite-name-input"
            />
          </div>
          <div className={styles.spacing}>
            <TextInput
              label="Банк"
              placeholder="ПАО «Сбербанк»"
              {...fieldProps('bankName')}
              qa="legal-entity-requisite-bank-name-input"
            />
          </div>
          <div className={styles.row}>
            <div className={styles.field}>
              <TextInput
                label="БИК"
                placeholder="044525225"
                controlProps={{ maxLength: 9 }}
                {...fieldProps('bankBik')}
                qa="legal-entity-requisite-bank-bik-input"
              />
            </div>
            <div className={styles.field}>
              <TextInput
                label="Расчётный счёт"
                placeholder="40702810900000000000"
                controlProps={{ maxLength: 34 }}
                {...fieldProps('bankAccount')}
                qa="legal-entity-requisite-bank-account-input"
              />
            </div>
          </div>
          <div className={styles.spacing}>
            <TextInput
              label="Корреспондентский счёт"
              placeholder="30101810400000000225"
              controlProps={{ maxLength: 34 }}
              {...fieldProps('bankCorrespondentAccount')}
              qa="legal-entity-requisite-bank-corr-account-input"
            />
          </div>
          <div className={styles.spacing}>
            <Checkbox
              checked={form.watch('isDefault')}
              onUpdate={(checked) => form.setValue('isDefault', checked, { shouldValidate: true })}
              qa="legal-entity-requisite-is-default-checkbox"
            >
              Использовать по умолчанию для документов
            </Checkbox>
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        loading={form.formState.isSubmitting || createMutation.isPending || updateMutation.isPending}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Добавить'}
        propsButtonApply={{ view: 'action', qa: 'legal-entity-requisite-submit' }}
      />
    </Dialog>
  );
}
