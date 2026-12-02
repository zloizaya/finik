/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa, selectGravityOption } from './support/ui';
import { waitForApiCall } from './support/api-mock';
import type { MockTaskType } from './support/api-mock';

const CUSTOM_TYPES: MockTaskType[] = [
  { id: 1, name: 'Звонок', color: '#2563EB', sortOrder: 10, isActive: true, usageCount: 2 },
  { id: 2, name: 'Письмо', color: '#16A34A', sortOrder: 20, isActive: true, usageCount: 0 },
  { id: 3, name: 'Встреча', color: '#F59E0B', sortOrder: 30, isActive: false, usageCount: 0 },
];

async function openTaskSettings(page: import('@playwright/test').Page): Promise<void> {
  await page.goto('/#/settings');
  await qa(page, 'settings-tabs').getByText('Задачи', { exact: true }).click();
  await expect(qa(page, 'task-types-table')).toBeVisible();
}

test('task settings: create, edit, toggle and delete a type', async ({ page }) => {
  await login(page, 'admin');
  await openTaskSettings(page);

  await expect(qa(page, 'task-types-table')).toContainText('Звонок');
  await expect(qa(page, 'task-types-table')).toContainText('Письмо');

  await qa(page, 'task-type-create').click();
  await page.locator('[data-qa="task-type-name"] input').fill('Консультация');
  await page.locator('[data-qa="task-type-sort-order"] input').fill('50');
  await qa(page, 'task-type-submit').click();

  await expect(page.locator('[data-qa="task-types-table"]')).toContainText('Консультация');

  await qa(page, 'task-type-edit-5').click();
  await page.locator('[data-qa="task-type-name"] input').fill('Консультация (обновлена)');
  await qa(page, 'task-type-submit').click();
  await expect(page.locator('[data-qa="task-types-table"]')).toContainText(
    'Консультация (обновлена)',
  );

  await qa(page, 'task-type-toggle-5').click();
  await expect(page.locator('[data-qa="task-types-table"]')).toContainText('выключен');

  await qa(page, 'task-type-delete-5').click();
  await qa(page, 'confirm-dialog').getByText('Удалить', { exact: true }).click();
  await expect(page.locator('[data-qa="task-types-table"]')).not.toContainText(
    'Консультация (обновлена)',
  );
});

test('task settings: used type delete shows 409 conflict', async ({ page }) => {
  await login(page, 'admin', { taskTypes: CUSTOM_TYPES });
  await openTaskSettings(page);

  await qa(page, 'task-type-delete-1').click();
  await qa(page, 'confirm-dialog').getByText('Удалить', { exact: true }).click();

  await expect(page.getByText('Операция невозможна')).toBeVisible();
  await expect(page.locator('[data-qa="task-types-table"]')).toContainText('Звонок');
  await qa(page, 'confirm-dialog').getByText('Отмена', { exact: true }).click();
});

test('tasks page: type filter and create form use the task type directory', async ({ page }) => {
  const requestLog: string[] = [];
  await login(page, 'admin', { requestLog, taskTypes: CUSTOM_TYPES });
  await page.evaluate(() => {
    window.location.hash = '#/tasks';
  });
  await expect(qa(page, 'tasks-page')).toBeVisible();

  await selectGravityOption(page, 'task-type-filter', 'Звонок');
  await expect
    .poll(() => requestLog.some((entry) => entry.includes('/tasks/board') && entry.includes('typeId=1')))
    .toBe(true);

  await qa(page, 'task-create').click();
  await expect(qa(page, 'task-create-dialog')).toBeVisible();
  await expect(qa(page, 'task-type')).toBeVisible();
  await selectGravityOption(page, 'task-type', 'Письмо');
  await expect(qa(page, 'task-type')).toContainText('Письмо');

  // Неактивный тип не предлагается в форме создания.
  await qa(page, 'task-type').click();
  await expect(
    page.locator('[role="listbox"]').getByRole('option', { name: /Встреча/ }),
  ).toHaveCount(0);
});

test('deal task composer: sends typeId and shows the dictionary badge', async ({ page }) => {
  await login(page, 'manager', { taskTypes: CUSTOM_TYPES });
  await page.goto('/#/deals/1');
  await expect(qa(page, 'deal-detail-page')).toBeVisible();
  await expect(qa(page, 'deal-task-quick-input')).toBeVisible();

  await qa(page, 'deal-task-quick-input').locator('input').fill('Позвонить клиенту');
  await selectGravityOption(page, 'deal-task-type', 'Звонок');

  const createCall = await waitForApiCall(page, '/tasks');
  await qa(page, 'deal-task-quick-create').click();
  await createCall.fulfilled;

  const body = createCall.postData() ?? '';
  expect(body).toContain('"typeId":1');
  expect(body).toContain('"entity_type":"deal"');
  await expect(qa(page, 'deal-task-type-1')).toContainText('Звонок');
});

test('project task composer: sends projectId and typeId, table shows the type', async ({ page }) => {
  await login(page, 'manager', {
    taskTypes: CUSTOM_TYPES,
    projects: [{ id: 1, name: 'Внедрение CRM', code: 'CRM' }],
  });
  await page.goto('/#/projects/1?tab=tasks');
  await expect(qa(page, 'project-tasks-tab')).toBeVisible();

  await qa(page, 'project-task-create').click();
  await expect(qa(page, 'project-task-create-dialog')).toBeVisible();
  await qa(page, 'project-task-title').locator('input').fill('Подготовить КП');
  await selectGravityOption(page, 'project-task-type', 'Письмо');

  const createCall = await waitForApiCall(page, '/tasks');
  await qa(page, 'project-task-create-submit').click();
  await createCall.fulfilled;

  const body = createCall.postData() ?? '';
  expect(body).toContain('"typeId":2');
  expect(body).toContain('"project_id":1');
  await expect(qa(page, 'project-task-type-1')).toContainText('Письмо');
});

test('contact task composer: sends contact link and typeId, feed shows the type', async ({ page }) => {
  await login(page, 'manager', {
    taskTypes: CUSTOM_TYPES,
    contacts: [{ id: 1, fullName: 'Иван Петров' }],
  });
  await page.goto('/#/contacts/1');
  await expect(qa(page, 'contact-feed')).toBeVisible();

  await qa(page, 'contact-task-input').locator('input').fill('Встретиться с контактом');
  await selectGravityOption(page, 'contact-task-type', 'Письмо');

  const createCall = await waitForApiCall(page, '/tasks');
  await qa(page, 'contact-task-submit').click();
  await createCall.fulfilled;

  const body = createCall.postData() ?? '';
  expect(body).toContain('"typeId":2');
  expect(body).toContain('"entity_type":"contact"');
  await expect(qa(page, 'contact-task-type-1')).toContainText('Письмо');
});

test('settings: manager gets read-only access to the task types tab only', async ({ page }) => {
  await login(page, 'manager', { taskTypes: CUSTOM_TYPES });
  await page.goto('/#/settings');

  await expect(qa(page, 'settings-tabs')).toBeVisible();
  await expect(qa(page, 'settings-tabs').getByText('Задачи', { exact: true })).toBeVisible();
  await expect(qa(page, 'settings-tabs').getByText('Системные', { exact: true })).toHaveCount(0);
  await expect(qa(page, 'task-types-table')).toBeVisible();
  await expect(qa(page, 'task-type-create')).toHaveCount(0);
  await expect(qa(page, 'task-type-delete-1')).toHaveCount(0);
});
