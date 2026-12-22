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
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { kopecksToRubles, parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput, moneyErrorOrNull } from '../../../shared/ui';
import { useCreateProductMutation, useUpdateProductMutation } from '../api/inventory-api';
import type { CreateProductPayload, Product } from '../../../entities/inventory';
import styles from './product-form-modal.module.css';

const schema = z.object({
  sku: z.string().trim().min(1, 'Введите артикул').max(64, 'Не больше 64 символов'),
  name: z.string().trim().min(1, 'Введите наименование').max(255, 'Не больше 255 символов'),
  unit: z.string().trim().max(32, 'Не больше 32 символов'),
  costPrice: z.string(),
  salePrice: z.string(),
  vatRate: z.string(),
  isActive: z.boolean(),
  article: z.string().trim().max(255, 'Не больше 255 символов'),
  code: z.string().trim().max(64, 'Не больше 64 символов'),
  minStock: z.string().trim().regex(/^\d*$/, 'Целое неотрицательное число'),
  trackingType: z.string(),
  vatEnabled: z.boolean(),
  isWeighted: z.boolean(),
  isSerialTrackable: z.boolean(),
  description: z.string().trim(),
});

type ProductFormValues = z.infer<typeof schema>;

function fromProduct(product?: Product | null): ProductFormValues {
  return {
    sku: product?.sku ?? '',
    name: product?.name ?? '',
    unit: product?.unit ?? 'шт',
    costPrice: product ? kopecksToRubles(product.costPrice).toFixed(2).replace('.', ',') : '',
    salePrice: product ? kopecksToRubles(product.salePrice).toFixed(2).replace('.', ',') : '',
    vatRate:
      product?.vatRate !== null && product?.vatRate !== undefined ? String(product.vatRate) : '',
    isActive: product?.isActive ?? true,
    article: product?.article ?? '',
    code: product?.code ?? '',
    minStock: product?.minStock !== null && product?.minStock !== undefined ? String(product.minStock) : '',
    trackingType: product?.trackingType ?? '',
    vatEnabled: product?.vatEnabled ?? true,
    isWeighted: product?.isWeighted ?? false,
    isSerialTrackable: product?.isSerialTrackable ?? false,
    description: product?.description ?? '',
  };
}

export interface ProductFormModalProps {
  open: boolean;
  product?: Product | null;
  onClose: () => void;
  /** Вызывается после успешного создания — например, чтобы выбрать товар в строке заявки. */
  onCreated?: (product: Product) => void;
}

/** Create/edit product dialog: POST /products, PATCH /products/{id}. */
export function ProductFormModal({ open, product, onClose, onCreated }: ProductFormModalProps) {
  const isEdit = product !== undefined && product !== null;
  const createMutation = useCreateProductMutation();
  const updateMutation = useUpdateProductMutation();

  const form = useForm<ProductFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: fromProduct(product),
  });

  useEffect(() => {
    if (open) {
      form.reset(fromProduct(product));
    }
  }, [open, product, form]);

  const submit = form.handleSubmit(async (values) => {
    const payload = {
      sku: values.sku,
      name: values.name,
      unit: values.unit === '' ? 'шт' : values.unit,
      costPrice: parseRublesInput(values.costPrice) ?? 0,
      salePrice: parseRublesInput(values.salePrice) ?? 0,
      vatRate: values.vatRate.trim() === '' ? null : Number(values.vatRate.replace(',', '.')),
      isActive: values.isActive,
      article: values.article === '' ? null : values.article,
      code: values.code === '' ? null : values.code,
      minStock: values.minStock === '' ? null : Number(values.minStock),
      trackingType: values.trackingType === '' ? null : values.trackingType,
      vatEnabled: values.vatEnabled,
      isWeighted: values.isWeighted,
      isSerialTrackable: values.isSerialTrackable,
      description: values.description === '' ? null : values.description,
    };

    try {
      if (isEdit && product) {
        await updateMutation.mutateAsync({ id: product.id, payload });
        notifySuccess('Товар сохранён', values.name);
      } else {
        const created = await createMutation.mutateAsync(payload as unknown as CreateProductPayload);
        onCreated?.(created);
        notifySuccess('Товар создан', values.name);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось сохранить товар' : 'Не удалось создать товар',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  const fieldProps = (
    field: 'sku' | 'name' | 'unit' | 'vatRate' | 'article' | 'code' | 'minStock' | 'description',
  ) => ({
    // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
    value: form.watch(field),
    onUpdate: (value: string) => form.setValue(field, value, { shouldValidate: true }),
    validationState: form.formState.errors[field] ? ('invalid' as const) : undefined,
    errorMessage: form.formState.errors[field]?.message,
  });

  const moneyField = (field: 'costPrice' | 'salePrice') => (
    <div className={styles.field}>
      <span className={styles.label}>{field === 'costPrice' ? 'Себестоимость' : 'Цена продажи'}</span>
      <MoneyInput
        value={form.watch(field)}
        onUpdate={(value) => form.setValue(field, value, { shouldValidate: true })}
        errorMessage={moneyErrorOrNull(form.watch(field)) ?? undefined}
        qa={field === 'costPrice' ? 'product-cost-price-input' : 'product-sale-price-input'}
      />
    </div>
  );

  return (
    <Dialog open={open} onClose={onClose} qa="product-form-dialog" size="l">
      <Dialog.Header
        caption={
          isEdit && product
            ? `Товар ${product.sku} · ${product.name}`
            : 'Новый товар'
        }
      />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма товара">
          <div className={styles.stack}>
            <div className={styles.grid}>
              <TextInput
                label="Артикул"
                placeholder="SKU-001"
                {...fieldProps('sku')}
                qa="product-sku-input"
              />
              <TextInput
                label="Единица измерения"
                placeholder="шт"
                {...fieldProps('unit')}
                qa="product-unit-input"
              />
            </div>
            <TextInput
              label="Наименование"
              placeholder="Бумага А4 80 г/м²"
              {...fieldProps('name')}
              qa="product-name-input"
            />
            <div className={styles.grid}>
              <TextInput label="Артикул поставщика" placeholder="ART-001" {...fieldProps('article')} qa="product-article-input" />
              <TextInput label="Код" placeholder="00042" {...fieldProps('code')} qa="product-code-input" />
              <TextInput label="Минимальный остаток" placeholder="5" {...fieldProps('minStock')} qa="product-min-stock-input" />
            </div>
            <div className={styles.grid}>
              {moneyField('costPrice')}
              {moneyField('salePrice')}
              <TextInput
                label="Ставка НДС, %"
                placeholder="22"
                {...fieldProps('vatRate')}
                qa="product-vat-rate-input"
              />
            </div>
            <div className={styles.grid}>
              <div className={styles.field}>
                <span className={styles.label}>Тип маркировки</span>
                <Select
                  value={form.watch('trackingType') === '' ? [] : [form.watch('trackingType')]}
                  options={[
                    { value: '', content: 'Не маркируется' },
                    { value: 'FOOD_SUPPLEMENT', content: 'Пищевые добавки' },
                    { value: 'MEDICAL_DEVICES', content: 'Медицинские изделия' },
                    { value: 'PET_FOOD', content: 'Корма для животных' },
                    { value: 'AUTO_FLUIDS', content: 'Автомобильные жидкости' },
                    { value: 'GROCERY', content: 'Бакалея' },
                    { value: 'CHEMISTRY', content: 'Химия' },
                  ]}
                  onUpdate={(selected) => form.setValue('trackingType', selected[0] ?? '', { shouldValidate: true })}
                  qa="product-tracking-type-select"
                />
              </div>
              <TextInput label="Описание" placeholder="Описание товара" {...fieldProps('description')} qa="product-description-input" />
            </div>
            <div className={styles.grid}>
              <Checkbox
                checked={form.watch('isActive')}
                onUpdate={(checked) => form.setValue('isActive', checked)}
                qa="product-is-active-checkbox"
              >
                Товар активен
              </Checkbox>
              <Checkbox
                checked={form.watch('vatEnabled')}
                onUpdate={(checked) => form.setValue('vatEnabled', checked)}
                qa="product-vat-enabled-checkbox"
              >
                НДС включён
              </Checkbox>
              <Checkbox
                checked={form.watch('isWeighted')}
                onUpdate={(checked) => form.setValue('isWeighted', checked)}
                qa="product-weighted-checkbox"
              >
                Весовой товар
              </Checkbox>
              <Checkbox
                checked={form.watch('isSerialTrackable')}
                onUpdate={(checked) => form.setValue('isSerialTrackable', checked)}
                qa="product-serial-checkbox"
              >
                Учёт по сериям
              </Checkbox>
            </div>
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        loading={form.formState.isSubmitting}
        propsButtonApply={{ view: 'action', qa: 'product-submit' }}
      />
    </Dialog>
  );
}
