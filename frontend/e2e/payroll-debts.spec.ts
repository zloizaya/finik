/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login } from './support/ui';

test.describe('Задолженности: таблица не обрезает правые колонки', () => {
  test('desktop 1280px: Статус и Действия полностью видимы', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    await login(page, 'admin');
    await page.goto('/#/payroll?tab=debts');

    const panel = page.locator('[data-qa="payroll-debts-panel"]');
    await expect(panel).toBeVisible();
    const scroll = page.locator('[data-qa="payroll-debts-table-scroll"]');
    await expect(scroll).toBeVisible();

    const status = page.locator('[data-qa="payroll-debt-status-desktop-1"]');
    await expect(status).toBeVisible();
    await expect(status).toContainText('Просрочено');
    const actions = page.locator('[data-qa="payroll-debt-actions-1"]');
    await expect(actions).toBeVisible();
    const actionsBox = await actions.boundingBox();
    expect(actionsBox).not.toBeNull();
    if (actionsBox === null) throw new Error('actions button is not visible');
    expect(actionsBox.width).toBeGreaterThanOrEqual(32);
    expect(actionsBox.height).toBeGreaterThanOrEqual(32);

    const geometry = await scroll.evaluate((node) => {
      const el = node as HTMLElement;
      const rect = el.getBoundingClientRect();
      const table = el.querySelector('table');
      const tableRect = table?.getBoundingClientRect();
      return {
        viewport: window.innerWidth,
        scrollLeft: el.scrollLeft,
        scrollWidth: el.scrollWidth,
        clientWidth: el.clientWidth,
        right: rect.right,
        tableRight: tableRect?.right ?? 0,
      };
    });
    expect(geometry.right).toBeLessThanOrEqual(geometry.viewport + 1);
    expect(geometry.scrollWidth).toBeLessThanOrEqual(geometry.clientWidth + 1);

    await actions.click();
    await expect(page.getByRole('menuitem', { name: 'Подробнее' })).toBeVisible();
    await page.getByRole('menuitem', { name: 'Подробнее' }).click();
    await expect(page).toHaveURL(/#\/payroll\/debts\/1$/);
    await expect(page.locator('[data-qa="payroll-employee-debt-page"]')).toBeVisible();
  });

  test('mobile 375px: карточки содержат все данные и действия без обрезания', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await login(page, 'admin');
    await page.goto('/#/payroll?tab=debts');

    const cards = page.locator('[data-qa="payroll-debts-mobile-cards"]');
    await expect(cards).toBeVisible();
    const card = page.locator('[data-qa="payroll-debts-mobile-card-1"]');
    await expect(card).toBeVisible();
    await expect(page.locator('[data-qa="payroll-debt-status-mobile-1"]')).toBeVisible();
    await expect(card).toContainText('Последняя выплата');
    const detail = page.locator('[data-qa="payroll-debt-mobile-detail-1"]');
    await expect(detail).toBeVisible();
    const box = await detail.boundingBox();
    expect(box).not.toBeNull();
    if (box === null) throw new Error('mobile detail button is not visible');
    expect(box.height).toBeGreaterThanOrEqual(32);

    const overflow = await page.evaluate(() => ({
      docScroll: document.documentElement.scrollWidth,
      docClient: document.documentElement.clientWidth,
    }));
    expect(overflow.docScroll).toBeLessThanOrEqual(overflow.docClient + 1);

    await detail.click();
    await expect(page).toHaveURL(/#\/payroll\/debts\/1$/);
  });
});
