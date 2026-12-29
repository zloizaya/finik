/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa } from './support/ui';

test('Document numbering: edit template, live preview, save and reset', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin');
  await page.goto('/#/settings?tab=numbering');

  await expect(qa(page, 'document-numbering-tab')).toBeVisible();
  await expect(qa(page, 'numbering-table')).toBeVisible();
  await expect(qa(page, 'numbering-status-invoice')).toContainText('По умолчанию');

  await qa(page, 'numbering-edit-invoice').click();
  await expect(qa(page, 'numbering-drawer')).toBeVisible();
  const templateInput = qa(page, 'numbering-template').locator('input');
  await templateInput.fill('{prefix}{separator}{yy}{month}{separator}{number}');
  const prefixInput = qa(page, 'numbering-prefix').locator('input');
  await prefixInput.fill('СЧ');
  await expect(qa(page, 'numbering-preview')).toContainText('СЧ-');
  await qa(page, 'numbering-start').locator('input').fill('7');
  await expect(qa(page, 'numbering-preview')).toContainText('0007');

  await qa(page, 'numbering-save').click();
  await expect(qa(page, 'numbering-drawer')).toHaveCount(0);
  await expect(qa(page, 'numbering-status-invoice')).toContainText('Кастомная');

  await qa(page, 'numbering-edit-invoice').click();
  await qa(page, 'numbering-reset').click();
  await expect(qa(page, 'numbering-reset-confirm')).toBeVisible();
  await qa(page, 'numbering-reset-confirm').getByRole('button', { name: 'Сбросить' }).click();
  await expect(qa(page, 'numbering-drawer')).toHaveCount(0);
  await expect(qa(page, 'numbering-status-invoice')).toContainText('По умолчанию');
});

test('Document numbering: server-side validation error and mobile cards', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await login(page, 'admin');
  await page.goto('/#/settings?tab=numbering');
  await qa(page, 'numbering-edit-invoice').click();
  await qa(page, 'numbering-template').locator('input').fill('{prefix}-{year}');
  await qa(page, 'numbering-save').click();
  await expect(qa(page, 'numbering-drawer')).toContainText('Шаблон должен содержать {number}');
  await qa(page, 'numbering-close').click();
  await expect(qa(page, 'numbering-discard-confirm')).toBeVisible();
  await qa(page, 'numbering-discard-confirm').getByRole('button', { name: 'Закрыть без сохранения' }).click();
  await expect(qa(page, 'numbering-drawer')).toHaveCount(0);

  await page.setViewportSize({ width: 375, height: 900 });
  await page.reload();
  await expect(qa(page, 'document-numbering-tab')).toBeVisible();
  await expect(qa(page, 'numbering-cards')).toBeVisible();
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
  );
  expect(overflow).toBeLessThanOrEqual(1);
});
