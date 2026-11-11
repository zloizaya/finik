/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { AuditLog } from '../../../entities/audit';
import type { User } from '../../../entities/user';
import {
  formatTaskChangeList,
  formatTaskChanges,
  formatUserName,
  resolveTaskAction,
} from './task-history-format';

const LOG: AuditLog = {
  id: 1,
  entityType: 'task',
  entityId: '12',
  action: 'update',
  userId: '1',
  changes: {},
  createdAt: '2026-01-01 10:00:00',
};

const USER: User = {
  userId: '1',
  email: 'ivanov@example.com',
  firstName: 'Иван',
  lastName: 'Иванов',
  middleName: 'Иванович',
  phone: null,
  roles: ['manager'],
};

describe('resolveTaskAction', () => {
  it('maps technical task action codes to human labels', () => {
    expect(resolveTaskAction({ ...LOG, changes: { action: 'task.move' } })).toEqual({
      label: 'Изменение статуса',
      theme: 'warning',
    });
    expect(resolveTaskAction({ ...LOG, changes: { action: 'task.assign' } })).toEqual({
      label: 'Назначение',
      theme: 'warning',
    });
  });

  it('falls back to the generic audit action when changes.action is absent', () => {
    expect(resolveTaskAction({ ...LOG, action: 'create' })).toEqual({
      label: 'Создание',
      theme: 'success',
    });
  });

  it('keeps unknown codes as-is', () => {
    expect(resolveTaskAction({ ...LOG, changes: { action: 'task.something-new' } })).toEqual({
      label: 'task.something-new',
      theme: 'normal',
    });
  });
});

describe('formatUserName', () => {
  it('renders ФИО in lastName firstName middleName order', () => {
    expect(formatUserName(USER, USER.userId)).toBe('Иванов Иван Иванович');
  });

  it('falls back to email when the name is empty', () => {
    expect(
      formatUserName({ ...USER, firstName: null, lastName: null, middleName: null }, '1'),
    ).toBe('ivanov@example.com');
  });

  it('marks missing users with their id', () => {
    expect(formatUserName(undefined, '42')).toBe('User #42');
    expect(formatUserName(undefined, null)).toBe('—');
  });
});

describe('formatTaskChanges', () => {
  it('renders status diffs using Russian status labels', () => {
    const log: AuditLog = {
      ...LOG,
      changes: { action: 'task.move', oldStatus: 'in_progress', newStatus: 'review' },
    };
    expect(formatTaskChanges(log)).toBe('Статус: В работе → На проверке');
    expect(formatTaskChangeList(log)).toEqual(['Статус: В работе → На проверке']);
  });

  it('supports snake_case status pairs and field diffs', () => {
    const log: AuditLog = {
      ...LOG,
      changes: {
        action: 'task.update',
        old_status: 'todo',
        new_status: 'done',
        priority: { old: 'normal', new: 'urgent' },
      },
    };
    expect(formatTaskChanges(log)).toBe('Статус: К выполнению → Готово; Приоритет: Обычный → Срочный');
  });

  it('shows the action label when there are no changed fields', () => {
    expect(formatTaskChanges({ ...LOG, changes: { action: 'task.update' } })).toBe('Обновление');
    expect(formatTaskChangeList({ ...LOG, changes: { action: 'task.update' } })).toEqual([]);
  });
});
