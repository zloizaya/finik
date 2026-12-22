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

import { useEffect, useMemo } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import type { UseFormSetError } from 'react-hook-form';
import { z } from 'zod';
import { Select, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { formatDateRu } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type { Transaction } from '../../../entities/transaction';
import { useCategoriesQuery } from '../../categories/api/category-api';
import { useUpdateTransactionCategoryMutation } from '../api/transaction-api';
import styles from './transaction-category-modal.module.css';

const categorySchema = z.object({
  categoryId: z.string(),
});

type CategoryFormValues = z.infer<typeof categorySchema>;

/** Applies 422 error_data; falls back to the categoryId field (e.g. category type mismatch). */
function reportSubmitError(error: unknown, setError: UseFormSetError<CategoryFormValues>): void {
  if (error instanceof ApiError && error.isValidationError) {
    applyServerErrors(error, setError);
    if (Object.keys(error.errorData ?? {}).length === 0) {
      setError('categoryId', { type: 'server', message: error.message });
    }
    return;
  }
  notifyError('Не удалось изменить категорию', error instanceof Error ? error.message : undefined);
}

export interface TransactionCategoryModalProps {
  transaction: Transaction | null;
  open: boolean;
  onClose: () => void;
}

/**
 * Category change dialog: PATCH /transactions/{id}/category.
 * An empty selection means "no category" (categoryId: null).
 */
export function TransactionCategoryModal({
  transaction,
  open,
  onClose,
}: TransactionCategoryModalProps) {
  const categoryType = transaction?.type === 'expense' ? 'expense' : 'income';
  const categoriesQuery = useCategoriesQuery(categoryType);
  const mutation = useUpdateTransactionCategoryMutation();

  const form = useForm<CategoryFormValues>({
    resolver: standardSchemaResolver(categorySchema),
    defaultValues: { categoryId: '' },
  });

  useEffect(() => {
    if (!open) return;
    const current = transaction?.categoryId;
    form.reset({ categoryId: current === null || current === undefined ? '' : String(current) });
  }, [open, transaction, form]);

  const categoryOptions = useMemo(
    () => [
      { value: '', content: 'Без категории' },
      ...(categoriesQuery.data?.items ?? []).map((category) => ({
        value: String(category.id),
        content: category.name,
      })),
    ],
    [categoriesQuery.data],
  );

  const submit = form.handleSubmit(async (values) => {
    if (!transaction) return;
    try {
      await mutation.mutateAsync({
        id: transaction.id,
        categoryId: values.categoryId === '' ? null : Number(values.categoryId),
      });
      notifySuccess('Категория обновлена', `#${transaction.id}`);
      onClose();
    } catch (error) {
      reportSubmitError(error, form.setError);
    }
  });

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const selected = form.watch('categoryId');

  return (
    <Dialog open={open} onClose={onClose} aria-labelledby="transaction-category-title">
      <Dialog.Header id="transaction-category-title" caption="Сменить категорию" />
      <Dialog.Body>
        {transaction ? (
          <form onSubmit={submit} noValidate aria-label="Форма смены категории">
            <div className={styles.stack}>
              <Text variant="body-2" color="secondary">
                {`#${transaction.id}`} · {formatDateRu(transaction.date)} ·{' '}
                {formatKopecks(transaction.amount)} · {transaction.description ?? 'без описания'}
              </Text>
              <Select
                label="Категория"
                placeholder="Выберите категорию"
                value={[selected]}
                options={categoryOptions}
                loading={categoriesQuery.isLoading}
                onUpdate={(value) => {
                  const next = value[0] ?? '';
                  form.setValue('categoryId', next);
                }}
                validationState={form.formState.errors.categoryId ? 'invalid' : undefined}
                errorMessage={form.formState.errors.categoryId?.message}
                width="max"
                qa="transaction-category-select"
              />
            </div>
          </form>
        ) : null}
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Отмена"
        textButtonApply="Сохранить"
        onClickButtonApply={() => void submit()}
        loading={form.formState.isSubmitting}
        propsButtonApply={{ qa: 'transaction-category-submit', disabled: !transaction }}
      />
    </Dialog>
  );
}
