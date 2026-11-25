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
import { Button, Dialog, Select, TextArea, TextInput } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { applyServerErrors } from '../../../shared/lib/form';
import { ApiError } from '../../../shared/api/http-client';
import { MoneyInput } from '../../../shared/ui';
import { ConfirmDialog } from '../../../shared/ui/confirm-dialog';
import { parseRublesInput } from '../../../shared/lib/money';
import { toApiDate, UI_DATE_FORMAT, today } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useCounterpartiesQuery } from '../../counterparties/api/counterparties-api';
import { useContactsQuery } from '../../contacts/api/contacts-api';
import { ProjectSelect } from '../../projects/ui/project-select';
import { DepartmentSelect } from '../../departments/ui/department-select';
import { useContractsQuery } from '../../contracts/api/contracts-api';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import {
  useCreateInvoiceMutation,
  useUpdateInvoiceMutation,
} from '../api/invoices-api';
import type { Contact } from '../../../entities/contact';
import type { Counterparty } from '../../../entities/counterparty';
import type { Contract } from '../../../entities/contract';
import type { Invoice, InvoiceKind } from '../../../entities/invoice';
import styles from './invoice-form-modal.module.css';

const KIND_OPTIONS: { value: InvoiceKind; label: string }[] = [
  { value: 'receivable', label: 'Дебиторка (нам должны)' },
  { value: 'payable', label: 'Кредиторка (мы должны)' },
];

const CURRENCY_OPTIONS = ['RUB', 'USD', 'EUR'];

const schema = z
  .object({
    number: z.string().trim().min(1, 'Введите номер счёта').max(64, 'Не больше 64 символов'),
    counterpartyId: z.string(),
    contactId: z.string().optional(),
    projectId: z.string(),
    departmentId: z.string(),
    contractId: z.string().optional(),
    kind: z.enum(['receivable', 'payable']),
    issuedAt: z.string().min(1, 'Укажите дату счёта'),
    dueAt: z.string().optional(),
    amount: z
      .string()
      .trim()
      .min(1, 'Введите сумму')
      .max(20, 'Слишком большое значение')
      .refine((value) => {
        const kopecks = parseRublesInput(value);
        return kopecks !== null && kopecks > 0;
      }, { message: 'Сумма должна быть больше нуля' }),
    currency: z.string().min(1, 'Выберите валюту'),
    description: z.string().trim().max(1000, 'Не больше 1000 символов').optional(),
  })
  .refine(
    (values) => values.counterpartyId !== '' || (values.contactId ?? '') !== '',
    { message: 'Выберите контрагента или контакт', path: ['counterpartyId'] },
  );

type InvoiceFormValues = z.infer<typeof schema>;

function fieldProps(form: ReturnType<typeof useForm<InvoiceFormValues>>, field: keyof InvoiceFormValues) {
  return {
    value: (form.watch(field) as string) ?? '',
    onUpdate: (value: string) => form.setValue(field, value, { shouldValidate: true }),
    validationState: form.formState.errors[field] ? ('invalid' as const) : undefined,
    errorMessage: form.formState.errors[field]?.message,
  };
}

function fromInvoice(invoice: Invoice): InvoiceFormValues {
  return {
    number: invoice.number,
    counterpartyId: invoice.counterpartyId === null ? '' : String(invoice.counterpartyId),
    contactId: invoice.contactId === null ? '' : String(invoice.contactId),
    projectId: invoice.projectId === null ? '' : String(invoice.projectId),
    departmentId: invoice.departmentId ? String(invoice.departmentId) : '',
    contractId: invoice.contractId === null ? '' : String(invoice.contractId),
    kind: invoice.kind,
    issuedAt: invoice.issuedAt,
    dueAt: invoice.dueAt ?? '',
    amount: String(invoice.amount / 100).replace('.', ','),
    currency: invoice.currency,
    description: invoice.description ?? '',
  };
}

const EMPTY_VALUES: InvoiceFormValues = {
  number: '',
  counterpartyId: '',
  contactId: '',
  projectId: '',
  departmentId: '',
  contractId: '',
  kind: 'receivable',
  issuedAt: today(),
  dueAt: '',
  amount: '',
  currency: 'RUB',
  description: '',
};

export function InvoiceFormModal({
  open,
  invoice,
  dealId,
  onClose,
}: {
  open: boolean;
  invoice: Invoice | null;
  /** Привязка нового счёта к сделке CRM. */
  dealId?: number | null;
  onClose: () => void;
}) {
  const isEdit = invoice !== null;
  const createMutation = useCreateInvoiceMutation();
  const updateMutation = useUpdateInvoiceMutation();
  const [confirmOpen, setConfirmOpen] = useState(false);
  const autoSelectedFor = useRef<number | null>(null);

  const form = useForm<InvoiceFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: EMPTY_VALUES,
    mode: 'onChange',
  });

  useEffect(() => {
    if (open) {
      form.reset(invoice ? fromInvoice(invoice) : EMPTY_VALUES);
      autoSelectedFor.current = null;
    }
  }, [open, invoice, form]);

  const counterpartyEnabled = useModuleEnabled('counterparty');
  const contactEnabled = useModuleEnabled('contact');
  const counterpartiesQuery = useCounterpartiesQuery({}, open && counterpartyEnabled);
  const counterparties = counterpartiesQuery.data?.items ?? [];

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const selectedCounterparty = form.watch('counterpartyId');
  const selectedCounterpartyId = selectedCounterparty ? Number(selectedCounterparty) : null;

  const contactsQuery = useContactsQuery(
    { counterpartyId: counterpartyEnabled ? selectedCounterpartyId : null, perPage: 200 },
    open && contactEnabled,
  );
  const contacts = useMemo(() => contactsQuery.data?.items ?? [], [contactsQuery.data]);

  const contractsQuery = useContractsQuery(
    { counterpartyId: selectedCounterpartyId, status: null, expiringDays: null },
    open && counterpartyEnabled && selectedCounterpartyId !== null,
  );
  const contracts = contractsQuery.data?.items ?? [];

  // Если у выбранного контрагента ровно один контакт — подставляем его,
  // но не возвращаем после того, как пользователь очистил поле вручную.
  useEffect(() => {
    if (!open || !counterpartyEnabled || !contactEnabled || selectedCounterpartyId === null || !contactsQuery.isSuccess) return;
    if (autoSelectedFor.current === selectedCounterpartyId) return;

    autoSelectedFor.current = selectedCounterpartyId;
    if (form.getValues('contactId')) return;
    if (contacts.length !== 1) return;

    form.setValue('contactId', String(contacts[0].id), {
      shouldValidate: true,
      shouldDirty: true,
    });
  }, [open, counterpartyEnabled, contactEnabled, selectedCounterpartyId, contactsQuery.isSuccess, contacts, form]);

  const submit = form.handleSubmit(async (values) => {
    const amount = parseRublesInput(values.amount);
    if (amount === null) return;
    const payload = {
      number: values.number,
      ...(counterpartyEnabled
        ? { counterpartyId: values.counterpartyId === '' ? null : Number(values.counterpartyId) }
        : {}),
      ...(contactEnabled ? { contactId: values.contactId ? Number(values.contactId) : null } : {}),
      projectId: values.projectId === '' ? null : Number(values.projectId),
      departmentId: values.departmentId === '' ? null : Number(values.departmentId),
      contractId: values.contractId === '' ? null : Number(values.contractId),
      kind: values.kind,
      issuedAt: values.issuedAt,
      dueAt: values.dueAt === '' ? null : values.dueAt,
      amount,
      currency: values.currency,
      description: values.description === '' ? null : values.description,
      ...(isEdit ? {} : { dealId: dealId ?? null }),
    };
    try {
      if (isEdit && invoice) {
        await updateMutation.mutateAsync({ id: invoice.id, payload });
        notifySuccess('Счёт обновлён', payload.number);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Счёт создан', payload.number);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось обновить счёт' : 'Не удалось создать счёт',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  const issuedAtValue = form.watch('issuedAt') ? dateTime({ input: form.watch('issuedAt'), format: 'YYYY-MM-DD' }) : null;
  const dueAtValue = form.watch('dueAt') ? dateTime({ input: form.watch('dueAt'), format: 'YYYY-MM-DD' }) : null;

  const handleDateUpdate = (field: 'issuedAt' | 'dueAt') => (value: DateTime | null) => {
    if (value && isDateTimeValid(value)) {
      form.setValue(field, toApiDate(value), { shouldValidate: true });
    }
  };

  const closeWithoutSaving = () => {
    form.reset(EMPTY_VALUES);
    setConfirmOpen(false);
    onClose();
  };

  const requestClose = () => {
    if (form.formState.isSubmitting) return;
    if (form.formState.isDirty) {
      setConfirmOpen(true);
      return;
    }
    onClose();
  };

  return (
    <>
      <Dialog open={open} onClose={requestClose} qa="invoice-form-dialog" size="l">
        <Dialog.Header caption={isEdit ? 'Изменить счёт' : 'Новый счёт'} />
        <Dialog.Body>
          <form onSubmit={submit} noValidate aria-label="Форма счёта">
            <div className={styles.grid}>
              <TextInput label="Номер счёта" placeholder="С-2026-001" {...fieldProps(form, 'number')} qa="invoice-number-input" />
              <div className={styles.selectWrap}>
                <Select
                  label="Направление"
                  width="max"
                  value={[form.watch('kind')]}
                  onUpdate={(value) => {
                    const next = value[0];
                    if (next === 'receivable' || next === 'payable') {
                      form.setValue('kind', next, { shouldValidate: true });
                    }
                  }}
                  qa="invoice-kind-select"
                >
                  {KIND_OPTIONS.map((kind) => (
                    <Select.Option key={kind.value} value={kind.value}>
                      {kind.label}
                    </Select.Option>
                  ))}
                </Select>
              </div>
            </div>

            <div className={styles.twoColumns}>
              {counterpartyEnabled ? (
              <div className={styles.field}>
                <Select
                  label="Контрагент"
                  width="max"
                  placeholder="Выберите контрагента"
                  value={form.watch('counterpartyId') ? [form.watch('counterpartyId')] : []}
                  filterable
                  filterPlaceholder="Поиск по названию"
                  loading={counterpartiesQuery.isLoading}
                  errorMessage={counterpartiesQuery.isError ? 'Не удалось загрузить контрагентов' : undefined}
                  validationState={counterpartiesQuery.isError ? 'invalid' : undefined}
                  onUpdate={(value) => {
                    const nextCounterparty = value[0] ?? '';
                    const nextCounterpartyId = nextCounterparty === '' ? null : Number(nextCounterparty);
                    const currentContactId = form.getValues('contactId');

                    form.setValue('counterpartyId', nextCounterparty, { shouldValidate: true });
                    form.setValue('contractId', '', { shouldValidate: true });

                    if (nextCounterpartyId !== null && currentContactId) {
                      const currentContact = contacts.find(
                        (contact) => String(contact.id) === currentContactId,
                      );
                      if (currentContact && currentContact.counterpartyId !== nextCounterpartyId) {
                        form.setValue('contactId', '', { shouldValidate: true });
                      }
                    }

                    autoSelectedFor.current = null;
                  }}
                  qa="invoice-counterparty-select"
                >
                  {counterparties.map((counterparty: Counterparty) => (
                    <Select.Option key={counterparty.id} value={String(counterparty.id)}>
                      {counterparty.name}
                    </Select.Option>
                  ))}
                </Select>
                {counterpartiesQuery.isError ? (
                  <div className={styles.fieldHint}>
                    <span className={styles.fieldError}>Не удалось загрузить контрагентов.</span>{' '}
                    <Button view="flat" size="s" onClick={() => void counterpartiesQuery.refetch()}>
                      Повторить
                    </Button>
                  </div>
                ) : null}
              </div>
              ) : null}

              {contactEnabled ? (
              <div className={styles.field}>
                <Select
                  label="Контакт"
                  width="max"
                  placeholder="Выберите контакт"
                  value={form.watch('contactId') ? [form.watch('contactId') as string] : []}
                  filterable
                  filterPlaceholder="Поиск по ФИО"
                  loading={contactsQuery.isLoading}
                  errorMessage={contactsQuery.isError ? 'Не удалось загрузить контакты' : undefined}
                  validationState={contactsQuery.isError ? 'invalid' : undefined}
                  aria-describedby={contactsQuery.isError || (!contactsQuery.isLoading && contacts.length === 0) ? 'invoice-contact-hint' : undefined}
                  onUpdate={(value) => {
                    const next = value[0] ?? '';
                    form.setValue('contactId', next === 'none' ? '' : next, { shouldValidate: true });
                  }}
                  qa="invoice-contact-select"
                >
                  {[
                    <Select.Option key="none" value="none">
                      Не выбран
                    </Select.Option>,
                    ...contacts.map((contact: Contact) => (
                      <Select.Option
                        key={contact.id}
                        value={String(contact.id)}
                        text={contact.fullName}
                      >
                        <span className={styles.contactOption}>
                          <span>{contact.fullName}</span>
                          {contact.position ? (
                            <span className={styles.contactOptionMeta}>{contact.position}</span>
                          ) : null}
                        </span>
                      </Select.Option>
                    )),
                  ]}
                </Select>
                {contactsQuery.isError ? (
                  <div className={styles.fieldHint} id="invoice-contact-hint">
                    <span className={styles.fieldError}>Не удалось загрузить контакты.</span>{' '}
                    <Button view="flat" size="s" onClick={() => void contactsQuery.refetch()}>
                      Повторить
                    </Button>
                  </div>
                ) : null}
                {!contactsQuery.isLoading && !contactsQuery.isError && contacts.length === 0 ? (
                  <span className={styles.fieldHint} id="invoice-contact-hint">
                    Контакты не найдены
                  </span>
                ) : null}
              </div>
              ) : null}
            </div>

            <div className={styles.spacing}>
              <ProjectSelect
                label="Проект (необязательно)"
                placeholder="Без проекта"
                emptyLabel="Без проекта"
                value={form.watch('projectId') ? Number(form.watch('projectId')) : null}
                onChange={(value) =>
                  form.setValue('projectId', value === null ? '' : String(value), {
                    shouldValidate: true,
                  })
                }
                enabled={open}
                qa="invoice-project-select"
              />
            </div>
            <div className={styles.spacing}>
              <DepartmentSelect
                value={form.watch('departmentId')}
                onUpdate={(value) => form.setValue('departmentId', value, { shouldValidate: true })}
                qa="invoice-department-select"
              />
            </div>

            <div className={styles.spacing}>
              <Select
                label="Договор (необязательно)"
                width="max"
                placeholder={selectedCounterpartyId === null ? 'Сначала выберите контрагента' : 'Выберите договор'}
                value={form.watch('contractId') ? [form.watch('contractId') as string] : []}
                disabled={selectedCounterpartyId === null}
                loading={contractsQuery.isLoading}
                errorMessage={contractsQuery.isError ? 'Не удалось загрузить договоры' : undefined}
                validationState={contractsQuery.isError ? 'invalid' : undefined}
                aria-describedby={contractsQuery.isError || (selectedCounterpartyId !== null && !contractsQuery.isLoading && contracts.length === 0) ? 'invoice-contract-hint' : undefined}
                onUpdate={(value) => form.setValue('contractId', value[0] ?? '', { shouldValidate: true })}
                qa="invoice-contract-select"
              >
                {contracts.map((contract: Contract) => (
                  <Select.Option key={contract.id} value={String(contract.id)}>
                    {contract.number} · {contract.subject}
                  </Select.Option>
                ))}
              </Select>
              {contractsQuery.isError ? (
                <div className={styles.fieldHint} id="invoice-contract-hint">
                  <span className={styles.fieldError}>Не удалось загрузить договоры.</span>{' '}
                  <Button view="flat" size="s" onClick={() => void contractsQuery.refetch()}>
                    Повторить
                  </Button>
                </div>
              ) : null}
              {selectedCounterpartyId !== null && !contractsQuery.isLoading && !contractsQuery.isError && contracts.length === 0 ? (
                <span className={styles.fieldHint} id="invoice-contract-hint">
                  Договоры не найдены
                </span>
              ) : null}
            </div>

            <div className={styles.row}>
              <div className={styles.field}>
                <span className={styles.label}>Дата счёта</span>
                <DatePicker
                  value={issuedAtValue}
                  onUpdate={handleDateUpdate('issuedAt')}
                  format={UI_DATE_FORMAT}
                />
              </div>
              <div className={styles.field}>
                <span className={styles.label}>Срок оплаты</span>
                <DatePicker
                  value={dueAtValue}
                  onUpdate={handleDateUpdate('dueAt')}
                  format={UI_DATE_FORMAT}
                  hasClear
                />
              </div>
            </div>
            <div className={styles.row}>
              <div className={styles.field}>
                <MoneyInput label="Сумма, ₽" {...fieldProps(form, 'amount')} qa="invoice-amount-input" />
              </div>
              <div className={styles.field}>
                <Select
                  label="Валюта"
                  width="max"
                  value={[form.watch('currency') || 'RUB']}
                  onUpdate={(value) => form.setValue('currency', value[0] ?? 'RUB', { shouldValidate: true })}
                  qa="invoice-currency-select"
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
              <TextArea rows={3} {...fieldProps(form, 'description')} qa="invoice-description-input" />
            </div>
          </form>
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonCancel={closeWithoutSaving}
          onClickButtonApply={() => void submit()}
          loading={form.formState.isSubmitting}
          textButtonCancel="Отмена"
          textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
          propsButtonCancel={{ disabled: form.formState.isSubmitting }}
          propsButtonApply={{
            view: 'action',
            disabled: form.formState.isSubmitting || !form.formState.isValid,
          }}
        />
      </Dialog>

      <ConfirmDialog
        open={confirmOpen}
        title="Не сохранять изменения?"
        message="Введённые данные счёта будут потеряны."
        confirmLabel="Не сохранять"
        onConfirm={closeWithoutSaving}
        onClose={() => setConfirmOpen(false)}
      />
    </>
  );
}
