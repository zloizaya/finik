/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa, selectGravityOption } from './support/ui';
import type { MockTask, MockTaskWorkspace } from './support/api-mock';

const WORKSPACES: MockTaskWorkspace[] = [
  {
    id: 1,
    name: 'Общие задачи',
    description: 'Пространство по умолчанию',
    color: '#2563EB',
    sortOrder: 0,
    isDefault: true,
  },
];

const OBSERVER_TASKS: MockTask[] = [
  {
    id: 50,
    title: 'Наблюдаемая задача',
    workspaceId: 1,
    status: 'todo',
    assigneeId: 1,
    authorId: 1,
    managerId: 2,
    managerName: 'Борисов Борис',
    observers: [{ id: 3, name: 'Волков Виктор' }],
  },
];

test('task roles: manager and observers are saved on create and shown in card and sidebar', async ({
  page,
}) => {
  await login(page, 'admin', { taskWorkspaces: WORKSPACES, tasks: [] });
  await page.goto('/#/tasks?workspace=1');
  await expect(qa(page, 'tasks-board')).toBeVisible();

  await qa(page, 'task-create').click();
  await expect(qa(page, 'task-create-dialog')).toBeVisible();
  await page.locator('[data-qa="task-title"] input').fill('Задача с ролями');

  await selectGravityOption(page, 'task-create-manager', 'Борисов Борис');
  await selectGravityOption(page, 'task-create-observers', 'Волков Виктор');
  const openListbox = page.locator('[role="listbox"]').filter({ visible: true });
  if ((await openListbox.count()) > 0) {
    await page.keyboard.press('Escape');
    await expect(openListbox).toBeHidden();
  }

  await qa(page, 'task-create-submit').click();
  await expect(qa(page, 'task-detail')).toBeVisible();
  await expect(page).toHaveURL(/#\/tasks\/\d+/);

  await expect(qa(page, 'task-manager-select')).toContainText('Борисов Борис');
  await expect(qa(page, 'task-observers-select')).toContainText('Волков Виктор');

  await page.goto('/#/tasks?workspace=1');
  await expect(qa(page, 'tasks-board')).toBeVisible();
  await expect(qa(page, 'task-card-roles-1')).toContainText('Борисов Борис');
  await expect(qa(page, 'task-observers-1')).toHaveAttribute('title', 'Волков Виктор');
});

test('task roles: observer sees task and comments but has read-only controls', async ({ page }) => {
  await login(page, 'accountant', { taskWorkspaces: WORKSPACES, tasks: OBSERVER_TASKS });
  await page.goto('/#/tasks/50');
  await expect(qa(page, 'task-detail')).toBeVisible();

  await expect(qa(page, 'task-manager-50')).toContainText('Борисов Борис');
  await expect(qa(page, 'task-observers-50')).toContainText('Волков Виктор');
  await expect(page.getByText('Комментарии', { exact: true })).toBeVisible();

  await expect(qa(page, 'task-edit')).toHaveCount(0);
  await expect(qa(page, 'task-delete')).toHaveCount(0);
  await expect(qa(page, 'task-complete')).toHaveCount(0);
  await expect(qa(page, 'task-subtask-add')).toHaveCount(0);
  await expect(qa(page, 'task-description-edit')).toHaveCount(0);
  await expect(qa(page, 'task-checklist-input')).toHaveCount(0);
  await expect(qa(page, 'task-stage-select')).toBeDisabled();
});
