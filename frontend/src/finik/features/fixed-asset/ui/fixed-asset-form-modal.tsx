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
import { Dialog, Select, TextInput } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { UI_DATE_FORMAT, fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { kopecksToRubles, parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput, moneyErrorOrNull } from '../../../shared/ui';
import { useAllCategoriesQuery } from '../../categories/api/category-api';
import { DepartmentSelect } from '../../departments/ui/department-select';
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
  initialCost: z.string(),
  residualValue: z.string(),
  usefulLifeMonths: z.string().refine((value) => Number(value) > 0, 'Укажите срок полезного использования'),
  depreciationMethod: z.enum(['linear', 'reducing_balance']),
  walletId: z.string(),
  categoryId: z.string(),
  departmentId: z.string(),
});

type FixedAssetFormValues = z.infer<typeof schema>;

const METHOD_OPTIONS = (Object.entries(DEPRECIATION_METHOD_LABEL) as [DepreciationMethod, string][]).map(
  ([value, content]) => ({ value, content }),
);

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
  };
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
  // Справочники подгружаются только при открытом диалоге: закрытая модалка не должна
  // дёргать эндпоинты, к которым у роли может не быть доступа (403 -> экран запрета).
  const walletsQuery = useWalletsQuery(undefined, { enabled: open });
  const categoriesQuery = useAllCategoriesQuery('expense');

  const form = useForm<FixedAssetFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: fromAsset(asset),
  });

  // Модалка смонтирована постоянно: defaultValues читаются один раз, поэтому
  // при каждом открытии значения нужно перечитывать из карточки заново.
  useEffect(() => {
    if (open) {
      form.reset(fromAsset(asset));
    }
  }, [open, asset, form]);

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

  const textProps = (field: 'name' | 'inventoryNumber' | 'usefulLifeMonths') => ({
    value: form.watch(field),
    onUpdate: (value: string) => form.setValue(field, value, { shouldValidate: true }),
    validationState: form.formState.errors[field] ? ('invalid' as const) : undefined,
    errorMessage: form.formState.errors[field]?.message,
  });

  const moneyField = (field: 'initialCost' | 'residualValue', label: string, qa: string) => (
    <div className={styles.field}>
      <span className={styles.label}>{label}</span>
      <MoneyInput
        value={form.watch(field)}
        onUpdate={(value) => form.setValue(field, value, { shouldValidate: true })}
        errorMessage={moneyErrorOrNull(form.watch(field)) ?? undefined}
        qa={qa}
      />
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
    <Dialog open={open} onClose={onClose} qa="fixed-asset-form-dialog" size="l">
      <Dialog.Header
        caption={
          isEdit && asset ? `${asset.name} · ${asset.inventoryNumber}` : 'Новое основное средство'
        }
      />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма основного средства">
          <div className={styles.stack}>
            <TextInput label="Название" placeholder="Ноутбук Dell XPS" {...textProps('name')} qa="asset-name-input" />
            <div className={styles.grid}>
              <TextInput
                label="Инвентарный номер"
                placeholder="ОС-000001"
                {...textProps('inventoryNumber')}
                qa="asset-inventory-number-input"
              />
              <div className={styles.field}>
                <span className={styles.label}>Дата постановки на учёт</span>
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
              </div>
            </div>
            <div className={styles.grid}>
              {moneyField('initialCost', 'Первоначальная стоимость', 'asset-initial-cost-input')}
              {moneyField('residualValue', 'Остаточная стоимость', 'asset-residual-value-input')}
              <TextInput
                label="Срок полезного использования, мес."
                placeholder="36"
                {...textProps('usefulLifeMonths')}
                qa="asset-useful-life-input"
              />
            </div>
            <div className={styles.grid}>
              <div className={styles.field}>
                <Select
                  label="Метод амортизации"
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
              <div className={styles.field}>
                <Select
                  label="Кошелёк (необязательно)"
                  width="max"
                  placeholder="Не выбрано"
                  value={form.watch('walletId') === '' ? [] : [form.watch('walletId')]}
                  options={walletOptions}
                  onUpdate={(value) => form.setValue('walletId', value[0] ?? '')}
                  qa="asset-wallet-select"
                />
              </div>
              <div className={styles.field}>
                <Select
                  label="Категория (необязательно)"
                  width="max"
                  placeholder="Не выбрано"
                  value={form.watch('categoryId') === '' ? [] : [form.watch('categoryId')]}
                  options={categoryOptions}
                  onUpdate={(value) => form.setValue('categoryId', value[0] ?? '')}
                  qa="asset-category-select"
                />
              </div>
              <div className={styles.field}>
                <DepartmentSelect
                  value={form.watch('departmentId')}
                  onUpdate={(value) => form.setValue('departmentId', value)}
                  qa="asset-department-select"
                />
              </div>
            </div>
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Добавить'}
        loading={form.formState.isSubmitting}
        propsButtonApply={{ view: 'action', qa: 'asset-submit' }}
      />
    </Dialog>
  );
}
