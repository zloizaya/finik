/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa } from './support/ui';

test('Audit Supervisor tab shows processes, activity log and process logs', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/#/audit?tab=supervisor');

  await expect(qa(page, 'audit-page-tabs')).toBeVisible();
  await expect(qa(page, 'supervisor-processes-table')).toBeVisible();
  await expect(qa(page, 'supervisor-processes-table')).toContainText('finik-crm-queue');
  await expect(qa(page, 'supervisor-activity-log')).toContainText('supervisord started');

  await qa(page, 'supervisor-stderr-finik-crm-queue').click();
  await expect(qa(page, 'supervisor-process-drawer')).toBeVisible();
  await expect(qa(page, 'supervisor-process-log')).toContainText('warning: retry later');

  await qa(page, 'supervisor-stream-switch').locator('label').filter({ hasText: 'stdout' }).click({ force: true });
  await expect(qa(page, 'supervisor-process-log')).toContainText('processed notification batch');
  await qa(page, 'supervisor-process-drawer-close').click();
  await expect(qa(page, 'supervisor-process-drawer')).toBeHidden();

  await qa(page, 'supervisor-tail-select').click();
  await page.getByText('Последние 500 строк', { exact: true }).click();
  await expect(qa(page, 'supervisor-activity-log')).toContainText('supervisord started');
});

test('Audit Supervisor tab is responsive on mobile and switches back to journal', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 900 });
  await login(page, 'admin');
  await page.goto('/#/audit?tab=supervisor');
  await expect(qa(page, 'supervisor-processes-cards')).toBeVisible();
  await expect(qa(page, 'supervisor-processes-table')).toBeHidden();
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow).toBeLessThanOrEqual(1);

  await qa(page, 'audit-page-tabs').getByText('Журнал', { exact: true }).click();
  await expect(page).toHaveURL(/tab=journal|#\/audit$/);
  await expect(qa(page, 'audit-page-tabs')).toBeVisible();
});


test('Audit journal shows sync action without crashing', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await login(page, 'admin', {
    auditEntries: [
      {
        id: 1,
        entityType: 'production_calendar',
        entityId: '2027',
        action: 'sync',
        changes: { year: 2027 },
        createdAt: '2026-12-30T10:00:00+00:00',
      },
    ],
  });
  await page.goto('/#/audit');
  await expect(qa(page, 'audit-page-tabs')).toBeVisible();
  await expect(qa(page, 'error-state')).toHaveCount(0);
  await expect(qa(page, 'audit-table')).toContainText('Синхронизация');
  await expect(qa(page, 'audit-table')).toContainText('Производственный календарь');
  await expect(qa(page, 'audit-table')).toContainText('Производственный календарь: синхронизирован');
});
