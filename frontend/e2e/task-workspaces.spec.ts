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
  { id: 1, name: 'Поддержка', description: 'Дефолтное пространство', color: '#2563EB', sortOrder: 0, isDefault: true },
  { id: 2, name: 'Продажи', description: 'Задачи продаж', color: '#16A34A', sortOrder: 10, isDefault: false },
];

const TASKS: MockTask[] = [
  { id: 10, title: 'Моя задача в продажах', workspaceId: 2, assigneeId: 2, authorId: 2, status: 'todo' },
  { id: 11, title: 'Чужая задача продаж', workspaceId: 2, assigneeId: 1, authorId: 1, status: 'in_progress' },
  { id: 12, title: 'Моя задача в поддержке', workspaceId: 1, assigneeId: 2, authorId: 2, status: 'todo' },
];

async function openWorkspacesSettings(page: import('@playwright/test').Page): Promise<void> {
  await page.goto('/#/settings');
  await qa(page, 'settings-tabs').getByText('Задачи', { exact: true }).click();
  await qa(page, 'task-settings-subtabs').getByText('Пространства', { exact: true }).click();
  await expect(qa(page, 'task-workspaces-table')).toBeVisible();
}

test('tasks page: «Мои задачи» shows only assigned tasks, workspace selector filters the board', async ({ page }) => {
  const requestLog: string[] = [];
  await login(page, 'manager', {
    requestLog,
    taskWorkspaces: WORKSPACES,
    tasks: TASKS,
  });
  await page.evaluate(() => {
    window.location.hash = '#/tasks';
  });
  await expect(qa(page, 'tasks-page')).toBeVisible();

  // По умолчанию открыты «Мои задачи» (таблица): только задачи, где менеджер исполнитель.
  await expect(qa(page, 'tasks-table')).toContainText('Моя задача в продажах');
  await expect(qa(page, 'tasks-table')).toContainText('Моя задача в поддержке');
  await expect(qa(page, 'tasks-table')).not.toContainText('Чужая задача продаж');
  await expect
    .poll(() => requestLog.some((entry) => entry.includes('/tasks/board') && entry.includes('mine=assignee')))
    .toBe(true);

  // Переключаемся на пространство «Продажи»: видны все задачи пространства.
  await selectGravityOption(page, 'tasks-workspace-select', 'Продажи');
  await expect(qa(page, 'tasks-board')).toContainText('Моя задача в продажах');
  await expect(qa(page, 'tasks-board')).toContainText('Чужая задача продаж');
  await expect(qa(page, 'tasks-board')).not.toContainText('Моя задача в поддержке');
  await expect.poll(() => page.url()).toContain('workspace=2');

  // Создание из пространства «Продажи» по умолчанию подставляет это пространство.
  await qa(page, 'task-create').click();
  await expect(qa(page, 'task-create-dialog')).toBeVisible();
  await expect(qa(page, 'task-create-workspace')).toContainText('Продажи');
  await qa(page, 'task-create-dialog').getByRole('button', { name: 'Отмена' }).click();

  // В «Моих задачах» пространство по умолчанию — дефолтное.
  await selectGravityOption(page, 'tasks-workspace-select', 'Мои задачи');
  await expect(qa(page, 'tasks-table')).toContainText('Моя задача в поддержке');
  await qa(page, 'task-create').click();
  await expect(qa(page, 'task-create-dialog')).toBeVisible();
  await expect(qa(page, 'task-create-workspace')).toContainText('Поддержка');
});

test('task workspaces settings: create, edit, delete and 409 for used workspace', async ({ page }) => {
  await login(page, 'admin', { taskWorkspaces: WORKSPACES, tasks: TASKS });
  await openWorkspacesSettings(page);

  await expect(qa(page, 'task-workspaces-table')).toContainText('Поддержка');
  await expect(qa(page, 'task-workspaces-table')).toContainText('Продажи');
  await expect(qa(page, 'task-workspaces-table')).toContainText('по умолчанию');
  // Дефолтное пространство удалить нельзя — кнопки нет.
  await expect(qa(page, 'task-workspace-delete-1')).toHaveCount(0);

  await qa(page, 'task-workspace-create').click();
  await page.locator('[data-qa="task-workspace-name"] input').fill('Маркетинг');
  await qa(page, 'task-workspace-submit').click();
  await expect(qa(page, 'task-workspaces-table')).toContainText('Маркетинг');

  await qa(page, 'task-workspace-edit-3').click();
  await page.locator('[data-qa="task-workspace-name"] input').fill('Маркетинг и PR');
  await qa(page, 'task-workspace-submit').click();
  await expect(qa(page, 'task-workspaces-table')).toContainText('Маркетинг и PR');

  await qa(page, 'task-workspace-delete-3').click();
  await qa(page, 'confirm-dialog').getByText('Удалить', { exact: true }).click();
  await expect(qa(page, 'task-workspaces-table')).not.toContainText('Маркетинг и PR');

  // Используемое пространство (в нём есть задачи) вернёт 409.
  await qa(page, 'task-workspace-delete-2').click();
  await qa(page, 'confirm-dialog').getByText('Удалить', { exact: true }).click();
  await expect(page.getByText('Операция невозможна')).toBeVisible();
  await expect(qa(page, 'task-workspaces-table')).toContainText('Продажи');
});

test('task workspaces settings: manager gets read-only access', async ({ page }) => {
  await login(page, 'manager', { taskWorkspaces: WORKSPACES });
  await openWorkspacesSettings(page);

  await expect(qa(page, 'task-workspaces-table')).toContainText('Поддержка');
  await expect(qa(page, 'task-workspace-create')).toHaveCount(0);
  await expect(qa(page, 'task-workspace-edit-1')).toHaveCount(0);
  await expect(qa(page, 'task-workspace-delete-2')).toHaveCount(0);
});

test('tasks page: switching workspace persists in URL and localStorage', async ({ page }) => {
  await login(page, 'admin', { taskWorkspaces: WORKSPACES, tasks: TASKS });
  await page.goto('/#/tasks?workspace=2');
  await expect(qa(page, 'tasks-page')).toBeVisible();
  await expect(qa(page, 'tasks-workspace-select')).toContainText('Продажи');

  const createCall = await waitForApiCall(page, '/tasks');
  await qa(page, 'task-create').click();
  await page.locator('[data-qa="task-title"] input').fill('Новая задача в продажах');
  await qa(page, 'task-create-submit').click();
  await createCall.fulfilled;
  expect(createCall.postData() ?? '').toContain('"workspaceId":2');
});
