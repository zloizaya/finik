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

import { useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Checkbox, Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { applyServerErrors } from '../../../shared/lib/form';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  LEGAL_ENTITY_CURRENCIES,
  TAX_REGIME_LABELS,
  TAX_REGIMES,
  type LegalEntity,
  type TaxRegime,
} from '../../../entities/legal-entity';
import {
  useCreateLegalEntityMutation,
  useUpdateLegalEntityMutation,
} from '../api/legal-entity-api';
import { LegalEntityImageField } from './legal-entity-image-field';
import styles from './legal-entity-form-modal.module.css';

const schema = z.object({
  name: z.string().trim().min(1, 'Введите название юрлица').max(255, 'Не больше 255 символов'),
  inn: z.string().trim().max(12, 'Не больше 12 символов').optional(),
  kpp: z.string().trim().max(9, 'Не больше 9 символов').optional(),
  ogrn: z.string().trim().max(15, 'Не больше 15 символов').optional(),
  taxRegime: z.enum(['usn_income', 'usn_income_expense', 'patent', 'osno']),
  taxRate: z
    .string()
    .trim()
    .max(3, 'Слишком большое значение')
    .refine((value) => value === '' || /^\d{1,3}$/.test(value), {
      message: 'Ставка — число от 0 до 100',
    }),
  region: z.string().trim().max(20, 'Не больше 20 символов').optional(),
  currency: z.string().min(1, 'Выберите валюту'),
  signature: z.string().optional(),
  stamp: z.string().optional(),
  isActive: z.boolean(),
});

type LegalEntityFormValues = z.infer<typeof schema>;

type LegalEntityFieldKey = 'name' | 'inn' | 'kpp' | 'ogrn' | 'taxRate' | 'region';

function fieldProps(
  form: ReturnType<typeof useForm<LegalEntityFormValues>>,
  field: LegalEntityFieldKey,
) {
  return {
    value: form.watch(field) ?? '',
    onUpdate: (value: string) => form.setValue(field, value, { shouldValidate: true }),
    validationState: form.formState.errors[field] ? ('invalid' as const) : undefined,
    errorMessage: form.formState.errors[field]?.message,
  };
}

const EMPTY_VALUES: LegalEntityFormValues = {
  name: '',
  inn: '',
  kpp: '',
  ogrn: '',
  taxRegime: 'osno',
  taxRate: '',
  region: '',
  currency: 'RUB',
  signature: '',
  stamp: '',
  isActive: true,
};

function fromEntity(entity: LegalEntity): LegalEntityFormValues {
  return {
    name: entity.name,
    inn: entity.inn ?? '',
    kpp: entity.kpp ?? '',
    ogrn: entity.ogrn ?? '',
    taxRegime: entity.taxRegime,
    taxRate: entity.taxRate === null ? '' : String(entity.taxRate),
    region: entity.region ?? '',
    currency: entity.currency,
    signature: entity.signature ?? '',
    stamp: entity.stamp ?? '',
    isActive: entity.isActive,
  };
}

/** Форма создания/правки юрлица (только admin). */
export function LegalEntityFormModal({
  open,
  entity = null,
  onClose,
}: {
  open: boolean;
  entity?: LegalEntity | null;
  onClose: () => void;
}) {
  const isEdit = entity !== null;
  const createMutation = useCreateLegalEntityMutation();
  const updateMutation = useUpdateLegalEntityMutation();

  const form = useForm<LegalEntityFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: EMPTY_VALUES,
  });

  useEffect(() => {
    if (open) {
      form.reset(entity ? fromEntity(entity) : EMPTY_VALUES);
    }
  }, [open, entity, form]);

  const submit = form.handleSubmit(async (values) => {
    const payload = {
      name: values.name,
      inn: values.inn === '' ? null : values.inn,
      kpp: values.kpp === '' ? null : values.kpp,
      ogrn: values.ogrn === '' ? null : values.ogrn,
      taxRegime: values.taxRegime,
      taxRate: values.taxRate === '' ? null : Number(values.taxRate),
      region: values.region === '' ? null : values.region,
      currency: values.currency,
      signature: values.signature ? values.signature : null,
      stamp: values.stamp ? values.stamp : null,
      isActive: values.isActive,
    };
    try {
      if (isEdit && entity) {
        await updateMutation.mutateAsync({ id: entity.id, payload });
        notifySuccess('Юрлицо обновлено', payload.name);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Юрлицо создано', payload.name);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось обновить юрлицо' : 'Не удалось создать юрлицо',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  return (
    <Dialog open={open} onClose={onClose} qa="legal-entity-form-dialog" size="l">
      <Dialog.Header caption={isEdit ? 'Изменить юрлицо' : 'Новое юрлицо'} />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма юридического лица">
          <TextInput label="Название" placeholder="ООО «Ромашка»" {...fieldProps(form, 'name')} qa="legal-entity-name-input" />
          <div className={styles.row}>
            <div className={styles.field}>
              <TextInput label="ИНН" placeholder="7701234567" {...fieldProps(form, 'inn')} qa="legal-entity-inn-input" />
            </div>
            <div className={styles.field}>
              <TextInput label="КПП" placeholder="770101001" {...fieldProps(form, 'kpp')} qa="legal-entity-kpp-input" />
            </div>
            <div className={styles.field}>
              <TextInput label="ОГРН" placeholder="1027700132195" {...fieldProps(form, 'ogrn')} qa="legal-entity-ogrn-input" />
            </div>
          </div>
          <div className={styles.row}>
            <div className={styles.field}>
              <Select
                label="Режим налогообложения"
                width="max"
                value={[form.watch('taxRegime')] /* eslint-disable-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately. */}
                onUpdate={(value) =>
                  form.setValue('taxRegime', (value[0] ?? 'osno') as TaxRegime, { shouldValidate: true })
                }
                qa="legal-entity-tax-regime-select"
              >
                {TAX_REGIMES.map((regime) => (
                  <Select.Option key={regime} value={regime}>
                    {TAX_REGIME_LABELS[regime]}
                  </Select.Option>
                ))}
              </Select>
            </div>
            <div className={styles.field}>
              <TextInput label="Ставка, %" placeholder="22" {...fieldProps(form, 'taxRate')} qa="legal-entity-tax-rate-input" />
            </div>
            <div className={styles.field}>
              <Select
                label="Валюта"
                width="max"
                value={[form.watch('currency') || 'RUB']}
                onUpdate={(value) => form.setValue('currency', value[0] ?? 'RUB', { shouldValidate: true })}
                qa="legal-entity-currency-select"
              >
                {LEGAL_ENTITY_CURRENCIES.map((currency) => (
                  <Select.Option key={currency} value={currency}>
                    {currency}
                  </Select.Option>
                ))}
              </Select>
            </div>
          </div>
          <TextInput label="Регион" placeholder="Москва" {...fieldProps(form, 'region')} qa="legal-entity-region-input" />
          <div className={styles.row}>
            <div className={styles.field}>
              <LegalEntityImageField
                label="Подпись"
                description="PNG или JPEG до 2 МБ. Выводится в счетах и актах."
                value={form.watch('signature') || null}
                error={form.formState.errors.signature?.message ?? null}
                onChange={(value) => form.setValue('signature', value ?? '', { shouldValidate: true })}
                qa="legal-entity-signature"
              />
            </div>
            <div className={styles.field}>
              <LegalEntityImageField
                label="Печать"
                description="PNG или JPEG до 2 МБ. Выводится в счетах и актах."
                value={form.watch('stamp') || null}
                error={form.formState.errors.stamp?.message ?? null}
                onChange={(value) => form.setValue('stamp', value ?? '', { shouldValidate: true })}
                qa="legal-entity-stamp"
              />
            </div>
          </div>
          <div className={styles.spacing}>
            <Checkbox
              checked={form.watch('isActive')}
              onUpdate={(checked) => form.setValue('isActive', checked, { shouldValidate: true })}
              qa="legal-entity-is-active-checkbox"
            >
              Юрлицо активно
            </Checkbox>
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        loading={form.formState.isSubmitting}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        propsButtonApply={{ view: 'action' }}
      />
    </Dialog>
  );
}