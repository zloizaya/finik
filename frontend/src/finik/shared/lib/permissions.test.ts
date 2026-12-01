/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  canManageTask,
  canViewAllTasks,
  hasPermission,
  PERMISSIONS,
} from './permissions';

const TASK = { authorId: 10, assigneeId: 20 };

describe('task permissions', () => {
  it('treats admin and manager as view-all', () => {
    expect(canViewAllTasks({ roles: ['admin'] })).toBe(true);
    expect(canViewAllTasks({ roles: ['manager'] })).toBe(true);
    expect(canViewAllTasks({ roles: ['accountant'] })).toBe(false);
  });

  it('honours the task/view-all permission for custom roles', () => {
    expect(hasPermission({ roles: ['custom'], permissions: ['task/view-all'] }, PERMISSIONS.taskViewAll)).toBe(true);
    expect(canViewAllTasks({ roles: ['custom'], permissions: ['task/view-all'] })).toBe(true);
    expect(canViewAllTasks({ roles: ['custom'], permissions: [] })).toBe(false);
  });

  it('lets authors and assignees manage their tasks only', () => {
    expect(canManageTask({ roles: ['accountant'] }, TASK, 10)).toBe(true);
    expect(canManageTask({ roles: ['accountant'] }, TASK, 20)).toBe(true);
    expect(canManageTask({ roles: ['accountant'] }, TASK, 30)).toBe(false);
    expect(canManageTask({ roles: ['manager'] }, TASK, 30)).toBe(true);
  });

  it('does not grant write access through view-all permission alone', () => {
    expect(
      canManageTask(
        { roles: ['auditor'], permissions: ['task/view-all'] },
        TASK,
        30,
      ),
    ).toBe(false);
  });
});

describe('procurement action permissions', () => {
  it('grants admin every purchase action without an explicit permission list', () => {
    expect(hasPermission({ roles: ['admin'], permissions: [] }, PERMISSIONS.purchaseRequestApprove)).toBe(true);
    expect(hasPermission({ roles: ['admin'], permissions: [] }, PERMISSIONS.purchaseBatchEmail)).toBe(true);
  });

  it('keeps buyer procurement actions but not approval', () => {
    const buyer = {
      roles: ['buyer'],
      permissions: [
        'purchase-batch/create',
        'purchase-batch/pdf',
        'purchase-batch/email',
        'purchase-batch/mark-sent',
      ],
    };

    expect(hasPermission(buyer, PERMISSIONS.purchaseBatchCreate)).toBe(true);
    expect(hasPermission(buyer, PERMISSIONS.purchaseBatchEmail)).toBe(true);
    expect(hasPermission(buyer, PERMISSIONS.purchaseRequestApprove)).toBe(false);
  });
});
