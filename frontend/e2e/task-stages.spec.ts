/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa, selectGravityOption } from './support/ui';
import { waitForApiCall } from './support/api-mock';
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

const TASKS: MockTask[] = [
  {
    id: 10,
    title: 'Задача в работе',
    workspaceId: 1,
    assigneeId: 2,
    authorId: 2,
    status: 'in_progress',
  },
  {
    id: 11,
    title: 'Новая задача',
    workspaceId: 1,
    assigneeId: 2,
    authorId: 2,
    status: 'todo',
  },
];

async function openStagesSettings(page: import('@playwright/test').Page): Promise<void> {
  await page.goto('/#/settings');
  await qa(page, 'settings-tabs').getByText('Задачи', { exact: true }).click();
  await qa(page, 'task-settings-subtabs').getByText('Стадии', { exact: true }).click();
  await expect(qa(page, 'task-stage-workspace-1')).toBeVisible();
}

test('task stages settings: create, reorder, delete and 409 for used stage', async ({ page }) => {
  await login(page, 'admin', { taskWorkspaces: WORKSPACES, tasks: TASKS });
  await openStagesSettings(page);

  await expect(qa(page, 'task-stage-1')).toContainText('К выполнению');
  await expect(qa(page, 'task-stage-2')).toContainText('В работе');
  await expect(qa(page, 'task-stage-4')).toContainText('завершение');
  await expect(qa(page, 'task-stage-5')).toContainText('отмена');

  await qa(page, 'task-stage-create-1').click();
  await expect(qa(page, 'task-stage-dialog')).toBeVisible();
  await page.locator('[data-qa="task-stage-name"] input').fill('Согласование');
  await qa(page, 'task-stage-submit').click();
  await expect(qa(page, 'task-stage-6')).toContainText('Согласование');

  await qa(page, 'task-stage-edit-6').click();
  await page.locator('[data-qa="task-stage-name"] input').fill('Согласование (обновлено)');
  await qa(page, 'task-stage-submit').click();
  await expect(qa(page, 'task-stage-6')).toContainText('Согласование (обновлено)');

  const reorderCall = await waitForApiCall(page, '/task-stages/reorder');
  await qa(page, 'task-stage-up-6').click();
  await reorderCall.fulfilled;
  expect(reorderCall.postData() ?? '').toContain('"stageIds":[1,2,3,4,6,5]');

  await qa(page, 'task-stage-delete-6').click();
  await qa(page, 'confirm-dialog').getByText('Удалить', { exact: true }).click();
  await expect(qa(page, 'task-stage-6')).toHaveCount(0);

  await qa(page, 'task-stage-delete-2').click();
  await qa(page, 'confirm-dialog').getByText('Удалить', { exact: true }).click();
  await expect(page.getByText('Операция невозможна')).toBeVisible();
  await expect(qa(page, 'task-stage-2')).toContainText('В работе');
});

test('task stages settings: manager gets read-only access', async ({ page }) => {
  await login(page, 'manager', { taskWorkspaces: WORKSPACES, tasks: TASKS });
  await openStagesSettings(page);

  await expect(qa(page, 'task-stage-1')).toContainText('К выполнению');
  await expect(qa(page, 'task-stage-create-1')).toHaveCount(0);
  await expect(qa(page, 'task-stage-edit-1')).toHaveCount(0);
  await expect(qa(page, 'task-stage-delete-1')).toHaveCount(0);
});

test('tasks board uses workspace stages, toggles done/cancelled and create form stage', async ({ page }) => {
  await login(page, 'admin', { taskWorkspaces: WORKSPACES, tasks: TASKS });
  await page.goto('/#/tasks?workspace=1');
  await expect(qa(page, 'tasks-board')).toBeVisible();

  await expect(qa(page, 'task-column-1')).toContainText('К выполнению');
  await expect(qa(page, 'task-column-2')).toContainText('В работе');
  await expect(qa(page, 'task-column-4')).toHaveCount(0);
  await expect(qa(page, 'task-column-5')).toHaveCount(0);

  await qa(page, 'tasks-toggle-done').getByRole('checkbox').check({ force: true });
  await expect(qa(page, 'task-column-4')).toContainText('Готово');
  await qa(page, 'tasks-toggle-cancelled').getByRole('checkbox').check({ force: true });
  await expect(qa(page, 'task-column-5')).toContainText('Отменено');

  await qa(page, 'task-create').click();
  await expect(qa(page, 'task-stage')).toBeVisible();
  await page.locator('[data-qa="task-title"] input').fill('Задача на проверке');
  await selectGravityOption(page, 'task-stage', 'На проверке');
  const createCall = await waitForApiCall(page, '/tasks');
  await qa(page, 'task-create-submit').click();
  await createCall.fulfilled;
  expect(createCall.postData() ?? '').toContain('"stageId":3');
});

test('task detail shows and changes stage', async ({ page }) => {
  await login(page, 'admin', { taskWorkspaces: WORKSPACES, tasks: TASKS });
  await page.goto('/#/tasks/10');
  await expect(qa(page, 'task-status-badge')).toContainText('В работе');

  const patchCall = await waitForApiCall(page, '/tasks/10');
  await selectGravityOption(page, 'task-stage-select', 'На проверке');
  await patchCall.fulfilled;
  expect(patchCall.postData() ?? '').toContain('"stageId":3');
  await expect(qa(page, 'task-status-badge')).toContainText('На проверке');
});
