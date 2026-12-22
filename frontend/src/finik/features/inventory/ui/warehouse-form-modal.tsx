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
import { Checkbox, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useCreateWarehouseMutation, useUpdateWarehouseMutation } from '../api/inventory-api';
import type { Warehouse } from '../../../entities/inventory';
import styles from './warehouse-form-modal.module.css';

const schema = z.object({
  name: z.string().trim().min(1, 'Введите название склада').max(255, 'Не больше 255 символов'),
  address: z.string().trim().max(500, 'Не больше 500 символов'),
  code: z.string().trim().max(64, 'Не больше 64 символов'),
  isActive: z.boolean(),
});

type WarehouseFormValues = z.infer<typeof schema>;

function fromWarehouse(warehouse?: Warehouse | null): WarehouseFormValues {
  return {
    name: warehouse?.name ?? '',
    address: warehouse?.address ?? '',
    code: warehouse?.code ?? '',
    isActive: warehouse?.isActive ?? true,
  };
}

export interface WarehouseFormModalProps {
  open: boolean;
  warehouse?: Warehouse | null;
  onClose: () => void;
}

/** Create/edit warehouse dialog: POST /warehouses, PATCH /warehouses/{id}. */
export function WarehouseFormModal({ open, warehouse, onClose }: WarehouseFormModalProps) {
  const isEdit = warehouse !== undefined && warehouse !== null;
  const createMutation = useCreateWarehouseMutation();
  const updateMutation = useUpdateWarehouseMutation();

  const form = useForm<WarehouseFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: fromWarehouse(warehouse),
  });

  useEffect(() => {
    if (open) {
      form.reset(fromWarehouse(warehouse));
    }
  }, [open, warehouse, form]);

  const submit = form.handleSubmit(async (values) => {
    // пустая строка очищает адрес (в БД он nullable)
    const payload = {
      name: values.name,
      address: values.address === '' ? null : values.address,
      code: values.code === '' ? null : values.code,
      isActive: values.isActive,
    };

    try {
      if (isEdit && warehouse) {
        await updateMutation.mutateAsync({ id: warehouse.id, payload });
        notifySuccess('Склад сохранён', values.name);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Склад создан', values.name);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось сохранить склад' : 'Не удалось создать склад',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  const fieldProps = (field: 'name' | 'address' | 'code') => ({
    // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
    value: form.watch(field),
    onUpdate: (value: string) => form.setValue(field, value, { shouldValidate: true }),
    validationState: form.formState.errors[field] ? ('invalid' as const) : undefined,
    errorMessage: form.formState.errors[field]?.message,
  });

  return (
    <Dialog open={open} onClose={onClose} qa="warehouse-form-dialog" size="m">
      <Dialog.Header caption={isEdit && warehouse ? `Склад ${warehouse.name}` : 'Новый склад'} />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма склада">
          <div className={styles.stack}>
            <TextInput
              label="Название"
              placeholder="Основной склад"
              {...fieldProps('name')}
              qa="warehouse-name-input"
            />
            <TextInput
              label="Адрес"
              placeholder="Москва, ул. Примерная, 1"
              {...fieldProps('address')}
              qa="warehouse-address-input"
            />
            <TextInput
              label="Код склада"
              placeholder="WH-1"
              {...fieldProps('code')}
              qa="warehouse-code-input"
            />
            <Checkbox
              checked={form.watch('isActive')}
              onUpdate={(checked) => form.setValue('isActive', checked)}
              qa="warehouse-is-active-checkbox"
            >
              Склад активен
            </Checkbox>
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        loading={form.formState.isSubmitting}
        propsButtonApply={{ view: 'action', qa: 'warehouse-submit' }}
      />
    </Dialog>
  );
}
