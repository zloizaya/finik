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
import { login } from './support/ui';

/**
 * RBAC-скрытие секций: разделы, для которых роль не имеет права, недоступны
 * напрямую (403 page), разрешённые — открываются. Мок повторяет
 * RbacService::DEFAULT_ROLES.
 */

test('manager получает 403 на администрирование, но открывает узкие настройки задач', async ({ page }) => {
  await login(page, 'manager');

  await page.goto('/#/users');
  await expect(page.locator('[data-qa="forbidden-page"]')).toBeVisible();

  // С PR3 «Настройки → Задачи» доступны manager read-only, остальные вкладки — нет.
  await page.goto('/#/settings');
  await expect(page.locator('[data-qa="forbidden-page"]')).toHaveCount(0);
  await expect(page.locator('[data-qa="settings-tabs"]')).toBeVisible();
  await expect(page.locator('[data-qa="settings-tabs"]')).not.toContainText('Системные');
  await expect(page.locator('[data-qa="task-types-table"]')).toBeVisible();
});

test('manager имеет доступ к финансовым разделам', async ({ page }) => {
  await login(page, 'manager', {
    transactions: [
      {
        id: 1,
        date: '2026-10-01',
        type: 'income',
        amount: 100000,
        walletId: 1,
        walletName: 'Основной счёт',
        categoryId: 1,
        categoryName: 'Продажи',
        description: null,
      },
    ],
  });

  await page.goto('/#/transactions');
  await expect(page.locator('[data-qa="forbidden-page"]')).toHaveCount(0);
  await expect(page.locator('[data-qa="transactions-table"]')).toBeVisible();
});

test('accountant получает 403 на финансы, но имеет доступ к отчётам', async ({ page }) => {
  await login(page, 'accountant');

  await page.goto('/#/transactions');
  await expect(page.locator('[data-qa="forbidden-page"]')).toBeVisible();

  await page.goto('/#/reports');
  await expect(page.locator('[data-qa="forbidden-page"]')).toHaveCount(0);
});

test('admin имеет доступ к управлению пользователями', async ({ page }) => {
  await login(page, 'admin');

  await page.goto('/#/users');
  await expect(page.locator('[data-qa="forbidden-page"]')).toHaveCount(0);
});