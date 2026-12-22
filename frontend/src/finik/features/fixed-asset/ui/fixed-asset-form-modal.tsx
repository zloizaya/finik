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

import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { UI_DATE_FORMAT, fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { kopecksToRubles, parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, MoneyInput, moneyErrorOrNull } from '../../../shared/ui';
import { useAllCategoriesQuery } from '../../categories/api/category-api';
import { useDepartmentsQuery } from '../../departments/api/departments-api';
import { DepartmentSelect } from '../../departments/ui/department-select';
import { useAllEmployeesQuery } from '../../payroll/api/payroll-api';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { useCreateFixedAssetMutation, useUpdateFixedAssetMutation } from '../api/fixed-asset-api';
import {
  DEPRECIATION_METHOD_LABEL,
  type DepreciationMethod,
  type FixedAsset,
} from '../../../entities/fixed-asset';
import styles from './fixed-asset-form-modal.module.css';

const schema = z.object({
  name: z.string().trim().min(1, 'Введите название').max(255, 'Не больше 255 символов'),
  inventoryNumber: z.string().trim().min(1, 'Введите инвентарный номер').max(64, 'Не больше 64 символов'),
  acquiredAt: z.string().min(1, 'Укажите дату постановки на учёт'),
  initialCost: z
    .string()
    .refine((value) => {
      const parsed = parseRublesInput(value);
      return parsed !== null && parsed > 0;
    }, 'Укажите стоимость больше нуля'),
  residualValue: z.string().refine((value) => value.trim() === '' || parseRublesInput(value) !== null, 'Введите сумму в рублях'),
  usefulLifeMonths: z.string().refine((value) => Number(value) > 0, 'Укажите срок полезного использования'),
  depreciationMethod: z.enum(['linear', 'reducing_balance']),
  walletId: z.string(),
  categoryId: z.string(),
  departmentId: z.string(),
  model: z.string().max(255, 'Не больше 255 символов'),
  serialNumber: z.string().max(255, 'Не больше 255 символов'),
  color: z.string().max(64, 'Не больше 64 символов'),
  assignedEmployeeId: z.string(),
});

type FixedAssetFormValues = z.infer<typeof schema>;

const METHOD_OPTIONS = (Object.entries(DEPRECIATION_METHOD_LABEL) as [DepreciationMethod, string][]).map(
  ([value, content]) => ({ value, content }),
);

const OPTIONAL_NOTE = <span className={styles.optional}>необязательно</span>;

function nullableText(value: string): string | null {
  const trimmed = value.trim();
  return trimmed === '' ? null : trimmed;
}

function fromAsset(asset?: FixedAsset | null): FixedAssetFormValues {
  return {
    name: asset?.name ?? '',
    inventoryNumber: asset?.inventoryNumber ?? '',
    acquiredAt: asset?.acquiredAt ?? today(),
    initialCost: asset ? kopecksToRubles(asset.initialCost).toFixed(2).replace('.', ',') : '',
    residualValue: asset ? kopecksToRubles(asset.residualValue).toFixed(2).replace('.', ',') : '',
    usefulLifeMonths: asset ? String(asset.usefulLifeMonths) : '',
    depreciationMethod: asset?.depreciationMethod ?? 'linear',
    walletId: asset?.walletId ? String(asset.walletId) : '',
    categoryId: asset?.categoryId ? String(asset.categoryId) : '',
    departmentId: asset?.departmentId ? String(asset.departmentId) : '',
    model: asset?.model ?? '',
    serialNumber: asset?.serialNumber ?? '',
    color: asset?.color ?? '',
    assignedEmployeeId: asset?.assignedEmployeeId ? String(asset.assignedEmployeeId) : '',
  };
}

interface EmployeeSelectFieldProps {
  value: string;
  onUpdate: (value: string) => void;
}

/** Searchable employee picker with a two-line option: name + position/department. */
function EmployeeSelectField({ value, onUpdate }: EmployeeSelectFieldProps) {
  const employeesQuery = useAllEmployeesQuery();
  const departmentsQuery = useDepartmentsQuery({ isActive: true });

  const employees = employeesQuery.data ?? [];
  const departments = departmentsQuery.data ?? [];
  const departmentNames = new Map(departments.map((department) => [department.id, department.name]));
  const employeeById = new Map(employees.map((employee) => [String(employee.id), employee]));

  const options = [
    { value: 'none', content: 'Не выдан', text: 'Не выдан' },
    ...employees.map((employee) => {
      const departmentName = employee.departmentId
        ? departmentNames.get(employee.departmentId)
        : undefined;
      return {
        value: String(employee.id),
        content: employee.fullName,
        text: [employee.fullName, employee.position, departmentName].filter(Boolean).join(' '),
      };
    }),
  ];

  return (
    <div className={styles.field}>
      <Select
        label="Выдан сотруднику"
        width="max"
        placeholder="Не выдан"
        value={[value || 'none']}
        options={options}
        filterable
        filterPlaceholder="Поиск по ФИО, должности или подразделению"
        filterOption={(option, filter) => {
          if (!filter) return true;
          return (option.text ?? String(option.content)).toLowerCase().includes(filter.toLowerCase());
        }}
        renderOption={(option) => {
          if (option.value === 'none') {
            return <span className={styles.employeeOption}>Не выдан</span>;
          }

          const employee = employeeById.get(option.value);
          if (!employee) {
            return <span>{option.content}</span>;
          }

          const departmentName = employee.departmentId
            ? departmentNames.get(employee.departmentId)
            : undefined;
          const secondary = [employee.position, departmentName].filter(Boolean).join(' · ');

          return (
            <div className={styles.employeeOption}>
              <span className={styles.employeeName}>{employee.fullName}</span>
              {secondary ? <span className={styles.employeeMeta}>{secondary}</span> : null}
            </div>
          );
        }}
        renderEmptyOptions={() => <div className={styles.employeeEmpty}>Сотрудники не найдены</div>}
        getOptionHeight={() => 56}
        onUpdate={(next) => {
          const selected = next[0];
          onUpdate(!selected || selected === 'none' ? '' : selected);
        }}
        loading={employeesQuery.isLoading}
        disabled={employeesQuery.isError}
        qa="asset-assigned-employee-select"
      />
      {OPTIONAL_NOTE}
      {employeesQuery.isError ? (
        <span className={styles.hint}>Не удалось загрузить список сотрудников</span>
      ) : null}
    </div>
  );
}

export interface FixedAssetFormModalProps {
  open: boolean;
  asset?: FixedAsset | null;
  onClose: () => void;
}

/** Create/edit fixed asset dialog: POST /fixed-assets, PATCH /fixed-assets/{id}. */
export function FixedAssetFormModal({ open, asset, onClose }: FixedAssetFormModalProps) {
  const isEdit = asset !== undefined && asset !== null;
  const createMutation = useCreateFixedAssetMutation();
  const updateMutation = useUpdateFixedAssetMutation();
  const [confirmClose, setConfirmClose] = useState(false);

  // Справочники подгружаются только при открытом диалоге: закрытая модалка не должна
  // дёргать эндпоинты, к которым у роли может не быть доступа (403 -> экран запрета).
  const walletsQuery = useWalletsQuery(undefined, { enabled: open });
  const categoriesQuery = useAllCategoriesQuery('expense');

  const form = useForm<FixedAssetFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: fromAsset(asset),
    mode: 'onChange',
  });

  // Модалка смонтирована постоянно: defaultValues читаются один раз, поэтому
  // при каждом открытии значения нужно перечитывать из карточки заново.
  useEffect(() => {
    if (open) {
      form.reset(fromAsset(asset));
    }
  }, [open, asset, form]);

  const requestClose = () => {
    if (form.formState.isSubmitting) return;
    if (form.formState.isDirty) {
      setConfirmClose(true);
      return;
    }
    onClose();
  };

  const submit = form.handleSubmit(async (values) => {
    const payload = {
      name: values.name,
      inventoryNumber: values.inventoryNumber,
      acquiredAt: values.acquiredAt,
      initialCost: parseRublesInput(values.initialCost) ?? 0,
      residualValue: parseRublesInput(values.residualValue) ?? 0,
      usefulLifeMonths: Number(values.usefulLifeMonths),
      depreciationMethod: values.depreciationMethod,
      walletId: values.walletId === '' ? null : Number(values.walletId),
      categoryId: values.categoryId === '' ? null : Number(values.categoryId),
      departmentId: values.departmentId === '' ? null : Number(values.departmentId),
      model: nullableText(values.model),
      serialNumber: nullableText(values.serialNumber),
      color: nullableText(values.color),
      assignedEmployeeId:
        values.assignedEmployeeId === '' ? null : Number(values.assignedEmployeeId),
    };

    try {
      if (isEdit && asset) {
        await updateMutation.mutateAsync({ id: asset.id, payload });
        notifySuccess('Основное средство сохранено', values.name);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Основное средство добавлено', values.name);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось сохранить основное средство' : 'Не удалось добавить основное средство',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  const textProps = (
    field: 'name' | 'inventoryNumber' | 'usefulLifeMonths' | 'model' | 'serialNumber' | 'color',
  ) => ({
    // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
    value: form.watch(field),
    onUpdate: (value: string) => form.setValue(field, value, { shouldValidate: true }),
    validationState: form.formState.errors[field] ? ('invalid' as const) : undefined,
    errorMessage: form.formState.errors[field]?.message,
  });

  const moneyField = (
    field: 'initialCost' | 'residualValue',
    label: string,
    qa: string,
    optional = false,
  ) => (
    <div className={styles.field}>
      <span className={styles.label}>
        {label}
        {optional ? null : <span className={styles.required}> *</span>}
      </span>
      <MoneyInput
        value={form.watch(field)}
        onUpdate={(value) => form.setValue(field, value, { shouldValidate: true })}
        validationState={form.formState.errors[field] ? 'invalid' : undefined}
        errorMessage={
          form.formState.errors[field]?.message ??
          (form.watch(field).trim() === '' ? undefined : moneyErrorOrNull(form.watch(field)) ?? undefined)
        }
        formatThousands
        align="end"
        aria-label={label}
        qa={qa}
      />
      {optional ? OPTIONAL_NOTE : null}
    </div>
  );

  const walletOptions = (walletsQuery.data?.items ?? []).map((wallet) => ({
    value: String(wallet.id),
    content: `${wallet.name} (${wallet.currency})`,
  }));
  const categoryOptions = (categoriesQuery.data ?? []).map((category) => ({
    value: String(category.id),
    content: category.name,
  }));

  return (
    <>
      <Dialog
      open={open}
      onClose={requestClose}
      qa="fixed-asset-form-dialog"
      size="l"
      className={styles.dialog}
    >
        <Dialog.Header
          caption={
            isEdit && asset ? `${asset.name} · ${asset.inventoryNumber}` : 'Новое основное средство'
          }
        />
        <Dialog.Body>
          <form onSubmit={submit} noValidate aria-label="Форма основного средства">
            <div className={styles.stack}>
              <section className={styles.section}>
                <h3 className={styles.sectionTitle}>Основное</h3>
                <div className={styles.fields}>
                  <div className={styles.fieldWide}>
                    <TextInput
                      label="Название *"
                      placeholder="Ноутбук Dell XPS"
                      {...textProps('name')}
                      qa="asset-name-input"
                    />
                  </div>
                  <div className={styles.field}>
                    <TextInput
                      label="Инвентарный номер *"
                      placeholder="ОС-000001"
                      {...textProps('inventoryNumber')}
                      qa="asset-inventory-number-input"
                    />
                  </div>
                  <div className={styles.field}>
                    <span className={styles.label}>
                      Дата постановки на учёт<span className={styles.required}> *</span>
                    </span>
                    <DatePicker
                      format={UI_DATE_FORMAT}
                      value={fromApiDate(form.watch('acquiredAt'))}
                      onUpdate={(value) => {
                        if (value) {
                          form.setValue('acquiredAt', toApiDate(value), { shouldValidate: true });
                        }
                      }}
                      className={styles.dateControl}
                    />
                    {form.formState.errors.acquiredAt ? (
                      <span className={styles.error}>{form.formState.errors.acquiredAt.message}</span>
                    ) : null}
                  </div>
                  {moneyField('initialCost', 'Первоначальная стоимость', 'asset-initial-cost-input')}
                  {moneyField('residualValue', 'Остаточная стоимость', 'asset-residual-value-input', true)}
                  <div className={styles.field}>
                    <TextInput
                      label="Срок полезного использования *"
                      placeholder="36"
                      type="number"
                      endContent={<span className={styles.suffix}>мес.</span>}
                      controlProps={{ min: 1, inputMode: 'numeric' }}
                      {...textProps('usefulLifeMonths')}
                      qa="asset-useful-life-input"
                    />
                  </div>
                  <div className={styles.field}>
                    <Select
                      label="Метод амортизации *"
                      width="max"
                      value={[form.watch('depreciationMethod')]}
                      options={METHOD_OPTIONS}
                      onUpdate={(value) =>
                        form.setValue('depreciationMethod', (value[0] ?? 'linear') as DepreciationMethod, {
                          shouldValidate: true,
                        })
                      }
                      qa="asset-method-select"
                    />
                  </div>
                </div>
              </section>

              <section className={styles.section}>
                <h3 className={styles.sectionTitle}>Расположение и ответственный</h3>
                <div className={styles.fields}>
                  <div className={styles.field}>
                    <Select
                      label="Кошелёк"
                      width="max"
                      placeholder="Не выбран"
                      value={form.watch('walletId') === '' ? [] : [form.watch('walletId')]}
                      options={walletOptions}
                      onUpdate={(value) => form.setValue('walletId', value[0] ?? '')}
                      qa="asset-wallet-select"
                    />
                    {OPTIONAL_NOTE}
                  </div>
                  <div className={styles.field}>
                    <Select
                      label="Категория"
                      width="max"
                      placeholder="Не выбрана"
                      value={form.watch('categoryId') === '' ? [] : [form.watch('categoryId')]}
                      options={categoryOptions}
                      onUpdate={(value) => form.setValue('categoryId', value[0] ?? '')}
                      qa="asset-category-select"
                    />
                    {OPTIONAL_NOTE}
                  </div>
                  <div className={styles.field}>
                    <DepartmentSelect
                      value={form.watch('departmentId')}
                      onUpdate={(value) => form.setValue('departmentId', value)}
                      qa="asset-department-select"
                    />
                    {OPTIONAL_NOTE}
                  </div>
                  {open ? (
                    <EmployeeSelectField
                      value={form.watch('assignedEmployeeId')}
                      onUpdate={(value) =>
                        form.setValue('assignedEmployeeId', value, { shouldValidate: true })
                      }
                    />
                  ) : null}
                  <div className={styles.field}>
                    <TextInput
                      label="Модель"
                      placeholder="XPS 15"
                      note={OPTIONAL_NOTE}
                      {...textProps('model')}
                      qa="asset-model-input"
                    />
                  </div>
                  <div className={styles.field}>
                    <TextInput
                      label="Серийный номер"
                      placeholder="SN-000000"
                      note={OPTIONAL_NOTE}
                      {...textProps('serialNumber')}
                      qa="asset-serial-number-input"
                    />
                  </div>
                  <div className={styles.field}>
                    <TextInput
                      label="Цвет"
                      placeholder="Серебристый"
                      note={OPTIONAL_NOTE}
                      {...textProps('color')}
                      qa="asset-color-input"
                    />
                  </div>
                </div>
              </section>
            </div>
          </form>
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonCancel={requestClose}
          onClickButtonApply={() => void submit()}
          textButtonCancel="Отмена"
          textButtonApply="Сохранить"
          loading={form.formState.isSubmitting}
          propsButtonApply={{
            view: 'action',
            qa: 'asset-submit',
            disabled: form.formState.isSubmitting || !form.formState.isValid,
          }}
        />
      </Dialog>

      <ConfirmDialog
        open={confirmClose}
        title="Закрыть без сохранения?"
        message="Внесённые изменения не будут сохранены."
        confirmLabel="Закрыть"
        cancelLabel="Продолжить редактирование"
        danger
        onConfirm={() => {
          setConfirmClose(false);
          onClose();
        }}
        onClose={() => setConfirmClose(false)}
      />
    </>
  );
}
