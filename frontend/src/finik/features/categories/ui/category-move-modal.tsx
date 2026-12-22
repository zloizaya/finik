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
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Loader, Select, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { SelectOption } from '@gravity-ui/uikit';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type { Category, CategoryNode } from '../../../entities/category';
import { buildCategoryTree, collectDescendantIds } from '../../../entities/category';
import { useAllCategoriesQuery, useMoveCategoryMutation } from '../api/category-api';
import styles from './category-move-modal.module.css';

const moveSchema = z.object({
  // '' means "move to root"; converted to null / number on submit.
  parentId: z.string(),
});

type MoveFormValues = z.infer<typeof moveSchema>;

export interface CategoryMoveModalProps {
  /** Category being moved (null while the dialog is closed). */
  category: Category | null;
  open: boolean;
  onClose: () => void;
}

/**
 * Move-category dialog: POST /categories/{id}/move.
 * Uses the standard uikit Dialog layout (Header/Body/Footer) for consistent paddings.
 */
export function CategoryMoveModal({ category, open, onClose }: CategoryMoveModalProps) {
  return (
    <Dialog open={open} onClose={onClose} qa="category-move-dialog">
      {category ? <MoveCategoryForm category={category} onClose={onClose} /> : null}
    </Dialog>
  );
}

/** Mounted only while the dialog is open (Dialog renders children on demand). */
function MoveCategoryForm({ category, onClose }: { category: Category; onClose: () => void }) {
  const allQuery = useAllCategoriesQuery();
  const moveMutation = useMoveCategoryMutation();

  const form = useForm<MoveFormValues>({
    resolver: standardSchemaResolver(moveSchema),
    defaultValues: { parentId: String(category.parentId ?? '') },
  });

  const parentOptions = useMemo<SelectOption[]>(() => {
    const tree = buildCategoryTree(allQuery.data ?? []);
    // Own subtree is forbidden: moving into it would create a cycle (API 422).
    const forbiddenSubtree = collectDescendantIds(tree, category.id);
    const options: SelectOption[] = [{ value: '', content: 'В корень' }];
    const walk = (nodes: CategoryNode[], depth: number): void => {
      for (const node of nodes) {
        if (node.type !== category.type) continue;
        if (node.id === category.id || forbiddenSubtree.has(node.id)) continue;
        const prefix = depth > 0 ? '\u2014\u00A0'.repeat(depth) : '';
        options.push({ value: String(node.id), content: `${prefix}${node.name}` });
        walk(node.children, depth + 1);
      }
    };
    walk(tree, 0);
    return options;
  }, [allQuery.data, category]);

  const currentParentName = useMemo(() => {
    if (category.parentId === null) return 'корень';
    const parent = (allQuery.data ?? []).find((item) => item.id === category.parentId);
    return parent?.name ?? '—';
  }, [allQuery.data, category.parentId]);

  if (allQuery.isLoading) {
    return (
      <>
        <Dialog.Header caption="Переместить категорию" />
        <Dialog.Body>
          <div className={styles.centered}>
            <Loader size="m" />
          </div>
        </Dialog.Body>
      </>
    );
  }

  const submitMove = form.handleSubmit(async (values) => {
    try {
      await moveMutation.mutateAsync({
        id: category.id,
        parentId: values.parentId === '' ? null : Number(values.parentId),
      });
      notifySuccess('Категория перемещена', category.name);
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        form.setError('parentId', { type: 'server', message: error.message });
        notifyError('Не удалось переместить категорию', error.message);
      } else {
        notifyError(
          'Не удалось переместить категорию',
          error instanceof Error ? error.message : undefined,
        );
      }
    }
  });

  return (
    <>
      <Dialog.Header caption="Переместить категорию" />
      <Dialog.Body>
        <form onSubmit={submitMove} noValidate aria-label="Форма перемещения категории">
          <div className={styles.stack}>
            <Text variant="body-2" color="secondary">
              Категория «{category.name}», текущий родитель: {currentParentName}
            </Text>
            <Select
              label="Новая родительская категория"
              options={parentOptions}
              value={[form.watch('parentId')] /* eslint-disable-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately. */}
              onUpdate={([value]) => form.setValue('parentId', value ?? '')}
              className={styles.selectField}
              validationState={form.formState.errors.parentId ? 'invalid' : undefined}
              errorMessage={form.formState.errors.parentId?.message}
              qa="category-move-select"
            />
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submitMove()}
        textButtonCancel="Отмена"
        textButtonApply="Переместить"
        loading={moveMutation.isPending}
        propsButtonApply={{ view: 'action', qa: 'category-move-submit' }}
      />
    </>
  );
}
