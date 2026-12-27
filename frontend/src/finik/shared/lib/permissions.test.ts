/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  canManageTask,
  canViewAllTasks,
  canViewAbsenceSettings,
  canViewSettings,
  canViewTaskSettings,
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

  it('lets a project manager edit a task even when not its author or assignee', () => {
    expect(canManageTask({ roles: ['accountant'] }, TASK, 30, true)).toBe(true);
    expect(canManageTask({ roles: ['accountant'] }, TASK, 30, false)).toBe(false);
  });

  it('lets the task manager edit but keeps observers read-only', () => {
    const withManager = { ...TASK, managerId: 30 };
    expect(canManageTask({ roles: ['accountant'] }, withManager, 30)).toBe(true);
    expect(canManageTask({ roles: ['accountant'] }, withManager, 40)).toBe(false);
    expect(canManageTask({ roles: ['accountant'] }, withManager, 40, false)).toBe(false);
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

describe('task type permissions', () => {
  it('lets admin mutate task types and keeps read-only roles without mutations', () => {
    expect(hasPermission({ roles: ['admin'], permissions: [] }, PERMISSIONS.taskTypeCreate)).toBe(true);
    expect(
      hasPermission(
        { roles: ['manager'], permissions: ['task-type/index'] },
        PERMISSIONS.taskTypeUpdate,
      ),
    ).toBe(false);
    expect(
      hasPermission(
        { roles: ['accountant'], permissions: ['task-type/index'] },
        PERMISSIONS.taskTypeDelete,
      ),
    ).toBe(false);
  });

  it('grants only a narrow read-only settings entry to manager/accountant', () => {
    const manager = { roles: ['manager'], permissions: ['task-type/index'] };
    const accountant = { roles: ['accountant'], permissions: ['task-type/index'] };

    expect(canViewSettings(manager)).toBe(false);
    expect(canViewSettings(accountant)).toBe(false);
    expect(canViewTaskSettings(manager)).toBe(true);
    expect(canViewTaskSettings(accountant)).toBe(true);

    expect(canViewSettings({ roles: ['admin'], permissions: [] })).toBe(true);
    expect(canViewTaskSettings({ roles: ['custom'], permissions: [] })).toBe(false);
    expect(
      canViewTaskSettings({ roles: ['custom'], permissions: ['task-type/index'] }),
    ).toBe(true);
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

describe('accounting and settings permissions', () => {
  it('checks accounting permissions instead of roles', () => {
    const accountant = {
      roles: ['accountant'],
      permissions: [
        'accounting-account/index',
        'accounting-entry/index',
        'accounting-trial-balance/index',
      ],
    };
    expect(hasPermission(accountant, PERMISSIONS.accountingAccountRead)).toBe(true);
    expect(hasPermission(accountant, PERMISSIONS.accountingAccountCreate)).toBe(false);
    expect(hasPermission({ roles: ['admin'], permissions: [] }, PERMISSIONS.accountingRuleUpdate)).toBe(true);
    expect(
      hasPermission(
        { roles: ['custom'], permissions: ['accounting-rule/update'] },
        PERMISSIONS.accountingRuleUpdate,
      ),
    ).toBe(true);
  });

  it('shows CRM/absence settings by permission rather than admin role', () => {
    expect(canViewSettings({ roles: ['custom'], permissions: ['setting/index'] })).toBe(true);
    expect(canViewSettings({ roles: ['custom'], permissions: [] })).toBe(false);
    expect(canViewAbsenceSettings({ roles: ['custom'], permissions: ['absence-type/index'] })).toBe(true);
    expect(canViewAbsenceSettings({ roles: ['manager'], permissions: [] })).toBe(false);
    expect(canViewAbsenceSettings({ roles: ['admin'], permissions: [] })).toBe(true);
  });
});
