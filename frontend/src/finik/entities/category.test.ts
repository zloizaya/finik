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

import { describe, expect, it } from 'vitest';
import {
  buildCategoryTree,
  collectDescendantIds,
  filterCategoriesForSearch,
  type Category,
  type CategoryNode,
} from './category';

const CATEGORIES: Category[] = [
  { id: 1, name: 'Расходы', type: 'expense', parentId: null },
  { id: 2, name: 'Аренда', type: 'expense', parentId: 1 },
  { id: 3, name: 'Зарплата', type: 'expense', parentId: null },
  { id: 4, name: 'Офис', type: 'expense', parentId: 1 },
  { id: 5, name: 'Продажи', type: 'income', parentId: null },
  { id: 6, name: 'Канцтовары', type: 'expense', parentId: 4 },
  { id: 7, name: 'Аренда склада', type: 'expense', parentId: 2 },
];

function flattenNames(nodes: CategoryNode[], depth = 0): Array<[number, string, number]> {
  return nodes.flatMap((node) => [
    [depth, node.name, node.id] as [number, string, number],
    ...flattenNames(node.children, depth + 1),
  ]);
}

describe('category tree helpers', () => {
  it('builds nesting from parentId and sorts siblings recursively', () => {
    const tree = buildCategoryTree(CATEGORIES);

    expect(flattenNames(tree)).toEqual([
      [0, 'Зарплата', 3],
      [0, 'Продажи', 5],
      [0, 'Расходы', 1],
      [1, 'Аренда', 2],
      [2, 'Аренда склада', 7],
      [1, 'Офис', 4],
      [2, 'Канцтовары', 6],
    ]);
  });

  it('keeps an orphan node at the root when its parent is missing', () => {
    const tree = buildCategoryTree([
      { id: 10, name: 'Сирота', type: 'expense', parentId: 999 },
    ]);

    expect(tree.map((node) => node.id)).toEqual([10]);
    expect(tree[0]?.children).toEqual([]);
  });

  it('returns the full flat tree when search is empty', () => {
    expect(filterCategoriesForSearch(CATEGORIES, '')).toBe(CATEGORIES);
    expect(filterCategoriesForSearch(CATEGORIES, '   ')).toBe(CATEGORIES);
  });

  it('searches by name case-insensitively and keeps all ancestors', () => {
    const filtered = filterCategoriesForSearch(CATEGORIES, '  канц ');
    const tree = buildCategoryTree(filtered);

    expect(flattenNames(tree)).toEqual([
      [0, 'Расходы', 1],
      [1, 'Офис', 4],
      [2, 'Канцтовары', 6],
    ]);
  });

  it('finds a matching parent category and returns empty for no matches', () => {
    const parentMatches = buildCategoryTree(
      filterCategoriesForSearch(CATEGORIES, 'расход'),
    );
    expect(flattenNames(parentMatches)).toEqual([[0, 'Расходы', 1]]);
    expect(filterCategoriesForSearch(CATEGORIES, 'нет такой')).toEqual([]);
  });

  it('collects only descendants, excluding the node itself', () => {
    const tree = buildCategoryTree(CATEGORIES);

    expect([...collectDescendantIds(tree, 1)].sort()).toEqual([2, 4, 6, 7]);
    expect([...collectDescendantIds(tree, 7)]).toEqual([]);
  });
});
