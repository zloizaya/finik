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

export type CategoryType = 'income' | 'expense';

/** Category entity (GET /categories). */
export interface Category {
  id: number;
  name: string;
  type: CategoryType;
  parentId: number | null;
}

/** Category with nested children for the tree table. */
export interface CategoryNode extends Category {
  children: CategoryNode[];
}

export function buildCategoryTree(flat: Category[]): CategoryNode[] {
  const nodes = new Map<number, CategoryNode>();
  for (const item of flat) {
    nodes.set(item.id, { ...item, children: [] });
  }
  const roots: CategoryNode[] = [];
  for (const node of nodes.values()) {
    if (node.parentId !== null && nodes.has(node.parentId)) {
      nodes.get(node.parentId)?.children.push(node);
    } else {
      roots.push(node);
    }
  }
  const sortRec = (list: CategoryNode[]) => {
    list.sort((a, b) => a.name.localeCompare(b.name, 'ru'));
    list.forEach((n) => sortRec(n.children));
  };
  sortRec(roots);
  return roots;
}

/**
 * Фильтрует плоский список категорий по поисковой строке, сохраняя всех
 * предков найденных узлов (чтобы дерево не теряло корни).
 */
export function filterCategoriesForSearch(
  flat: Category[],
  search: string,
): Category[] {
  const query = search.trim().toLowerCase();
  if (query === '') return flat;

  const byId = new Map(flat.map((category) => [category.id, category]));
  const visible = new Set<number>();
  const addWithAncestors = (category: Category) => {
    let current: Category | undefined = category;
    while (current) {
      visible.add(current.id);
      current = current.parentId === null ? undefined : byId.get(current.parentId);
    }
  };

  for (const category of flat) {
    if (category.name.toLowerCase().includes(query)) addWithAncestors(category);
  }

  return flat.filter((category) => visible.has(category.id));
}

/** Flat list of descendants (excluding the node itself) — used to prevent moving into own subtree. */
export function collectDescendantIds(nodes: CategoryNode[], rootId: number): Set<number> {
  const result = new Set<number>();
  const walk = (list: CategoryNode[], inside: boolean) => {
    for (const node of list) {
      if (inside) result.add(node.id);
      walk(node.children, inside || node.id === rootId);
    }
  };
  walk(nodes, false);
  return result;
}
