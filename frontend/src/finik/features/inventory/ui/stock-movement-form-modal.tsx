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
import { Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { UI_DATE_FORMAT, fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { kopecksToRubles, parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput, moneyErrorOrNull } from '../../../shared/ui';
import {
  useAllProductsQuery,
  useAllWarehousesQuery,
  useCreateStockMovementMutation,
  useStockBalancesQuery,
  useUpdateStockMovementMutation,
} from '../api/inventory-api';
import type {
  CreateStockMovementPayload,
  StockMovement,
  StockMovementType,
} from '../../../entities/inventory';
import styles from './stock-movement-form-modal.module.css';

const TYPE_OPTIONS = [
  { value: 'in', content: 'Приход' },
  { value: 'out', content: 'Расход' },
  { value: 'adjustment', content: 'Инвентаризация' },
];

const schema = z
  .object({
    productId: z.string().min(1, 'Выберите товар'),
    warehouseId: z.string().min(1, 'Выберите склад'),
    type: z.enum(['in', 'out', 'adjustment']),
    quantity: z
      .string()
      .refine(
        (value) => parseQuantity(value) !== null,
        'Укажите количество больше нуля',
      ),
    unitCost: z.string(),
    date: z.string().min(1, 'Укажите дату'),
  })
  .superRefine((values, context) => {
    const quantity = parseQuantity(values.quantity);
    if (quantity !== null && values.type !== 'adjustment' && quantity <= 0) {
      context.addIssue({
        code: z.ZodIssueCode.custom,
        path: ['quantity'],
        message: 'Укажите количество больше нуля',
      });
    }
  });

type MovementFormValues = Omit<z.infer<typeof schema>, 'type'> & {
  type: 'in' | 'out' | 'adjustment';
};

function movementFormType(type: StockMovementType | undefined): 'in' | 'out' | 'adjustment' {
  return type === 'out' || type === 'adjustment' ? type : 'in';
}

function fromMovement(
  movement?: StockMovement | null,
  defaultProductId?: number | null,
  defaultWarehouseId?: number | null,
): MovementFormValues {
  return {
    productId:
      movement?.productId !== undefined
        ? String(movement.productId)
        : defaultProductId
          ? String(defaultProductId)
          : '',
    warehouseId:
      movement?.warehouseId !== undefined
        ? String(movement.warehouseId)
        : defaultWarehouseId
          ? String(defaultWarehouseId)
          : '',
    type: movementFormType(movement?.type),
    quantity: movement ? formatQuantity(movement.quantity) : '',
    unitCost: movement?.unitCost ? kopecksToRubles(movement.unitCost).toFixed(2).replace('.', ',') : '',
    date: movement?.date ?? today(),
  };
}

export interface StockMovementFormModalProps {
  open: boolean;
  movement?: StockMovement | null;
  /** Товар/склад можно зафиксировать заранее (например, из остатков). */
  defaultProductId?: number | null;
  defaultWarehouseId?: number | null;
  onClose: () => void;
}

/** Количество: для adjustment допускаем знак, для in/out — только положительное. */
function parseQuantity(value: string): number | null {
  const normalized = value.trim().replace(/\s+/g, '').replace(',', '.');
  if (normalized === '' || !/^-?\d+(\.\d+)?$/.test(normalized)) return null;
  const parsed = Number(normalized);
  return Number.isFinite(parsed) ? parsed : null;
}

function formatQuantity(quantity: number): string {
  return Number.isInteger(quantity) ? String(quantity) : String(quantity).replace('.', ',');
}

/** Create/edit stock movement dialog: POST /stock-movements, PATCH /stock-movements/{id}. */
export function StockMovementFormModal({
  open,
  movement,
  defaultProductId,
  defaultWarehouseId,
  onClose,
}: StockMovementFormModalProps) {
  const isEdit = movement !== undefined && movement !== null;
  const createMutation = useCreateStockMovementMutation();
  const updateMutation = useUpdateStockMovementMutation();
  // Справочники запрашиваем только пока диалог открыт: у бухгалтера может не быть
  // прав на справочник, и закрытая модалка не должна валить запрос.
  const productsQuery = useAllProductsQuery({}, open);
  const warehousesQuery = useAllWarehousesQuery(open);

  const form = useForm<MovementFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: fromMovement(movement, defaultProductId, defaultWarehouseId),
  });

  // Модалка смонтирована постоянно — значения правки берём заново при каждом открытии.
  useEffect(() => {
    if (open) {
      form.reset(fromMovement(movement, defaultProductId, defaultWarehouseId));
    }
  }, [open, movement, defaultProductId, defaultWarehouseId, form]);

  const type = form.watch('type');
  const warehouseId = form.watch('warehouseId');
  const movementDate = form.watch('date');
  const balancesQuery = useStockBalancesQuery(
    warehouseId === '' ? null : Number(warehouseId),
    movementDate === '' ? null : movementDate,
    open && type === 'out' && warehouseId !== '' && movementDate !== '',
  );

  // Смена типа на инвентаризацию показывает подсказку про знак количества.
  const quantityHint =
    type === 'adjustment'
      ? 'Положительное значение — излишек, отрицательное — недостача'
      : 'Дробное количество допустимо';

  const submit = form.handleSubmit(async (values) => {
    const quantity = parseQuantity(values.quantity);
    if (quantity === null) {
      form.setError('quantity', {
        type: 'manual',
        message: 'Укажите количество больше нуля',
      });
      return;
    }
    if (values.type === 'out' && balancesQuery.data) {
      const productId = Number(values.productId);
      const targetWarehouseId = Number(values.warehouseId);
      const current = balancesQuery.data?.find(
        (balance) =>
          balance.productId === productId && balance.warehouseId === targetWarehouseId,
      );
      const alreadyWrittenOff =
        isEdit &&
        movement?.type === 'out' &&
        movement.productId === productId &&
        movement.warehouseId === targetWarehouseId
          ? movement.quantity
          : 0;
      const available = (current?.quantity ?? 0) + alreadyWrittenOff;
      if (quantity > available) {
        form.setError('quantity', {
          type: 'manual',
          message: 'Недостаточно остатка на складе на выбранную дату',
        });
        notifyError(
          'Недостаточно остатка на складе на выбранную дату',
          'Уменьшите количество или измените дату',
        );
        return;
      }
    }
    const payload: CreateStockMovementPayload = {
      productId: Number(values.productId),
      warehouseId: Number(values.warehouseId),
      type: values.type,
      quantity,
      unitCost: values.unitCost.trim() === '' ? null : parseRublesInput(values.unitCost),
      date: values.date,
    };

    try {
      if (isEdit && movement) {
        await updateMutation.mutateAsync({ id: movement.id, payload });
        notifySuccess('Движение сохранено');
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Движение добавлено');
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось сохранить движение' : 'Не удалось добавить движение',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  const productOptions = (productsQuery.data ?? []).map((product) => ({
    value: String(product.id),
    content: `${product.sku} · ${product.name}`,
    disabled: !product.isActive && product.id !== movement?.productId,
  }));
  const warehouseOptions = (warehousesQuery.data ?? []).map((warehouse) => ({
    value: String(warehouse.id),
    content: warehouse.name,
  }));

  const selectField = (
    label: string,
    field: 'productId' | 'warehouseId',
    options: { value: string; content: string; disabled?: boolean }[],
    qa: string,
  ) => (
    <div className={styles.field}>
      <Select
        label={label}
        width="max"
        filterable
        placeholder="Не выбрано"
        value={form.watch(field) === '' ? [] : [form.watch(field)] /* eslint-disable-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately. */}
        options={options}
        onUpdate={(value) => form.setValue(field, value[0] ?? '', { shouldValidate: true })}
        validationState={form.formState.errors[field] ? 'invalid' : undefined}
        errorMessage={form.formState.errors[field]?.message}
        qa={qa}
      />
    </div>
  );

  return (
    <Dialog open={open} onClose={onClose} qa="stock-movement-form-dialog" size="l">
      <Dialog.Header caption={isEdit ? 'Изменить движение' : 'Новое складское движение'} />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма складского движения">
          <div className={styles.stack}>
            <div className={styles.grid}>
              {selectField('Товар', 'productId', productOptions, 'movement-product-select')}
              {selectField('Склад', 'warehouseId', warehouseOptions, 'movement-warehouse-select')}
            </div>
            <div className={styles.grid}>
              <div className={styles.field}>
                <Select
                  label="Тип движения"
                  width="max"
                  value={[type]}
                  options={TYPE_OPTIONS}
                  onUpdate={(value) =>
                    form.setValue('type', (value[0] ?? 'in') as 'in' | 'out' | 'adjustment', {
                      shouldValidate: true,
                    })
                  }
                  qa="movement-type-select"
                />
              </div>
              <TextInput
                label="Количество"
                placeholder="10"
                note={quantityHint}
                value={form.watch('quantity')}
                onUpdate={(value) => form.setValue('quantity', value, { shouldValidate: true })}
                validationState={form.formState.errors.quantity ? 'invalid' : undefined}
                errorMessage={form.formState.errors.quantity?.message}
                qa="movement-quantity-input"
              />
              <div className={styles.field}>
                <span className={styles.label}>Дата</span>
                <DatePicker
                  format={UI_DATE_FORMAT}
                  value={fromApiDate(form.watch('date'))}
                  onUpdate={(value) => {
                    if (value) {
                      form.setValue('date', toApiDate(value), { shouldValidate: true });
                    }
                  }}
                  className={styles.dateControl}
                />
              </div>
            </div>
            <div className={styles.field}>
              <span className={styles.label}>
                Себестоимость единицы (необязательно — возьмётся из карточки товара)
              </span>
              <MoneyInput
                value={form.watch('unitCost')}
                onUpdate={(value) => form.setValue('unitCost', value, { shouldValidate: true })}
                errorMessage={moneyErrorOrNull(form.watch('unitCost')) ?? undefined}
                qa="movement-unit-cost-input"
              />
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
        propsButtonApply={{ view: 'action', qa: 'movement-submit' }}
      />
    </Dialog>
  );
}
