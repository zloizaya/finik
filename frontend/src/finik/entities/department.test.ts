/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { buildDepartmentRows, type Department } from './department';

function department(id: number, name: string, parentId: number | null = null): Department {
  return {
    id,
    name,
    code: null,
    legalEntityId: null,
    legalEntityName: null,
    parentId,
    parentName: null,
    responsibleUserId: null,
    responsibleUserName: null,
    isActive: true,
    description: null,
    createdAt: '2026-11-07T10:00:00+00:00',
    updatedAt: null,
  };
}

describe('buildDepartmentRows', () => {
  it('renders parents before children and increments depth', () => {
    const rows = buildDepartmentRows([
      department(2, 'Продажи'),
      department(1, 'Компания'),
      department(3, 'Розница', 2),
    ]);

    expect(rows.map((row) => [row.id, row.depth])).toEqual([[1, 0], [2, 0], [3, 1]]);
  });

  it('keeps orphans at the root when the parent is missing', () => {
    const rows = buildDepartmentRows([department(5, 'Осиротевшее', 999)]);

    expect(rows).toHaveLength(1);
    expect(rows[0].depth).toBe(0);
  });

  it('does not lose nodes when parent links form a cycle', () => {
    const rows = buildDepartmentRows([
      department(1, 'A', 2),
      department(2, 'B', 1),
    ]);

    expect(rows.map((row) => row.id).sort()).toEqual([1, 2]);
  });
});
