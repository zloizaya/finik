/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa, selectGravityOption } from './support/ui';

const BASE_COUNTERPARTIES = [
  {
    id: 1,
    name: 'ООО «Ромашка»',
    inn: '7701234567',
    accountNumber: '40702810900000000001',
    isCustomer: true,
    responsibleUserId: 2,
    responsibleUserName: 'Борисов Борис',
    isAvailableForAll: false,
    syncedAt: '2026-12-01T10:00:00+00:00',
    status: 'active',
  },
  {
    id: 2,
    name: 'ИП Петров Пётр Петрович',
    inn: '500100732259',
    accountNumber: null,
    isSupplier: true,
    isAvailableForAll: true,
    status: 'active',
  },
  {
    id: 3,
    name: 'Иванов Сергей Александрович',
    inn: '500100732260',
    isCustomer: true,
    isSupplier: true,
    responsibleUserId: 1,
    responsibleUserName: 'Абрамов Алексей',
    isAvailableForAll: false,
    dadataSyncedAt: '2026-12-10T10:00:00+00:00',
    status: 'active',
  },
  {
    id: 4,
    name: 'Администрация города',
    inn: '5000000000',
    isAvailableForAll: true,
    status: 'acting',
  },
  {
    id: 5,
    name: 'ООО «Ромашка»',
    inn: '7701234567',
    isCustomer: true,
    isAvailableForAll: true,
    status: 'active',
  },
];

test('Counterparties page shows type, sync, responsible, duplicates and filters with URL sync', async ({ page }) => {
  await login(page, 'admin', { counterparties: BASE_COUNTERPARTIES });
  await page.goto('/#/counterparties');

  await expect(qa(page, 'counterparties-table')).toBeVisible();
  await expect(qa(page, 'counterparties-table')).toContainText('Юрлицо');
  await expect(qa(page, 'counterparties-table')).toContainText('ИП');
  await expect(qa(page, 'counterparties-table')).toContainText('Физлицо');
  await expect(qa(page, 'counterparties-table')).toContainText('Госорган');
  await expect(qa(page, 'counterparty-duplicate-1')).toBeVisible();
  await expect(qa(page, 'counterparty-duplicates-count')).toHaveText('1');
  await expect(qa(page, 'counterparties-table')).toContainText('Борисов Борис');
  await expect(qa(page, 'counterparties-table')).toContainText('Доступен для всех');
  await expect(qa(page, 'counterparties-table')).not.toContainText('Показано');
  await expect(qa(page, 'counterparties-pagination')).toHaveCount(0);

  await qa(page, 'counterparty-search').locator('input').fill('Ромашка');
  await expect(page).toHaveURL(/search=%D0%A0%D0%BE%D0%BC%D0%B0%D1%88%D0%BA%D0%B0/);
  await expect(qa(page, 'counterparties-table')).toContainText('ООО «Ромашка»');
  await expect(qa(page, 'counterparties-table')).not.toContainText('ИП Петров');
  await expect(qa(page, 'counterparty-active-filters-count')).toContainText('1');

  await selectGravityOption(page, 'counterparty-kind-filter', 'Юрлицо');
  await expect(page).toHaveURL(/kind=legal/);
  await expect(qa(page, 'counterparty-active-filters-count')).toContainText('2');

  await qa(page, 'counterparty-extra-filters').click();
  await expect(qa(page, 'counterparty-extra-filters-popover')).toBeVisible();
  await selectGravityOption(page, 'counterparty-responsible-filter', 'Борисов Борис');
  await expect(qa(page, 'counterparty-extra-filters-count')).toHaveText('1');
  await expect(qa(page, 'counterparties-table')).toContainText('ООО «Ромашка»');

  await qa(page, 'counterparty-reset-filters').click();
  await expect(qa(page, 'counterparty-active-filters-count')).toContainText('0');
  await expect(qa(page, 'counterparty-search').locator('input')).toHaveValue('');
  await expect(page).not.toHaveURL(/kind=/);
});

test('Counterparties pagination, sorting and per-page control', async ({ page }) => {
  const many = Array.from({ length: 30 }, (_, index) => ({
    id: index + 1,
    name: `Контрагент ${String(index + 1).padStart(2, '0')}`,
    inn: String(7700000000 + index + 1),
    isCustomer: index % 2 === 0,
    isSupplier: index % 2 === 1,
    isAvailableForAll: true,
    syncedAt: index === 0 ? '2026-12-01T10:00:00+00:00' : null,
  }));
  await login(page, 'admin', { counterparties: many });
  await page.goto('/#/counterparties');

  await expect(page.getByText('Найдено: 30')).toBeVisible();
  await expect(page.getByText('Показано 1–25 из 30')).toBeVisible();
  await expect(qa(page, 'counterparties-pagination')).toBeVisible();

  await selectGravityOption(page, 'counterparties-per-page', '50');
  await expect(page.getByText('Показано 1–30 из 30')).toBeVisible();
  await expect(qa(page, 'counterparties-pagination')).toHaveCount(0);

  const nameHeader = qa(page, 'counterparties-table').getByRole('button', { name: /Наименование: сортировка/ });
  await nameHeader.click();
  await expect(page).toHaveURL(/order=desc/);
  await expect(qa(page, 'counterparties-table')).toContainText('Контрагент 30');
});

test('Counterparties selection, bulk assign, bulk sync, export and merge work with confirmation', async ({ page }) => {
  await login(page, 'admin', { counterparties: BASE_COUNTERPARTIES });
  await page.goto('/#/counterparties');

  await qa(page, 'counterparty-select-2').click();
  await expect(qa(page, 'counterparties-bulk-bar')).toContainText('Выбрано: 1');

  await qa(page, 'counterparties-bulk-assign').click();
  await expect(qa(page, 'counterparty-bulk-assign-dialog')).toBeVisible();
  await selectGravityOption(page, 'counterparty-bulk-assign-select', 'Борисов Борис');
  await qa(page, 'counterparty-bulk-assign-confirm').click();
  await expect(qa(page, 'counterparty-bulk-assign-dialog')).toBeHidden();
  await expect(qa(page, 'counterparties-table')).toContainText('Борисов Борис');

  await qa(page, 'counterparty-select-2').click();
  await qa(page, 'counterparties-bulk-sync').click();
  await expect(qa(page, 'confirm-dialog')).toBeVisible();
  await qa(page, 'confirm-dialog').getByRole('button', { name: 'Синхронизировать' }).click();
  await expect(qa(page, 'counterparties-sync-summary')).toBeVisible();
  await expect(qa(page, 'counterparties-sync-summary')).toContainText('обновлено 1');

  await qa(page, 'counterparty-select-2').click();
  await qa(page, 'counterparties-bulk-export').click();
  await expect(qa(page, 'confirm-dialog')).toBeVisible();
  const downloadPromise = page.waitForEvent('download');
  await qa(page, 'confirm-dialog').getByRole('button', { name: 'Экспортировать' }).click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toBe('counterparties.csv');

  await qa(page, 'counterparties-bulk-clear').click();
  await qa(page, 'counterparty-select-1').click();
  await qa(page, 'counterparty-select-5').click();
  await qa(page, 'counterparties-bulk-merge').click();
  await expect(qa(page, 'counterparty-merge-dialog')).toBeVisible();
  await qa(page, 'counterparty-merge-confirm').click();
  await expect(qa(page, 'counterparty-merge-dialog')).toBeHidden();
  await expect(qa(page, 'counterparty-select-5')).toHaveCount(0);
});

test('Counterparties page is responsive on mobile', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 900 });
  await login(page, 'admin', { counterparties: BASE_COUNTERPARTIES });
  await page.goto('/#/counterparties');

  await expect(qa(page, 'counterparties-cards')).toBeVisible();
  await expect(qa(page, 'counterparties-table')).toHaveCount(0);
  await qa(page, 'counterparty-mobile-filters').click();
  await expect(qa(page, 'counterparty-mobile-filters-popover')).toBeVisible();
  await page.keyboard.press('Escape');
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow).toBeLessThanOrEqual(1);
  await page.screenshot({ path: 'test-results/counterparties-mobile.png', fullPage: true });
});

test('Counterparties page shows empty state', async ({ page }) => {
  await login(page, 'admin', { counterparties: [] });
  await page.goto('/#/counterparties');
  await expect(qa(page, 'counterparties-empty')).toBeVisible();
  await expect(qa(page, 'counterparties-empty-create')).toBeVisible();
});

test('Counterparties page shows error with retry', async ({ page }) => {
  await login(page, 'admin', { counterparties: BASE_COUNTERPARTIES, counterpartiesError: true });
  await page.goto('/#/counterparties');
  await expect(page.getByText('Не удалось загрузить данные')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Повторить' })).toBeVisible();
});

test('Counterparties page disables actions for role without permissions', async ({ page }) => {
  await login(page, 'accountant', { counterparties: BASE_COUNTERPARTIES });
  await page.goto('/#/counterparties');
  await expect(qa(page, 'counterparties-table')).toBeVisible();
  await expect(qa(page, 'counterparty-create-button')).toBeDisabled();
  await expect(qa(page, 'counterparty-duplicates-button')).toBeDisabled();
});
