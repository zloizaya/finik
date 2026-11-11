/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa } from './support/ui';

/** Бухгалтерия: план счетов и обороты (accountant). */
test('accounting page: accounts and trial balance tabs', async ({ page }) => {
  await login(page, 'accountant');

  await page.goto('/#/accounting');
  await expect(qa(page, 'accounting-page')).toBeVisible();
  await expect(qa(page, 'accounting-accounts-table')).toBeVisible();

  await qa(page, 'accounting-tabs').getByText('Обороты', { exact: true }).click();
  await expect(qa(page, 'accounting-trial-balance-csv')).toBeVisible();
});
