/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  applyProjectTaskViewState,
  readProjectTaskViewState,
  type ProjectTaskViewState,
} from './project-task-view';

const EMPTY: ProjectTaskViewState = {
  status: null,
  priority: null,
  assigneeId: null,
  due: null,
  search: '',
  sort: 'dueDate',
  direction: 'asc',
  scope: null,
};

describe('project task view URL state', () => {
  it('reads known filters and ignores unknown values', () => {
    const params = new URLSearchParams(
      'status=in_progress&priority=urgent&assignee=12&due=week&q=отчёт&sort=priority&dir=desc&scope=all&unknown=1',
    );

    expect(readProjectTaskViewState(params)).toEqual({
      status: 'in_progress',
      priority: 'urgent',
      assigneeId: 12,
      due: 'week',
      search: 'отчёт',
      sort: 'priority',
      direction: 'desc',
      scope: 'all',
    });
  });

  it('falls back to defaults for invalid values', () => {
    const params = new URLSearchParams('status=bad&priority=bad&assignee=-1&due=bad&sort=bad&dir=bad&scope=bad');

    expect(readProjectTaskViewState(params)).toEqual(EMPTY);
  });

  it('removes empty filters and keeps the active tab and unrelated params', () => {
    const params = new URLSearchParams('tab=tasks&status=done&priority=high&q=abc&sort=createdAt&dir=desc');

    const result = applyProjectTaskViewState(params, EMPTY);

    expect(result.get('tab')).toBe('tasks');
    expect(result.get('status')).toBeNull();
    expect(result.get('priority')).toBeNull();
    expect(result.get('q')).toBeNull();
    expect(result.get('sort')).toBeNull();
    expect(result.get('dir')).toBeNull();
  });

  it('serializes non-default sort and scope', () => {
    const result = applyProjectTaskViewState(
      new URLSearchParams('tab=tasks'),
      {
        ...EMPTY,
        due: 'overdue',
        assigneeId: 7,
        sort: 'priority',
        direction: 'desc',
        scope: 'mine',
      },
    );

    expect(result.get('due')).toBe('overdue');
    expect(result.get('assignee')).toBe('7');
    expect(result.get('sort')).toBe('priority');
    expect(result.get('dir')).toBe('desc');
    expect(result.get('scope')).toBe('mine');
  });
});
