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

import { useMemo } from 'react';
import { useForm } from 'react-hook-form';
import type { FieldValues, UseFormSetError } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Select, Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { SelectOption } from '@gravity-ui/uikit';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { notifyError } from '../../../shared/lib/toasts';
import type { Category, CategoryNode, CategoryType } from '../../../entities/category';
import { buildCategoryTree } from '../../../entities/category';
import { useCategoriesQuery } from '../api/category-api';
import styles from './category-form-modal.module.css';

export interface CategoryCreateValues {
  name: string;
  type: CategoryType;
  parentId?: number | null;
}

export interface CategoryRenameValues {
  name: string;
}

export type CategoryFormModalProps =
  | {
      open: boolean;
      mode: 'create';
      /** Preselected type (e.g. the current page filter). */
      defaultType?: CategoryType;
      /** Preselected parent (e.g. "add child" row action). */
      defaultParentId?: number | null;
      onClose: () => void;
      onSubmit: (values: CategoryCreateValues) => Promise<void>;
    }
  | {
      open: boolean;
      mode: 'edit';
      category?: Category | null;
      onClose: () => void;
      onSubmit: (values: CategoryRenameValues) => Promise<void>;
    };

const nameSchema = z
  .string()
  .trim()
  .min(1, 'Введите название')
  .max(255, 'Не больше 255 символов');

const createSchema = z.object({
  name: nameSchema,
  type: z.enum(['income', 'expense']),
  // '' means "no parent (root)"; converted to null / number on submit.
  parentId: z.string(),
});

const renameSchema = z.object({
  name: nameSchema,
});

type CreateFormValues = z.infer<typeof createSchema>;
type RenameFormValues = z.infer<typeof renameSchema>;

const TYPE_OPTIONS: SelectOption[] = [
  { value: 'income', content: 'Доходы' },
  { value: 'expense', content: 'Расходы' },
];

/** Applies 422 error_data or shows a toast. */
function reportSubmitError<T extends FieldValues>(
  error: unknown,
  setError: UseFormSetError<T>,
  title: string,
): void {
  if (error instanceof ApiError && error.isValidationError) {
    applyServerErrors(error, setError);
    return;
  }
  notifyError(title, error instanceof Error ? error.message : undefined);
}

/**
 * Create/rename category dialog.
 * Uses the standard uikit Dialog layout (Header/Body/Footer) for consistent paddings.
 * Inner form components are mounted only while the dialog is open (Dialog renders
 * children on demand), which also resets the forms on every open.
 */
export function CategoryFormModal(props: CategoryFormModalProps) {
  const { open, onClose } = props;

  if (props.mode === 'create') {
    return (
      <Dialog open={open} onClose={onClose} qa="category-form-dialog">
        <CreateCategoryForm
          title={props.defaultParentId ? 'Новая дочерняя категория' : 'Новая категория'}
          defaultType={props.defaultType}
          defaultParentId={props.defaultParentId ?? null}
          onClose={onClose}
          onSubmit={props.onSubmit}
        />
      </Dialog>
    );
  }

  return (
    <Dialog open={open} onClose={onClose} qa="category-form-dialog">
      <RenameCategoryForm
        category={props.category ?? null}
        onClose={onClose}
        onSubmit={props.onSubmit}
      />
    </Dialog>
  );
}

interface CreateCategoryFormProps {
  title: string;
  defaultType?: CategoryType;
  defaultParentId: number | null;
  onClose: () => void;
  onSubmit: (values: CategoryCreateValues) => Promise<void>;
}

function CreateCategoryForm({
  title,
  defaultType,
  defaultParentId,
  onClose,
  onSubmit,
}: CreateCategoryFormProps) {
  const form = useForm<CreateFormValues>({
    resolver: standardSchemaResolver(createSchema),
    defaultValues: {
      name: '',
      type: defaultType ?? 'expense',
      parentId: defaultParentId !== null ? String(defaultParentId) : '',
    },
  });

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const selectedType = form.watch('type');
  const parentsQuery = useCategoriesQuery(selectedType);

  const parentOptions = useMemo<SelectOption[]>(() => {
    // Same type only: the API forbids mixing types in one branch.
    const sameType = (parentsQuery.data?.items ?? []).filter(
      (category) => category.type === selectedType,
    );
    const options: SelectOption[] = [
      { value: '', content: 'Без родителя (корневая категория)' },
    ];
    const walk = (nodes: CategoryNode[], depth: number): void => {
      for (const node of nodes) {
        const prefix = depth > 0 ? '\u2014\u00A0'.repeat(depth) : '';
        options.push({ value: String(node.id), content: `${prefix}${node.name}` });
        walk(node.children, depth + 1);
      }
    };
    walk(buildCategoryTree(sameType), 0);
    return options;
  }, [parentsQuery.data, selectedType]);

  const submitCreate = form.handleSubmit(async (values) => {
    try {
      await onSubmit({
        name: values.name,
        type: values.type,
        parentId: values.parentId === '' ? null : Number(values.parentId),
      });
    } catch (error) {
      reportSubmitError(error, form.setError, 'Не удалось сохранить категорию');
    }
  });

  return (
    <>
      <Dialog.Header caption={title} />
      <Dialog.Body>
        <form onSubmit={submitCreate} noValidate aria-label="Форма создания категории">
          <div className={styles.stack}>
            <TextInput
              label="Название"
              placeholder="Например: Рестораны и кафе"
              controlProps={{ maxLength: 255 }}
              value={form.watch('name')}
              onUpdate={(value) => form.setValue('name', value)}
              validationState={form.formState.errors.name ? 'invalid' : undefined}
              errorMessage={form.formState.errors.name?.message}
              qa="category-name-input"
            />
            <Select
              label="Тип"
              options={TYPE_OPTIONS}
              value={[selectedType]}
              onUpdate={([value]) => {
                if (value !== 'income' && value !== 'expense') return;
                form.setValue('type', value);
                // Parents are filtered by type, so the previous choice is no longer valid.
                form.setValue('parentId', '');
              }}
              className={styles.selectField}
              validationState={form.formState.errors.type ? 'invalid' : undefined}
              errorMessage={form.formState.errors.type?.message}
              qa="category-type-select"
            />
            <Select
              label="Родительская категория"
              options={parentOptions}
              value={[form.watch('parentId')]}
              onUpdate={([value]) => form.setValue('parentId', value ?? '')}
              loading={parentsQuery.isLoading}
              className={styles.selectField}
              validationState={form.formState.errors.parentId ? 'invalid' : undefined}
              errorMessage={form.formState.errors.parentId?.message}
              qa="category-parent-select"
            />
            {parentsQuery.isError ? (
              <Text variant="caption-2" color="danger">
                Не удалось загрузить список родительских категорий — категорию можно создать
                корневой.
              </Text>
            ) : null}
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submitCreate()}
        textButtonCancel="Отмена"
        textButtonApply="Создать"
        loading={form.formState.isSubmitting}
        propsButtonApply={{ view: 'action', qa: 'category-create-submit' }}
      />
    </>
  );
}

interface RenameCategoryFormProps {
  category: Category | null;
  onClose: () => void;
  onSubmit: (values: CategoryRenameValues) => Promise<void>;
}

function RenameCategoryForm({ category, onClose, onSubmit }: RenameCategoryFormProps) {
  const form = useForm<RenameFormValues>({
    resolver: standardSchemaResolver(renameSchema),
    defaultValues: { name: category?.name ?? '' },
  });

  const submitRename = form.handleSubmit(async (values) => {
    try {
      await onSubmit({ name: values.name });
    } catch (error) {
      reportSubmitError(error, form.setError, 'Не удалось переименовать категорию');
    }
  });

  return (
    <>
      <Dialog.Header caption="Переименовать категорию" />
      <Dialog.Body>
        <form onSubmit={submitRename} noValidate aria-label="Форма переименования категории">
          <div className={styles.stack}>
            <TextInput
              label="Название"
              controlProps={{ maxLength: 255 }}
              value={form.watch('name') /* eslint-disable-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately. */}
              onUpdate={(value) => form.setValue('name', value)}
              validationState={form.formState.errors.name ? 'invalid' : undefined}
              errorMessage={form.formState.errors.name?.message}
              qa="category-name-input"
            />
            <Select
              label="Тип"
              options={TYPE_OPTIONS}
              value={[category?.type ?? 'expense']}
              disabled
              aria-label="Тип категории (нельзя изменить)"
              className={styles.selectField}
              qa="category-type-select"
            />
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submitRename()}
        textButtonCancel="Отмена"
        textButtonApply="Сохранить"
        loading={form.formState.isSubmitting}
        propsButtonApply={{ view: 'action', qa: 'category-rename-submit' }}
      />
    </>
  );
}
