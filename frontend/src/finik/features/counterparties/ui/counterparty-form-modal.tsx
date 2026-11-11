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

import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Dialog, TextInput } from '@gravity-ui/uikit';
import type { CreateCounterpartyPayload } from '../../../entities/counterparty';
import { applyServerErrors } from '../../../shared/lib/form';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useCreateCounterpartyMutation } from '../api/counterparties-api';
import { useLegalEntityScopeStore } from '../../legal-entity/model/legal-entity-scope-store';
import { LegalEntityField } from '../../legal-entity/ui/legal-entity-field';
import styles from './counterparty-form-modal.module.css';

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
  const globalLegalEntityId = useLegalEntityScopeStore((s) => s.legalEntityId);
  const [legalEntityId, setLegalEntityId] = useState<number | null>(globalLegalEntityId);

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

  const submit = form.handleSubmit(async (values) => {
    const emptyToNull = (value: string): string | null => (value === '' ? null : value);
    const payload: CreateCounterpartyPayload = {
      name: values.name,
      inn: emptyToNull(values.inn),
      kpp: emptyToNull(values.kpp),
      ogrn: emptyToNull(values.ogrn),
      accountNumber: emptyToNull(values.accountNumber),
      bankName: emptyToNull(values.bankName),
      bik: emptyToNull(values.bik),
      correspondentAccount: emptyToNull(values.correspondentAccount),
      legalEntityId,
    };
    try {
      await createMutation.mutateAsync(payload);
      notifySuccess('Контрагент создан', values.name);
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError('Не удалось создать контрагента', error instanceof Error ? error.message : undefined);
    }
  });

  const fieldProps = (field: keyof CounterpartyFormValues) => ({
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
              <LegalEntityField value={legalEntityId} onChange={setLegalEntityId} />
            </div>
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