/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa } from './support/ui';
import type { MockTask, MockTaskWorkspace } from './support/api-mock';

const WORKSPACES: MockTaskWorkspace[] = [
  {
    id: 1,
    name: 'Поддержка',
    description: 'Дефолтное пространство',
    color: '#2563EB',
    sortOrder: 0,
    isDefault: true,
  },
];

const MANY_TASKS: MockTask[] = Array.from({ length: 24 }, (_, index) => ({
  id: 100 + index,
  title: `Задача ${index + 1}`,
  workspaceId: 1,
  status: 'todo',
  priority: 'normal',
  assigneeId: 2,
  authorId: 1,
  ...(index === 0
    ? {
        assignees: [
          { id: 1, name: 'Алексей Абрамов' },
          { id: 2, name: 'Борис Борисов' },
          { id: 3, name: 'Виктор Волков' },
        ],
      }
    : {}),
}));

test.use({ viewport: { width: 1280, height: 700 } });

test('tasks kanban: columns fill viewport height and scroll cards inside', async ({ page }) => {
  await login(page, 'admin', { taskWorkspaces: WORKSPACES, tasks: MANY_TASKS });
  await page.goto('/#/tasks?workspace=1');
  await expect(qa(page, 'tasks-board')).toBeVisible();

  const columns = page.locator('[data-qa^="task-column-"]');
  await expect(columns.first()).toBeVisible();
  const viewport = page.viewportSize();
  expect(viewport).not.toBeNull();
  const box = await columns.first().boundingBox();
  expect(box).not.toBeNull();
  expect(box!.height).toBeLessThanOrEqual(viewport!.height);
  expect(box!.height).toBeGreaterThan(200);

  const body = columns.first().locator('> div').first();
  const metrics = await body.evaluate((el) => ({
    scrollHeight: el.scrollHeight,
    clientHeight: el.clientHeight,
  }));
  expect(metrics.scrollHeight).toBeGreaterThan(metrics.clientHeight);

  await body.evaluate((el) => {
    el.scrollTop = 200;
  });
  await expect(columns.first().locator('header')).toBeVisible();
  await expect(columns.first().locator('header')).toContainText('К выполнению');
});

test('tasks cards render all assignees with overflow counter', async ({ page }) => {
  await login(page, 'admin', { taskWorkspaces: WORKSPACES, tasks: MANY_TASKS });
  await page.goto('/#/tasks?workspace=1');
  await expect(qa(page, 'tasks-board')).toBeVisible();

  const assignees = page.locator('[data-qa="task-assignees-100"]').first();
  await expect(assignees).toBeVisible();
  await expect(assignees).toHaveAttribute(
    'title',
    'Алексей Абрамов, Борис Борисов, Виктор Волков',
  );
  await expect(assignees).toContainText('+1');
});

test('tasks kanban mobile viewport keeps horizontal column scrolling', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page, 'admin', { taskWorkspaces: WORKSPACES, tasks: MANY_TASKS });
  await page.goto('/#/tasks?workspace=1');
  await expect(qa(page, 'tasks-board')).toBeVisible();
  const board = page.locator('[data-qa="tasks-board-scroll"]');
  await expect(board).toBeVisible();
  const isScrollable = await board.evaluate(
    (el) => el.scrollWidth > el.clientWidth,
  );
  expect(isScrollable).toBe(true);
});
