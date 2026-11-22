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
 * Навигация по группам сайдбара (Gravity UI AsideHeader, menuGroups):
 * заголовки групп видны в развёрнутом режиме, переход по пункту группы —
 * внутри раздела (hash-роутинг).
 */

const GROUP_HEADINGS = ['Финансы', 'Планирование', 'Документы', 'Склад', 'Персонал', 'Аналитика'];

test('развёрнутый сайдбар показывает группы и переходит по пунктам', async ({ page }) => {
  await login(page, 'admin', {
    products: [
      { id: 1, name: 'Бетон М300', sku: 'SKU-001', unit: 'м3', isActive: true, costPrice: 450000, salePrice: 550000 },
    ],
  });

  // развернуть сайдбар из компактного рельса
  await page.locator('[data-qa="navbar-sidebar-toggle"]').click();

  for (const heading of GROUP_HEADINGS) {
    await expect(page.getByText(heading, { exact: true }).first()).toBeVisible();
  }

  // пункт группы «Документы»
  await page.getByText('Контрагенты', { exact: true }).first().click();
  await expect(page).toHaveURL(/#\/counterparties$/);

  // пункт группы «Склад» — без full reload, чтобы не терять shell приложения.
  const productsLink = page.getByText('Товары', { exact: true }).first();
  if (!(await productsLink.isVisible().catch(() => false))) {
    await page.getByText('Склад', { exact: true }).first().click();
  }

  await expect(productsLink).toBeVisible();
  await productsLink.click();
  await expect(page).toHaveURL(/#\/products$/);
  await expect(page.locator('[data-qa="products-table"]')).toBeVisible();
});