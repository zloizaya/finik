/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { expect, test } from '@playwright/test';
import { DEMO_ACCOUNTS, installApiMock } from './support/api-mock';
import { login } from './support/ui';

test('вход администратора открывает дашборд', async ({ page }) => {
  await login(page, 'admin');

  await expect(page).toHaveURL(/#\/$/);
  await expect(page.locator('[data-qa="forbidden-page"]')).toHaveCount(0);
});

test('неверный пароль остаётся на странице входа с сообщением об ошибке', async ({ page }) => {
  await installApiMock(page, 'admin');

  await page.goto('/#/login');
  await page.locator('[data-qa="login-input"] input').fill(DEMO_ACCOUNTS.admin.email);
  await page.locator('[data-qa="login-password"] input').fill('wrong-password');
  await page.locator('[data-qa="login-submit"]').click();

  await expect(page.locator('[data-qa="login-submit"]')).toBeVisible();
  // 401 от API → глобальное уведомление об истечении сессии
  await expect(page.getByText('Сессия истекла. Войдите заново.')).toBeVisible();

  await expect(page.locator('[data-qa="login-input"] input')).toBeVisible();
});