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
import { Select, TextArea, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { applyServerErrors } from '../../../shared/lib/form';
import { ApiError } from '../../../shared/api/http-client';
import { toApiDate, UI_DATE_FORMAT } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useCounterpartiesQuery } from '../../counterparties/api/counterparties-api';
import { useContactsQuery } from '../../contacts/api/contacts-api';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { LegalEntityField } from '../../legal-entity/ui/legal-entity-field';
import { LegalEntityRequisiteSelect } from '../../legal-entity/ui/legal-entity-requisite-select';
import { CounterpartyRequisiteSelect } from '../../counterparties/ui/counterparty-requisite-select';
import { ProjectSelect } from '../../projects/ui/project-select';
import { DepartmentSelect } from '../../departments/ui/department-select';
import { parseRublesInput, type Kopecks } from '../../../shared/lib/money';
import {
  useCreateContractMutation,
  useUpdateContractMutation,
} from '../api/contracts-api';
import type { Contract } from '../../../entities/contract';
import type { Counterparty } from '../../../entities/counterparty';
import styles from './contract-form-modal.module.css';

const CURRENCY_OPTIONS = ['RUB', 'USD', 'EUR'];

const schema = z
  .object({
    number: z.string().trim().min(1, 'Введите номер договора').max(64, 'Не больше 64 символов'),
    counterpartyId: z.string(),
    contactId: z.string().optional(),
    projectId: z.string(),
    legalEntityId: z.string().optional(),
    legalEntityRequisiteId: z.string().optional(),
    counterpartyRequisiteId: z.string().optional(),
    departmentId: z.string(),
    signedAt: z.string().min(1, 'Укажите дату подписания'),
    validFrom: z.string().min(1, 'Укажите дату начала'),
    validTo: z.string().optional(),
    amount: z
      .string()
      .trim()
      .max(20, 'Слишком большое значение')
      .refine((value) => value === '' || parseRublesInput(value) !== null, {
        message: 'Некорректная сумма',
      }),
    currency: z.string().min(1, 'Выберите валюту'),
    subject: z.string().trim().min(1, 'Введите предмет договора').max(500, 'Не больше 500 символов'),
    description: z.string().trim().max(1000, 'Не больше 1000 символов').optional(),
  })
  .refine((values) => values.counterpartyId !== '' || (values.contactId ?? '') !== '', {
    message: 'Выберите контрагента или контакт',
    path: ['counterpartyId'],
  })
  .refine((values) => values.validTo === '' || values.validTo === undefined || values.validTo >= values.validFrom, {
    message: 'Дата окончания раньше даты начала',
    path: ['validTo'],
  });

type ContractFormValues = z.infer<typeof schema>;

/** Cast helpers keep the watch-based controlled inputs typed for TextInput's string API. */

type ContractFieldKey =
  | 'number'
  | 'counterpartyId'
  | 'contactId'
  | 'projectId'
  | 'legalEntityId'
  | 'legalEntityRequisiteId'
  | 'counterpartyRequisiteId'
  | 'signedAt'
  | 'validFrom'
  | 'validTo'
  | 'amount'
  | 'currency'
  | 'subject'
  | 'description';

function fieldProps(form: ReturnType<typeof useForm<ContractFormValues>>, field: ContractFieldKey) {
  return {
    value: form.watch(field) as string | undefined,
    onUpdate: (value: string) => form.setValue(field, value, { shouldValidate: true }),
    validationState: form.formState.errors[field] ? ('invalid' as const) : undefined,
    errorMessage: form.formState.errors[field]?.message,
  };
}

function fromContract(contract: Contract): ContractFormValues {
  return {
    number: contract.number,
    counterpartyId: contract.counterpartyId === null ? '' : String(contract.counterpartyId),
    contactId: contract.contactId === null ? '' : String(contract.contactId),
    projectId: contract.projectId === null ? '' : String(contract.projectId),
    legalEntityId: contract.legalEntityId === null ? '' : String(contract.legalEntityId),
    legalEntityRequisiteId: contract.legalEntityRequisiteId === null ? '' : String(contract.legalEntityRequisiteId),
    counterpartyRequisiteId: contract.counterpartyRequisiteId == null ? '' : String(contract.counterpartyRequisiteId),
    departmentId: contract.departmentId ? String(contract.departmentId) : '',
    signedAt: contract.signedAt,
    validFrom: contract.validFrom,
    validTo: contract.validTo ?? '',
    amount: contract.amount === null ? '' : String(contract.amount / 100).replace('.', ','),
    currency: contract.currency,
    subject: contract.subject,
    description: contract.description ?? '',
  };
}

const EMPTY_VALUES: ContractFormValues = {
  number: '',
  counterpartyId: '',
  contactId: '',
  projectId: '',
  legalEntityId: '',
  legalEntityRequisiteId: '',
  counterpartyRequisiteId: '',
  departmentId: '',
  signedAt: '',
  validFrom: '',
  validTo: '',
  amount: '',
  currency: 'RUB',
  subject: '',
  description: '',
};

export function ContractFormModal({
  open,
  contract,
  onClose,
}: {
  open: boolean;
  contract: Contract | null;
  onClose: () => void;
}) {
  const isEdit = contract !== null;
  const createMutation = useCreateContractMutation();
  const updateMutation = useUpdateContractMutation();

  const form = useForm<ContractFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: EMPTY_VALUES,
  });

  useEffect(() => {
    if (open) {
      form.reset(contract ? fromContract(contract) : EMPTY_VALUES);
    }
  }, [open, contract, form]);

  const counterpartyEnabled = useModuleEnabled('counterparty');
  const contactEnabled = useModuleEnabled('contact');
  const counterpartiesQuery = useCounterpartiesQuery({}, open && counterpartyEnabled);
  const counterparties = counterpartiesQuery.data?.items ?? [];
  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const selectedCounterpartyId = form.watch('counterpartyId');
  const contactsQuery = useContactsQuery(
    {
      counterpartyId:
        counterpartyEnabled && selectedCounterpartyId !== '' ? Number(selectedCounterpartyId) : null,
      perPage: 200,
    },
    open && contactEnabled,
  );
  const contacts = contactsQuery.data?.items ?? [];

  const amountKopecks = (value: string): Kopecks | null => parseRublesInput(value);

  const submit = form.handleSubmit(async (values) => {
    const payload = {
      number: values.number,
      ...(counterpartyEnabled && values.counterpartyId !== ''
        ? { counterpartyId: Number(values.counterpartyId) }
        : {}),
      ...(contactEnabled && (values.contactId ?? '') !== ''
        ? { contactId: Number(values.contactId) }
        : {}),
      signedAt: values.signedAt,
      validFrom: values.validFrom,
      validTo: values.validTo === '' ? null : values.validTo,
      amount: values.amount === '' ? null : amountKopecks(values.amount),
      currency: values.currency,
      subject: values.subject,
      description: values.description === '' ? null : values.description,
      projectId: values.projectId === '' ? null : Number(values.projectId),
      legalEntityId: (values.legalEntityId ?? '') === '' ? null : Number(values.legalEntityId),
      legalEntityRequisiteId:
        (values.legalEntityRequisiteId ?? '') === '' ? null : Number(values.legalEntityRequisiteId),
      counterpartyRequisiteId:
        (values.counterpartyRequisiteId ?? '') === '' ? null : Number(values.counterpartyRequisiteId),
      departmentId: values.departmentId === '' ? null : Number(values.departmentId),
    };
    try {
      if (isEdit && contract) {
        await updateMutation.mutateAsync({ id: contract.id, payload });
        notifySuccess('Договор обновлён', payload.number);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Договор создан', payload.number);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось обновить договор' : 'Не удалось создать договор',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  const signedAtValue = form.watch('signedAt') ? dateTime({ input: form.watch('signedAt'), format: 'YYYY-MM-DD' }) : null;
  const validFromValue = form.watch('validFrom') ? dateTime({ input: form.watch('validFrom'), format: 'YYYY-MM-DD' }) : null;
  const validToValue = form.watch('validTo') ? dateTime({ input: form.watch('validTo'), format: 'YYYY-MM-DD' }) : null;

  const handleDateUpdate = (field: 'signedAt' | 'validFrom' | 'validTo') => (value: DateTime | null) => {
    if (value && isDateTimeValid(value)) {
      form.setValue(field, toApiDate(value), { shouldValidate: true });
    }
  };

  return (
    <Dialog open={open} onClose={onClose} qa="contract-form-dialog" size="l">
      <Dialog.Header caption={isEdit ? 'Изменить договор' : 'Новый договор'} />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма договора">
          <div className={styles.grid}>
            <TextInput label="Номер договора" placeholder="Д-2026-001" {...fieldProps(form, 'number')} qa="contract-number-input" />
            {counterpartyEnabled ? (
              <div className={styles.selectWrap}>
                <Select
                  label="Контрагент"
                  width="max"
                  value={form.watch('counterpartyId') ? [form.watch('counterpartyId')] : []}
                  filterable
                  filterPlaceholder="Поиск по названию"
                  loading={counterpartiesQuery.isLoading}
                  onUpdate={(value) => {
                    form.setValue('counterpartyId', value[0] ?? '', { shouldValidate: true });
                    form.setValue('contactId', '', { shouldValidate: true });
                    form.setValue('counterpartyRequisiteId', '', { shouldValidate: true });
                  }}
                  qa="contract-counterparty-select"
                >
                  {counterparties.map((counterparty: Counterparty) => (
                    <Select.Option key={counterparty.id} value={String(counterparty.id)}>
                      {counterparty.name}
                    </Select.Option>
                  ))}
                </Select>
              </div>
            ) : null}
            {counterpartyEnabled ? (
              <div className={styles.selectWrap}>
                <CounterpartyRequisiteSelect
                  counterpartyId={
                    form.watch('counterpartyId') ? Number(form.watch('counterpartyId')) : null
                  }
                  value={
                    form.watch('counterpartyRequisiteId')
                      ? Number(form.watch('counterpartyRequisiteId'))
                      : null
                  }
                  onChange={(value) =>
                    form.setValue(
                      'counterpartyRequisiteId',
                      value === null ? '' : String(value),
                      { shouldValidate: true },
                    )
                  }
                  enabled={open}
                  qa="contract-counterparty-requisite-select"
                />
              </div>
            ) : null}
            {contactEnabled ? (
              <div className={styles.selectWrap}>
                <Select
                  label="Контактное лицо"
                  width="max"
                  value={form.watch('contactId') ? [form.watch('contactId') as string] : []}
                  filterable
                  filterPlaceholder="Поиск по имени"
                  loading={contactsQuery.isLoading}
                  onUpdate={(value) => form.setValue('contactId', value[0] ?? '', { shouldValidate: true })}
                  qa="contract-contact-select"
                >
                  {contacts.map((contact) => (
                    <Select.Option key={contact.id} value={String(contact.id)}>
                      {contact.fullName}
                    </Select.Option>
                  ))}
                </Select>
              </div>
            ) : null}
            <div className={styles.selectWrap}>
              <ProjectSelect
                label="Проект"
                value={form.watch('projectId') ? Number(form.watch('projectId')) : null}
                onChange={(value) =>
                  form.setValue('projectId', value === null ? '' : String(value), {
                    shouldValidate: true,
                  })
                }
                placeholder="Без проекта"
                emptyLabel="Без проекта"
                enabled={open}
                qa="contract-project-select"
              />
            </div>
            <div className={styles.selectWrap}>
              <DepartmentSelect
                value={form.watch('departmentId')}
                onUpdate={(value) => form.setValue('departmentId', value, { shouldValidate: true })}
                qa="contract-department-select"
              />
            </div>
            <div className={styles.selectWrap}>
              <LegalEntityField
                value={form.watch('legalEntityId') ? Number(form.watch('legalEntityId')) : null}
                onChange={(value) => {
                  form.setValue('legalEntityId', value === null ? '' : String(value), { shouldValidate: true });
                  form.setValue('legalEntityRequisiteId', '', { shouldValidate: true });
                }}
              />
            </div>
            <div className={styles.selectWrap}>
              <LegalEntityRequisiteSelect
                legalEntityId={form.watch('legalEntityId') ? Number(form.watch('legalEntityId')) : null}
                value={form.watch('legalEntityRequisiteId') ? Number(form.watch('legalEntityRequisiteId')) : null}
                onChange={(value) =>
                  form.setValue('legalEntityRequisiteId', value === null ? '' : String(value), {
                    shouldValidate: true,
                  })
                }
                enabled={open}
                qa="contract-requisite-select"
              />
            </div>
          </div>
          <div className={styles.spacing}>
            <TextInput label="Предмет договора" placeholder="Поставка оборудования" {...fieldProps(form, 'subject')} qa="contract-subject-input" />
          </div>
          <div className={styles.row}>
            <div className={styles.field}>
              <span className={styles.label}>Дата подписания</span>
              <DatePicker
                value={signedAtValue}
                onUpdate={handleDateUpdate('signedAt')}
                format={UI_DATE_FORMAT}
              />
            </div>
            <div className={styles.field}>
              <span className={styles.label}>Действует с</span>
              <DatePicker
                value={validFromValue}
                onUpdate={handleDateUpdate('validFrom')}
                format={UI_DATE_FORMAT}
              />
            </div>
            <div className={styles.field}>
              <span className={styles.label}>Действует по</span>
              <DatePicker
                value={validToValue}
                onUpdate={handleDateUpdate('validTo')}
                format={UI_DATE_FORMAT}
                hasClear
              />
            </div>
          </div>
          <div className={styles.row}>
            <div className={styles.field}>
              <TextInput label="Сумма, ₽ (необязательно)" placeholder="1 500 000" {...fieldProps(form, 'amount')} qa="contract-amount-input" />
            </div>
            <div className={styles.field}>
              <Select
                label="Валюта"
                width="max"
                value={[form.watch('currency') || 'RUB']}
                onUpdate={(value) => form.setValue('currency', value[0] ?? 'RUB', { shouldValidate: true })}
                qa="contract-currency-select"
              >
                {CURRENCY_OPTIONS.map((currency) => (
                  <Select.Option key={currency} value={currency}>
                    {currency}
                  </Select.Option>
                ))}
              </Select>
            </div>
          </div>
          <div className={styles.spacing}>
            <span className={styles.label}>Описание</span>
            <TextArea placeholder="Комментарий к договору" rows={3} {...fieldProps(form, 'description')} qa="contract-description-input" />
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