/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa } from './support/ui';

/** CRM-сделки: канбан, переключение режима, деталка с вкладками. */
test('deals: kanban, table view and deal detail', async ({ page }) => {
  await login(page, 'manager');

  await page.goto('/#/deals');
  await expect(qa(page, 'deals-page')).toBeVisible();
  await expect(qa(page, 'deals-board-scroll')).toBeVisible();
  await expect(qa(page, 'deals-board')).toBeVisible();
  await expect(qa(page, 'deal-card-1')).toBeVisible();
  await expect(page.getByText('В работе', { exact: true }).first()).toBeVisible();
  await expect(page.getByText('Успех', { exact: true })).toHaveCount(0);
  await expect(page.getByText('Провал', { exact: true })).toHaveCount(0);

  await qa(page, 'deals-toggle-lost').click();
  await expect(page.getByText('Провал', { exact: true }).first()).toBeVisible();
  await expect(page.getByText('Успех', { exact: true })).toHaveCount(0);

  await qa(page, 'deals-toggle-won').click();
  await expect(page.getByText('Успех', { exact: true }).first()).toBeVisible();

  // Закрытые группы не должны уезжать на новую строку: все колонки в один ряд,
  // переполнение уходит в горизонтальный скролл.
  await page.setViewportSize({ width: 1000, height: 800 });
  const columnTops = await page
    .locator('[data-qa^="deal-column-"]')
    .evaluateAll((nodes) => nodes.map((node) => Math.round(node.getBoundingClientRect().top)));
  expect(columnTops).toHaveLength(4);
  expect(new Set(columnTops).size).toBe(1);
  const boardScroll = await qa(page, 'deals-board-scroll').evaluate((node) => ({
    scrollWidth: node.scrollWidth,
    clientWidth: node.clientWidth,
  }));
  expect(boardScroll.scrollWidth).toBeGreaterThan(boardScroll.clientWidth);
  await page.setViewportSize({ width: 1280, height: 720 });

  await qa(page, 'deals-view-table').click();
  await expect(qa(page, 'deals-table')).toBeVisible();
  await expect(page).toHaveURL(/view=table/);

  await qa(page, 'deals-view-kanban').click();
  await expect(qa(page, 'deals-board')).toBeVisible();

  await qa(page, 'deal-card-1').click();
  await expect(page).toHaveURL(/#\/deals\/1$/);
  await expect(qa(page, 'deal-detail-page')).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Внедрение CRM' })).toBeVisible();
  await expect(qa(page, 'deal-progress')).toBeVisible();
  await expect(qa(page, 'deal-tabs')).toBeVisible();
  await qa(page, 'deal-tab-activities').click();
  await expect(qa(page, 'deal-activities-tab')).toBeVisible();
  await expect(qa(page, 'deal-task-quick-create')).toBeVisible();
});

/** Accountant видит сделки, но не редактирует и не перетаскивает карточки. */
test('deals: accountant is read-only', async ({ page }) => {
  await login(page, 'accountant');

  await page.goto('/#/deals');
  await expect(qa(page, 'deals-page')).toBeVisible();
  await expect(qa(page, 'deal-card-1')).toBeVisible();
  await expect(qa(page, 'deal-select-1')).toHaveCount(0);

  await qa(page, 'deals-view-table').click();
  await expect(qa(page, 'deals-table')).toBeVisible();
  await expect(qa(page, 'deals-create')).toHaveCount(0);
  await expect(qa(page, 'deals-bulk-bar')).toHaveCount(0);
});
