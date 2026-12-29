/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import type { ApiMockOptions, MockProduct, MockStockBalance } from './support/api-mock';
import { login, qa, selectGravityOption } from './support/ui';

const DETAILED_PRODUCTS: MockProduct[] = [
  {
    id: 1,
    name: 'Товар 01 Болт М8',
    sku: 'SKU-001',
    unit: 'шт',
    isActive: true,
    costPrice: 10000,
    costPriceSet: true,
    salePrice: 20000,
    vatRate: 20,
    vatEnabled: true,
    article: 'ART-001',
    code: 'CODE-001',
    barcodes: ['4600000000001'],
    folderId: 1,
    trackingType: 'GROCERY',
    quantity: 7,
    minStock: 5,
    isWeighted: false,
    isSerialTrackable: false,
    writeOffStock: true,
  },
  {
    id: 2,
    name: 'Товар 02 Болт М10',
    sku: 'SKU-002',
    unit: 'шт',
    isActive: true,
    costPrice: 15000,
    costPriceSet: true,
    salePrice: 25000,
    vatRate: 20,
    vatEnabled: false,
    article: 'ART-002',
    code: 'CODE-002',
    barcodes: ['4600000000002'],
    folderId: 1,
    trackingType: 'NOT_TRACKED',
    quantity: 3,
    minStock: 5,
    isWeighted: false,
    isSerialTrackable: false,
    writeOffStock: true,
  },
  {
    id: 3,
    name: 'Товар 03 Гайка М8',
    sku: 'SKU-003',
    unit: 'кг',
    isActive: false,
    costPrice: 30000,
    costPriceSet: true,
    salePrice: 35000,
    vatRate: 10,
    vatEnabled: true,
    article: 'ART-003',
    code: 'CODE-003',
    barcodes: ['4600000000003'],
    folderId: 2,
    trackingType: 'MEDICAL_DEVICES',
    quantity: 0,
    minStock: 2,
    isWeighted: true,
    isSerialTrackable: true,
    writeOffStock: false,
  },
  {
    id: 4,
    name: 'Товар 04 Шайба',
    sku: 'SKU-004',
    unit: 'шт',
    isActive: true,
    costPrice: 5000,
    costPriceSet: true,
    salePrice: 9000,
    vatRate: null,
    vatEnabled: false,
    article: 'ART-SUP-04',
    code: 'CODE-004',
    barcodes: ['4600000000004', '4600000000044'],
    folderId: 2,
    trackingType: 'CHEMISTRY',
    quantity: 12,
    minStock: 10,
    isWeighted: false,
    isSerialTrackable: false,
    writeOffStock: true,
  },
  {
    id: 5,
    name: 'Товар 05 Кабель',
    sku: 'SKU-005',
    unit: 'м',
    isActive: true,
    costPrice: null,
    costPriceSet: false,
    salePrice: 12000,
    vatRate: 20,
    vatEnabled: true,
    article: 'ART-005',
    code: 'CODE-005',
    barcodes: ['4600000000005'],
    folderId: 1,
    trackingType: 'AUTO_FLUIDS',
    quantity: 4,
    minStock: 4,
    isWeighted: true,
    isSerialTrackable: true,
    writeOffStock: true,
  },
  {
    id: 6,
    name: 'Товар 06 Провод',
    sku: 'SKU-006',
    unit: 'м',
    isActive: true,
    costPrice: 8000,
    costPriceSet: true,
    salePrice: 15000,
    vatRate: 5,
    vatEnabled: true,
    article: 'ART-006',
    code: 'CODE-006',
    barcodes: ['4600000000006'],
    folderId: 2,
    trackingType: 'NOT_TRACKED',
    quantity: 2,
    minStock: 3,
    isWeighted: false,
    isSerialTrackable: false,
    writeOffStock: false,
  },
  {
    id: 7,
    name: 'Товар 07 Лампа',
    sku: 'SKU-007',
    unit: 'шт',
    isActive: true,
    costPrice: 12000,
    costPriceSet: true,
    salePrice: 18000,
    vatRate: 7,
    vatEnabled: true,
    article: 'ART-007',
    code: 'CODE-007',
    barcodes: ['4600000000007'],
    folderId: 1,
    trackingType: 'PET_FOOD',
    quantity: 8,
    minStock: 6,
    isWeighted: false,
    isSerialTrackable: false,
    writeOffStock: true,
  },
  {
    id: 8,
    name: 'Товар 08 Розетка',
    sku: 'SKU-008',
    unit: 'шт',
    isActive: true,
    costPrice: 7000,
    costPriceSet: true,
    salePrice: 11000,
    vatRate: 22,
    vatEnabled: true,
    article: 'ART-008',
    code: 'CODE-008',
    barcodes: ['4600000000008'],
    folderId: 2,
    trackingType: 'FOOD_SUPPLEMENT',
    quantity: 15,
    minStock: 5,
    isWeighted: false,
    isSerialTrackable: false,
    writeOffStock: true,
  },
  {
    id: 9,
    name: 'Товар 09 Выключатель',
    sku: 'SKU-009',
    unit: 'шт',
    isActive: true,
    costPrice: 9000,
    costPriceSet: true,
    salePrice: 13000,
    vatRate: 20,
    vatEnabled: true,
    article: 'ART-009',
    code: 'CODE-009',
    barcodes: ['4600000000009'],
    folderId: 1,
    trackingType: 'NOT_TRACKED',
    quantity: 1,
    minStock: 2,
    isWeighted: false,
    isSerialTrackable: false,
    writeOffStock: true,
  },
  {
    id: 10,
    name: 'Товар 10 Архивный',
    sku: 'SKU-010',
    unit: 'шт',
    isActive: false,
    costPrice: 11000,
    costPriceSet: true,
    salePrice: 14000,
    vatRate: null,
    vatEnabled: false,
    article: 'ART-010',
    code: 'CODE-010',
    barcodes: ['4600000000010'],
    folderId: 2,
    trackingType: 'NOT_TRACKED',
    quantity: 6,
    minStock: 5,
    isWeighted: false,
    isSerialTrackable: false,
    writeOffStock: false,
  },
  {
    id: 11,
    name: 'Товар 11 Весовой',
    sku: 'SKU-011',
    unit: 'кг',
    isActive: true,
    costPrice: 22000,
    costPriceSet: true,
    salePrice: 28000,
    vatRate: 10,
    vatEnabled: true,
    article: 'ART-011',
    code: 'CODE-011',
    barcodes: ['4600000000011'],
    folderId: 1,
    trackingType: 'GROCERY',
    quantity: 9,
    minStock: 10,
    isWeighted: true,
    isSerialTrackable: false,
    writeOffStock: true,
  },
  {
    id: 12,
    name: 'Товар 12 Серийный',
    sku: 'SKU-012',
    unit: 'шт',
    isActive: true,
    costPrice: 40000,
    costPriceSet: true,
    salePrice: 55000,
    vatRate: 20,
    vatEnabled: true,
    article: 'ART-012',
    code: 'CODE-012',
    barcodes: ['4600000000012'],
    folderId: 2,
    trackingType: 'MEDICAL_DEVICES',
    quantity: 5,
    minStock: 2,
    isWeighted: false,
    isSerialTrackable: true,
    writeOffStock: true,
  },
];

const EXTRA_PRODUCTS: MockProduct[] = Array.from({ length: 12 }, (_, index) => {
  const id = index + 13;
  return {
    id,
    name: `Товар ${String(id).padStart(2, '0')} Заглушка`,
    sku: `SKU-${String(id).padStart(3, '0')}`,
    unit: 'шт',
    isActive: true,
    costPrice: 1000 + id * 100,
    costPriceSet: true,
    salePrice: 1000 + id * 100,
    vatRate: 20,
    vatEnabled: true,
    article: null,
    code: null,
    barcodes: [],
    folderId: id % 2 === 0 ? 2 : 1,
    trackingType: 'NOT_TRACKED',
    quantity: id % 3,
    minStock: null,
    isWeighted: false,
    isSerialTrackable: false,
    writeOffStock: true,
  };
});

const ALL_PRODUCTS = [...DETAILED_PRODUCTS, ...EXTRA_PRODUCTS];

const WAREHOUSES = [
  { id: 1, name: 'Основной склад' },
  { id: 2, name: 'Второй склад' },
];

const PRODUCT_FOLDERS = [
  { id: 1, name: 'Крепёж' },
  { id: 2, name: 'Электрика' },
];

const MAIN_WAREHOUSE_IDS = new Set([1, 2, 5, 7, 9, 11]);

function buildBalances(products: MockProduct[]): MockStockBalance[] {
  return products.map((product) => {
    const warehouseId =
      product.id <= 12
        ? MAIN_WAREHOUSE_IDS.has(product.id)
          ? 1
          : 2
        : product.id % 2 === 0
          ? 2
          : 1;
    const warehouse = WAREHOUSES.find((item) => item.id === warehouseId) as {
      id: number;
      name: string;
    };
    const quantity = product.quantity ?? 0;
    const costPriceSet = product.costPriceSet === true;
    return {
      productId: product.id,
      productSku: product.sku,
      productName: product.name,
      unit: product.unit,
      warehouseId,
      warehouseName: warehouse.name,
      quantity,
      reserve: 0,
      available: quantity,
      minStock: product.minStock ?? null,
      costPrice: costPriceSet ? (product.costPrice ?? 0) : 0,
      costPriceSet,
      averageUnitCost: costPriceSet ? (product.costPrice ?? 0) : 0,
      totalValue: costPriceSet ? quantity * (product.costPrice ?? 0) : 0,
      valuationAvailable: costPriceSet,
      valuationMethod: 'product_cost',
    };
  });
}

function baseOptions(): ApiMockOptions {
  return {
    products: ALL_PRODUCTS,
    productFolders: PRODUCT_FOLDERS,
    warehouses: WAREHOUSES,
    stockBalances: buildBalances(ALL_PRODUCTS),
  };
}

async function hashParam(
  page: import('@playwright/test').Page,
  key: string,
): Promise<string | null> {
  return page.evaluate((name) => {
    const query = window.location.hash.split('?')[1] ?? '';
    return new URLSearchParams(query).get(name);
  }, key);
}

async function openAdvancedFilters(page: import('@playwright/test').Page) {
  const panel = qa(page, 'products-advanced-filters');
  if (!(await panel.isVisible().catch(() => false))) {
    await qa(page, 'products-advanced-filters-toggle').click();
  }
  await expect(panel).toBeVisible();
  return panel;
}

async function assertNoHorizontalOverflow(
  page: import('@playwright/test').Page,
  label: string,
) {
  const result = await page.evaluate(() => {
    const doc = document.documentElement;
    const nodes = Array.from(
      document.querySelectorAll<HTMLElement>(
        '[data-qa="products-table"], [data-qa="products-active-filters"], [data-qa="products-advanced-filters"], [data-qa="product-search"]',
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

test('search debounce, multi-token query with highlight, status filter, clear and URL sync', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', baseOptions());
  await page.goto('/#/products');

  const table = qa(page, 'products-table');
  await expect(table).toBeVisible();
  await expect(page.getByText('Найдено: 24')).toBeVisible();
  await expect(table.locator('tbody tr')).toHaveCount(20);

  const search = qa(page, 'product-search').locator('input');
  await search.fill('SKU-001 активен');
  // Поиск применяется с задержкой (debounce 300 мс), а не на каждый символ.
  expect(await page.evaluate(() => window.location.hash)).not.toContain('q=');
  await expect.poll(() => hashParam(page, 'q')).toBe('SKU-001 активен');
  await expect(table).toContainText('Товар 01 Болт М8');
  await expect(table.locator('tbody tr')).toHaveCount(1);
  await expect(table.locator('mark').filter({ hasText: 'SKU-001' }).first()).toBeVisible();
  await expect(qa(page, 'products-chip-q')).toContainText('Поиск: SKU-001 активен');
  await expect(qa(page, 'products-active-count')).toContainText('Активно: 1');

  // Очистка поиска возвращает полный список.
  await search.fill('');
  await expect.poll(() => hashParam(page, 'q')).toBeNull();
  await expect(table.locator('tbody tr')).toHaveCount(20);
  await expect(page.getByText('Найдено: 24')).toBeVisible();
  await expect(qa(page, 'products-active-count')).toContainText('Активно: 0');

  // Фильтр по статусу из тулбара.
  await selectGravityOption(page, 'product-status-filter', 'Архивные');
  await expect.poll(() => hashParam(page, 'status')).toBe('archived');
  await expect(table.locator('tbody tr')).toHaveCount(2);
  await expect(table).toContainText('Товар 03 Гайка М8');
  await expect(table).toContainText('Товар 10 Архивный');
  await expect(qa(page, 'products-chip-status')).toContainText('Статус: Архивные');
  await qa(page, 'products-reset-all').click();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/products');
  await expect(qa(page, 'products-active-count')).toContainText('Активно: 0');
});

test('advanced filters apply chips, sync URL, restore after reload and reset', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', baseOptions());
  await page.goto('/#/products');
  const table = qa(page, 'products-table');
  await expect(table).toBeVisible();

  const panel = await openAdvancedFilters(page);
  await panel.locator('[data-qa="products-filter-sku"] input').fill('SKU-001');
  await panel.locator('[data-qa="products-filter-article"] input').fill('ART-001');
  await panel.locator('[data-qa="products-filter-code"] input').fill('CODE-001');
  await panel.locator('[data-qa="products-filter-barcode"] input').fill('4600000000001');
  await selectGravityOption(page, 'products-filter-warehouse', 'Основной склад', panel);
  await selectGravityOption(page, 'products-filter-in-stock', 'В наличии', panel);
  await selectGravityOption(page, 'products-filter-min-stock-state', 'Выше минимального', panel);
  await panel.locator('[data-qa="products-filter-quantity-from"] input').fill('5');
  await panel.locator('[data-qa="products-filter-quantity-to"] input').fill('10');
  await panel.locator('[data-qa="products-filter-cost-from"] input').fill('100');
  await panel.locator('[data-qa="products-filter-cost-to"] input').fill('200');
  await panel.locator('[data-qa="products-filter-sale-from"] input').fill('150');
  await panel.locator('[data-qa="products-filter-sale-to"] input').fill('250');
  await selectGravityOption(page, 'products-filter-vat-enabled', 'С НДС', panel);
  await panel.locator('[data-qa="products-filter-vat-rate"] input').fill('20');
  await selectGravityOption(page, 'products-filter-unit', 'шт', panel);
  await selectGravityOption(page, 'products-filter-tracking-type', 'Бакалея', panel);
  await selectGravityOption(page, 'products-filter-folder', 'Крепёж', panel);
  await panel.locator('[data-qa="products-filter-write-off-stock"]').getByRole('checkbox').check({ force: true });
  await qa(page, 'products-filters-apply').click();
  await expect(panel).toBeHidden();

  await expect.poll(() => hashParam(page, 'sku')).toBe('SKU-001');
  await expect.poll(() => hashParam(page, 'article')).toBe('ART-001');
  await expect.poll(() => hashParam(page, 'code')).toBe('CODE-001');
  await expect.poll(() => hashParam(page, 'barcode')).toBe('4600000000001');
  await expect.poll(() => hashParam(page, 'warehouseId')).toBe('1');
  await expect.poll(() => hashParam(page, 'inStock')).toBe('true');
  await expect.poll(() => hashParam(page, 'quantityFrom')).toBe('5');
  await expect.poll(() => hashParam(page, 'quantityTo')).toBe('10');
  await expect.poll(() => hashParam(page, 'minStockState')).toBe('above');
  await expect.poll(() => hashParam(page, 'costFrom')).toBe('10000');
  await expect.poll(() => hashParam(page, 'costTo')).toBe('20000');
  await expect.poll(() => hashParam(page, 'saleFrom')).toBe('15000');
  await expect.poll(() => hashParam(page, 'saleTo')).toBe('25000');
  await expect.poll(() => hashParam(page, 'vatEnabled')).toBe('true');
  await expect.poll(() => hashParam(page, 'vatRate')).toBe('20');
  await expect.poll(() => hashParam(page, 'unit')).toBe('шт');
  await expect.poll(() => hashParam(page, 'trackingType')).toBe('GROCERY');
  await expect.poll(() => hashParam(page, 'folderId')).toBe('1');
  await expect.poll(() => hashParam(page, 'writeOffStock')).toBe('true');

  await expect(qa(page, 'products-active-count')).toContainText('Активно: 16');
  await expect(page.locator('[data-qa^="products-chip-"]')).toHaveCount(16);
  await expect(qa(page, 'products-chip-warehouseId')).toContainText('Склад: Основной склад');
  await expect(qa(page, 'products-chip-inStock')).toContainText('Наличие: В наличии');
  await expect(qa(page, 'products-chip-quantity')).toContainText(/Количество:.*5.*10/);
  await expect(qa(page, 'products-chip-cost')).toContainText(/Себестоимость:.*100,00.*200,00/);
  await expect(qa(page, 'products-chip-trackingType')).toContainText('Маркировка: Бакалея');
  await expect(qa(page, 'products-chip-folderId')).toContainText('Папка: Крепёж');
  await expect(table.locator('tbody tr')).toHaveCount(1);
  await expect(table).toContainText('Товар 01 Болт М8');

  // URL восстанавливает фильтры после перезагрузки.
  await page.reload();
  await expect(qa(page, 'products-table')).toContainText('Товар 01 Болт М8');
  await expect(qa(page, 'products-active-count')).toContainText('Активно: 16');
  await expect(page.locator('[data-qa^="products-chip-"]')).toHaveCount(16);
  await expect(qa(page, 'products-chip-warehouseId')).toContainText('Склад: Основной склад');

  // Сброс всех фильтров возвращает дефолтный URL и полный список.
  await qa(page, 'products-reset-all').click();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/products');
  await expect(qa(page, 'products-active-count')).toContainText('Активно: 0');
  await expect(page.locator('[data-qa^="products-chip-"]')).toHaveCount(0);
  await expect(page.getByText('Найдено: 24')).toBeVisible();
  await expect(qa(page, 'products-table')).toContainText('Товар 01 Болт М8');
});

test('advanced filters validate ranges and VAT rate, then reset from the panel', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', baseOptions());
  await page.goto('/#/products');
  await expect(qa(page, 'products-table')).toBeVisible();

  const panel = await openAdvancedFilters(page);
  const apply = qa(page, 'products-filters-apply');

  await panel.locator('[data-qa="products-filter-quantity-from"] input').fill('10');
  await panel.locator('[data-qa="products-filter-quantity-to"] input').fill('5');
  await apply.click();
  await expect(panel).toBeVisible();
  await expect(panel.getByText('Значение «от» не может быть больше «до»')).toBeVisible();
  expect(await hashParam(page, 'quantityFrom')).toBeNull();

  await panel.locator('[data-qa="products-filter-quantity-from"] input').fill('2');
  await panel.locator('[data-qa="products-filter-quantity-to"] input').fill('5');
  await panel.locator('[data-qa="products-filter-cost-from"] input').fill('abc');
  await apply.click();
  await expect(
    panel.getByText('Введите сумму в рублях, например 1500 или 1500,50'),
  ).toBeVisible();

  await panel.locator('[data-qa="products-filter-cost-from"] input').fill('100');
  await panel.locator('[data-qa="products-filter-cost-to"] input').fill('50');
  await apply.click();
  await expect(panel.getByText('Сумма «от» не может быть больше суммы «до»')).toBeVisible();

  await panel.locator('[data-qa="products-filter-cost-to"] input').fill('200');
  await panel.locator('[data-qa="products-filter-vat-rate"] input').fill('101');
  await apply.click();
  await expect(panel.getByText('Введите ставку НДС целым числом от 0 до 100')).toBeVisible();

  await panel.locator('[data-qa="products-filter-vat-rate"] input').fill('20');
  await apply.click();
  await expect(panel).toBeHidden();
  await expect.poll(() => hashParam(page, 'quantityFrom')).toBe('2');
  await expect.poll(() => hashParam(page, 'quantityTo')).toBe('5');
  await expect.poll(() => hashParam(page, 'costFrom')).toBe('10000');
  await expect.poll(() => hashParam(page, 'costTo')).toBe('20000');
  await expect.poll(() => hashParam(page, 'vatRate')).toBe('20');
  await expect(page.locator('[data-qa^="products-chip-"]')).toHaveCount(3);
  await expect(qa(page, 'products-chip-quantity')).toBeVisible();
  await expect(qa(page, 'products-chip-cost')).toBeVisible();
  await expect(qa(page, 'products-chip-vatRate')).toContainText('Ставка НДС: 20%');
  await expect(qa(page, 'products-table')).toContainText('Товар 02 Болт М10');

  const reopened = await openAdvancedFilters(page);
  await qa(page, 'products-filters-reset').click();
  await expect(reopened).toBeHidden();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/products');
  await expect(qa(page, 'products-active-count')).toContainText('Активно: 0');
});

test('flag filters and min stock state restore from URL and build chips', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', baseOptions());
  await page.goto('/#/products?isWeighted=true&minStockState=below');

  const table = qa(page, 'products-table');
  await expect(table).toBeVisible();
  await expect(table.locator('tbody tr')).toHaveCount(2);
  await expect(table).toContainText('Товар 03 Гайка М8');
  await expect(table).toContainText('Товар 11 Весовой');
  await expect(qa(page, 'products-chip-isWeighted')).toContainText('Весовой товар');
  await expect(qa(page, 'products-chip-minStockState')).toContainText(
    'Остаток: Ниже минимального',
  );
  await expect(qa(page, 'products-active-count')).toContainText('Активно: 2');

  await page.goto(
    '/#/products?q=архив&isWeighted=true&isSerialTrackable=true&writeOffStock=false',
  );
  await expect(table.locator('tbody tr')).toHaveCount(1);
  await expect(table).toContainText('Товар 03 Гайка М8');
  await expect(qa(page, 'products-chip-q')).toContainText('Поиск: архив');
  await expect(qa(page, 'products-chip-isWeighted')).toBeVisible();
  await expect(qa(page, 'products-chip-isSerialTrackable')).toContainText(
    'Сериализуемый учёт',
  );
  await expect(qa(page, 'products-chip-writeOffStock')).toContainText(
    'Не списывать со склада',
  );
  await expect(qa(page, 'products-active-count')).toContainText('Активно: 4');
});

test('server sorting headers update URL and order, pagination remembers page', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', baseOptions());
  await page.goto('/#/products');

  const table = qa(page, 'products-table');
  await expect(table).toBeVisible();
  await expect(page.getByText('Найдено: 24')).toBeVisible();
  await expect(qa(page, 'pagination-button-next')).toBeEnabled();
  await qa(page, 'pagination-button-next').click();
  await expect.poll(() => hashParam(page, 'page')).toBe('2');
  await expect(table.locator('tbody tr')).toHaveCount(4);
  await expect(table).toContainText('Товар 21 Заглушка');
  await expect(qa(page, 'pagination-button-next')).toBeDisabled();
  await qa(page, 'pagination-button-previous').click();
  await expect.poll(() => hashParam(page, 'page')).toBeNull();
  await expect(table.locator('tbody tr')).toHaveCount(20);

  const priceSort = table.getByRole('button', { name: /^Цена:/ });
  await priceSort.click();
  await expect.poll(() => hashParam(page, 'sort')).toBe('salePrice');
  await expect.poll(() => hashParam(page, 'order')).toBe('desc');
  await expect(table.locator('tbody tr').first()).toContainText('SKU-012');

  const quantitySort = table.getByRole('button', { name: /^Количество:/ });
  await quantitySort.click();
  await expect.poll(() => hashParam(page, 'sort')).toBe('quantity');
  await expect.poll(() => hashParam(page, 'order')).toBe('desc');
  await expect(table.locator('tbody tr').first()).toContainText('SKU-008');

  // Поля с дефолтным порядком asc переключаются по клику и синхронизируют URL.
  const nameSort = table.getByRole('button', { name: /^Наименование:/ });
  await nameSort.click();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/products');
  await expect(table.locator('tbody tr').first()).toContainText('Товар 01 Болт М8');
  await nameSort.click();
  await expect.poll(() => hashParam(page, 'order')).toBe('desc');
  await expect(table.locator('tbody tr').first()).toContainText('Товар 24 Заглушка');
  await nameSort.click();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/products');

  // Серверная сортировка по возрастанию из URL.
  await page.goto('/#/products?sort=quantity&order=asc');
  await expect(qa(page, 'products-table').locator('tbody tr').first()).toContainText('SKU-003');
});

test('empty catalog shows onboarding state', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', { products: [] });
  await page.goto('/#/products');
  await expect(page.getByText('Товаров пока нет')).toBeVisible();
  await expect(qa(page, 'product-create-button')).toBeVisible();
  await expect(qa(page, 'products-table')).toHaveCount(0);
});

test('filtered empty state has reset action', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', baseOptions());
  await page.goto('/#/products?q=такого-товара-нет');
  await expect(page.getByText('Ничего не найдено')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Сбросить фильтры' })).toBeVisible();
  await expect(qa(page, 'products-active-count')).toContainText('Активно: 1');
  await page.getByRole('button', { name: 'Сбросить фильтры' }).click();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/products');
  await expect(qa(page, 'products-table')).toBeVisible();
  await expect(page.getByText('Найдено: 24')).toBeVisible();
});

test('products load error shows retry and recovers', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  const options = baseOptions();
  options.productsError = true;
  await login(page, 'admin', options);
  await page.goto('/#/products');
  await expect(page.getByText(/Не удалось загрузить товары/)).toBeVisible();
  const retry = page.getByRole('button', { name: 'Повторить' }).first();
  await expect(retry).toBeVisible();
  options.productsError = false;
  await retry.click();
  await expect(qa(page, 'products-table')).toBeVisible();
  await expect(qa(page, 'products-table')).toContainText('Товар 01 Болт М8');
});

test('products page stays responsive without horizontal overflow', async ({ page }, testInfo) => {
  await login(page, 'admin', baseOptions());
  for (const viewport of [
    { width: 1440, height: 1000 },
    { width: 1280, height: 900 },
    { width: 1024, height: 900 },
    { width: 768, height: 900 },
    { width: 375, height: 900 },
  ]) {
    await page.setViewportSize(viewport);
    await page.goto('/#/products');
    await expect(page.getByText('Найдено: 24')).toBeVisible();
    await assertNoHorizontalOverflow(page, `products-${viewport.width}`);
    if (viewport.width === 375) {
      await qa(page, 'products-advanced-filters-toggle').click();
      await expect(qa(page, 'products-advanced-filters')).toBeVisible();
      await assertNoHorizontalOverflow(page, 'products-375-filters');
    }
    await page.screenshot({
      path: testInfo.outputPath(`products-filters-${viewport.width}.png`),
      fullPage: false,
    });
  }
});
