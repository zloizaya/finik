'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useRef, useState } from 'react';
import { useForm } from 'react-hook-form';
import type { Path } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Select, TextArea, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors, errorToMessage } from '../../../shared/lib/form';
import { asKopecks, minorUnitsToInput, parseMinorUnitsInput } from '../../../shared/lib/money';
import { toApiDate, today } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type { Deal, DealCreatePayload, DealPipeline, DealTag, DealType } from '../../../entities/deal';
import {
  isDealCustomFieldVisible,
} from '../../../entities/deal-custom-field';
import type { CurrencyCode } from '../../../entities/currency';
import { defaultCurrencyCode } from '../../currency/api/currencies-api';
import { useContactsQuery } from '../../contacts/api/contacts-api';
import { useCounterpartiesQuery } from '../../counterparties/api/counterparties-api';
import { ProjectSelect } from '../../projects/ui/project-select';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { useContractsQuery } from '../../contracts/api/contracts-api';
import { useUsersQuery } from '../../auth/api/auth-api';
import { useAllWarehousesQuery } from '../../inventory/api/inventory-api';
import { useAuthStore } from '../../auth/model/auth-store';
import { useLegalEntityScopeStore } from '../../legal-entity/model/legal-entity-scope-store';
import { LegalEntityField } from '../../legal-entity/ui/legal-entity-field';
import {
  useCreateDealMutation,
  useUpdateDealMutation,
} from '../api/deals-api';
import {
  useDealCustomFieldsQuery,
} from '../api/deal-custom-fields-api';
import {
  buildDealCustomFieldPayload,
  customFieldServerErrors,
  initialDealCustomFieldFormValues,
  withoutCustomFieldErrors,
} from '../lib/deal-custom-fields';
import { useDealCustomReferenceData } from '../lib/use-deal-custom-reference-data';
import { dealMinorUnits } from './deal-money';
import { DealTagSelect } from './deal-tag-select';
import { DealCustomFieldsSection } from './deal-custom-fields-section';
import styles from './deal-form-modal.module.css';

const schema = z.object({
  title: z.string().trim().min(1, 'Введите название сделки').max(255, 'Не больше 255 символов'),
  amount: z.string().trim().max(24, 'Слишком большое значение'),
  currency: z.string().min(3, 'Выберите валюту'),
  pipelineId: z.string().min(1, 'Выберите воронку'),
  stageId: z.string(),
  typeId: z.string(),
  counterpartyId: z.string(),
  contactId: z.string(),
  responsibleId: z.string(),
  projectId: z.string(),
  contractId: z.string(),
  dueDate: z.string(),
  description: z.string().max(4000, 'Не больше 4000 символов'),
  warehouseId: z.string(),
  tagIds: z.array(z.number()),
  customFields: z.record(z.string(), z.unknown()),
});

type FormValues = z.infer<typeof schema>;

function emptyValues(
  currency: string,
  pipeline?: DealPipeline,
  initialContactId?: number | null,
  initialCounterpartyId?: number | null,
): FormValues {
  return {
    title: '',
    amount: '',
    currency,
    pipelineId: pipeline ? String(pipeline.id) : '',
    stageId: pipeline?.stages[0] ? String(pipeline.stages[0].id) : '',
    typeId: '',
    counterpartyId: initialCounterpartyId != null ? String(initialCounterpartyId) : '',
    contactId: initialContactId != null ? String(initialContactId) : '',
    responsibleId: '',
    projectId: '',
    contractId: '',
    dueDate: today(),
    description: '',
    warehouseId: '',
    tagIds: [],
    customFields: {},
  };
}

function fromDeal(deal: Deal, currencyCodes: CurrencyCode[] | undefined): FormValues {
  return {
    title: deal.title,
    amount: minorUnitsToInput(deal.amount, dealMinorUnits(deal.currency, currencyCodes)),
    currency: deal.currency,
    pipelineId: String(deal.pipelineId),
    stageId: String(deal.stageId),
    typeId: deal.typeId === null ? '' : String(deal.typeId),
    counterpartyId: deal.counterpartyId === null ? '' : String(deal.counterpartyId),
    contactId: deal.contactId === null ? '' : String(deal.contactId),
    responsibleId: deal.responsibleId === null ? '' : String(deal.responsibleId),
    projectId: deal.projectId === null ? '' : String(deal.projectId),
    contractId: deal.contractId === null ? '' : String(deal.contractId),
    dueDate: deal.dueDate ?? '',
    description: deal.description ?? '',
    warehouseId: deal.warehouseId == null ? '' : String(deal.warehouseId),
    tagIds: deal.tags.map((tag) => tag.id),
    customFields: {},
  };
}

export interface DealFormModalProps {
  open: boolean;
  deal: Deal | null;
  pipelines: DealPipeline[];
  types: DealType[];
  tags: DealTag[];
  currencyCodes: CurrencyCode[] | undefined;
  onClose: () => void;
  onCreated?: (deal: Deal) => void;
  initialContactId?: number | null;
  initialCounterpartyId?: number | null;
}

/** Единая форма создания/редактирования сделки. */
export function DealFormModal({
  open,
  deal,
  pipelines,
  types,
  tags,
  currencyCodes,
  onClose,
  onCreated,
  initialContactId = null,
  initialCounterpartyId = null,
}: DealFormModalProps) {
  const isEdit = deal !== null;
  const createMutation = useCreateDealMutation();
  const updateMutation = useUpdateDealMutation();
  const formRef = useRef<HTMLFormElement>(null);
  const canPickUsers = useAuthStore((s) => s.grants.users === true);
  const globalLegalEntityId = useLegalEntityScopeStore((s) => s.legalEntityId);
  const dealEnabled = useModuleEnabled('deal');
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const contactEnabled = useModuleEnabled('contact');
  const [legalEntityId, setLegalEntityId] = useState<number | null>(deal?.legalEntityId ?? globalLegalEntityId);
  const customFieldsQuery = useDealCustomFieldsQuery({ enabled: open && dealEnabled });
  const warehousesQuery = useAllWarehousesQuery(open && dealEnabled);
  const activeWarehouses = useMemo(
    () => (warehousesQuery.data ?? []).filter((warehouse) => warehouse.isActive !== false),
    [warehousesQuery.data],
  );
  const customFieldDefinitions = useMemo(
    () =>
      (customFieldsQuery.data ?? []).filter((field) => isDealCustomFieldVisible(field, 'form')),
    [customFieldsQuery.data],
  );
  const customFieldsInitializedRef = useRef<string | null>(null);
  const referenceData = useDealCustomReferenceData(customFieldDefinitions, deal?.customFields);

  const defaultPipeline = useMemo(
    () => pipelines.find((pipeline) => pipeline.isDefault) ?? pipelines[0],
    [pipelines],
  );

  const form = useForm<FormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: emptyValues(
      defaultCurrencyCode(currencyCodes),
      defaultPipeline,
      initialContactId,
      initialCounterpartyId,
    ),
  });

  useEffect(() => {
    if (!open) {
      customFieldsInitializedRef.current = null;
      return;
    }
    customFieldsInitializedRef.current = null;
    form.reset(
      deal
        ? fromDeal(deal, currencyCodes)
        : emptyValues(
            defaultCurrencyCode(currencyCodes),
            defaultPipeline,
            initialContactId,
            initialCounterpartyId,
          ),
    );
  }, [open, deal, defaultPipeline, currencyCodes, initialContactId, initialCounterpartyId, form]);

  // Определения полей грузятся после открытия модалки: инициализируем значения
  // один раз, чтобы не перетирать ввод пользователя при refetch.
  useEffect(() => {
    if (!open || !dealEnabled || !customFieldsQuery.data) return;
    const key = deal ? `deal:${deal.id}` : 'new';
    if (customFieldsInitializedRef.current === key) return;

    form.setValue(
      'customFields',
      initialDealCustomFieldFormValues(customFieldDefinitions, deal?.customFields, deal === null),
      { shouldDirty: false, shouldValidate: false },
    );
    customFieldsInitializedRef.current = key;
  }, [open, dealEnabled, customFieldsQuery.data, customFieldDefinitions, deal, form]);

  useEffect(() => {
    if (!open || isEdit || activeWarehouses.length !== 1) return;
    if (form.getValues('warehouseId') === '') {
      form.setValue('warehouseId', String(activeWarehouses[0].id));
    }
  }, [open, isEdit, activeWarehouses, form]);

  const pipelineId = Number(form.watch('pipelineId')) || null;
  const pipeline = pipelines.find((item) => item.id === pipelineId) ?? defaultPipeline;
  const stages = pipeline?.stages ?? [];
  const currency = form.watch('currency') || defaultCurrencyCode(currencyCodes);
  const symbol = currencyCodes?.find((code) => code.code === currency)?.symbol ?? currency;
  const customFieldValues = form.watch('customFields') ?? {};
  const customFieldErrors = useMemo(() => {
    const raw = form.formState.errors.customFields as
      | Record<string, { message?: string } | undefined>
      | undefined;
    const result: Record<string, string> = {};
    for (const [code, error] of Object.entries(raw ?? {})) {
      if (error?.message) result[code] = error.message;
    }
    return result;
  }, [form.formState.errors.customFields]);
  const showCustomFields =
    dealEnabled &&
    (customFieldsQuery.isLoading ||
      customFieldsQuery.isError ||
      customFieldDefinitions.length > 0);

  const counterpartyId = form.watch('counterpartyId');
  const counterpartyQuery = useCounterpartiesQuery({ perPage: 200 }, open && counterpartyEnabled);
  const contactsQuery = useContactsQuery({ perPage: 200 }, open && contactEnabled);
  const contractsQuery = useContractsQuery({
    counterpartyId: counterpartyId === '' ? null : Number(counterpartyId),
    status: null,
    expiringDays: null,
    perPage: 200,
  });
  const usersQuery = useUsersQuery(open && canPickUsers);

  const submit = form.handleSubmit(async (values) => {
    const scale = dealMinorUnits(values.currency, currencyCodes);
    const amount = values.amount === '' ? asKopecks(0) : parseMinorUnitsInput(values.amount, scale);
    if (amount === null) {
      form.setError('amount', { message: `Введите сумму с ${scale} знаками после запятой` });
      return;
    }

    const customResult = buildDealCustomFieldPayload(
      customFieldDefinitions,
      values.customFields ?? {},
      isEdit ? deal?.customFields : null,
      isEdit ? 'edit' : 'create',
    );
    if (Object.keys(customResult.errors).length > 0) {
      for (const [code, message] of Object.entries(customResult.errors)) {
        form.setError(`customFields.${code}` as Path<FormValues>, {
          type: 'validate',
          message,
        });
      }
      return;
    }

    const payload: DealCreatePayload = {
      title: values.title,
      pipelineId: Number(values.pipelineId),
      stageId: values.stageId === '' ? null : Number(values.stageId),
      amount,
      currency: values.currency,
      typeId: values.typeId === '' ? null : Number(values.typeId),
      counterpartyId: values.counterpartyId === '' ? null : Number(values.counterpartyId),
      contactId: values.contactId === '' ? null : Number(values.contactId),
      responsibleId: values.responsibleId === '' ? null : Number(values.responsibleId),
      projectId: values.projectId === '' ? null : Number(values.projectId),
      contractId: values.contractId === '' ? null : Number(values.contractId),
      legalEntityId,
      warehouseId: values.warehouseId === '' ? null : Number(values.warehouseId),
      dueDate: values.dueDate === '' ? null : values.dueDate,
      description: values.description === '' ? null : values.description,
      tags: values.tagIds,
      ...(Object.keys(customResult.payload).length > 0
        ? { customFields: customResult.payload }
        : {}),
    };

    try {
      if (isEdit && deal) {
        await updateMutation.mutateAsync({ id: deal.id, payload });
        notifySuccess('Сделка обновлена', values.title);
      } else {
        const created = await createMutation.mutateAsync(payload);
        notifySuccess('Сделка создана', values.title);
        onCreated?.(created);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        let hasFieldErrors = false;
        const customErrors = customFieldServerErrors(error.errorData);
        for (const [code, message] of Object.entries(customErrors.fields)) {
          form.setError(`customFields.${code}` as Path<FormValues>, {
            type: 'server',
            message,
          });
          hasFieldErrors = true;
        }
        if (customErrors.root) {
          form.setError('customFields' as Path<FormValues>, {
            type: 'server',
            message: customErrors.root,
          });
          hasFieldErrors = true;
        }

        const otherErrors = withoutCustomFieldErrors(error.errorData);
        if (Object.keys(otherErrors).length > 0) {
          applyServerErrors(
            new ApiError(error.status, error.message, otherErrors, error.details),
            form.setError,
          );
          hasFieldErrors = true;
        }
        if (!hasFieldErrors) {
          notifyError(
            isEdit ? 'Не удалось обновить сделку' : 'Не удалось создать сделку',
            error.message,
          );
        }
        return;
      }
      notifyError(isEdit ? 'Не удалось обновить сделку' : 'Не удалось создать сделку', error instanceof Error ? error.message : undefined);
    }
  });

  const dueDateValue = form.watch('dueDate')
    ? dateTime({ input: form.watch('dueDate'), format: 'YYYY-MM-DD' })
    : null;

  const handleDueDate = (value: DateTime | null) => {
    if (value && isDateTimeValid(value)) {
      form.setValue('dueDate', toApiDate(value), { shouldValidate: true });
    } else if (value === null) {
      form.setValue('dueDate', '');
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="l" qa="deal-form-dialog">
      <Dialog.Header caption={isEdit ? 'Изменить сделку' : 'Новая сделка'} />
      <Dialog.Body>
        <form ref={formRef} onSubmit={submit} noValidate aria-label="Форма сделки">
          <div className={styles.grid}>
            <div className={styles.span2}>
              <TextInput
                label="Название"
                value={form.watch('title')}
                onUpdate={(value) => form.setValue('title', value, { shouldValidate: true })}
                validationState={form.formState.errors.title ? 'invalid' : undefined}
                errorMessage={form.formState.errors.title?.message}
                qa="deal-title-input"
              />
            </div>

            <div className={styles.amountRow}>
              <TextInput
                label="Сумма"
                value={form.watch('amount')}
                onUpdate={(value) => form.setValue('amount', value, { shouldValidate: true })}
                placeholder={dealMinorUnits(currency, currencyCodes) === 0 ? '0' : '0,00'}
                endContent={<span aria-hidden>{symbol}</span>}
                validationState={form.formState.errors.amount ? 'invalid' : undefined}
                errorMessage={form.formState.errors.amount?.message}
                qa="deal-amount-input"
              />
              <Select
                label="Валюта"
                width="max"
                value={[currency]}
                onUpdate={(values) => {
                  const next = values[0];
                  if (next) form.setValue('currency', next, { shouldValidate: true });
                }}
                qa="deal-currency-select"
              >
                {(currencyCodes ?? []).map((code) => (
                  <Select.Option key={code.code} value={code.code}>
                    {code.code} — {code.name}
                  </Select.Option>
                ))}
              </Select>
            </div>

            <Select
              label="Воронка"
              width="max"
              value={pipeline ? [String(pipeline.id)] : []}
              onUpdate={(values) => {
                const next = pipelines.find((item) => String(item.id) === values[0]);
                form.setValue('pipelineId', next ? String(next.id) : '', { shouldValidate: true });
                form.setValue('stageId', next?.stages[0] ? String(next.stages[0].id) : '');
              }}
              qa="deal-pipeline-select"
            >
              {pipelines.map((item) => (
                <Select.Option key={item.id} value={String(item.id)}>
                  {item.name}
                </Select.Option>
              ))}
            </Select>

            <Select
              label="Стадия"
              width="max"
              value={form.watch('stageId') ? [form.watch('stageId')] : []}
              onUpdate={(values) => form.setValue('stageId', values[0] ?? '')}
              disabled={stages.length === 0}
              qa="deal-stage-select"
            >
              {stages.map((stage) => (
                <Select.Option key={stage.id} value={String(stage.id)}>
                  {stage.name}
                </Select.Option>
              ))}
            </Select>

            <Select
              label="Склад для списания"
              width="max"
              value={form.watch('warehouseId') ? [form.watch('warehouseId')] : []}
              onUpdate={(values) => form.setValue('warehouseId', values[0] ?? '')}
              placeholder="Не выбран"
              loading={warehousesQuery.isLoading}
              qa="deal-warehouse-select"
            >
              {activeWarehouses.map((warehouse) => (
                <Select.Option key={warehouse.id} value={String(warehouse.id)}>
                  {warehouse.name}
                </Select.Option>
              ))}
            </Select>

            <Select
              label="Тип"
              width="max"
              value={form.watch('typeId') ? [form.watch('typeId')] : []}
              onUpdate={(values) => form.setValue('typeId', values[0] ?? '')}
              placeholder="Без типа"
              qa="deal-type-select"
            >
              {types
                .filter((type) => type.isActive || form.watch('typeId') === String(type.id)) /* eslint-disable-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately. */
                .map((type) => (
                  <Select.Option key={type.id} value={String(type.id)}>
                    {type.name}
                  </Select.Option>
                ))}
            </Select>

            <div className={styles.span2}>
              <DealTagSelect
                tags={tags}
                value={form.watch('tagIds')}
                onUpdate={(ids) => form.setValue('tagIds', ids, { shouldValidate: true })}
              />
            </div>

            {counterpartyEnabled ? (
              <Select
                label="Контрагент"
                width="max"
                filterable
                value={form.watch('counterpartyId') ? [form.watch('counterpartyId')] : []}
                onUpdate={(values) => {
                  form.setValue('counterpartyId', values[0] ?? '');
                  form.setValue('contractId', '');
                }}
                loading={counterpartyQuery.isLoading}
                placeholder="Не выбран"
                qa="deal-counterparty-select"
              >
                {(counterpartyQuery.data?.items ?? []).map((item) => (
                  <Select.Option key={item.id} value={String(item.id)}>
                    {item.name}
                  </Select.Option>
                ))}
              </Select>
            ) : null}

            {contactEnabled ? (
              <Select
                label="Контакт"
                width="max"
                filterable
                value={form.watch('contactId') ? [form.watch('contactId')] : []}
                onUpdate={(values) => form.setValue('contactId', values[0] ?? '')}
                loading={contactsQuery.isLoading}
                placeholder="Не выбран"
                qa="deal-contact-select"
              >
                {(contactsQuery.data?.items ?? []).map((item) => (
                  <Select.Option key={item.id} value={String(item.id)}>
                    {item.fullName}
                  </Select.Option>
                ))}
              </Select>
            ) : null}

            <Select
              label="Ответственный"
              width="max"
              filterable
              value={form.watch('responsibleId') ? [form.watch('responsibleId')] : []}
              onUpdate={(values) => form.setValue('responsibleId', values[0] ?? '')}
              loading={usersQuery.isLoading}
              disabled={!canPickUsers}
              placeholder={canPickUsers ? 'Не назначен' : 'Нет доступа к списку пользователей'}
              qa="deal-responsible-select"
            >
              {(usersQuery.data ?? []).map((user) => (
                <Select.Option key={user.userId} value={user.userId}>
                  {[user.lastName, user.firstName].filter(Boolean).join(' ') || user.email}
                </Select.Option>
              ))}
            </Select>

            <ProjectSelect
              label="Проект"
              value={form.watch('projectId') ? Number(form.watch('projectId')) : null}
              onChange={(value) =>
                form.setValue('projectId', value === null ? '' : String(value))
              }
              placeholder="Без проекта"
              emptyLabel="Без проекта"
              enabled={open}
              qa="deal-project-select"
            />

            <Select
              label="Договор"
              width="max"
              value={form.watch('contractId') ? [form.watch('contractId')] : []}
              onUpdate={(values) => form.setValue('contractId', values[0] ?? '')}
              loading={contractsQuery.isLoading}
              disabled={(contractsQuery.data?.items ?? []).length === 0}
              placeholder="Без договора"
              qa="deal-contract-select"
            >
              {(contractsQuery.data?.items ?? []).map((contract) => (
                <Select.Option key={contract.id} value={String(contract.id)}>
                  № {contract.number}
                </Select.Option>
              ))}
            </Select>

            <div>
              <div className={styles.hint}>Дата завершения</div>
              <DatePicker
                value={dueDateValue}
                onUpdate={handleDueDate}
                format="DD.MM.YYYY"
              />
            </div>

            <LegalEntityField value={legalEntityId} onChange={setLegalEntityId} />

            <div className={styles.span2}>
              <div className={styles.hint}>Описание</div>
              <TextArea
                value={form.watch('description')}
                onUpdate={(value) => form.setValue('description', value)}
                minRows={3}
                qa="deal-description-input"
              />
            </div>

            {showCustomFields ? (
              <div className={styles.span2}>
                <DealCustomFieldsSection
                  fields={customFieldDefinitions}
                  values={customFieldValues}
                  errors={customFieldErrors}
                  onChange={(code, value) => {
                    form.clearErrors(`customFields.${code}` as Path<FormValues>);
                    form.setValue(
                      'customFields',
                      { ...customFieldValues, [code]: value },
                      { shouldValidate: false },
                    );
                  }}
                  referenceData={referenceData}
                  currency={currency}
                  loading={customFieldsQuery.isLoading}
                  loadError={
                    customFieldsQuery.isError ? errorToMessage(customFieldsQuery.error) : null
                  }
                  onRetry={() => void customFieldsQuery.refetch()}
                />
              </div>
            ) : null}
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        onClickButtonApply={() => formRef.current?.requestSubmit()}
        propsButtonApply={{
          loading: createMutation.isPending || updateMutation.isPending,
          qa: 'deal-form-submit',
        }}
      />
    </Dialog>
  );
}
