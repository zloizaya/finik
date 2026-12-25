'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useId, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button, Flex, Icon, Loader, Text, TextInput } from '@gravity-ui/uikit';
import type { SelectSize } from '@gravity-ui/uikit';
import {
  unstable_ListItemView as ListItemView,
  unstable_TreeSelect as TreeSelect,
} from '@gravity-ui/uikit/unstable';
import type { unstable_TreeSelectProps as TreeSelectProps } from '@gravity-ui/uikit/unstable';
import { ChevronDown, ChevronRight, Magnifier } from '@gravity-ui/icons';
import type {
  Category,
  CategoryNode,
  CategoryType,
} from '../../../entities/category';
import { buildCategoryTree, filterCategoriesForSearch } from '../../../entities/category';
import { useAllCategoriesQuery } from '../api/category-api';
import styles from './category-select.module.css';

export interface CategorySelectProps {
  value: number | null;
  onChange: (value: number | null) => void;
  /** Тип операций: `any` — все категории (дерево сохраняет иерархию). */
  type?: CategoryType | 'any';
  label?: string;
  placeholder?: string;
  filterPlaceholder?: string;
  disabled?: boolean;
  loading?: boolean;
  /** Не запрашивать категории, пока форма закрыта. */
  enabled?: boolean;
  validationState?: 'invalid';
  errorMessage?: React.ReactNode;
  width?: 'auto' | 'max' | number;
  size?: SelectSize;
  qa?: string;
  id?: string;
  /** Название выбранной категории, если её нет в загруженном списке. */
  selectedName?: string | null;
  /** Исключить узлы (например, саму категорию и её поддерево при перемещении). */
  excludeIds?: ReadonlySet<number>;
}

interface CategoryTreeItem {
  data: Category;
  children?: CategoryTreeItem[];
  disabled?: boolean;
}

function toTreeItems(nodes: CategoryNode[]): CategoryTreeItem[] {
  return nodes.map((node) => ({
    data: {
      id: node.id,
      name: node.name,
      type: node.type,
      parentId: node.parentId,
    },
    children: node.children.length > 0 ? toTreeItems(node.children) : undefined,
  }));
}

/**
 * Единый древовидный выбор категории на Gravity TreeSelect:
 * порядок соседей и вложенность как в `#/categories`, раскрытие/сворачивание,
 * поиск с сохранением предков, восстановление значения по id.
 */
export function CategorySelect({
  value,
  onChange,
  type = 'any',
  label,
  placeholder = 'Выберите категорию',
  filterPlaceholder = 'Поиск по названию',
  disabled = false,
  loading = false,
  enabled = true,
  validationState,
  errorMessage,
  width = 'max',
  size,
  qa,
  id,
  selectedName = null,
  excludeIds,
}: CategorySelectProps) {
  const generatedId = useId();
  const selectId = id ?? generatedId;
  // Gravity TreeList добавляет префикс list- к переданному id (`list-${treeSelectId}`).
  const listboxId = `list-list-${selectId}`;
  const searchInputRef = useRef<HTMLInputElement>(null);
  const allowCloseRef = useRef(false);

  const [open, setOpen] = useState(false);
  const [search, setSearch] = useState('');

  const queryType = type === 'any' ? undefined : type;
  const categoriesQuery = useAllCategoriesQuery(undefined, enabled);
  const isLoading = loading || categoriesQuery.isLoading;
  const loadFailed = categoriesQuery.isError;

  const { items, searchOptionCount } = useMemo(() => {
    const all = categoriesQuery.data ?? [];
    const filteredByType = queryType === undefined
      ? all
      : all.filter((category) => category.type === queryType);
    const excluded = excludeIds
      ? filteredByType.filter((category) => !excludeIds.has(category.id))
      : filteredByType;

    const searched = filterCategoriesForSearch(excluded, search);
    // Синтетический пункт нужен только если выбранного id нет в справочнике
    // (например, категория удалена или не пришла на странице), но не во время
    // поиска: иначе пустой результат поиска не выглядел бы пустым.
    const selectedAvailable = value !== null && excluded.some((item) => item.id === value);
    const extraSelected = value !== null && !selectedAvailable && (!isLoading || selectedName !== null)
      ? [{
          id: value,
          name: selectedName ?? all.find((category) => category.id === value)?.name ?? `#${value}`,
          type: all.find((category) => category.id === value)?.type ?? queryType ?? 'expense',
          parentId: null,
        } satisfies Category]
      : [];

    const treeItems = toTreeItems(buildCategoryTree(searched));

    return {
      searchOptionCount: searched.length,
      items: extraSelected.length > 0
        ? [
            ...treeItems,
            ...extraSelected.map<CategoryTreeItem>((category) => ({
              data: category,
              disabled: true,
            })),
          ]
        : treeItems,
    };
  }, [categoriesQuery.data, excludeIds, isLoading, queryType, search, selectedName, value]);

  const selectedNameText = value === null
    ? null
    : (categoriesQuery.data?.find((category) => category.id === value)?.name
      ?? selectedName
      ?? `#${value}`);

  const close = () => {
    setOpen(false);
    setSearch('');
  };

  const handleOpenChange: NonNullable<TreeSelectProps<Category>['onOpenChange']> = (nextOpen) => {
    if (nextOpen) {
      allowCloseRef.current = false;
      setOpen(true);
      return;
    }
    if (allowCloseRef.current) {
      allowCloseRef.current = false;
      close();
      return;
    }

    // Фокус уходит в портал popup (поиск или listbox) — это не закрытие.
    const active = typeof document === 'undefined' ? null : document.activeElement;
    const listbox = typeof document === 'undefined' ? null : document.getElementById(listboxId);
    if (active === searchInputRef.current || (listbox !== null && active !== null && listbox.contains(active))) {
      return;
    }
    close();
  };

  const handleItemClick: NonNullable<TreeSelectProps<Category>['onItemClick']> = ({ id: itemId, list }) => {
    if (list.state.disabledById[itemId]) return;
    list.state.setActiveItemId(itemId);

    const numeric = Number(itemId);
    onChange(Number.isFinite(numeric) ? numeric : null);
    close();
  };

  const handleKeyDownCapture = (event: React.KeyboardEvent<HTMLDivElement>) => {
    if (event.key !== 'Escape' || !open) return;
    // Закрываем только выпадающий список, не давая Escape закрыть модалку/диалог.
    event.preventDefault();
    event.stopPropagation();
    allowCloseRef.current = true;
    close();
  };

  const emptyMessage = loadFailed
    ? 'Не удалось загрузить категории'
    : search.trim() !== ''
      ? 'Категории не найдены'
      : 'Категорий пока нет';

  return (
    <div
      className={styles.root}
      data-qa={qa}
      onKeyDownCapture={handleKeyDownCapture}
    >
      {label ? (
        <label className={styles.label} htmlFor={selectId}>
          {label}
        </label>
      ) : null}
      <TreeSelect<Category>
        id={selectId}
        qa={qa ? `${qa}-tree` : undefined}
        value={value === null ? [] : [String(value)]}
        items={items}
        getItemId={(category) => String(category.id)}
        mapItemDataToContentProps={(category) => ({ title: category.name })}
        placeholder={isLoading ? 'Загрузка…' : placeholder}
        open={open}
        onOpenChange={handleOpenChange}
        onUpdate={(values) => {
          const next = values[0];
          if (next === undefined || next === '') {
            onChange(null);
            return;
          }
          const numeric = Number(next);
          onChange(Number.isFinite(numeric) ? numeric : null);
        }}
        onItemClick={handleItemClick}
        disabled={disabled}
        hasClear
        validationState={validationState}
        errorMessage={errorMessage}
        defaultExpandedState="expanded"
        width={width}
        size={size}
        popupWidth="fit"
        slotBeforeListBody={
          <div className={styles.search}>
            <TextInput
              controlRef={searchInputRef}
              size="s"
              value={search}
              onUpdate={setSearch}
              hasClear
              placeholder={filterPlaceholder}
              aria-label={filterPlaceholder}
              startContent={<Icon data={Magnifier} size={14} />}
              qa={qa ? `${qa}-search` : undefined}
            />
          </div>
        }
        slotAfterListBody={
          isLoading ? (
            <Flex className={styles.loading} alignItems="center" gap="2">
              <Loader size="s" />
              <Text variant="body-2" color="secondary">Загрузка категорий…</Text>
            </Flex>
          ) : searchOptionCount === 0 ? (
            <div className={styles.empty}>
              <Text variant="body-2" color="secondary">{emptyMessage}</Text>
            </div>
          ) : null
        }
        renderItem={({ id: itemId, data, props: itemProps, renderContainerProps, context, list }) => {
          const content = itemProps.content;
          const contentObj = typeof content === 'object' && content !== null
            ? content as {
                title?: ReactNode;
                indentation?: number;
                isGroup?: boolean;
                expanded?: boolean;
              }
            : null;
          const isGroup = Boolean(contentObj?.isGroup);
          const expanded = Boolean(contentObj?.expanded);
          const title = typeof contentObj?.title === 'string' ? contentObj.title : undefined;
          const toggle = isGroup ? (
            <Button
              view="flat"
              size="s"
              className={styles.toggleButton}
              aria-label={expanded
                ? `Свернуть категорию «${data.name}»`
                : `Развернуть категорию «${data.name}»`}
              onClick={(event) => {
                event.preventDefault();
                event.stopPropagation();
                list.state.setExpanded?.((prev) => ({ ...prev, [itemId]: !prev[itemId] }));
              }}
              qa={qa ? `${qa}-toggle-${data.id}` : undefined}
            >
              <Icon data={expanded ? ChevronDown : ChevronRight} size={16} />
            </Button>
          ) : null;
          const viewContent = contentObj
            ? {
                title: contentObj.title ?? '',
                indentation: contentObj.indentation,
                isGroup: false,
                startSlot: (
                  <span className={styles.toggleSlot} aria-hidden={!isGroup}>
                    {toggle}
                  </span>
                ),
              }
            : content;
          return (
            <ListItemView
              {...itemProps}
              {...renderContainerProps}
              content={viewContent}
              aria-label={title}
              aria-expanded={isGroup ? expanded : undefined}
              {...(isGroup ? { 'aria-controls': listboxId } : {})}
              aria-selected={Boolean(itemProps.selected)}
              aria-disabled={itemProps.disabled || undefined}
              aria-level={context.indentation + 1}
            />
          );
        }}
        title={selectedNameText ?? undefined}
      />
    </div>
  );
}
