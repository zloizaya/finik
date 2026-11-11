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

import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { Button, DropdownMenu, Flex, Icon, Label, Select, TextInput } from '@gravity-ui/uikit';
import type { SelectOption } from '@gravity-ui/uikit';
import { Table, TreeExpandableCell, useTable } from '@gravity-ui/table';
import type { ColumnDef } from '@gravity-ui/table';
import type { Row } from '@tanstack/react-table';
import { Magnifier, Pencil, Plus, Shuffle, TrashBin } from '@gravity-ui/icons';
import { ApiError } from '../../shared/api/http-client';
import { notifyConflict, notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import type { Category, CategoryNode, CategoryType } from '../../entities/category';
import { buildCategoryTree } from '../../entities/category';
import {
  useAllCategoriesQuery,
  useCreateCategoryMutation,
  useDeleteCategoryMutation,
  useUpdateCategoryMutation,
} from '../../features/categories/api/category-api';
import { CategoryFormModal } from '../../features/categories/ui/category-form-modal';
import { CategoryMoveModal } from '../../features/categories/ui/category-move-modal';
import styles from './categories-page.module.css';

const TYPE_FILTER_OPTIONS: SelectOption[] = [
  { value: 'all', content: 'Все типы' },
  { value: 'income', content: 'Доходы' },
  { value: 'expense', content: 'Расходы' },
];

/** Defaults for the create dialog (type from filter, parent from row action). */
interface CategoryCreateDefaults {
  type?: CategoryType;
  parentId?: number | null;
}

function CategoryNameCell({ row, name }: { row: Row<CategoryNode>; name: string }) {
  return (
    <TreeExpandableCell row={row}>
      <span className={styles.categoryName}>{name}</span>
    </TreeExpandableCell>
  );
}

function CategoryRowActions({
  node,
  onAddChild,
  onRename,
  onMove,
  onDelete,
}: {
  node: CategoryNode;
  onAddChild: (node: CategoryNode) => void;
  onRename: (node: CategoryNode) => void;
  onMove: (node: CategoryNode) => void;
  onDelete: (node: CategoryNode) => void;
}) {
  return (
    <Flex alignItems="center" justifyContent="flex-end" gap="1">
      <Button
        view="flat"
        size="s"
        aria-label={`Добавить подкатегорию «${node.name}»`}
        onClick={(event) => {
          event.stopPropagation();
          onAddChild(node);
        }}
        qa={`category-add-child-${node.id}`}
      >
        <Plus width={16} height={16} />
      </Button>
      <DropdownMenu
        aria-label={`Действия с категорией «${node.name}»`}
        items={[
          ...(node.parentId === null
            ? [
                {
                  action: () => onAddChild(node),
                  text: 'Добавить подкатегорию',
                  iconStart: <Plus width={16} height={16} />,
                },
              ]
            : []),
          {
            action: () => onRename(node),
            text: 'Редактировать',
            iconStart: <Pencil width={16} height={16} />,
          },
          {
            action: () => onMove(node),
            text: 'Переместить',
            iconStart: <Shuffle width={16} height={16} />,
          },
          {
            action: () => onDelete(node),
            text: 'Удалить',
            theme: 'danger',
            iconStart: <TrashBin width={16} height={16} />,
          },
        ]}
      />
    </Flex>
  );
}

/** Categories page: tree table (GET /categories), create (POST), rename (PATCH), move, delete. */
export function CategoriesPage() {
  const [typeFilter, setTypeFilter] = useState<CategoryType | undefined>(undefined);
  const [search, setSearch] = useState('');
  const [createDefaults, setCreateDefaults] = useState<CategoryCreateDefaults | null>(null);
  const [editing, setEditing] = useState<Category | null>(null);
  const [moving, setMoving] = useState<Category | null>(null);
  const [deleting, setDeleting] = useState<Category | null>(null);

  // Дерево строится из полного набора категорий: постраничная выдача разорвала бы ветки.
  const categoriesQuery = useAllCategoriesQuery(typeFilter);
  const createMutation = useCreateCategoryMutation();
  const updateMutation = useUpdateCategoryMutation();
  const deleteMutation = useDeleteCategoryMutation();

  const filteredCategories = useMemo(() => {
    const all = categoriesQuery.data ?? [];
    const query = search.trim().toLowerCase();
    if (query === '') return all;

    const byId = new Map(all.map((category) => [category.id, category]));
    const visible = new Set<number>();
    for (const category of all) {
      if (!category.name.toLowerCase().includes(query)) continue;
      let current: Category | undefined = category;
      while (current) {
        visible.add(current.id);
        current = current.parentId === null ? undefined : byId.get(current.parentId);
      }
    }
    return all.filter((category) => visible.has(category.id));
  }, [categoriesQuery.data, search]);

  const tree = useMemo(() => buildCategoryTree(filteredCategories), [filteredCategories]);

  const columns = useMemo<ColumnDef<CategoryNode>[]>(
    () => [
      {
        accessorKey: 'name',
        header: 'Название',
        withNestingStyles: true,
        cell: ({ row, getValue }) => <CategoryNameCell row={row} name={getValue<string>()} />,
      },
      {
        id: 'type',
        header: 'Тип',
        cell: ({ row }) =>
          row.original.type === 'income' ? (
            <Label size="xs" theme="success" qa={`category-type-${row.original.id}`}>Доход</Label>
          ) : (
            <Label size="xs" theme="warning" qa={`category-type-${row.original.id}`}>Расход</Label>
          ),
      },
      {
        id: 'actions',
        header: '',
        cell: ({ row }) => (
          <CategoryRowActions
            node={row.original}
            onAddChild={(node) => setCreateDefaults({ type: node.type, parentId: node.id })}
            onRename={setEditing}
            onMove={setMoving}
            onDelete={setDeleting}
          />
        ),
      },
    ],
    [],
  );

  const table = useTable<CategoryNode>({
    columns,
    data: tree,
    enableExpanding: true,
    getSubRows: (node) => (node.children.length > 0 ? node.children : undefined),
    getRowId: (node) => String(node.id),
    initialState: { expanded: true },
  });

  const handleTypeFilterUpdate = ([value]: string[]): void => {
    setTypeFilter(value === 'income' || value === 'expense' ? value : undefined);
  };

  const openCreateDialog = () => setCreateDefaults({ type: typeFilter });

  const handleDelete = () => {
    if (!deleting) return;
    deleteMutation.mutate(deleting.id, {
      onSuccess: () => {
        notifySuccess('Категория удалена', deleting.name);
        setDeleting(null);
      },
      onError: (error) => {
        if (error instanceof ApiError && error.status === 409) {
          notifyConflict(error.message);
        } else {
          notifyError('Не удалось удалить категорию', error.message);
        }
        setDeleting(null);
      },
    });
  };

  let content: ReactNode;
  if (categoriesQuery.isLoading) {
    content = <SectionLoader />;
  } else if (categoriesQuery.isError) {
    content = (
      <ErrorState
        message={categoriesQuery.error.message}
        onRetry={() => void categoriesQuery.refetch()}
      />
    );
  } else if (filteredCategories.length === 0) {
    content = (
      <EmptyState
        title={typeFilter || search.trim() !== '' ? 'Категорий не найдено' : 'Категорий пока нет'}
        description={
          typeFilter || search.trim() !== ''
            ? 'Измените поисковый запрос или фильтр типа'
            : 'Создайте первую категорию, чтобы структурировать доходы и расходы'
        }
        action={
          <Button view="action" onClick={openCreateDialog} qa="category-create-empty">
            <Plus width={16} height={16} aria-hidden />
            Создать категорию
          </Button>
        }
      />
    );
  } else {
    content = (
      <Table
        table={table}
        qa="categories-table"
        cellClassName={(cell) => (cell?.column.id === 'actions' ? styles.actionsCell : '')}
      />
    );
  }

  return (
    <div className={styles.page}>
      <div data-qa="categories-header">
      <PageHeader
        title="Категории"
        subtitle="Древовидная структура статей доходов и расходов"
        actions={
          <Button view="action" onClick={openCreateDialog} qa="category-create">
            <Plus width={16} height={16} aria-hidden />
            Создать категорию
          </Button>
        }
      />
      </div>

      <Flex gap="3" alignItems="center" wrap className={styles.toolbar}>
        <div className={styles.search}>
          <TextInput
            size="m"
            value={search}
            onUpdate={setSearch}
            hasClear
            placeholder="Поиск по названию"
            aria-label="Поиск по категориям"
            startContent={<Icon data={Magnifier} size={16} />}
            qa="category-search"
          />
        </div>
        <Select
          size="m"
          label="Тип"
          options={TYPE_FILTER_OPTIONS}
          value={[typeFilter ?? 'all']}
          onUpdate={handleTypeFilterUpdate}
          className={styles.filterSelect}
          qa="category-type-filter"
        />
      </Flex>

      <ContentCard className={styles.tableCard}>{content}</ContentCard>

      <CategoryFormModal
        open={createDefaults !== null}
        mode="create"
        defaultType={createDefaults?.type}
        defaultParentId={createDefaults?.parentId ?? null}
        onClose={() => setCreateDefaults(null)}
        onSubmit={async (values) => {
          await createMutation.mutateAsync(values);
          notifySuccess('Категория создана', values.name);
          setCreateDefaults(null);
        }}
      />

      <CategoryFormModal
        open={editing !== null}
        mode="edit"
        category={editing}
        onClose={() => setEditing(null)}
        onSubmit={async (values) => {
          if (!editing) return;
          await updateMutation.mutateAsync({ id: editing.id, name: values.name });
          notifySuccess('Категория переименована', values.name);
          setEditing(null);
        }}
      />

      <CategoryMoveModal
        category={moving}
        open={moving !== null}
        onClose={() => setMoving(null)}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить категорию?"
        message={
          <>
            Категория «{deleting?.name ?? ''}» будет удалена безвозвратно. Если у неё есть
            дочерние категории или связанные транзакции, удаление будет отклонено (код 409).
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
