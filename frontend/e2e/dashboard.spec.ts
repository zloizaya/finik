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
import type { MockTransaction } from './support/api-mock';
import { login } from './support/ui';

/**
 * Дашборд: переключатель периода реально меняет диапазон отчёта, а клик по
 * строке последних операций открывает карточку с возвратом на дашборд.
 */

const TRANSACTION: MockTransaction = {
  id: 927,
  date: '2026-11-05',
  type: 'income',
  amount: 12_500_000,
  walletId: 1,
  walletName: 'Основной',
  categoryId: 10,
  categoryName: 'Продажи',
  description: 'Оплата по счёту № 42',
  counterpartyId: 7,
  counterpartyName: 'ООО Ромашка',
  categoryType: 'income',
};

function toIsoDate(date: Date): string {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function currentQuarterRange(): { from: string; to: string } {
  const now = new Date();
  const start = new Date(now.getFullYear(), now.getMonth() - (now.getMonth() % 3), 1);
  const end = new Date(start.getFullYear(), start.getMonth() + 3, 0);
  return { from: toIsoDate(start), to: toIsoDate(end) };
}

test('переключатель периода запрашивает отчёт за текущий квартал', async ({ page }) => {
  const requestLog: string[] = [];
  await login(page, 'admin', { requestLog });

  const period = page.locator('[data-qa="dashboard-profit-period"]');
  await expect(period).toBeVisible();

  const range = currentQuarterRange();
  await period.locator('input[value="quarter"]').check({ force: true });

  await expect(page.getByText('Сводка за квартал', { exact: true })).toBeVisible();
  await expect
    .poll(() =>
      requestLog.some(
        (entry) =>
          entry.includes('/reports/income-statement?') &&
          entry.includes(`from=${range.from}`) &&
          entry.includes(`to=${range.to}`),
      ),
    )
    .toBe(true);
});

test('клик по последней операции открывает карточку и возвращает на дашборд', async ({ page }) => {
  const requestLog: string[] = [];
  await login(page, 'admin', { requestLog, transactions: [TRANSACTION] });

  const table = page.locator('[data-qa="dashboard-recent-transactions-table"]');
  await expect(table).toBeVisible();
  await expect(table.locator('tbody tr').first()).toContainText('Продажи');

  await table.locator('tbody tr').first().locator('td').first().click();

  await expect(page).toHaveURL(/#\/transactions\/927$/);
  await expect(page.locator('[data-qa="transaction-detail"]')).toBeVisible();
  await expect(page.getByText('Операция #927', { exact: true })).toBeVisible();
  await expect(page.locator('[data-qa="transaction-detail-type"]')).toHaveText('Доход');
  await expect(page.getByText('Оплата по счёту № 42', { exact: true })).toBeVisible();
  expect(requestLog).toContain('GET /transactions/927');

  await page.locator('[data-qa="transaction-detail-back"]').click();

  await expect(page).toHaveURL(/#\/$/);
  await expect(page.locator('[data-qa="dashboard-recent-transactions-table"]')).toBeVisible();
});
