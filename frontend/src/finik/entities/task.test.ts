/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { taskAssigneesOf, taskFromApi, taskTypeIdOf, type Task } from './task';
import { taskTypeFromApi, taskTypeRefFromApi } from './task-type';

const rawTask: Task = {
  id: 1,
  title: 'Позвонить клиенту',
  description: null,
  status: 'todo',
  priority: 'normal',
  dueDate: '2026-12-05T00:00:00+00:00',
  completedAt: null,
  assigneeId: null,
  authorId: 1,
  projectId: null,
  counterpartyId: null,
  documentId: null,
  legalEntityId: null,
  boardPosition: 1,
  createdAt: '2026-12-01T10:00:00+00:00',
  updatedAt: null,
  deletedAt: null,
};

describe('task type mapping', () => {
  it('keeps taskType returned by the API', () => {
    const task = taskFromApi({
      ...rawTask,
      typeId: 3,
      taskTypeId: 3,
      taskType: { id: 3, name: 'Встреча', color: '#F59E0B', isActive: true },
    });

    expect(task.dueDate).toBe('2026-12-05');
    expect(taskTypeIdOf(task)).toBe(3);
    expect(task.taskType?.name).toBe('Встреча');
  });

  it('supports old responses with only taskTypeId', () => {
    const task = taskFromApi({ ...rawTask, taskTypeId: 2 });

    expect(task.typeId).toBe(2);
    expect(task.taskTypeId).toBe(2);
    expect(task.taskType).toBeNull();
  });

  it('normalizes task stage from additive API fields', () => {
    const task = taskFromApi({
      ...rawTask,
      stageId: 12,
      stage: { id: 12, workspaceId: 3, name: 'На проверке', color: '#F59E0B', sortOrder: 30 },
    });

    expect(task.stageId).toBe(12);
    expect(task.stage).toEqual({
      id: 12,
      workspaceId: 3,
      name: 'На проверке',
      color: '#F59E0B',
      sortOrder: 30,
    });
  });

  it('maps multiple assignees and falls back to legacy assignee fields', () => {
    const withAssignees = taskFromApi({
      ...rawTask,
      assignees: [
        { id: 7, name: 'Иван Петров' },
        { id: 8, name: 'Мария Иванова' },
      ],
    });
    expect(withAssignees.assignees).toEqual([
      { id: 7, name: 'Иван Петров' },
      { id: 8, name: 'Мария Иванова' },
    ]);
    expect(taskAssigneesOf(withAssignees)).toEqual([
      { id: 7, name: 'Иван Петров' },
      { id: 8, name: 'Мария Иванова' },
    ]);

    const legacy = taskFromApi({
      ...rawTask,
      assigneeId: 9,
      assigneeName: 'Пётр Сидоров',
      assignees: undefined,
    });
    expect(taskAssigneesOf(legacy)).toEqual([{ id: 9, name: 'Пётр Сидоров' }]);
    expect(taskAssigneesOf(legacy, new Map([[9, 'Фолбэк']]))).toEqual([
      { id: 9, name: 'Пётр Сидоров' },
    ]);
  });

  it('defaults optional task type fields to null', () => {
    const task = taskFromApi(rawTask);

    expect(task.typeId).toBeNull();
    expect(task.taskTypeId).toBeNull();
    expect(task.taskType).toBeNull();
    expect(taskTypeIdOf(task)).toBeNull();
  });

  it('normalizes task type list fields for old payloads', () => {
    const type = taskTypeFromApi({
      id: 1,
      name: 'Звонок',
      color: null,
      sortOrder: 10,
      isActive: true,
      usageCount: 0,
    });

    expect(type.color).toBeNull();
    expect(type.usageCount).toBe(0);
  });

  it('normalizes a nested taskType ref and rejects malformed refs', () => {
    expect(
      taskTypeRefFromApi({ id: 3, name: 'Встреча', color: '#F59E0B', isActive: false }),
    ).toEqual({ id: 3, name: 'Встреча', color: '#F59E0B', isActive: false });
    expect(taskTypeRefFromApi({ name: 'Без id' })).toBeNull();
    expect(taskTypeRefFromApi(null)).toBeNull();
    expect(taskTypeRefFromApi('Звонок')).toBeNull();
  });
});
