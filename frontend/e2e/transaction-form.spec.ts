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
import type { MockCategory } from './support/api-mock';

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

test('категории фильтруются по типу операции', async ({ page }) => {
  const requestLog: string[] = [];
  await login(page, 'admin', { requestLog, wallets: WALLETS, categories: CATEGORIES });

  // расходная форма (кнопка создания расхода фиксирует тип expense)
  await page.goto('/#/transactions');
  await page.locator('[data-qa="transaction-create-expense"]').click();
  await expectGravityOptions(page, 'transaction-category-select', ['Аренда', 'Зарплата'], ['Продажи', 'Проценты'], page.locator('.g-dialog'));
  await page.keyboard.press('Escape');

  // доходная форма — категории перечитываются с типом income
  await page.locator('[data-qa="transaction-create-income"]').click();
  await expectGravityOptions(page, 'transaction-category-select', ['Продажи', 'Проценты'], ['Аренда', 'Зарплата'], page.locator('.g-dialog'));

  expect(requestLog.some((line) => line.startsWith('GET /categories?') && line.includes('type=income'))).toBe(true);
  expect(requestLog.some((line) => line.startsWith('GET /categories?') && line.includes('type=expense'))).toBe(true);
});

test('создание расходной операции через форму', async ({ page }) => {
  await login(page, 'admin', { wallets: WALLETS, categories: CATEGORIES });

  await page.goto('/#/transactions');
  await page.locator('[data-qa="transaction-create-expense"]').click();
  const dialog = page.locator('.g-dialog');

  await selectGravityOption(page, 'transaction-wallet-select', 'Основной · RUB', dialog);
  await selectGravityOption(page, 'transaction-category-select', 'Аренда', dialog);
  await page.locator('[data-qa="transaction-amount-input"] input').fill('1000');
  await page.locator('[data-qa="transaction-submit"]').click();

  // успешное создание закрывает модалку
  await expect(page.locator('[data-qa="transaction-submit"]')).toHaveCount(0);
});