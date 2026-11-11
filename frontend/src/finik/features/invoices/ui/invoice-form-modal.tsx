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
import { Dialog, Select, TextArea, TextInput } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { applyServerErrors } from '../../../shared/lib/form';
import { ApiError } from '../../../shared/api/http-client';
import { MoneyInput } from '../../../shared/ui';
import { parseRublesInput } from '../../../shared/lib/money';
import { toApiDate, UI_DATE_FORMAT, today } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useCounterpartiesQuery } from '../../counterparties/api/counterparties-api';
import { useAllProjectsQuery } from '../../projects/api/projects-api';
import { DepartmentSelect } from '../../departments/ui/department-select';
import { useContractsQuery } from '../../contracts/api/contracts-api';
import {
  useCreateInvoiceMutation,
  useUpdateInvoiceMutation,
} from '../api/invoices-api';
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
    counterpartyId: z.string().min(1, 'Выберите контрагента'),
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
  });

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
    counterpartyId: String(invoice.counterpartyId),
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

  const form = useForm<InvoiceFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: EMPTY_VALUES,
  });

  useEffect(() => {
    if (open) {
      form.reset(invoice ? fromInvoice(invoice) : EMPTY_VALUES);
    }
  }, [open, invoice, form]);

  const counterpartiesQuery = useCounterpartiesQuery();
  const counterparties = counterpartiesQuery.data?.items ?? [];
  const projectsQuery = useAllProjectsQuery(open);
  const projects = projectsQuery.data ?? [];

  const selectedCounterparty = form.watch('counterpartyId');
  const selectedCounterpartyId = selectedCounterparty ? Number(selectedCounterparty) : null;
  const contractsQuery = useContractsQuery({ counterpartyId: selectedCounterpartyId, status: null, expiringDays: null });
  const contracts = contractsQuery.data?.items ?? [];

  const submit = form.handleSubmit(async (values) => {
    const amount = parseRublesInput(values.amount);
    if (amount === null) return;
    const payload = {
      number: values.number,
      counterpartyId: Number(values.counterpartyId),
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

  return (
    <Dialog open={open} onClose={onClose} qa="invoice-form-dialog" size="l">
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
          <div className={styles.spacing}>
            <Select
              label="Контрагент"
              width="max"
              value={form.watch('counterpartyId') ? [form.watch('counterpartyId')] : []}
              filterable
              filterPlaceholder="Поиск по названию"
              loading={counterpartiesQuery.isLoading}
              onUpdate={(value) => {
                form.setValue('counterpartyId', value[0] ?? '', { shouldValidate: true });
                form.setValue('contractId', '', { shouldValidate: true });
              }}
              qa="invoice-counterparty-select"
            >
              {counterparties.map((counterparty: Counterparty) => (
                <Select.Option key={counterparty.id} value={String(counterparty.id)}>
                  {counterparty.name}
                </Select.Option>
              ))}
            </Select>
          </div>
          <div className={styles.spacing}>
            <Select
              label="Проект (необязательно)"
              width="max"
              placeholder="Без проекта"
              value={form.watch('projectId') ? [form.watch('projectId') as string] : []}
              filterable
              filterPlaceholder="Поиск по названию"
              loading={projectsQuery.isLoading}
              onUpdate={(value) => form.setValue('projectId', value[0] ?? '', { shouldValidate: true })}
              qa="invoice-project-select"
            >
              {projects.map((project) => (
                <Select.Option key={project.id} value={String(project.id)}>
                  {project.name}
                </Select.Option>
              ))}
            </Select>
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
              placeholder={selectedCounterparty ? 'Выберите договор' : 'Сначала выберите контрагента'}
              value={form.watch('contractId') ? [form.watch('contractId') as string] : []}
              disabled={!selectedCounterparty}
              loading={contractsQuery.isLoading}
              onUpdate={(value) => form.setValue('contractId', value[0] ?? '', { shouldValidate: true })}
              qa="invoice-contract-select"
            >
              {contracts.map((contract: Contract) => (
                <Select.Option key={contract.id} value={String(contract.id)}>
                  {contract.number} · {contract.subject}
                </Select.Option>
              ))}
            </Select>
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