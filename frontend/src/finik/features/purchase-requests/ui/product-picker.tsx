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

import { useId, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { Button, TextInput } from '@gravity-ui/uikit';
import { Plus } from '@gravity-ui/icons';
import type { Product } from '../../../entities/inventory';
import { useProductsQuery } from '../../inventory/api/inventory-api';
import { useDebouncedValue } from '../../../shared/lib/use-debounced-value';
import { ASYNC_SELECT_MIN_SEARCH } from '../../../shared/ui/async-entity-select';
import styles from './product-picker.module.css';

export interface ProductPickerProps {
  product: Product | null;
  onSelect: (product: Product) => void;
  onClear: () => void;
  onCreateProduct: () => void;
  stockByProductId: ReadonlyMap<number, number> | null;
  stockLoading?: boolean;
  stockError?: boolean;
  error?: string;
  disabled?: boolean;
  /** Индекс строки — только для стабильных data-qa в e2e. */
  index: number;
}

function formatStock(productId: number, stock: ReadonlyMap<number, number> | null): string {
  if (stock === null) return '—';
  const quantity = stock.get(productId);
  return quantity === undefined ? '0' : String(quantity);
}

/**
 * Поиск товара по артикулу/наименованию с серверным debounce 300 мс.
 * Селект не использует Gravity Select: нужна строка с артикулом, единицей
 * и остатком, поэтому список отрисован как listbox с клавиатурной навигацией.
 */
export function ProductPicker({
  product,
  onSelect,
  onClear,
  onCreateProduct,
  stockByProductId,
  stockLoading = false,
  stockError = false,
  error,
  disabled = false,
  index,
}: ProductPickerProps) {
  const [search, setSearch] = useState('');
  const [open, setOpen] = useState(false);
  const [activeIndex, setActiveIndex] = useState(-1);
  const listId = useId();
  const inputRef = useRef<HTMLInputElement>(null);

  const debouncedSearch = useDebouncedValue(search, 300);
  const term = debouncedSearch.trim();
  const effectiveSearch = term.length >= ASYNC_SELECT_MIN_SEARCH ? term : undefined;

  const productsQuery = useProductsQuery(
    { search: effectiveSearch, isActive: true },
    1,
    20,
    effectiveSearch !== undefined,
  );
  const items = useMemo(() => productsQuery.data?.items ?? [], [productsQuery.data?.items]);

  const choose = (next: Product) => {
    onSelect(next);
    setSearch('');
    setOpen(false);
    setActiveIndex(-1);
  };

  const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
    if (event.key === 'Escape') {
      setOpen(false);
      return;
    }
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      setOpen(true);
      setActiveIndex((current) => Math.min(current + 1, items.length - 1));
      return;
    }
    if (event.key === 'ArrowUp') {
      event.preventDefault();
      setActiveIndex((current) => Math.max(current - 1, 0));
      return;
    }
    if (event.key === 'Enter' && open && activeIndex >= 0 && items[activeIndex]) {
      event.preventDefault();
      choose(items[activeIndex]);
    }
  };

  const stockLabel = stockLoading
    ? 'Остаток: …'
    : stockError
      ? 'Остаток: —'
      : `Остаток: ${product === null ? '—' : formatStock(product.id, stockByProductId)} ${product?.unit ?? ''}`.trim();

  if (product !== null) {
    return (
      <div className={styles.selected} data-qa={`purchase-request-product-selected-${index}`}>
        <div className={styles.selectedMain}>
          <span className={styles.selectedName}>{product.name}</span>
          <span className={styles.selectedMeta}>
            {product.sku} · {product.unit}
          </span>
          <span className={styles.stock}>{stockLabel}</span>
        </div>
        <Button
          view="flat"
          size="s"
          onClick={() => {
            onClear();
            setSearch('');
            setOpen(true);
            window.setTimeout(() => inputRef.current?.focus(), 0);
          }}
          disabled={disabled}
          qa={`purchase-request-product-change-${index}`}
        >
          Изменить
        </Button>
      </div>
    );
  }

  const showEmpty =
    !productsQuery.isLoading &&
    !productsQuery.isError &&
    effectiveSearch !== undefined &&
    items.length === 0;

  return (
    <div className={styles.root} onKeyDown={onKeyDown}>
      <div className={styles.inputWrap}>
        <TextInput
          label="Товар"
          placeholder="Артикул или наименование"
          value={search}
          onUpdate={(value) => {
            setSearch(value);
            setOpen(true);
            setActiveIndex(-1);
          }}
          onFocus={() => setOpen(true)}
          onBlur={() => window.setTimeout(() => setOpen(false), 120)}
          hasClear
          disabled={disabled}
          validationState={error ? 'invalid' : undefined}
          errorMessage={error}
          qa={`purchase-request-product-search-${index}`}
          controlRef={inputRef}
          controlProps={{
            role: 'combobox',
            'aria-autocomplete': 'list',
            'aria-controls': listId,
            'aria-expanded': open,
            'aria-activedescendant':
              open && activeIndex >= 0 && items[activeIndex]
                ? `${listId}-option-${items[activeIndex].id}`
                : undefined,
          }}
        />
        {open ? (
          <ul id={listId} role="listbox" className={styles.list} aria-label="Найденные товары">
            {productsQuery.isLoading ? (
              <li className={styles.hint}>Поиск…</li>
            ) : productsQuery.isError ? (
              <li className={styles.hintError}>Не удалось загрузить товары</li>
            ) : effectiveSearch === undefined ? (
              <li className={styles.hint}>
                Введите минимум {ASYNC_SELECT_MIN_SEARCH} символа названия или артикула
              </li>
            ) : showEmpty ? (
              <li className={styles.hint}>Товары не найдены</li>
            ) : (
              items.map((item, itemIndex) => (
                <li
                  key={item.id}
                  id={`${listId}-option-${item.id}`}
                  role="option"
                  aria-selected={itemIndex === activeIndex}
                  className={
                    itemIndex === activeIndex ? `${styles.option} ${styles.optionActive}` : styles.option
                  }
                  onMouseDown={(event) => event.preventDefault()}
                  onMouseEnter={() => setActiveIndex(itemIndex)}
                  onClick={() => choose(item)}
                >
                  <span className={styles.optionMain}>
                    <span className={styles.optionName}>{item.name}</span>
                    <span className={styles.optionMeta}>
                      {item.sku} · {item.unit}
                    </span>
                  </span>
                  <span className={styles.optionStock}>
                    {stockLoading
                      ? '…'
                      : `Остаток: ${formatStock(item.id, stockByProductId)}`}
                  </span>
                </li>
              ))
            )}
          </ul>
        ) : null}
      </div>
      <Button
        view="flat"
        size="s"
        onClick={onCreateProduct}
        disabled={disabled}
        qa={`purchase-request-create-product-${index}`}
      >
        <Button.Icon>
          <Plus width={16} height={16} aria-hidden />
        </Button.Icon>
        Создать товар
      </Button>
    </div>
  );
}
