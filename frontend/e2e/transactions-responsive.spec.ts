/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import type { MockTransaction } from './support/api-mock';
import { login, qa, selectGravityOption } from './support/ui';

const LONG_COUNTERPARTY =
  'Общество с ограниченной ответственностью «Очень длинное название контрагента для проверки обрезки и подсказки»';
const LONG_CATEGORY =
  'Очень длинная категория доходов для проверки переноса, обрезки и подсказки';

function makeTransactions(): MockTransaction[] {
  const items: MockTransaction[] = [
    {
      id: 1,
      date: '2026-12-20',
      type: 'income',
      amount: 1234567890,
      walletId: 1,
      walletName: 'Основной кошелёк с длинным названием',
      categoryId: 1,
      categoryName: LONG_CATEGORY,
      description: 'Уникальное описание для поиска',
      counterpartyId: 10,
      counterpartyName: LONG_COUNTERPARTY,
      projectId: 5,
    },
    {
      id: 2,
      date: '2026-12-19',
      type: 'expense',
      amount: 550000,
      walletId: 1,
      walletName: 'Касса',
      categoryId: null,
      categoryName: null,
      description: 'Расход без категории',
      counterpartyId: 11,
      counterpartyName: 'Короткий контрагент',
      departmentId: 3,
      departmentName: 'Продажи',
    },
    {
      id: 3,
      date: '2026-12-18',
      type: 'transfer',
      amount: -700000,
      walletId: 1,
      walletName: 'Основной кошелёк',
      categoryId: null,
      categoryName: null,
      description: 'Перевод между счетами',
      transferGroupId: 77,
    },
  ];

  for (let index = 4; index <= 55; index += 1) {
    const income = index % 2 === 0;
    items.push({
      id: index,
      date: `2026-12-${String(((index % 28) + 1)).padStart(2, '0')}`,
      type: income ? 'income' : 'expense',
      amount: income ? 100000 + index * 1000 : -(50000 + index * 500),
      walletId: 1,
      walletName: index % 3 === 0 ? 'Резервный счёт' : 'Основной кошелёк',
      categoryId: income ? 10 : 20,
      categoryName: income ? 'Продажи' : 'Маркетинг',
      description: `Операция №${index}`,
      counterpartyId: 100 + index,
      counterpartyName: index % 5 === 0 ? LONG_COUNTERPARTY : `Контрагент ${index}`,
    });
  }
  return items;
}

async function assertNoHorizontalOverflow(page: import('@playwright/test').Page, label: string) {
  const result = await page.evaluate(() => {
    const doc = document.documentElement;
    const nodes = Array.from(document.querySelectorAll<HTMLElement>('[data-qa="transactions-table"], [data-qa="transactions-cards"], [data-qa="transactions-filters-card"]'));
    return {
      docOverflow: doc.scrollWidth - doc.clientWidth,
      nodes: nodes.map((node) => ({
        qa: node.getAttribute('data-qa'),
        overflow: node.scrollWidth - node.clientWidth,
      })),
    };
  });
  expect(result.docOverflow, `document horizontal overflow (${label})`).toBeLessThanOrEqual(1);
  for (const node of result.nodes) {
    expect(node.overflow, `${node.qa} horizontal overflow (${label})`).toBeLessThanOrEqual(1);
  }
}

test('Transactions desktop: all columns, long values, toggle, filters, pagination and actions', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', { transactions: makeTransactions() });
  await page.goto('/#/transactions');
  await expect(qa(page, 'transactions-table')).toBeVisible();

  for (const header of ['Дата', 'Тип', 'Сумма', 'Кошелёк', 'Категория', 'Контрагент', 'Действия']) {
    await expect(qa(page, 'transactions-table').getByRole('columnheader', { name: header })).toBeVisible();
  }
  await expect(qa(page, 'transactions-table').getByRole('columnheader', { name: 'Проект' })).toHaveCount(0);
  await expect(qa(page, 'transactions-table').locator(`[title="${LONG_COUNTERPARTY}"]`).first()).toBeVisible();
  await expect(qa(page, 'transactions-table').getByText('Без категории').first()).toBeVisible();
  await expect(qa(page, 'transactions-table').getByText(/12\s*345\s*678/)).toBeVisible();

  const actionButton = qa(page, 'transaction-actions-1');
  await expect(actionButton).toBeVisible();
  const box = await actionButton.boundingBox();
  expect(box).not.toBeNull();
  if (box) {
    expect(box.width).toBeGreaterThanOrEqual(32);
    expect(box.height).toBeGreaterThanOrEqual(32);
  }
  await actionButton.click();
  await expect(page.getByRole('menuitem', { name: 'Изменить' })).toBeVisible();
  await expect(page.getByRole('menuitem', { name: 'Сменить категорию' })).toBeVisible();
  await expect(page.getByRole('menuitem', { name: 'Удалить' })).toBeVisible();
  await page.keyboard.press('Escape');

  await qa(page, 'transaction-toggle-columns').click();
  await expect(qa(page, 'transactions-table').getByRole('columnheader', { name: 'Проект' })).toBeVisible();
  await assertNoHorizontalOverflow(page, 'desktop-1440');

  await qa(page, 'transaction-search').locator('input').fill('Уникальное описание');
  await expect(qa(page, 'transaction-filter-chip-search')).toBeVisible();
  await expect(qa(page, 'transaction-filter-chip-search')).toContainText('Уникальное описание');
  await expect(qa(page, 'transactions-table').locator('tbody tr')).toHaveCount(1);
  await qa(page, 'transaction-reset-filters').click();
  await expect(qa(page, 'transaction-filter-chip-search')).toHaveCount(0);
  await expect(qa(page, 'transactions-table').locator('tbody tr')).toHaveCount(50);

  await page.screenshot({ path: testInfo.outputPath('transactions-1440.png'), fullPage: true });
});

test('Transactions tablet: secondary data moves under counterparty, no horizontal scroll', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1024, height: 900 });
  await login(page, 'admin', { transactions: makeTransactions() });
  await page.goto('/#/transactions');
  await expect(qa(page, 'transactions-table')).toBeVisible();

  for (const header of ['Дата', 'Тип', 'Сумма', 'Контрагент', 'Действия']) {
    await expect(qa(page, 'transactions-table').getByRole('columnheader', { name: header })).toBeVisible();
  }
  await expect(qa(page, 'transactions-table').getByRole('columnheader', { name: 'Кошелёк' })).toHaveCount(0);
  await expect(qa(page, 'transactions-table').getByRole('columnheader', { name: 'Категория' })).toHaveCount(0);
  const longRow = qa(page, 'transactions-table')
    .locator('tbody tr')
    .filter({ hasText: 'Уникальное описание' })
    .first();
  await expect(longRow).toContainText('Основной кошелёк с длинным названием');
  await expect(longRow).toContainText(LONG_CATEGORY);
  await assertNoHorizontalOverflow(page, 'tablet-1024');
  await page.screenshot({ path: testInfo.outputPath('transactions-1024.png'), fullPage: true });
});

test('Transactions mobile: cards, filters, expandable text, actions, columns, pagination and resize state', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 375, height: 900 });
  await login(page, 'admin', { transactions: makeTransactions() });
  await page.goto('/#/transactions');
  await expect(qa(page, 'transactions-cards')).toBeVisible();
  await expect(qa(page, 'transactions-table')).toHaveCount(0);

  const card = qa(page, 'transaction-card-1');
  await expect(card).toBeVisible();
  await expect(card).toContainText('20.12.2026');
  await expect(card).toContainText('Доход');
  await expect(card).toContainText(/12\s*345\s*678/);
  await expect(card).toContainText('Основной кошелёк');
  await expect(card).toContainText('Очень длинная категория');
  await expect(card.locator(`[title="${LONG_COUNTERPARTY}"]`)).toBeVisible();
  await card.getByRole('button', { name: 'Показать полностью' }).click();
  await expect(card.getByRole('button', { name: 'Свернуть' })).toBeVisible();

  const actionButton = qa(page, 'transaction-actions-1');
  const actionBox = await actionButton.boundingBox();
  expect(actionBox).not.toBeNull();
  if (actionBox) {
    expect(actionBox.width).toBeGreaterThanOrEqual(32);
    expect(actionBox.height).toBeGreaterThanOrEqual(32);
  }

  await expect(qa(page, 'transactions-filters-grid')).toBeHidden();
  await qa(page, 'transactions-filters-toggle').click();
  await expect(qa(page, 'transactions-filters-grid')).toBeVisible();
  await selectGravityOption(page, 'transaction-type-select', 'Расход');
  await expect(qa(page, 'transaction-filter-chip-type')).toContainText('Расход');
  await expect(qa(page, 'transactions-active-filters-count')).toContainText('1');
  await qa(page, 'transaction-reset-filters').click();
  await expect(qa(page, 'transaction-filter-chip-type')).toHaveCount(0);

  await qa(page, 'transaction-search').locator('input').fill('Уникальное описание');
  await expect(qa(page, 'transaction-card-1')).toBeVisible();
  await expect(qa(page, 'transaction-filter-chip-search')).toBeVisible();
  await qa(page, 'transaction-reset-filters').click();

  await qa(page, 'transaction-toggle-columns').click();
  await expect(qa(page, 'transaction-card-1')).toContainText('Проект');

  await expect(qa(page, 'transactions-total')).toContainText('Найдено: 55');
  await expect(qa(page, 'transactions-range')).toContainText(/Показано \d+–\d+ из 55/);
  await expect(qa(page, 'transactions-page-current')).toContainText('Стр. 1 из');
  await qa(page, 'transactions-page-next').click();
  await expect(qa(page, 'transactions-page-current')).toContainText('Стр. 2 из');
  await selectGravityOption(page, 'transactions-page-size', '100');
  await expect(qa(page, 'transactions-range')).toContainText('Показано 1–55 из 55');

  await assertNoHorizontalOverflow(page, 'mobile-375');
  await page.screenshot({ path: testInfo.outputPath('transactions-375.png'), fullPage: true });

  await qa(page, 'transaction-search').locator('input').fill('Уникальное описание');
  await expect(qa(page, 'transaction-filter-chip-search')).toBeVisible();
  await page.setViewportSize({ width: 768, height: 900 });
  await expect(qa(page, 'transactions-table')).toBeVisible();
  await expect(qa(page, 'transaction-search').locator('input')).toHaveValue('Уникальное описание');
  await expect(qa(page, 'transaction-filter-chip-search')).toBeVisible();
  await assertNoHorizontalOverflow(page, 'tablet-768-after-resize');
});

test('Transactions filtered empty state resets filters', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', { transactions: makeTransactions() });
  await page.goto('/#/transactions');
  await expect(qa(page, 'transactions-table')).toBeVisible();

  await qa(page, 'transaction-search').locator('input').fill('несуществующий запрос');
  await expect(page.getByText('Ничего не найдено')).toBeVisible();
  await expect(qa(page, 'transactions-empty-reset')).toBeVisible();
  await qa(page, 'transactions-empty-reset').click();
  await expect(qa(page, 'transactions-table')).toBeVisible();
});

test('Transactions error state retries', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', { transactions: makeTransactions(), transactionsError: true });
  await page.goto('/#/transactions');
  await expect(page.getByText('Не удалось загрузить данные')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Повторить' })).toBeVisible();
});
