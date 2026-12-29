/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import type { MockProduct, MockStockBalance, MockStockMovement } from './support/api-mock';
import { login, qa } from './support/ui';

const PRODUCTS: MockProduct[] = [
  {
    id: 1,
    name: 'Товар без себестоимости',
    sku: 'SKU-1',
    unit: 'шт',
    isActive: true,
    costPrice: null,
    salePrice: 120000,
  },
  {
    id: 2,
    name: 'Товар с нулевой себестоимостью',
    sku: 'SKU-2',
    unit: 'шт',
    isActive: true,
    costPrice: 0,
    costPriceSet: true,
    salePrice: 50000,
  },
  {
    id: 3,
    name: 'Товар с приходом',
    sku: 'SKU-3',
    unit: 'шт',
    isActive: true,
    costPrice: 50000,
    costPriceSet: true,
    hasMovements: true,
    salePrice: 90000,
  },
  {
    id: 4,
    name: 'Товар с учётной себестоимостью',
    sku: 'SKU-4',
    unit: 'шт',
    isActive: true,
    costPrice: 10000,
    costPriceSet: true,
    salePrice: 30000,
  },
];

const BALANCES: MockStockBalance[] = [
  {
    productId: 1,
    productSku: 'SKU-1',
    productName: 'Товар без себестоимости',
    unit: 'шт',
    warehouseId: 1,
    warehouseName: 'Основной склад',
    quantity: 5,
    costPrice: null,
    costPriceSet: false,
    averageUnitCost: 0,
    totalValue: 0,
    valuationAvailable: false,
    valuationMethod: 'product_cost',
  },
  {
    productId: 2,
    productSku: 'SKU-2',
    productName: 'Товар с нулевой себестоимостью',
    unit: 'шт',
    warehouseId: 1,
    warehouseName: 'Основной склад',
    quantity: 2,
    costPrice: 0,
    costPriceSet: true,
    averageUnitCost: 0,
    totalValue: 0,
    valuationAvailable: true,
    valuationMethod: 'product_cost',
  },
  {
    productId: 3,
    productSku: 'SKU-3',
    productName: 'Товар с приходом',
    unit: 'шт',
    warehouseId: 1,
    warehouseName: 'Основной склад',
    quantity: 2,
    costPrice: 50000,
    costPriceSet: true,
    averageUnitCost: 50000,
    totalValue: 100000,
    valuationAvailable: true,
    valuationMethod: 'moving_average',
  },
  {
    productId: 4,
    productSku: 'SKU-4',
    productName: 'Товар с учётной себестоимостью',
    unit: 'шт',
    warehouseId: 1,
    warehouseName: 'Основной склад',
    quantity: 4,
    costPrice: 10000,
    costPriceSet: true,
    averageUnitCost: 10000,
    totalValue: 40000,
    valuationAvailable: true,
    valuationMethod: 'product_cost',
  },
];

const MOVEMENTS: MockStockMovement[] = [
  {
    id: 1,
    productId: 3,
    productSku: 'SKU-3',
    productName: 'Товар с приходом',
    unit: 'шт',
    warehouseId: 1,
    warehouseName: 'Основной склад',
    type: 'in',
    quantity: 2,
    signedQuantity: 2,
    unitCost: 50000,
    totalCost: 100000,
    date: '2026-03-05',
  },
];

const WAREHOUSES = [{ id: 1, name: 'Основной склад' }];

const STOCK_BALANCES_URL = '/#/stock?tab=balances';
const STOCK_VALUATION_URL = '/#/stock?tab=valuation';

async function openProductEdit(page: import('@playwright/test').Page, productId: number) {
  await page.goto(`/#/products/${productId}`);
  const edit = qa(page, 'product-detail-edit');
  await expect(edit).toBeVisible();
  await edit.click();
  await expect(qa(page, 'product-form-dialog')).toBeVisible();
}

async function saveCost(page: import('@playwright/test').Page, value: string) {
  await qa(page, 'product-cost-price-input').locator('input').fill(value);
  await qa(page, 'product-submit').click();
  await expect(qa(page, 'product-form-dialog')).toBeHidden();
}

function balanceRow(page: import('@playwright/test').Page, sku: string) {
  return qa(page, 'stock-balances-table').locator('tbody tr').filter({ hasText: sku });
}

test('cost from product card appears on stock without receipt and missing-cost CTA works', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', {
    products: PRODUCTS,
    stockBalances: BALANCES,
    stockMovements: MOVEMENTS,
    warehouses: WAREHOUSES,
  });
  await page.goto(STOCK_BALANCES_URL);

  const table = qa(page, 'stock-balances-table');
  await expect(table).toBeVisible();
  for (const header of ['Себестоимость', 'Стоимость остатка']) {
    await expect(table.getByRole('columnheader', { name: new RegExp(`^${header}`) })).toBeVisible();
  }

  const missing = balanceRow(page, 'SKU-1');
  await expect(missing).toContainText('Себестоимость не задана');
  const fill = qa(page, 'stock-balance-fill-cost-1').filter({ visible: true }).first();
  await expect(fill).toHaveAttribute('href', '#/products/1');
  await fill.click();
  await expect(page).toHaveURL(/#\/products\/1/);

  await qa(page, 'product-detail-edit').click();
  await expect(qa(page, 'product-cost-helper')).toContainText('Влияет на стоимость остатков');
  await saveCost(page, '400');

  await page.goto(STOCK_BALANCES_URL);
  const updated = balanceRow(page, 'SKU-1');
  await expect(updated).not.toContainText('Себестоимость не задана');
  await expect(updated).toContainText(/400,00/);
  await expect(updated).toContainText(/2\s*000,00/);

  // Заполнение из карточки не создаёт фиктивное движение «Приход».
  await page.goto('/#/stock?tab=movements');
  await expect(qa(page, 'stock-movements-table')).toBeVisible();
  await expect(qa(page, 'stock-movements-table').locator('tbody tr')).toHaveCount(1);
  await expect(qa(page, 'stock-movements-table')).toContainText('Товар с приходом');
  await expect(qa(page, 'stock-movements-table')).not.toContainText('Товар без себестоимости');
});

test('explicit zero is distinct from empty and negative cost is rejected', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', {
    products: PRODUCTS,
    stockBalances: BALANCES,
    stockMovements: MOVEMENTS,
    warehouses: WAREHOUSES,
  });
  await page.goto(STOCK_BALANCES_URL);

  const zeroRow = balanceRow(page, 'SKU-2');
  await expect(zeroRow).toContainText(/0,00/);
  await expect(qa(page, 'stock-balance-missing-cost-2')).toHaveCount(0);

  const unsetRow = balanceRow(page, 'SKU-1');
  await expect(unsetRow).toContainText('Себестоимость не задана');

  // Негативная себестоимость не сохраняется.
  await openProductEdit(page, 2);
  await qa(page, 'product-cost-price-input').locator('input').fill('-5');
  await qa(page, 'product-submit').click();
  await expect(page.getByText('Себестоимость не может быть отрицательной').filter({ visible: true }).first()).toBeVisible();
  await expect(qa(page, 'product-form-dialog')).toBeVisible();
  await page.keyboard.press('Escape');
  await page.getByRole('button', { name: 'Закрыть без сохранения' }).click();
  await expect(qa(page, 'product-form-dialog')).toBeHidden();

  // Явный 0 сохраняется как 0, а пустое значение — как «не задана».
  await openProductEdit(page, 4);
  await qa(page, 'product-cost-price-input').locator('input').fill('0');
  await qa(page, 'product-submit').click();
  await expect(qa(page, 'product-form-dialog')).toBeHidden();
  await page.goto(STOCK_BALANCES_URL);
  const zeroed = balanceRow(page, 'SKU-4');
  await expect(zeroed).not.toContainText('Себестоимость не задана');
  await expect(zeroed).toContainText(/0,00/);

  await openProductEdit(page, 2);
  await qa(page, 'product-cost-price-input').locator('input').fill('');
  await qa(page, 'product-submit').click();
  await expect(qa(page, 'product-form-dialog')).toBeHidden();
  await page.goto(STOCK_BALANCES_URL);
  await expect(balanceRow(page, 'SKU-2')).toContainText('Себестоимость не задана');
});

test('moving average stays historical until confirmed recalculation and recalculation is idempotent', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', {
    products: PRODUCTS,
    stockBalances: BALANCES,
    stockMovements: MOVEMENTS,
    warehouses: WAREHOUSES,
  });
  await openProductEdit(page, 3);
  await qa(page, 'product-cost-price-input').locator('input').fill('750');
  await expect(qa(page, 'product-cost-change-warning')).toContainText('Исторические приходы с явной ценой');
  await qa(page, 'product-submit').click();
  await expect(qa(page, 'product-form-dialog')).toBeHidden();

  await page.goto(STOCK_BALANCES_URL);
  const row = balanceRow(page, 'SKU-3');
  await expect(row).toContainText(/500,00/);
  await expect(row).toContainText(/1\s*000,00/);

  await qa(page, 'stock-recalculate-button').click();
  const dialog = qa(page, 'stock-recalculate-dialog');
  await expect(dialog).toBeVisible();
  await expect(dialog).toContainText(/1/);
  await expect(dialog).toContainText('Количество, даты, типы и состав движений');
  await dialog.getByRole('button', { name: 'Пересчитать' }).click();
  await expect(page.getByText('Стоимость остатков пересчитана', { exact: false }).filter({ visible: true }).first()).toBeVisible();
  await expect(dialog).toBeHidden();
  await expect(row).toContainText(/750,00/);
  await expect(row).toContainText(/1\s*500,00/);

  await qa(page, 'stock-recalculate-button').click();
  await expect(page.getByText('Пересчёт не требуется', { exact: false }).filter({ visible: true }).first()).toBeVisible();
  await expect(qa(page, 'stock-recalculate-dialog')).toHaveCount(0);
});

test('valuation tab shows missing costs, recalculated history and stays responsive', async ({ page }, testInfo) => {
  await login(page, 'admin', {
    products: PRODUCTS,
    stockBalances: BALANCES,
    stockMovements: MOVEMENTS,
    warehouses: WAREHOUSES,
  });
  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.goto(STOCK_VALUATION_URL);
  await expect(qa(page, 'inventory-valuation-table')).toBeVisible();
  await expect(qa(page, 'stock-valuation-missing-warning')).toContainText('Позиций без себестоимости: 1');
  const valuationRow = qa(page, 'inventory-valuation-table').locator('tbody tr').filter({ hasText: 'SKU-1' });
  await expect(valuationRow).toContainText('Себестоимость не задана');
  await expect(qa(page, 'stock-valuation-fill-cost-1').filter({ visible: true }).first()).toHaveAttribute('href', '#/products/1');
  await assertNoHorizontalOverflow(page, 'valuation-1440');
  await page.screenshot({ path: testInfo.outputPath('stock-valuation-1440.png'), fullPage: true });

  await page.setViewportSize({ width: 375, height: 900 });
  await page.goto(STOCK_BALANCES_URL);
  await expect(page.getByText('Товар без себестоимости').filter({ visible: true }).first()).toBeVisible();
  await expect(page.getByText('Себестоимость не задана').filter({ visible: true }).first()).toBeVisible();
  await assertNoHorizontalOverflow(page, 'balances-375');
  await page.screenshot({ path: testInfo.outputPath('stock-balances-375.png'), fullPage: true });
});

test('stock balances empty and error states', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', { products: PRODUCTS, stockBalances: [] });
  await page.goto(STOCK_BALANCES_URL);
  await expect(page.getByText('Остатков нет')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Новое движение' }).first()).toBeVisible();
});

test('stock balances and valuation error states retry', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', {
    products: PRODUCTS,
    stockBalances: BALANCES,
    stockBalancesError: true,
    inventoryValuationError: true,
  });
  await page.goto(STOCK_BALANCES_URL);
  await expect(page.getByText('Не удалось загрузить остатки', { exact: false })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Повторить' }).first()).toBeVisible();
  await page.goto(STOCK_VALUATION_URL);
  await expect(page.getByRole('button', { name: 'Повторить' }).first()).toBeVisible();
});

test('stock balances responsive viewports have no horizontal overflow', async ({ page }, testInfo) => {
  await login(page, 'admin', {
    products: PRODUCTS,
    stockBalances: BALANCES,
    stockMovements: MOVEMENTS,
    warehouses: WAREHOUSES,
  });
  for (const viewport of [
    { width: 1440, height: 1000 },
    { width: 1280, height: 900 },
    { width: 1024, height: 900 },
    { width: 768, height: 900 },
    { width: 375, height: 900 },
  ]) {
    await page.setViewportSize(viewport);
    await page.goto(STOCK_BALANCES_URL);
    await expect(page.getByText('Товар без себестоимости').filter({ visible: true }).first()).toBeVisible();
    await assertNoHorizontalOverflow(page, `balances-${viewport.width}`);
    await page.screenshot({
      path: testInfo.outputPath(`stock-balances-${viewport.width}.png`),
      fullPage: false,
    });
  }
});

async function assertNoHorizontalOverflow(page: import('@playwright/test').Page, label: string) {
  const result = await page.evaluate(() => {
    const doc = document.documentElement;
    const nodes = Array.from(
      document.querySelectorAll<HTMLElement>(
        '[data-qa="stock-balances-table"], [data-qa="inventory-valuation-table"], [data-qa="stock-balances-cards"]',
      ),
    );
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
