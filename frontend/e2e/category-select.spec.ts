/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { expect, test } from '@playwright/test';
import { login } from './support/ui';
import type { MockCategory } from './support/api-mock';

/**
 * Древовидный выбор категории: порядок и вложенность как в #/categories,
 * сворачивание/раскрытие, поиск с сохранением предков и выбор родителей.
 */

const WALLETS = [{ id: 1, name: 'Основной', currency: 'RUB', isActive: true }];
const CATEGORIES: MockCategory[] = [
  { id: 1, name: 'Расходы', type: 'expense', parentId: null, isActive: true },
  { id: 11, name: 'Аренда', type: 'expense', parentId: 1, isActive: true },
  { id: 12, name: 'Офис', type: 'expense', parentId: 1, isActive: true },
  { id: 13, name: 'Канцтовары', type: 'expense', parentId: 12, isActive: true },
  { id: 3, name: 'Зарплата', type: 'expense', parentId: null, isActive: true },
  { id: 2, name: 'Продажи', type: 'income', parentId: null, isActive: true },
];

test('дерево категорий: порядок, вложенность, сворачивание, поиск и выбор', async ({ page }) => {
  await login(page, 'admin', { wallets: WALLETS, categories: CATEGORIES });

  await page.goto('/#/transactions');
  await page.locator('[data-qa="transaction-create-expense"]').click();
  const dialog = page.getByRole('dialog');
  const trigger = dialog.locator('[data-qa="transaction-category-select"] [role="combobox"]');
  await trigger.click();

  const listbox = page.locator('[role="listbox"]').filter({ visible: true });
  const options = listbox.locator('[role="option"]');
  const levels = () =>
    options.evaluateAll((nodes) => nodes.map((node) => node.getAttribute('aria-level')));
  await expect(listbox).toBeVisible();

  // Соседи отсортированы по названию (ru), потомки вложены по уровню.
  await expect(options).toHaveText(['Зарплата', 'Расходы', 'Аренда', 'Офис', 'Канцтовары']);
  expect(await levels()).toEqual(['1', '1', '2', '2', '3']);

  // Группа сворачивается и раскрывается, но сама остаётся выбираемой.
  await listbox.getByRole('button', { name: 'Свернуть категорию «Расходы»' }).click();
  await expect(options).toHaveText(['Зарплата', 'Расходы']);
  await expect(options.nth(1)).toHaveAttribute('aria-expanded', 'false');
  await listbox.getByRole('button', { name: 'Развернуть категорию «Расходы»' }).click();
  await expect(options).toHaveText(['Зарплата', 'Расходы', 'Аренда', 'Офис', 'Канцтовары']);

  await options.filter({ hasText: 'Расходы' }).click();
  await expect(listbox).toBeHidden();
  await expect(trigger).toContainText('Расходы');

  // Поиск по потомку сохраняет всех его предков.
  await trigger.click();
  const search = page.getByPlaceholder('Поиск по названию');
  await search.fill('канц');
  await expect(options).toHaveText(['Расходы', 'Офис', 'Канцтовары']);
  expect(await levels()).toEqual(['1', '2', '3']);
  await options.filter({ hasText: 'Канцтовары' }).click();
  await expect(listbox).toBeHidden();
  await expect(trigger).toContainText('Канцтовары');

  // Пустой поиск возвращает всё дерево; при отсутствии совпадений — сообщение.
  await trigger.click();
  await search.fill('несуществующая');
  await expect(options).toHaveCount(0);
  await expect(listbox).toHaveCount(0);
  await expect(page.getByText('Категории не найдены')).toBeVisible();
  await search.fill('');
  await expect(options).toHaveText(['Зарплата', 'Расходы', 'Аренда', 'Офис', 'Канцтовары']);

  // Escape закрывает только список, не саму модалку.
  await page.keyboard.press('Escape');
  await expect(listbox).toBeHidden();
  await expect(dialog).toBeVisible();
});
