/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export interface Department {
  id: number;
  name: string;
  code: string | null;
  legalEntityId: number | null;
  legalEntityName: string | null;
  parentId: number | null;
  parentName: string | null;
  responsibleUserId: number | null;
  responsibleUserName: string | null;
  isActive: boolean;
  description: string | null;
  createdAt: string;
  updatedAt: string | null;
}

export interface DepartmentRow extends Department {
  depth: number;
}

/** Плоское дерево: родитель всегда выше ребёнка, внутри уровня — по имени. */
export function buildDepartmentRows(departments: Department[]): DepartmentRow[] {
  const byParent = new Map<number | null, Department[]>();
  for (const department of departments) {
    const key = department.parentId;
    const list = byParent.get(key) ?? [];
    list.push(department);
    byParent.set(key, list);
  }

  const rows: DepartmentRow[] = [];
  const visited = new Set<number>();

  const walk = (parentId: number | null, depth: number): void => {
    const children = [...(byParent.get(parentId) ?? [])].sort((a, b) => a.name.localeCompare(b.name, 'ru'));
    for (const department of children) {
      if (visited.has(department.id)) {
        continue;
      }
      visited.add(department.id);
      rows.push({ ...department, depth });
      walk(department.id, depth + 1);
    }
  };

  walk(null, 0);

  // На случай битых parentId: показываем осиротевшие записи в корне.
  for (const department of departments) {
    if (!visited.has(department.id)) {
      rows.push({ ...department, depth: 0 });
    }
  }

  return rows;
}
