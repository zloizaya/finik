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
import { Button, Loader, Select, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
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
import {
  useCounterpartiesQuery,
  useCounterpartyQuery,
} from '../../counterparties/api/counterparties-api';
import { useContactsQuery } from '../../contacts/api/contacts-api';
import { useProjectNamesQuery } from '../../projects/api/projects-api';
import { ProjectSelect } from '../../projects/ui/project-select';
import { DepartmentSelect } from '../../departments/ui/department-select';
import { useContractsQuery } from '../../contracts/api/contracts-api';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { LegalEntityField } from '../../legal-entity/ui/legal-entity-field';
import { LegalEntityRequisiteSelect } from '../../legal-entity/ui/legal-entity-requisite-select';
import { CounterpartyRequisiteSelect } from '../../counterparties/ui/counterparty-requisite-select';
import { useDocumentNumberingQuery } from '../../document-numbering/api/document-numbering-api';
import {
  useCreateInvoiceMutation,
  useUpdateInvoiceMutation,
} from '../api/invoices-api';
import type { Contact } from '../../../entities/contact';
import type { Counterparty } from '../../../entities/counterparty';
import type { Contract } from '../../../entities/contract';
import { invoiceSubtotal, type Invoice, type InvoiceKind } from '../../../entities/invoice';
import styles from './invoice-form-modal.module.css';

const KIND_OPTIONS: { value: InvoiceKind; label: string }[] = [
  { value: 'receivable', label: 'Дебиторка (нам должны)' },
  { value: 'payable', label: 'Кредиторка (мы должны)' },
];

const CURRENCY_OPTIONS = ['RUB', 'USD', 'EUR'];

const schema = z
  .object({
    number: z.string().trim().max(64, 'Не больше 64 символов'),
    counterpartyId: z.string(),
    contactId: z.string().optional(),
    projectId: z.string(),
    legalEntityId: z.string().optional(),
    legalEntityRequisiteId: z.string().optional(),
    counterpartyRequisiteId: z.string().optional(),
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
    legalEntityId: invoice.legalEntityId === null ? '' : String(invoice.legalEntityId),
    legalEntityRequisiteId: invoice.legalEntityRequisiteId === null ? '' : String(invoice.legalEntityRequisiteId),
    counterpartyRequisiteId: invoice.counterpartyRequisiteId == null ? '' : String(invoice.counterpartyRequisiteId),
    departmentId: invoice.departmentId ? String(invoice.departmentId) : '',
    contractId: invoice.contractId === null ? '' : String(invoice.contractId),
    kind: invoice.kind,
    issuedAt: invoice.issuedAt,
    dueAt: invoice.dueAt ?? '',
    amount: String(invoiceSubtotal(invoice) / 100).replace('.', ','),
    currency: invoice.currency,
    description: invoice.description ?? '',
  };
}

const EMPTY_VALUES: InvoiceFormValues = {
  number: '',
  counterpartyId: '',
  contactId: '',
  projectId: '',
  legalEntityId: '',
  legalEntityRequisiteId: '',
  counterpartyRequisiteId: '',
  departmentId: '',
  contractId: '',
  kind: 'receivable',
  issuedAt: today(),
  dueAt: '',
  amount: '',
  currency: 'RUB',
  description: '',
};

/** Данные сделки для первичного заполнения нового счёта. */
export interface InvoiceDealPrefill {
  counterpartyId: number | null;
  contactId: number | null;
  projectId: number | null;
  contractId: number | null;
  /** Сделка ещё загружается: поля показывают загрузку, сохранение заблокировано. */
  loading?: boolean;
}

type PrefillField = 'counterpartyId' | 'contactId' | 'projectId' | 'contractId';

export function InvoiceFormModal({
  open,
  invoice,
  dealId,
  dealPrefill,
  onClose,
}: {
  open: boolean;
  invoice: Invoice | null;
  /** Привязка нового счёта к сделке CRM. */
  dealId?: number | null;
  /** Предзаполнение нового счёта из сделки; для редактирования игнорируется. */
  dealPrefill?: InvoiceDealPrefill | null;
  onClose: () => void;
}) {
  const isEdit = invoice !== null;
  const numberingQuery = useDocumentNumberingQuery(open && !isEdit);
  const invoiceNumbering = numberingQuery.data?.find((item) => item.documentType === 'invoice');
  const numberingLoading = open && !isEdit && numberingQuery.isPending;
  const numberingFetching = open && !isEdit && numberingQuery.isFetching;
  const numberingError = open && !isEdit && numberingQuery.isError && !invoiceNumbering;
  const autoNumbering = !isEdit && invoiceNumbering?.enabled === true;
  const manualCustomizedNumbering =
    !isEdit && !numberingLoading && !numberingError && invoiceNumbering?.customized === true && !autoNumbering;
  const createMutation = useCreateInvoiceMutation();
  const updateMutation = useUpdateInvoiceMutation();
  const [confirmOpen, setConfirmOpen] = useState(false);
  const autoSelectedFor = useRef<number | null>(null);
  const touchedPrefillFields = useRef<Set<PrefillField>>(new Set());
  const attemptedPrefillFields = useRef<Set<PrefillField>>(new Set());
  const autoPrefilledFields = useRef<Set<PrefillField>>(new Set());
  const prefillCancelled = useRef(false);
  const numberPrefillApplied = useRef(false);

  const form = useForm<InvoiceFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: EMPTY_VALUES,
    mode: 'onChange',
  });

  useEffect(() => {
    if (open) {
      form.reset(invoice ? fromInvoice(invoice) : EMPTY_VALUES);
      autoSelectedFor.current = null;
      touchedPrefillFields.current = new Set();
      attemptedPrefillFields.current = new Set();
      autoPrefilledFields.current = new Set();
      prefillCancelled.current = false;
      numberPrefillApplied.current = false;
    }
  }, [open, invoice, form]);

  // Если в «Нумерации документов» сохранён кастомный шаблон, но автонумерация
  // выключена, показываем его пример в ручном поле как подсказку.
  useEffect(() => {
    if (!open || isEdit || numberingLoading || numberingError) return;
    if (!manualCustomizedNumbering || !invoiceNumbering) return;
    if (numberPrefillApplied.current) return;
    numberPrefillApplied.current = true;
    if (form.getValues('number').trim() === '') {
      form.setValue('number', invoiceNumbering.example, { shouldValidate: true });
    }
  }, [open, isEdit, numberingLoading, numberingError, manualCustomizedNumbering, invoiceNumbering, form]);

  const counterpartyEnabled = useModuleEnabled('counterparty');
  const contactEnabled = useModuleEnabled('contact');
  const projectEnabled = useModuleEnabled('project');
  const counterpartiesQuery = useCounterpartiesQuery({}, open && counterpartyEnabled);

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
  const contracts = useMemo(() => contractsQuery.data?.items ?? [], [contractsQuery.data]);

  const prefill = isEdit ? null : dealPrefill ?? null;
  const prefillLoading = prefill?.loading === true;
  const prefillCounterpartyId = prefill?.counterpartyId ?? null;
  const prefillContactId = prefill?.contactId ?? null;
  const prefillProjectId = prefill?.projectId ?? null;
  const prefillContractId = prefill?.contractId ?? null;

  // Отдельно проверяем доступность контрагента из сделки: 403/404 не должны
  // молча оставлять поле пустым или открывать глобальную страницу «Доступ запрещён».
  const prefillCounterpartyQuery = useCounterpartyQuery(
    open && !isEdit && counterpartyEnabled ? prefillCounterpartyId : null,
    {
      enabled: open && !isEdit && counterpartyEnabled,
      silentForbidden: true,
    },
  );

  const counterpartyOptions = useMemo(() => {
    const items = counterpartiesQuery.data?.items ?? [];
    const fetched = prefillCounterpartyQuery.data;
    if (!fetched || items.some((item) => item.id === fetched.id)) return items;
    return [fetched, ...items];
  }, [counterpartiesQuery.data, prefillCounterpartyQuery.data]);

  const prefillCounterpartyError = (() => {
    if (
      !counterpartyEnabled ||
      prefillCounterpartyId === null ||
      prefillLoading ||
      prefillCounterpartyQuery.isFetching ||
      (selectedCounterpartyId !== null && selectedCounterpartyId !== prefillCounterpartyId)
    ) {
      return null;
    }
    const error = prefillCounterpartyQuery.error;
    if (!error) return null;
    if (error instanceof ApiError && error.status === 403) {
      return 'Контрагент из сделки недоступен: у вас нет прав на его просмотр.';
    }
    if (error instanceof ApiError && error.status === 404) {
      return 'Контрагент из сделки не найден.';
    }
    return 'Не удалось проверить контрагента из сделки.';
  })();

  const prefillCounterpartyReady =
    !counterpartyEnabled || prefillCounterpartyId === null || prefillCounterpartyQuery.isSuccess;
  const contactPrefillMatchesCounterparty = counterpartyEnabled
    ? selectedCounterpartyId === prefillCounterpartyId
    : selectedCounterpartyId === null;

  const projectNamesQuery = useProjectNamesQuery(
    prefillProjectId === null ? [] : [prefillProjectId],
    open && !isEdit && projectEnabled && !prefillLoading && prefillProjectId !== null,
  );

  const prefillCounterpartyPending =
    prefillCounterpartyId !== null && counterpartyEnabled && prefillCounterpartyQuery.isFetching;
  const prefillContactPending =
    prefillContactId !== null &&
    contactEnabled &&
    contactPrefillMatchesCounterparty &&
    contactsQuery.isLoading;
  const prefillContractPending =
    prefillContractId !== null &&
    selectedCounterpartyId !== null &&
    selectedCounterpartyId === prefillCounterpartyId &&
    contractsQuery.isLoading;
  const prefillProjectPending =
    prefillProjectId !== null && projectEnabled && projectNamesQuery.isLoading;

  const prefillBusy =
    open &&
    !isEdit &&
    prefill !== null &&
    (prefillLoading ||
      prefillCounterpartyPending ||
      prefillContactPending ||
      prefillContractPending ||
      prefillProjectPending);

  // Контрагент из сделки подставляем один раз за открытие диалога.
  useEffect(() => {
    if (!open || isEdit || !prefill || !counterpartyEnabled) return;
    if (prefillLoading || prefillCancelled.current) return;
    if (prefillCounterpartyId === null) return;
    if (touchedPrefillFields.current.has('counterpartyId')) return;
    if (attemptedPrefillFields.current.has('counterpartyId')) return;
    if (!prefillCounterpartyQuery.isSuccess) return;

    attemptedPrefillFields.current.add('counterpartyId');
    if (form.getValues('counterpartyId') !== '') return;

    form.setValue('counterpartyId', String(prefillCounterpartyId), { shouldValidate: true });
    autoPrefilledFields.current.add('counterpartyId');
  }, [
    open,
    isEdit,
    prefill,
    counterpartyEnabled,
    prefillLoading,
    prefillCounterpartyId,
    prefillCounterpartyQuery.isError,
    prefillCounterpartyQuery.isSuccess,
    form,
  ]);

  // Контакт подставляем только если он принадлежит выбранному контрагенту сделки.
  useEffect(() => {
    if (!open || isEdit || !prefill || !contactEnabled) return;
    if (prefillLoading || prefillCancelled.current) return;
    if (prefillContactId === null || prefillCounterpartyId === null) return;
    if (!contactPrefillMatchesCounterparty || !prefillCounterpartyReady) return;
    if (touchedPrefillFields.current.has('contactId')) return;
    if (attemptedPrefillFields.current.has('contactId')) return;
    if (!contactsQuery.isSuccess) return;

    attemptedPrefillFields.current.add('contactId');
    const contact = contacts.find((item) => item.id === prefillContactId);
    if (!contact || contact.counterpartyId !== prefillCounterpartyId) return;
    if (form.getValues('contactId') !== '') return;

    form.setValue('contactId', String(contact.id), { shouldValidate: true });
    autoPrefilledFields.current.add('contactId');
  }, [
    open,
    isEdit,
    prefill,
    contactEnabled,
    prefillLoading,
    prefillContactId,
    prefillCounterpartyId,
    contactPrefillMatchesCounterparty,
    prefillCounterpartyReady,
    contactsQuery.isSuccess,
    contacts,
    form,
  ]);

  // Проект из сделки подставляем, только если он доступен пользователю.
  useEffect(() => {
    if (!open || isEdit || !prefill || !projectEnabled) return;
    if (prefillLoading || prefillCancelled.current) return;
    if (prefillProjectId === null || !prefillCounterpartyReady) return;
    if (touchedPrefillFields.current.has('projectId')) return;
    if (attemptedPrefillFields.current.has('projectId')) return;
    if (!projectNamesQuery.isSuccess) return;

    attemptedPrefillFields.current.add('projectId');
    if (!projectNamesQuery.data?.has(prefillProjectId)) return;
    if (form.getValues('projectId') !== '') return;

    form.setValue('projectId', String(prefillProjectId), { shouldValidate: true });
    autoPrefilledFields.current.add('projectId');
  }, [
    open,
    isEdit,
    prefill,
    projectEnabled,
    prefillLoading,
    prefillProjectId,
    prefillCounterpartyReady,
    projectNamesQuery.isSuccess,
    projectNamesQuery.data,
    form,
  ]);

  // Договор подставляем, только если он есть в списке договоров выбранного контрагента.
  useEffect(() => {
    if (!open || isEdit || !prefill || !counterpartyEnabled) return;
    if (prefillLoading || prefillCancelled.current) return;
    if (prefillContractId === null || selectedCounterpartyId === null) return;
    if (selectedCounterpartyId !== prefillCounterpartyId || !prefillCounterpartyReady) return;
    if (touchedPrefillFields.current.has('contractId')) return;
    if (attemptedPrefillFields.current.has('contractId')) return;
    if (!contractsQuery.isSuccess) return;

    attemptedPrefillFields.current.add('contractId');
    const contract = contracts.find(
      (item) => item.id === prefillContractId && item.counterpartyId === selectedCounterpartyId,
    );
    if (!contract) return;
    if (form.getValues('contractId') !== '') return;

    form.setValue('contractId', String(contract.id), { shouldValidate: true });
    autoPrefilledFields.current.add('contractId');
  }, [
    open,
    isEdit,
    prefill,
    counterpartyEnabled,
    prefillLoading,
    prefillContractId,
    selectedCounterpartyId,
    prefillCounterpartyId,
    prefillCounterpartyReady,
    contractsQuery.isSuccess,
    contracts,
    form,
  ]);

  // Если у выбранного контрагента ровно один контакт — подставляем его,
  // но не возвращаем после того, как пользователь очистил поле вручную.
  // При наличии контакта в сделке автовыбор отключаем: чужой контакт недопустим.
  useEffect(() => {
    if (!open || !counterpartyEnabled || !contactEnabled || selectedCounterpartyId === null || !contactsQuery.isSuccess) return;
    if (
      prefillContactId !== null &&
      !prefillCancelled.current &&
      contactPrefillMatchesCounterparty
    ) return;
    if (autoSelectedFor.current === selectedCounterpartyId) return;

    autoSelectedFor.current = selectedCounterpartyId;
    if (form.getValues('contactId')) return;
    if (contacts.length !== 1) return;

    form.setValue('contactId', String(contacts[0].id), {
      shouldValidate: true,
      shouldDirty: true,
    });
  }, [
    open,
    counterpartyEnabled,
    contactEnabled,
    selectedCounterpartyId,
    contactsQuery.isSuccess,
    contacts,
    form,
    prefillContactId,
    contactPrefillMatchesCounterparty,
  ]);

  const submit = form.handleSubmit(async (values) => {
    // Пока данные сделки или настройки нумерации догружаются, не отправляем
    // форму: иначе можно зафиксировать ручной номер вместо автонумерации.
    if (prefillBusy || numberingLoading || numberingFetching) return;
    if (!autoNumbering && !isEdit && values.number.trim() === '') {
      form.setError('number', { type: 'manual', message: 'Введите номер счёта' });
      return;
    }
    const amount = parseRublesInput(values.amount);
    if (amount === null) return;
    const payload = {
      number: autoNumbering ? undefined : values.number,
      ...(counterpartyEnabled
        ? { counterpartyId: values.counterpartyId === '' ? null : Number(values.counterpartyId) }
        : {}),
      ...(contactEnabled ? { contactId: values.contactId ? Number(values.contactId) : null } : {}),
      projectId: values.projectId === '' ? null : Number(values.projectId),
      legalEntityId: (values.legalEntityId ?? '') === '' ? null : Number(values.legalEntityId),
      legalEntityRequisiteId:
        (values.legalEntityRequisiteId ?? '') === '' ? null : Number(values.legalEntityRequisiteId),
      counterpartyRequisiteId:
        (values.counterpartyRequisiteId ?? '') === '' ? null : Number(values.counterpartyRequisiteId),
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
        const created = await createMutation.mutateAsync(payload);
        notifySuccess('Счёт создан', created?.number ?? payload.number ?? 'Номер присвоен автоматически');
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        if (Object.keys(error.errorData ?? {}).length === 0) {
          notifyError(isEdit ? 'Не удалось обновить счёт' : 'Не удалось создать счёт', error.message);
        }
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
          <form onSubmit={submit} noValidate aria-label="Форма счёта" aria-busy={prefillBusy || undefined}>
            {prefillBusy ? (
              <div className={styles.prefillHint} role="status">
                <Loader size="s" />
                <Text variant="body-2" color="secondary">
                  Загружаем данные сделки…
                </Text>
              </div>
            ) : null}
            <div className={styles.grid}>
              {numberingLoading ? (
                <div className={styles.field}>
                  <TextInput
                    label="Номер счёта"
                    value=""
                    placeholder="Загружаем настройки нумерации…"
                    disabled
                    qa="invoice-number-loading"
                  />
                  <Text variant="caption-2" color="secondary">
                    Загружаем настройки нумерации из раздела «Нумерация документов»…
                  </Text>
                </div>
              ) : autoNumbering ? (
                <div className={styles.field}>
                  <TextInput
                    label="Номер счёта"
                    value={invoiceNumbering?.example ?? ''}
                    disabled
                    qa="invoice-auto-number"
                  />
                  <Text variant="caption-2" color="secondary">
                    Номер будет присвоен автоматически при сохранении по правилам раздела «Нумерация документов».
                  </Text>
                </div>
              ) : (
                <div className={styles.field}>
                  <TextInput
                    label="Номер счёта"
                    placeholder="С-2026-001"
                    {...fieldProps(form, 'number')}
                    qa="invoice-number-input"
                  />
                  {numberingError ? (
                    <Text variant="caption-2" color="warning">
                      Не удалось загрузить настройки нумерации — укажите номер вручную.
                    </Text>
                  ) : manualCustomizedNumbering ? (
                    <Text variant="caption-2" color="secondary">
                      Автонумерация выключена — можно изменить номер из настроек вручную.
                    </Text>
                  ) : null}
                </div>
              )}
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
                  loading={counterpartiesQuery.isLoading || prefillCounterpartyPending}
                  disabled={prefillLoading}
                  errorMessage={
                    prefillCounterpartyError ??
                    (counterpartiesQuery.isError ? 'Не удалось загрузить контрагентов' : undefined)
                  }
                  validationState={
                    prefillCounterpartyError || counterpartiesQuery.isError ? 'invalid' : undefined
                  }
                  onUpdate={(value) => {
                    const nextCounterparty = value[0] ?? '';
                    const nextCounterpartyId = nextCounterparty === '' ? null : Number(nextCounterparty);
                    const currentContactId = form.getValues('contactId');

                    touchedPrefillFields.current.add('counterpartyId');
                    prefillCancelled.current = true;

                    form.setValue('counterpartyId', nextCounterparty, { shouldValidate: true });
                    form.setValue('contractId', '', { shouldValidate: true });
                    form.setValue('counterpartyRequisiteId', '', { shouldValidate: true });

                    if (
                      autoPrefilledFields.current.has('projectId') &&
                      !touchedPrefillFields.current.has('projectId')
                    ) {
                      autoPrefilledFields.current.delete('projectId');
                      form.setValue('projectId', '', { shouldValidate: true });
                    }

                    if (nextCounterpartyId === null) {
                      form.setValue('contactId', '', { shouldValidate: true });
                    } else if (currentContactId) {
                      const currentContact = contacts.find(
                        (contact) => String(contact.id) === currentContactId,
                      );
                      if (
                        !currentContact ||
                        currentContact.counterpartyId !== nextCounterpartyId
                      ) {
                        form.setValue('contactId', '', { shouldValidate: true });
                      }
                    }

                    autoSelectedFor.current = null;
                  }}
                  qa="invoice-counterparty-select"
                >
                  {counterpartyOptions.map((counterparty: Counterparty) => (
                    <Select.Option key={counterparty.id} value={String(counterparty.id)}>
                      {counterparty.name}
                    </Select.Option>
                  ))}
                </Select>
                {prefillCounterpartyError ? (
                  <div className={styles.fieldHint} role="alert">
                    <span className={styles.fieldError}>{prefillCounterpartyError}</span>{' '}
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => void prefillCounterpartyQuery.refetch()}
                    >
                      Повторить
                    </Button>
                  </div>
                ) : null}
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
                  loading={contactsQuery.isLoading || prefillContactPending}
                  disabled={prefillLoading}
                  errorMessage={contactsQuery.isError ? 'Не удалось загрузить контакты' : undefined}
                  validationState={contactsQuery.isError ? 'invalid' : undefined}
                  aria-describedby={contactsQuery.isError || (!contactsQuery.isLoading && contacts.length === 0) ? 'invoice-contact-hint' : undefined}
                  onUpdate={(value) => {
                    const next = value[0] ?? '';
                    touchedPrefillFields.current.add('contactId');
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

            {counterpartyEnabled ? (
              <div className={styles.spacing}>
                <CounterpartyRequisiteSelect
                  counterpartyId={selectedCounterpartyId}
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
                  qa="invoice-counterparty-requisite-select"
                />
              </div>
            ) : null}

            <div className={styles.spacing}>
              <ProjectSelect
                label="Проект (необязательно)"
                placeholder="Без проекта"
                emptyLabel="Без проекта"
                value={form.watch('projectId') ? Number(form.watch('projectId')) : null}
                onChange={(value) => {
                  touchedPrefillFields.current.add('projectId');
                  form.setValue('projectId', value === null ? '' : String(value), {
                    shouldValidate: true,
                  });
                }}
                enabled={open}
                disabled={prefillLoading}
                qa="invoice-project-select"
              />
            </div>
            <div className={styles.spacing}>
              <DepartmentSelect
                value={form.watch('departmentId')}
                onUpdate={(value) => form.setValue('departmentId', value, { shouldValidate: true })}
                disabled={prefillLoading}
                qa="invoice-department-select"
              />
            </div>

            <div className={styles.spacing}>
              <Select
                label="Договор (необязательно)"
                width="max"
                placeholder={selectedCounterpartyId === null ? 'Сначала выберите контрагента' : 'Выберите договор'}
                value={form.watch('contractId') ? [form.watch('contractId') as string] : []}
                disabled={selectedCounterpartyId === null || prefillLoading}
                loading={contractsQuery.isLoading || prefillContractPending}
                errorMessage={contractsQuery.isError ? 'Не удалось загрузить договоры' : undefined}
                validationState={contractsQuery.isError ? 'invalid' : undefined}
                aria-describedby={contractsQuery.isError || (selectedCounterpartyId !== null && !contractsQuery.isLoading && contracts.length === 0) ? 'invoice-contract-hint' : undefined}
                onUpdate={(value) => {
                  touchedPrefillFields.current.add('contractId');
                  form.setValue('contractId', value[0] ?? '', { shouldValidate: true });
                }}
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

            <div className={styles.twoColumns}>
              <div className={styles.field}>
                <LegalEntityField
                  value={form.watch('legalEntityId') ? Number(form.watch('legalEntityId')) : null}
                  onChange={(value) => {
                    form.setValue('legalEntityId', value === null ? '' : String(value), { shouldValidate: true });
                    form.setValue('legalEntityRequisiteId', '', { shouldValidate: true });
                  }}
                />
              </div>
              <div className={styles.field}>
                <LegalEntityRequisiteSelect
                  legalEntityId={form.watch('legalEntityId') ? Number(form.watch('legalEntityId')) : null}
                  value={form.watch('legalEntityRequisiteId') ? Number(form.watch('legalEntityRequisiteId')) : null}
                  onChange={(value) =>
                    form.setValue('legalEntityRequisiteId', value === null ? '' : String(value), {
                      shouldValidate: true,
                    })
                  }
                  enabled={open}
                  qa="invoice-requisite-select"
                />
              </div>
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
            disabled:
              form.formState.isSubmitting ||
              prefillBusy ||
              numberingLoading ||
              numberingFetching ||
              !form.formState.isValid,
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
