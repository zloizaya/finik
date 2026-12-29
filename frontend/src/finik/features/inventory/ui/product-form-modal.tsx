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

import { useEffect, useRef } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Button, Checkbox, Select, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import { AppDialog, type AppDialogVariant } from '@/finik/shared/ui/app-dialog';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { kopecksToRubles, parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput, moneyErrorOrNull } from '../../../shared/ui';
import {
  useAllWarehousesQuery,
  useCreateProductMutation,
  useInventoryStockQuery,
  useUpdateProductMutation,
} from '../api/inventory-api';
import type { CreateProductPayload, Product } from '../../../entities/inventory';
import styles from './product-form-modal.module.css';

const schema = z.object({
  sku: z.string().trim().min(1, 'Введите артикул').max(64, 'Не больше 64 символов'),
  name: z.string().trim().min(1, 'Введите наименование').max(255, 'Не больше 255 символов'),
  unit: z.string().trim().max(32, 'Не больше 32 символов'),
  costPrice: z.string().superRefine((value, ctx) => {
    if (value.trim() === '') return;
    if (parseRublesInput(value) === null) {
      ctx.addIssue({
        code: 'custom',
        message: value.trim().startsWith('-')
          ? 'Себестоимость не может быть отрицательной'
          : 'Введите сумму в рублях, например 1500 или 1500,50',
      });
    }
  }),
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
  writeOffStock: z.boolean(),
  warehouseId: z.string(),
  quantity: z.string().trim().regex(/^\d*$/, 'Целое неотрицательное число'),
});

type ProductFormValues = z.infer<typeof schema>;

function fromProduct(
  product?: Product | null,
  initialSku?: string | null,
  zeroCostDefaults = false,
): ProductFormValues {
  return {
    sku: product?.sku ?? initialSku ?? '',
    name: product?.name ?? '',
    unit: product?.unit ?? 'шт',
    costPrice: product
      ? product.costPriceSet === false
        ? zeroCostDefaults
          ? '0,00'
          : ''
        : kopecksToRubles(product.costPrice).toFixed(2).replace('.', ',')
      : zeroCostDefaults
        ? '0,00'
        : '',
    salePrice: product
      ? kopecksToRubles(product.salePrice).toFixed(2).replace('.', ',')
      : zeroCostDefaults
        ? '0,00'
        : '',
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
    writeOffStock: product?.writeOffStock ?? true,
    warehouseId: '',
    quantity: '0',
  };
}

export interface ProductFormModalProps {
  open: boolean;
  product?: Product | null;
  onClose: () => void;
  /** Вызывается после успешного создания — например, чтобы выбрать товар в строке заявки. */
  onCreated?: (product: Product) => void;
  /** modal — обычное центрированное окно (по умолчанию), offcanvas — боковая панель. */
  variant?: AppDialogVariant;
  /** Поле, на котором сфокусироваться после открытия формы. */
  focusField?: string | null;
  /** Предпросмотр следующего SKU для нового товара (не резервирует значение). */
  initialSku?: string | null;
  /** Для нового товара подставлять 0,00 в себестоимость и цену продажи (например, при создании из приёмки). */
  zeroCostDefaults?: boolean;
}

/** Create/edit product dialog: POST /products, PATCH /products/{id}. */
export function ProductFormModal({
  open,
  product,
  onClose,
  onCreated,
  variant = 'modal',
  focusField = null,
  initialSku = null,
  zeroCostDefaults = false,
}: ProductFormModalProps) {
  const isEdit = product !== undefined && product !== null;
  const createMutation = useCreateProductMutation();
  const updateMutation = useUpdateProductMutation();
  const warehousesQuery = useAllWarehousesQuery(open);
  const stockQuery = useInventoryStockQuery(
    { productId: product?.id ?? null },
    open && product?.id != null,
  );
  const initializedKeyRef = useRef<string | null>(null);

  const form = useForm<ProductFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: fromProduct(product, initialSku, zeroCostDefaults),
  });

  useEffect(() => {
    if (open) {
      initializedKeyRef.current = null;
      form.reset(fromProduct(product, initialSku, zeroCostDefaults));
    }
  }, [open, product, initialSku, zeroCostDefaults, form]);

  useEffect(() => {
    if (!open || !focusField) return;
    const qaMap: Record<string, string> = {
      sku: 'product-sku-input',
      name: 'product-name-input',
      unit: 'product-unit-input',
      costPrice: 'product-cost-price-input',
      salePrice: 'product-sale-price-input',
      vatRate: 'product-vat-rate-input',
      article: 'product-article-input',
      code: 'product-code-input',
      minStock: 'product-min-stock-input',
      description: 'product-description-input',
      trackingType: 'product-tracking-type-select',
      writeOffStock: 'product-write-off-stock-checkbox',
      quantity: 'product-quantity-input',
      warehouseId: 'product-warehouse-select',
    };
    const qa = qaMap[focusField];
    if (!qa) return;
    const timer = window.setTimeout(() => {
      const root = document.querySelector<HTMLElement>(`[data-qa="${qa}"]`);
      const target =
        root?.matches('input, textarea, select, button')
          ? root
          : root?.querySelector<HTMLElement>('input, textarea, select, button');
      target?.focus();
      target?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }, 80);
    return () => window.clearTimeout(timer);
  }, [open, focusField]);

  const activeWarehouses = (warehousesQuery.data ?? []).filter((warehouse) => warehouse.isActive !== false);
  const selectedWarehouseId = form.watch('warehouseId');

  useEffect(() => {
    if (!open || activeWarehouses.length === 0 || selectedWarehouseId !== '') return;
    const stockRows = stockQuery.data ?? [];
    const preferred = stockRows.find(
      (row) => row.quantity > 0 && activeWarehouses.some((wh) => wh.id === row.warehouseId),
    )?.warehouseId;
    const nextWarehouseId = String(preferred ?? activeWarehouses[0].id);
    if (initializedKeyRef.current !== nextWarehouseId) {
      initializedKeyRef.current = nextWarehouseId;
      form.setValue('warehouseId', nextWarehouseId);
    }
  }, [open, activeWarehouses, selectedWarehouseId, stockQuery.data, form]);

  useEffect(() => {
    if (!open || product == null || selectedWarehouseId === '' || !stockQuery.data) return;
    const row = stockQuery.data.find((item) => String(item.warehouseId) === selectedWarehouseId);
    form.setValue('quantity', String(row?.quantity ?? 0));
  }, [open, product, selectedWarehouseId, stockQuery.data, form]);

  const submit = form.handleSubmit(async (values) => {
    if (isEdit && stockQuery.isLoading) return;
    const quantity = values.quantity === '' ? 0 : Number(values.quantity);
    const hasWarehouse = values.warehouseId !== '';
    if (quantity > 0 && !hasWarehouse) {
      form.setError('warehouseId', { message: 'Выберите склад для количества товара' });
      return;
    }
    const payload = {
      sku: values.sku,
      name: values.name,
      unit: values.unit === '' ? 'шт' : values.unit,
      costPrice:
        values.costPrice.trim() === ''
          ? !isEdit && zeroCostDefaults
            ? 0
            : null
          : parseRublesInput(values.costPrice),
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
      writeOffStock: values.writeOffStock,
      ...(hasWarehouse ? { warehouseId: Number(values.warehouseId), quantity } : {}),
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
    field: 'sku' | 'name' | 'unit' | 'vatRate' | 'article' | 'code' | 'minStock' | 'description' | 'quantity',
  ) => ({
    // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
    value: form.watch(field),
    onUpdate: (value: string) => form.setValue(field, value, { shouldValidate: true }),
    validationState: form.formState.errors[field] ? ('invalid' as const) : undefined,
    errorMessage: form.formState.errors[field]?.message,
  });

  const moneyField = (field: 'costPrice' | 'salePrice') => {
    const value = form.watch(field);
    const error = form.formState.errors[field]?.message ?? moneyErrorOrNull(value) ?? undefined;
    return (
      <div className={styles.field}>
        <span className={styles.label}>
          {field === 'costPrice' ? 'Себестоимость (учётная)' : 'Цена продажи'}
        </span>
        <MoneyInput
          value={value}
          onUpdate={(next) => form.setValue(field, next, { shouldValidate: true })}
          validationState={error ? 'invalid' : undefined}
          errorMessage={error}
          qa={field === 'costPrice' ? 'product-cost-price-input' : 'product-sale-price-input'}
        />
        {field === 'costPrice' ? (
          <Text color="secondary" variant="caption-1" data-qa="product-cost-helper">
            Влияет на стоимость остатков на складе и будущие приходы без явной цены. Пустое значение —
            «не задана», 0 — явный ноль.
          </Text>
        ) : null}
      </div>
    );
  };

  const costChanged =
    isEdit &&
    product != null &&
    (form.watch('costPrice').trim() === ''
      ? product.costPriceSet !== false
      : parseRublesInput(form.watch('costPrice')) !== product.costPrice);
  const stockRows = stockQuery.data ?? [];
  const hasStock = (product?.quantity ?? 0) > 0 || stockRows.some((row) => row.quantity > 0);
  const showCostWarning = costChanged && (hasStock || product?.hasMovements === true);

  return (
    <AppDialog
      open={open}
      onClose={onClose}
      qa="product-form-dialog"
      title={isEdit && product ? `Товар ${product.sku} · ${product.name}` : 'Новый товар'}
      variant={variant}
      placement="right"
      size={variant === 'offcanvas' ? 640 : 'l'}
      footer={
        <>
          <Button
            type="button"
            view="flat"
            size="l"
            width="max"
            onClick={onClose}
            disabled={form.formState.isSubmitting}
          >
            Отмена
          </Button>
          <Button
            type="button"
            view="action"
            size="l"
            width="max"
            onClick={() => void submit()}
            loading={form.formState.isSubmitting}
            disabled={form.formState.isSubmitting || (isEdit && stockQuery.isLoading)}
            qa="product-submit"
          >
            {isEdit ? 'Сохранить' : 'Создать'}
          </Button>
        </>
      }
    >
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
              <div className={styles.field}>
                <span className={styles.label}>Склад</span>
                <Select
                  placeholder="Выберите склад"
                  value={selectedWarehouseId === '' ? [] : [selectedWarehouseId]}
                  options={activeWarehouses.map((warehouse) => ({
                    value: String(warehouse.id),
                    content: warehouse.name,
                  }))}
                  onUpdate={(values) => {
                    form.setValue('warehouseId', values[0] ?? '', { shouldValidate: true });
                    if (product == null) {
                      form.setValue('quantity', '0');
                    }
                  }}
                  loading={warehousesQuery.isLoading}
                  qa="product-warehouse-select"
                />
                {form.formState.errors.warehouseId?.message ? (
                  <span className={styles.error}>{form.formState.errors.warehouseId.message}</span>
                ) : null}
              </div>
              <div className={styles.field}>
                <span className={styles.label}>Количество товара</span>
                <TextInput
                  placeholder="0"
                  {...fieldProps('quantity')}
                  qa="product-quantity-input"
                />
              </div>
            </div>
            {showCostWarning ? (
              <Text color="warning" variant="body-2" data-qa="product-cost-change-warning">
                Себестоимость изменится при наличии остатков или движений. Исторические приходы с явной
                ценой не изменятся автоматически; пересчитать стоимость остатков можно на странице
                «Складские остатки».
              </Text>
            ) : null}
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
            </div>
            <div className={styles.field}>
              <span className={styles.label}>Описание</span>
              <TextArea
                placeholder="Описание товара"
                minRows={3}
                {...fieldProps('description')}
                className={styles.fullWidth}
                qa="product-description-input"
              />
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
                checked={form.watch('writeOffStock')}
                onUpdate={(checked) => form.setValue('writeOffStock', checked)}
                qa="product-write-off-stock-checkbox"
              >
                Списывать со склада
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
    </AppDialog>
  );
}
