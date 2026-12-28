/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa } from './support/ui';

const VAT_SETTING = {
  key: 'vat.rate',
  label: 'Ставка НДС',
  type: 'int',
  default: 22,
  value: 22,
};

test('admin creates tax profile, generates rules and forms tax calendar', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/#/tax?tab=profiles');

  await expect(qa(page, 'tax-profiles-tab')).toBeVisible();
  await expect(qa(page, 'tax-profiles-empty')).toBeVisible();
  await qa(page, 'tax-profiles-empty-create').click();
  await expect(qa(page, 'tax-profile-drawer')).toBeVisible();
  await qa(page, 'tax-profile-name').locator('input').fill('УСН основная 2026');
  await qa(page, 'tax-profile-rate').locator('input').fill('0');
  await qa(page, 'tax-profile-submit').click();
  await expect(qa(page, 'tax-profile-drawer')).toBeHidden();

  await expect(qa(page, 'tax-profiles-table')).toContainText('УСН основная 2026');
  await expect(qa(page, 'tax-profiles-table')).toContainText('0%');
  await expect(qa(page, 'tax-profiles-table')).toContainText('Активен');

  await qa(page, 'tax-profile-actions-1').locator('button').click();
  await qa(page, 'tax-profile-generate-1').click();
  await expect(qa(page, 'tax-rules-table')).toHaveCount(0);

  await qa(page, 'tax-tabs').getByText('Правила', { exact: true }).click();
  await expect(qa(page, 'tax-rules-table')).toBeVisible();
  await expect(qa(page, 'tax-rules-table')).toContainText('УСН');

  await qa(page, 'tax-tabs').getByText('Обязательства', { exact: true }).click();
  await qa(page, 'tax-generate').click();
  await expect(qa(page, 'tax-generate-issue')).toHaveCount(0);
  await expect(qa(page, 'tax-obligations-table')).toContainText('УСН');
});

test('admin saves 0% VAT rate and sees 0% after reload', async ({ page }) => {
  await login(page, 'admin', { settings: [VAT_SETTING] });
  await page.goto('/#/settings?tab=system');
  const row = page.locator('tr', { hasText: 'Ставка НДС' });
  await expect(row).toContainText('22%');

  await row.getByRole('button').click();
  await qa(page, 'setting-edit-vat.rate').click();
  await expect(page.locator('[data-qa="setting-value-input"] input').first()).toBeVisible();
  await page.locator('[data-qa="setting-value-input"] input').first().fill('0');
  await page.getByRole('button', { name: 'Сохранить' }).click();
  await expect(row).toContainText('0%');

  await page.reload();
  const reloadedRow = page.locator('tr', { hasText: 'Ставка НДС' });
  await expect(reloadedRow).toContainText('0%');
  await expect(reloadedRow).not.toContainText('22%');
});

test('accountant sees tax profiles read-only and mobile has no horizontal overflow', async ({ page }) => {
  await login(page, 'accountant', {
    taxProfiles: [
      {
        id: 7,
        name: 'УСН бухгалтерский',
        regime: 'usn_income',
        rate: 6,
        isActive: true,
        createdAt: '2026-01-01T00:00:00+00:00',
      },
    ],
  });
  await page.goto('/#/tax?tab=profiles');
  await expect(qa(page, 'tax-profiles-table')).toContainText('УСН бухгалтерский');
  await expect(qa(page, 'tax-profiles-create')).toBeDisabled();
  await qa(page, 'tax-profile-actions-7').locator('button').click();
  await expect(qa(page, 'tax-profile-edit-7')).toHaveClass(/g-menu__item_disabled/);

  await page.setViewportSize({ width: 375, height: 900 });
  await page.goto('/#/tax?tab=profiles');
  await expect(qa(page, 'tax-profiles-cards')).toBeVisible();
  await expect(qa(page, 'tax-profile-card-7')).toContainText('УСН бухгалтерский');
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow).toBeLessThanOrEqual(1);
  await page.screenshot({ path: 'test-results/tax-profiles-mobile.png', fullPage: true });
});
