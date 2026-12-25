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

import type { ComponentProps } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { Category } from '../../../entities/category';
import { useAllCategoriesQuery } from '../api/category-api';
import { CategorySelect } from './category-select';

vi.mock('../api/category-api', () => ({
  useAllCategoriesQuery: vi.fn(),
}));

const mockCategoriesQuery = vi.mocked(useAllCategoriesQuery);

const CATEGORIES: Category[] = [
  { id: 5, name: 'Продажи', type: 'income', parentId: null },
  { id: 3, name: 'Зарплата', type: 'expense', parentId: null },
  { id: 1, name: 'Расходы', type: 'expense', parentId: null },
  { id: 4, name: 'Офис', type: 'expense', parentId: 1 },
  { id: 2, name: 'Аренда', type: 'expense', parentId: 1 },
  { id: 6, name: 'Канцтовары', type: 'expense', parentId: 4 },
];

function mockCategories(data: Category[] = CATEGORIES, overrides: Record<string, unknown> = {}) {
  mockCategoriesQuery.mockReturnValue({
    data,
    isLoading: false,
    isError: false,
    ...overrides,
  } as unknown as ReturnType<typeof useAllCategoriesQuery>);
}

function renderSelect(
  props: Partial<ComponentProps<typeof CategorySelect>> = {},
) {
  return renderWithProviders(
    <CategorySelect
      label="Категория"
      placeholder="Без категории"
      qa="category-select"
      value={null}
      onChange={vi.fn()}
      {...props}
    />,
  );
}

function getTrigger(): HTMLButtonElement {
  const root = document.querySelector('[data-qa="category-select"]');
  expect(root).not.toBeNull();
  const trigger = root?.querySelector<HTMLButtonElement>('[role="combobox"]');
  expect(trigger).not.toBeNull();
  return trigger as HTMLButtonElement;
}

async function openSelect(): Promise<HTMLElement> {
  fireEvent.click(getTrigger());
  return waitFor(() => screen.getByRole('listbox'));
}

function optionNames(listbox: HTMLElement): string[] {
  return within(listbox)
    .getAllByRole('option')
    .map((option) => option.textContent ?? '');
}

beforeEach(() => {
  vi.clearAllMocks();
  mockCategories();
});

describe('CategorySelect', () => {
  it('filters by operation type and renders the tree in categories-page order', async () => {
    renderSelect({ type: 'expense' });
    const listbox = await openSelect();

    expect(optionNames(listbox)).toEqual([
      'Зарплата',
      'Расходы',
      'Аренда',
      'Офис',
      'Канцтовары',
    ]);
    const options = within(listbox).getAllByRole('option');
    expect(options.map((option) => option.getAttribute('aria-level'))).toEqual([
      '1',
      '1',
      '2',
      '2',
      '3',
    ]);
    const group = options.find((option) => option.textContent === 'Расходы');
    expect(group).toHaveAttribute('aria-expanded', 'true');
    const office = options.find((option) => option.textContent === 'Офис');
    expect(office).toHaveAttribute('aria-expanded', 'true');
    expect(office).toHaveAttribute('aria-controls', listbox.id);
  });

  it('collapses and expands a group, and selects both group and leaf categories', async () => {
    const onChange = vi.fn();
    renderSelect({ type: 'expense', onChange });
    const listbox = await openSelect();

    const group = within(listbox).getByRole('option', { name: 'Расходы' });
    fireEvent.click(screen.getByRole('button', { name: 'Свернуть категорию «Расходы»' }));
    await waitFor(() => expect(group).toHaveAttribute('aria-expanded', 'false'));
    expect(optionNames(listbox)).toEqual(['Зарплата', 'Расходы']);

    fireEvent.click(screen.getByRole('button', { name: 'Развернуть категорию «Расходы»' }));
    await waitFor(() => expect(group).toHaveAttribute('aria-expanded', 'true'));
    expect(optionNames(listbox)).toContain('Аренда');

    fireEvent.click(group);
    expect(onChange).toHaveBeenLastCalledWith(1);
    await waitFor(() => expect(screen.queryByRole('listbox')).toBeNull());

    await openSelect();
    const leaf = screen.getByRole('option', { name: 'Аренда' });
    fireEvent.click(leaf);
    expect(onChange).toHaveBeenLastCalledWith(2);
    await waitFor(() => expect(screen.queryByRole('listbox')).toBeNull());
  });

  it('searches by name, keeps ancestors, and restores the whole tree when cleared', async () => {
    renderSelect({ type: 'expense' });
    await openSelect();
    const search = screen.getByPlaceholderText('Поиск по названию');
    fireEvent.change(search, { target: { value: 'канц' } });

    await waitFor(() =>
      expect(optionNames(screen.getByRole('listbox'))).toEqual([
        'Расходы',
        'Офис',
        'Канцтовары',
      ]),
    );

    fireEvent.change(search, { target: { value: 'нет такого' } });
    await waitFor(() =>
      expect(within(screen.getByRole('listbox')).queryAllByRole('option')).toHaveLength(0),
    );
    expect(screen.getByText('Категории не найдены')).toBeInTheDocument();

    fireEvent.change(search, { target: { value: '' } });
    await waitFor(() =>
      expect(optionNames(screen.getByRole('listbox'))).toEqual([
        'Зарплата',
        'Расходы',
        'Аренда',
        'Офис',
        'Канцтовары',
      ]),
    );
  });

  it('does not resurrect a selected category that is filtered out by search', async () => {
    renderSelect({ type: 'expense', value: 6 });
    expect(getTrigger()).toHaveTextContent('Канцтовары');
    await openSelect();
    const search = screen.getByPlaceholderText('Поиск по названию');
    fireEvent.change(search, { target: { value: 'нет такого' } });

    await waitFor(() =>
      expect(within(screen.getByRole('listbox')).queryAllByRole('option')).toHaveLength(0),
    );
    expect(screen.getByText('Категории не найдены')).toBeInTheDocument();
  });

  it('restores a selected value by id with selectedName when it is outside the list', async () => {
    mockCategories([{ id: 5, name: 'Продажи', type: 'income', parentId: null }]);
    renderSelect({ type: 'expense', value: 99, selectedName: 'Архивная категория' });

    expect(getTrigger()).toHaveTextContent('Архивная категория');
    const listbox = await openSelect();
    const restored = within(listbox).getByRole('option', { name: 'Архивная категория' });

    expect(restored).toHaveAttribute('aria-selected', 'true');
    expect(restored).toHaveAttribute('aria-disabled', 'true');
  });

  it('shows loading state and keeps Escape inside the selector', async () => {
    mockCategories([], { data: undefined, isLoading: true });
    const parentKeyDown = vi.fn();
    renderWithProviders(
      <div onKeyDown={parentKeyDown}>
        <CategorySelect
          label="Категория"
          qa="category-select"
          value={null}
          onChange={vi.fn()}
        />
      </div>,
    );

    expect(getTrigger()).toHaveTextContent('Загрузка…');
    const listbox = await openSelect();
    expect(screen.getByText('Загрузка категорий…')).toBeInTheDocument();

    fireEvent.keyDown(listbox, { key: 'Escape' });
    await waitFor(() => expect(screen.queryByRole('listbox')).toBeNull());
    expect(parentKeyDown).not.toHaveBeenCalled();
  });
});
