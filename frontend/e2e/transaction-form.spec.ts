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
import { expectGravityOptions, login, selectGravityOption } from './support/ui';
import type { MockCategory, MockProject } from './support/api-mock';

/**
 * Форма операции: список категорий должен перечитываться по типу операции
 * (income -> только доходные категории, expense -> только расходные).
 */

const WALLETS = [{ id: 1, name: 'Основной', currency: 'RUB', isActive: true }];
const CATEGORIES: MockCategory[] = [
  { id: 1, name: 'Продажи', type: 'income', parentId: null, isActive: true },
  { id: 2, name: 'Проценты', type: 'income', parentId: null, isActive: true },
  { id: 10, name: 'Аренда', type: 'expense', parentId: null, isActive: true },
  { id: 11, name: 'Зарплата', type: 'expense', parentId: null, isActive: true },
];
const PROJECTS: MockProject[] = [
  { id: 1, name: 'Альфа проект', code: 'AL-1' },
  { id: 2, name: 'Бета проект', code: 'BE-2' },
];

test('категории фильтруются по типу операции', async ({ page }) => {
  const requestLog: string[] = [];
  await login(page, 'admin', { requestLog, wallets: WALLETS, categories: CATEGORIES });

  // расходная форма (кнопка создания расхода фиксирует тип expense)
  await page.goto('/#/transactions');
  await page.locator('[data-qa="transaction-create-expense"]').click();
  await expectGravityOptions(page, 'transaction-category-select', ['Аренда', 'Зарплата'], ['Продажи', 'Проценты'], page.getByRole('dialog'));
  // Escape внутри Gravity Select закрывает только listbox; форму закрываем явно.
  await page.getByRole('dialog').getByRole('button', { name: 'Отмена' }).click();
  await expect(page.getByRole('dialog')).toHaveCount(0);

  // доходная форма — категории перечитываются с типом income
  await page.locator('[data-qa="transaction-create-income"]').click();
  await expectGravityOptions(page, 'transaction-category-select', ['Продажи', 'Проценты'], ['Аренда', 'Зарплата'], page.getByRole('dialog'));

  // Классификация по типу операции — на клиенте из общего дерева категорий,
  // поэтому запрос справочника не зависит от типа операции.
  expect(requestLog.some((line) => line.startsWith('GET /categories?'))).toBe(true);
  expect(
    requestLog.some((line) => line.startsWith('GET /categories?') && line.includes('type=')),
  ).toBe(false);
});

test('проект ищется на сервере и выбранное значение восстанавливается по id', async ({ page }) => {
  const requestLog: string[] = [];
  await login(page, 'admin', {
    requestLog,
    wallets: WALLETS,
    categories: CATEGORIES,
    projects: PROJECTS,
  });

  await page.goto('/#/transactions');
  await page.locator('[data-qa="transaction-create-expense"]').click();
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('button', { name: 'Показать ещё' }).click();
  const trigger = dialog.locator('[data-qa="transaction-project-select"]');
  await trigger.click();

  const listbox = page.locator('[role="listbox"]');
  await expect(listbox).toBeVisible();
  await expect(listbox.locator('[role="option"]', { hasText: 'Альфа проект' })).toBeVisible();

  // До 2 символов серверный поиск не уходит; после debounce — фильтрует API.
  await page.getByPlaceholder('Поиск по названию или коду').fill('Бета');
  await expect(listbox.locator('[role="option"]', { hasText: 'Бета проект' })).toBeVisible();
  await expect(listbox.locator('[role="option"]', { hasText: 'Альфа проект' })).toHaveCount(0);

  await listbox.locator('[role="option"]', { hasText: 'Бета проект' }).click({ force: true });
  await expect(trigger).toContainText('Бета проект');

  expect(
    requestLog.some((line) => line.startsWith('GET /projects?') && line.includes('search=')),
  ).toBe(true);
  // Название выбранного проекта догружается batch-эндпоинтом по id.
  expect(
    requestLog.some((line) => line.startsWith('GET /projects/names?') && line.includes('ids=2')),
  ).toBe(true);
});

test('создание расходной операции через форму', async ({ page }) => {
  await login(page, 'admin', { wallets: WALLETS, categories: CATEGORIES });

  await page.goto('/#/transactions');
  await page.locator('[data-qa="transaction-create-expense"]').click();
  const dialog = page.getByRole('dialog');

  await selectGravityOption(page, 'transaction-wallet-select', 'Основной · RUB', dialog);
  await selectGravityOption(page, 'transaction-category-select', 'Аренда', dialog);
  await page.locator('[data-qa="transaction-amount-input"] input').fill('1000');
  await page.locator('[data-qa="transaction-submit"]').click();

  // успешное создание закрывает модалку
  await expect(page.locator('[data-qa="transaction-submit"]')).toHaveCount(0);
});