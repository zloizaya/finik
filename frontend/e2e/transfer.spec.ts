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
import { login, selectGravityOption } from './support/ui';

/**
 * Перевод (TZ-5): при разных валютах кошельков курс загружается автоматически
 * и зачисляемая сумма пересчитывается без ручного заполнения.
 */

const WALLETS = [
  { id: 780, name: 'Долларовый счёт', currency: 'USD', isActive: true },
  { id: 382, name: 'Рублёвый счёт', currency: 'RUB', isActive: true },
];

test('автоподстановка курса и суммы в переводе', async ({ page }) => {
  const requestLog: string[] = [];
  await login(page, 'admin', { requestLog, wallets: WALLETS, conversionRate: 8493 });

  await page.goto('/#/transactions');
  await page.locator('[data-qa="transaction-create-transfer"]').click();

  await selectGravityOption(page, 'transfer-from-select', 'Долларовый счёт · USD');
  await selectGravityOption(page, 'transfer-to-select', 'Рублёвый счёт · RUB');

  await expect(page.locator('[data-qa="transfer-cross-currency"]')).toBeVisible();

  await page.locator('[data-qa="transfer-amount-input"] input').fill('1000');

  await expect(page.locator('[data-qa="transfer-rate-input"] input')).toHaveValue('84,93');
  await expect(page.locator('[data-qa="transfer-to-amount-input"] input')).toHaveValue('84930,00');

  // запрошен курс пары USD->RUB
  expect(
    requestLog.some((line) => line.startsWith('GET /currency/rates') && line.includes('from=USD') && line.includes('to=RUB')),
  ).toBe(true);
});