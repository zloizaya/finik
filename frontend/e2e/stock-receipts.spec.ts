/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { readFileSync } from 'node:fs';
import { Buffer } from 'node:buffer';
import { expect, test } from '@playwright/test';
import type { Locator } from '@playwright/test';
import type {
  ApiMockOptions,
  MockAttachment,
  MockProduct,
  MockStockReceipt,
} from './support/api-mock';
import { login, qa, selectGravityOption } from './support/ui';

const PRODUCTS: MockProduct[] = [
  {
    id: 1,
    name: 'Товар А',
    sku: 'SKU-001',
    unit: 'шт',
    isActive: true,
    costPrice: 10000,
    costPriceSet: true,
    salePrice: 15000,
    vatRate: 20,
    vatEnabled: true,
    quantity: 0,
  },
  {
    id: 2,
    name: 'Товар Б',
    sku: 'SKU-002',
    unit: 'кг',
    isActive: true,
    costPrice: 5000,
    costPriceSet: true,
    salePrice: 7000,
    vatRate: null,
    vatEnabled: false,
    quantity: 0,
  },
  {
    id: 3,
    name: 'Товар В',
    sku: 'SKU-0001',
    unit: 'шт',
    isActive: true,
    costPrice: 1000,
    costPriceSet: true,
    salePrice: 2000,
    vatRate: null,
    vatEnabled: false,
    quantity: 0,
  },
];

const WAREHOUSES = [
  { id: 1, name: 'Основной склад' },
  { id: 2, name: 'Второй склад' },
];

const COUNTERPARTIES = [
  { id: 1, name: 'ООО Поставщик', inn: '7701234567', isSupplier: true },
  { id: 2, name: 'ИП Иванов', inn: '770123456789', isSupplier: true },
];

const LIST_RECEIPTS: MockStockReceipt[] = [
  {
    id: 1,
    number: 'ПР-2026-0001',
    date: '2026-12-20',
    warehouseId: 1,
    warehouseName: 'Основной склад',
    counterpartyId: 1,
    counterpartyName: 'ООО Поставщик',
    comment: 'Черновик поставки',
    status: 'draft',
    items: [
      {
        productId: 1,
        sku: 'SKU-001',
        name: 'Товар А',
        unit: 'шт',
        quantity: 2,
        unitCost: 10000,
        vatRate: 20,
      },
    ],
  },
  {
    id: 2,
    number: 'ПР-2026-0002',
    date: '2026-12-25',
    warehouseId: 2,
    warehouseName: 'Второй склад',
    counterpartyId: 2,
    counterpartyName: 'ИП Иванов',
    comment: 'Проведённая поставка',
    status: 'posted',
    postedAt: '2026-12-25T12:00:00+00:00',
    items: [
      {
        productId: 2,
        sku: 'SKU-002',
        name: 'Товар Б',
        unit: 'кг',
        quantity: 3,
        unitCost: 5000,
        vatRate: null,
      },
    ],
  },
];

const POSTED_RECEIPT: MockStockReceipt = {
  id: 5,
  number: 'ПР-2026-0005',
  date: '2026-12-10',
  warehouseId: 1,
  warehouseName: 'Основной склад',
  counterpartyId: 1,
  counterpartyName: 'ООО Поставщик',
  comment: 'Проведённая приёмка',
  status: 'posted',
  postedAt: '2026-12-10T12:00:00+00:00',
  items: [
    {
      productId: 1,
      sku: 'SKU-001',
      name: 'Товар А',
      unit: 'шт',
      quantity: 2,
      unitCost: 15000,
      vatRate: 20,
    },
  ],
};

const SEED_ATTACHMENT: MockAttachment = {
  id: 1,
  entityType: 'stock-receipt',
  entityId: '5',
  fileName: 'receipt.pdf',
  mimeType: 'application/pdf',
  meta: { documentType: 'receipt' },
};

function baseOptions(): ApiMockOptions {
  return {
    products: PRODUCTS,
    warehouses: WAREHOUSES,
    counterparties: COUNTERPARTIES,
    stockReceipts: [],
    stockBalances: [],
    stockMovements: [],
    attachments: [],
  };
}

async function dismissToasts(page: import('@playwright/test').Page): Promise<void> {
  const closeButtons = page.getByRole('button', { name: 'Закрыть' });
  for (let attempt = 0; attempt < 3; attempt += 1) {
    if ((await closeButtons.count()) === 0) return;
    await closeButtons.first().click({ force: true }).catch(() => undefined);
    await closeButtons
      .first()
      .waitFor({ state: 'hidden', timeout: 1500 })
      .catch(() => undefined);
  }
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

async function assertNoHorizontalOverflow(
  page: import('@playwright/test').Page,
  selectors: string,
  label: string,
) {
  const result = await page.evaluate((selectorList) => {
    const doc = document.documentElement;
    const nodes = Array.from(document.querySelectorAll<HTMLElement>(selectorList));
    return {
      docOverflow: doc.scrollWidth - doc.clientWidth,
      nodes: nodes.map((node) => ({
        qa: node.getAttribute('data-qa'),
        overflow: node.scrollWidth - node.clientWidth,
      })),
    };
  }, selectors);
  expect(result.docOverflow, `document horizontal overflow (${label})`).toBeLessThanOrEqual(1);
  for (const node of result.nodes) {
    expect(node.overflow, `${node.qa} horizontal overflow (${label})`).toBeLessThanOrEqual(1);
  }
}

interface LayoutBox {
  x: number;
  y: number;
  width: number;
  height: number;
}

async function layoutBox(locator: Locator, label: string): Promise<LayoutBox> {
  const box = await locator.boundingBox();
  if (!box) throw new Error(`Не удалось получить bounding box для ${label}`);
  return box;
}

/** Ближайшая карточка Gravity UI (корень Card имеет класс g-card). */
function closestCard(locator: Locator): Locator {
  return locator.locator(
    'xpath=ancestor::*[contains(concat(" ", normalize-space(@class), " "), " g-card ")][1]',
  );
}

/** Обёртка поля формы (CSS-модуль поля имеет класс вида <hash>_field). */
function closestField(locator: Locator): Locator {
  return locator.locator('xpath=ancestor::div[contains(@class, "_field")][1]');
}

async function scrollToBottom(page: import('@playwright/test').Page): Promise<void> {
  await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
  await expect
    .poll(() =>
      page.evaluate(
        () =>
          window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 2,
      ),
    )
    .toBe(true);
  await page.evaluate(
    () =>
      new Promise<void>((resolve) => {
        requestAnimationFrame(() => requestAnimationFrame(() => resolve()));
      }),
  );
}

const WORKSPACE_OVERFLOW_SELECTORS = [
  '[data-qa="stock-receipt-form-page"]',
  '[data-qa="stock-receipt-items"]',
  '[data-qa="stock-receipt-totals"]',
  '[data-qa="stock-receipt-actions"]',
  '[data-qa="stock-receipt-files"]',
  '[data-qa="stock-receipt-files-dropzone"]',
].join(', ');

test('receipts journal lists drafts and posted receipts with filters, URL and CSV export', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', { ...baseOptions(), stockReceipts: LIST_RECEIPTS });
  await page.goto('/#/stock/receipts');

  await expect(qa(page, 'stock-receipts-page')).toBeVisible();
  const table = qa(page, 'stock-receipts-table');
  await expect(table).toBeVisible();
  await expect(table).toContainText('ПР-2026-0001');
  await expect(table).toContainText('ПР-2026-0002');
  await expect(table).toContainText('Основной склад');
  await expect(table).toContainText('Второй склад');
  await expect(table).toContainText('ООО Поставщик');
  await expect(table).toContainText('ИП Иванов');
  await expect(table).toContainText('Черновик');
  await expect(table).toContainText('Проведена');
  await expect(page.getByText('Найдено: 2')).toBeVisible();
  await expect(qa(page, 'stock-receipt-create-button')).toBeEnabled();
  await expect(qa(page, 'stock-receipt-create-button')).toHaveAttribute(
    'href',
    '#/stock/receipts/new',
  );

  const search = qa(page, 'stock-receipts-search').locator('input');
  await search.fill('0002');
  await expect.poll(() => hashParam(page, 'q')).toBe('0002');
  await expect(table.locator('tbody tr')).toHaveCount(1);
  await expect(table).toContainText('ПР-2026-0002');
  await expect(table).not.toContainText('ПР-2026-0001');

  await qa(page, 'stock-receipts-reset').click();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/stock/receipts');
  await expect(table.locator('tbody tr')).toHaveCount(2);

  await selectGravityOption(page, 'stock-receipts-status-filter', 'Черновики');
  await expect.poll(() => hashParam(page, 'status')).toBe('draft');
  await expect(table.locator('tbody tr')).toHaveCount(1);
  await expect(table).toContainText('ПР-2026-0001');
  await expect(table).not.toContainText('ПР-2026-0002');
  await qa(page, 'stock-receipts-reset').click();

  await selectGravityOption(page, 'stock-receipts-warehouse-filter', 'Второй склад');
  await expect.poll(() => hashParam(page, 'warehouse')).toBe('2');
  await expect(table.locator('tbody tr')).toHaveCount(1);
  await expect(table).toContainText('ПР-2026-0002');
  await qa(page, 'stock-receipts-reset').click();

  await page.goto('/#/stock/receipts?dateFrom=2026-12-24&dateTo=2026-12-31');
  await expect(qa(page, 'stock-receipts-table')).toBeVisible();
  await expect(qa(page, 'stock-receipts-table').locator('tbody tr')).toHaveCount(1);
  await expect(qa(page, 'stock-receipts-table')).toContainText('ПР-2026-0002');
  await qa(page, 'stock-receipts-reset').click();
  await expect(qa(page, 'stock-receipts-table').locator('tbody tr')).toHaveCount(2);

  const downloadPromise = page.waitForEvent('download');
  await qa(page, 'stock-receipt-export-button').click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toBe('stock-receipts.csv');
  const filePath = await download.path();
  expect(filePath).toBeTruthy();
  const csv = readFileSync(filePath as string, 'utf8');
  expect(csv).toContain('ПР-2026-0001');
  expect(csv).toContain('ПР-2026-0002');
});

test('create receipt: duplicate merge, inline product with SKU preview, totals, staged file, resume and post', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', baseOptions());
  await page.goto('/#/stock/receipts');

  await expect(page.getByText('Приёмок пока нет')).toBeVisible();
  await qa(page, 'stock-receipt-create-button').click();
  await expect(page).toHaveURL(/#\/stock\/receipts\/new$/);
  const form = qa(page, 'stock-receipt-form-page');
  await expect(form).toBeVisible();

  const numberInput = qa(page, 'stock-receipt-number').locator('input');
  await expect(numberInput).toHaveValue(/^ПР-\d{4}-0001$/);
  const previewNumber = await numberInput.inputValue();

  await selectGravityOption(page, 'stock-receipt-warehouse', 'Основной склад');
  await selectGravityOption(page, 'stock-receipt-counterparty', 'ООО Поставщик');
  await qa(page, 'stock-receipt-comment').locator('textarea').fill('Поставка по договору');

  await expect(qa(page, 'stock-receipt-items-empty')).toBeVisible();
  await expect(qa(page, 'stock-receipt-post')).toBeDisabled();
  await qa(page, 'stock-receipt-add-item').click();
  await expect(qa(page, 'stock-receipt-item-product-0')).toBeVisible();

  await selectGravityOption(page, 'stock-receipt-item-product-0', 'Товар А');
  await expect(qa(page, 'stock-receipt-item-sku-0').locator('input')).toHaveValue('SKU-001');
  await expect(qa(page, 'stock-receipt-item-unit-0')).toHaveText('шт');
  await qa(page, 'stock-receipt-item-qty-0').locator('input').fill('2');
  await qa(page, 'stock-receipt-item-cost-0').locator('input').fill('250');
  await selectGravityOption(page, 'stock-receipt-item-vat-0', '20%');
  await expect(qa(page, 'stock-receipt-item-amount-0')).toContainText(/500,00/);

  // Повторный товар предлагает объединить позиции.
  await qa(page, 'stock-receipt-add-item').click();
  await selectGravityOption(page, 'stock-receipt-item-product-1', 'Товар А');
  const duplicateDialog = qa(page, 'confirm-dialog');
  await expect(duplicateDialog).toBeVisible();
  await expect(duplicateDialog).toContainText('Товар уже есть в приёмке');
  await duplicateDialog.getByRole('button', { name: 'Объединить' }).click();
  await expect(duplicateDialog).toBeHidden();
  await expect(qa(page, 'stock-receipt-item-product-1')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-item-qty-0').locator('input')).toHaveValue('2');

  // Второй товар создаётся inline в offcanvas с предпросмотром следующего SKU.
  await qa(page, 'stock-receipt-add-item').click();
  await qa(page, 'stock-receipt-item-1')
    .locator('[data-qa="stock-receipt-create-product"]')
    .click();
  const productDialog = qa(page, 'product-form-dialog');
  await expect(productDialog).toBeVisible();
  await expect(qa(page, 'product-sku-input').locator('input')).toHaveValue('SKU-0002');
  await expect(qa(page, 'product-cost-price-input').locator('input')).toHaveValue('0,00');
  await expect(qa(page, 'product-sale-price-input').locator('input')).toHaveValue('0,00');
  const description = qa(page, 'product-description-input').locator('textarea');
  await expect(description).toBeVisible();
  const descriptionBox = await description.boundingBox();
  const dialogBox = await productDialog.boundingBox();
  expect(descriptionBox && dialogBox && descriptionBox.width).toBeGreaterThan(
    (dialogBox?.width ?? 0) * 0.7,
  );
  await qa(page, 'product-name-input').locator('input').fill('Новый товар');
  await description.fill('Описание из приёмки');
  await qa(page, 'product-submit').click();
  await expect(productDialog).toBeHidden();
  await dismissToasts(page);
  await expect(qa(page, 'stock-receipt-item-sku-1').locator('input')).toHaveValue('SKU-0002');
  await qa(page, 'stock-receipt-item-qty-1').locator('input').fill('3');
  await qa(page, 'stock-receipt-item-cost-1').locator('input').fill('100');
  await expect(qa(page, 'stock-receipt-item-amount-1')).toContainText(/300,00/);

  const totals = qa(page, 'stock-receipt-totals');
  await expect(totals).toContainText(/800,00/);
  await expect(totals).toContainText(/100,00/);
  await expect(totals).toContainText(/900,00/);
  await expect(totals).toContainText(/Позиций\s*2/);
  await expect(totals).toContainText(/Общее количество\s*5/);

  const fileInput = qa(page, 'stock-receipt-file-input');
  await fileInput.setInputFiles({
    name: 'receipt.pdf',
    mimeType: 'application/pdf',
    buffer: Buffer.from('%PDF-1.4\n% E2E receipt\n'),
  });
  const pendingFiles = qa(page, 'stock-receipt-pending-files');
  await expect(pendingFiles).toContainText('receipt.pdf');
  await expect(qa(page, 'stock-receipt-files-save-hint')).toBeVisible();
  await selectGravityOption(page, 'stock-receipt-pending-file-doctype-0', 'Счёт-фактура');
  await dismissToasts(page);

  await qa(page, 'stock-receipt-save').click();
  await expect(page).toHaveURL(/#\/stock\/receipts\/\d+$/);
  const receiptId = Number(/\/receipts\/(\d+)$/.exec(page.url())?.[1]);
  expect(receiptId).toBeGreaterThan(0);
  await expect(page.getByText('Черновик приёмки создан', { exact: false }).first()).toBeVisible();
  await expect(qa(page, 'stock-receipt-files-list')).toContainText('receipt.pdf');
  await expect(qa(page, 'stock-receipt-status')).toContainText('Черновик');
  await expect(numberInput).toHaveValue(previewNumber);

  // Метаданные типа документа существующего вложения обновляются через PATCH.
  await selectGravityOption(page, 'stock-receipt-file-doctype-1', 'УПД');
  await expect(qa(page, 'stock-receipt-file-doctype-1')).toContainText('УПД');
  await dismissToasts(page);

  // Возобновление черновика после перезагрузки.
  await page.reload();
  await expect(qa(page, 'stock-receipt-form-page')).toBeVisible();
  await expect(qa(page, 'stock-receipt-number').locator('input')).toHaveValue(previewNumber);
  await expect(qa(page, 'stock-receipt-warehouse')).toContainText('Основной склад');
  await expect(qa(page, 'stock-receipt-counterparty')).toContainText('ООО Поставщик');
  await expect(qa(page, 'stock-receipt-comment').locator('textarea')).toHaveValue(
    'Поставка по договору',
  );
  await expect(qa(page, 'stock-receipt-item-sku-0').locator('input')).toHaveValue('SKU-001');
  await expect(qa(page, 'stock-receipt-item-sku-1').locator('input')).toHaveValue('SKU-0002');
  await expect(qa(page, 'stock-receipt-totals')).toContainText(/900,00/);
  await expect(qa(page, 'stock-receipt-files-list')).toContainText('receipt.pdf');
  await expect(qa(page, 'stock-receipt-file-doctype-1')).toContainText('УПД');

  // Второй файл загружается сразу после сохранения и удаляется с подтверждением.
  await qa(page, 'stock-receipt-file-input').setInputFiles({
    name: 'extra.png',
    mimeType: 'image/png',
    buffer: Buffer.from(
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
      'base64',
    ),
  });
  const filesList = qa(page, 'stock-receipt-files-list');
  await expect(filesList).toContainText('extra.png');
  const extraRow = filesList
    .locator('[data-qa^="stock-receipt-file-"]')
    .filter({ hasText: 'extra.png' })
    .first();
  await extraRow.locator('[data-qa="stock-receipt-file-delete"]').click();
  const deleteFileDialog = qa(page, 'confirm-dialog');
  await expect(deleteFileDialog).toBeVisible();
  await expect(deleteFileDialog).toContainText('Удалить документ?');
  await deleteFileDialog.getByRole('button', { name: 'Удалить' }).click();
  await expect(deleteFileDialog).toBeHidden();
  await expect(filesList).not.toContainText('extra.png');
  await expect(filesList).toContainText('receipt.pdf');
  await dismissToasts(page);

  // Проведение с подтверждением.
  await qa(page, 'stock-receipt-post').click();
  const postDialog = qa(page, 'confirm-dialog');
  await expect(postDialog).toBeVisible();
  await expect(postDialog).toContainText('Провести приёмку?');
  await expect(postDialog).toContainText('Основной склад');
  await expect(postDialog).toContainText(/900,00/);
  await postDialog.getByRole('button', { name: 'Провести' }).click();
  await expect(postDialog).toBeHidden();
  await expect(qa(page, 'stock-receipt-posted-info')).toBeVisible();
  await expect(qa(page, 'stock-receipt-status')).toContainText('Проведена');
  await expect(qa(page, 'stock-receipt-save')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-post')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-delete')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-add-item')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-create-product')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-files-dropzone')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-files-readonly-hint')).toBeVisible();
  await expect(qa(page, 'stock-receipt-file-open')).toBeVisible();
  await expect(qa(page, 'stock-receipt-file-download')).toBeVisible();
  await expect(qa(page, 'stock-receipt-file-delete')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-number').locator('input')).toHaveAttribute(
    'readonly',
    '',
  );

  // Движения и остатки обновлены; unitCost без НДС, номер и комментарий приёмки сохранены.
  await page.goto('/#/stock?tab=movements');
  const movementsTable = qa(page, 'stock-movements-table');
  await expect(movementsTable).toBeVisible();
  await expect(movementsTable).toContainText('Товар А');
  await expect(movementsTable).toContainText('Новый товар');
  await expect(movementsTable).toContainText('Приход');
  await expect(movementsTable).toContainText(/500,00/);
  await expect(movementsTable).toContainText(/300,00/);

  await page.goto('/#/stock?tab=balances');
  const balancesTable = qa(page, 'stock-balances-table');
  await expect(balancesTable).toBeVisible();
  const firstBalance = balancesTable.locator('tbody tr').filter({ hasText: 'SKU-001' });
  await expect(firstBalance).toContainText(/2/);
  await expect(firstBalance).toContainText(/250,00/);
  await expect(firstBalance).toContainText(/500,00/);
  const newBalance = balancesTable.locator('tbody tr').filter({ hasText: 'SKU-0002' });
  await expect(newBalance).toContainText(/3/);
  await expect(newBalance).toContainText(/100,00/);
  await expect(newBalance).toContainText(/300,00/);

  const movementState = await page.evaluate(async (rid) => {
    const response = await fetch('/finik-api/stock-movements?type=in');
    const payload = (await response.json()) as {
      data: { items: Array<Record<string, unknown>> };
    };
    return {
      items: payload.data.items.filter(
        (item) => Number(item.stockReceiptId) === rid,
      ),
    };
  }, receiptId);
  expect(movementState.items).toHaveLength(2);
  for (const movement of movementState.items) {
    expect(movement.documentNumber).toBe(previewNumber);
    expect(movement.comment).toBe(`Приёмка №${previewNumber}`);
    expect(movement.unitCost).toBe(movement.productId === 1 ? 25000 : 10000);
  }

  // Повторное проведение идемпотентно и не создаёт дублей движений.
  const repeatPost = await page.evaluate(async (rid) => {
    const response = await fetch(`/finik-api/stock/receipts/${rid}/post`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: '{}',
    });
    const payload = (await response.json()) as {
      data: { status: string; number: string };
    };
    return { status: response.status, payload };
  }, receiptId);
  expect(repeatPost.status).toBe(200);
  expect(repeatPost.payload.data.status).toBe('posted');
  expect(repeatPost.payload.data.number).toBe(previewNumber);
  const afterRepeat = await page.evaluate(async (rid) => {
    const response = await fetch('/finik-api/stock-movements?type=in');
    const payload = (await response.json()) as {
      data: { items: Array<Record<string, unknown>> };
    };
    return payload.data.items.filter((item) => Number(item.stockReceiptId) === rid).length;
  }, receiptId);
  expect(afterRepeat).toBe(2);

  await page.goto('/#/stock/receipts');
  const journal = qa(page, 'stock-receipts-table');
  await expect(journal).toBeVisible();
  await expect(journal).toContainText(previewNumber);
  await expect(journal).toContainText('Проведена');
});

test('form validation rejects empty required fields and negative cost', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 1000 });
  await login(page, 'admin', baseOptions());
  await page.goto('/#/stock/receipts/new');

  const form = qa(page, 'stock-receipt-form-page');
  await expect(form).toBeVisible();
  const numberInput = qa(page, 'stock-receipt-number').locator('input');
  await expect(numberInput).toHaveValue(/^ПР-/);
  await expect(qa(page, 'stock-receipt-post')).toBeDisabled();
  await numberInput.fill('');

  await qa(page, 'stock-receipt-save').click();
  await expect(page.getByText('Укажите номер приёмки').first()).toBeVisible();
  await expect(page.getByText('Выберите склад').first()).toBeVisible();
  await expect(page.getByText('Добавьте хотя бы одну позицию').first()).toBeVisible();
  await expect(qa(page, 'stock-receipt-items-empty')).toBeVisible();
  await expect(page).toHaveURL(/#\/stock\/receipts\/new$/);
  await dismissToasts(page);

  await qa(page, 'stock-receipt-add-item').click();
  await expect(qa(page, 'stock-receipt-item-product-0')).toBeVisible();
  await selectGravityOption(page, 'stock-receipt-warehouse', 'Основной склад');
  await selectGravityOption(page, 'stock-receipt-item-product-0', 'Товар А');
  await qa(page, 'stock-receipt-item-qty-0').locator('input').fill('0');
  await qa(page, 'stock-receipt-item-cost-0').locator('input').fill('-5');
  await qa(page, 'stock-receipt-save').click();
  await expect(page.getByText('Укажите количество больше нуля').first()).toBeVisible();
  await expect(page.getByText('Цена не может быть отрицательной').first()).toBeVisible();
  await expect(page).toHaveURL(/#\/stock\/receipts\/new$/);
  await dismissToasts(page);

  await numberInput.fill('ПР-TEST-0001');
  await qa(page, 'stock-receipt-item-qty-0').locator('input').fill('2');
  await qa(page, 'stock-receipt-item-cost-0').locator('input').fill('100');
  await expect(qa(page, 'stock-receipt-post')).toBeEnabled();
  await qa(page, 'stock-receipt-save').click();
  await expect(page).toHaveURL(/#\/stock\/receipts\/\d+$/);
  await expect(qa(page, 'stock-receipt-status')).toContainText('Черновик');
});

test('leaving a dirty new receipt asks for confirmation', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', baseOptions());
  await page.goto('/#/stock/receipts/new');
  await expect(qa(page, 'stock-receipt-form-page')).toBeVisible();
  const comment = qa(page, 'stock-receipt-comment').locator('textarea');
  await comment.fill('Несохранённые данные');

  await qa(page, 'stock-receipt-back').click();
  const dialog = qa(page, 'confirm-dialog');
  await expect(dialog).toBeVisible();
  await expect(dialog).toContainText('Выйти без сохранения?');
  await dialog.getByRole('button', { name: 'Остаться' }).click();
  await expect(dialog).toBeHidden();
  await expect(page).toHaveURL(/#\/stock\/receipts\/new$/);
  await expect(comment).toHaveValue('Несохранённые данные');

  await qa(page, 'stock-receipt-cancel').click();
  await expect(dialog).toBeVisible();
  await dialog.getByRole('button', { name: 'Выйти' }).click();
  await expect(dialog).toBeHidden();
  await expect(page).toHaveURL(/#\/stock\/receipts$/);
  await expect(qa(page, 'stock-receipts-page')).toBeVisible();
});

test('draft receipt can be deleted with confirmation', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', {
    ...baseOptions(),
    stockReceipts: [
      {
        id: 10,
        number: 'ПР-2026-0010',
        date: '2026-12-21',
        warehouseId: 1,
        warehouseName: 'Основной склад',
        status: 'draft',
        items: [
          {
            productId: 1,
            sku: 'SKU-001',
            name: 'Товар А',
            unit: 'шт',
            quantity: 1,
            unitCost: 5000,
            vatRate: null,
          },
        ],
      },
    ],
  });
  await page.goto('/#/stock/receipts/10');
  await expect(qa(page, 'stock-receipt-form-page')).toBeVisible();
  await qa(page, 'stock-receipt-delete').click();
  const dialog = qa(page, 'confirm-dialog');
  await expect(dialog).toBeVisible();
  await expect(dialog).toContainText('Удалить черновик приёмки?');
  await dialog.getByRole('button', { name: 'Удалить' }).click();
  await expect(page).toHaveURL(/#\/stock\/receipts$/);
  await expect(page.getByText('Приёмок пока нет')).toBeVisible();
});

test('receipts list and form load errors can be retried', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  const options: ApiMockOptions = {
    ...baseOptions(),
    stockReceipts: [
      {
        id: 7,
        number: 'ПР-2026-0007',
        date: '2026-12-22',
        warehouseId: 1,
        warehouseName: 'Основной склад',
        comment: 'Восстановленная приёмка',
        status: 'draft',
        items: [
          {
            productId: 1,
            sku: 'SKU-001',
            name: 'Товар А',
            unit: 'шт',
            quantity: 1,
            unitCost: 10000,
            vatRate: null,
          },
        ],
      },
    ],
    stockReceiptsError: true,
    stockReceiptError: true,
  };
  await login(page, 'admin', options);
  await page.goto('/#/stock/receipts');
  await expect(page.getByText(/Не удалось загрузить приёмки/)).toBeVisible();
  const retryList = page.getByRole('button', { name: 'Повторить' }).first();
  await expect(retryList).toBeVisible();
  options.stockReceiptsError = false;
  await retryList.click();
  await expect(qa(page, 'stock-receipts-table')).toContainText('ПР-2026-0007');

  await expect(qa(page, 'stock-receipts-table')).toContainText('Черновик');
  options.stockReceiptError = false;
  await qa(page, 'stock-receipt-link-7').click();
  await expect(page).toHaveURL(/#\/stock\/receipts\/7$/);
  await expect(qa(page, 'stock-receipt-form-page')).toBeVisible();
  await expect(qa(page, 'stock-receipt-comment').locator('textarea')).toHaveValue(
    'Восстановленная приёмка',
  );
});

test('accountant reads posted receipt and file without forbidden dictionary requests', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  const requestLog: string[] = [];
  await login(page, 'accountant', {
    ...baseOptions(),
    stockReceipts: [POSTED_RECEIPT],
    attachments: [SEED_ATTACHMENT],
    requestLog,
  });
  requestLog.length = 0;

  await page.goto('/#/stock/receipts');
  await expect(qa(page, 'stock-receipts-page')).toBeVisible();
  await expect(qa(page, 'forbidden-page')).toHaveCount(0);
  const table = qa(page, 'stock-receipts-table');
  await expect(table).toBeVisible();
  await expect(table).toContainText('ПР-2026-0005');
  await expect(qa(page, 'stock-receipt-create-button')).toBeDisabled();
  await expect(qa(page, 'stock-receipt-export-button')).toBeEnabled();

  await qa(page, 'stock-receipt-link-5').click();
  await expect(page).toHaveURL(/#\/stock\/receipts\/5$/);
  await expect(qa(page, 'stock-receipt-form-page')).toBeVisible();
  await expect(qa(page, 'stock-receipt-posted-info')).toBeVisible();
  await expect(qa(page, 'stock-receipt-status')).toContainText('Проведена');
  await expect(qa(page, 'stock-receipt-save')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-post')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-delete')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-add-item')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-create-product')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-files-dropzone')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-files-readonly-hint')).toContainText(
    'только для просмотра и скачивания',
  );
  await expect(qa(page, 'stock-receipt-files-list')).toContainText('receipt.pdf');
  await expect(qa(page, 'stock-receipt-file-delete')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-file-download')).toBeVisible();

  expect(requestLog.some((entry) => entry.includes('/stock/receipts/5'))).toBe(true);
  expect(requestLog.some((entry) => entry.includes('/attachments'))).toBe(true);
  expect(requestLog.some((entry) => entry.includes('/products'))).toBe(false);
  expect(requestLog.some((entry) => entry.includes('/warehouses'))).toBe(false);
  expect(requestLog.some((entry) => entry.includes('/counterparties'))).toBe(false);

  const downloadPromise = page.waitForEvent('download');
  await qa(page, 'stock-receipt-file-download').click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toBe('receipt.pdf');
});

test('manager and admin can create receipts', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'manager', baseOptions());
  await page.goto('/#/stock/receipts');
  await expect(qa(page, 'stock-receipts-page')).toBeVisible();
  await expect(qa(page, 'stock-receipt-create-button')).toBeEnabled();
  await qa(page, 'stock-receipt-create-button').click();
  await expect(page).toHaveURL(/#\/stock\/receipts\/new$/);
  await expect(qa(page, 'stock-receipt-forbidden')).toHaveCount(0);
  await expect(qa(page, 'stock-receipt-form-page')).toBeVisible();
  await expect(qa(page, 'stock-receipt-save')).toBeVisible();
  await expect(qa(page, 'stock-receipt-post')).toBeVisible();
  await expect(qa(page, 'stock-receipt-add-item')).toBeVisible();
  await qa(page, 'stock-receipt-add-item').click();
  await expect(qa(page, 'stock-receipt-item-product-0')).toBeVisible();
});

test('receipts list and form stay responsive without horizontal overflow', async ({ page }, testInfo) => {
  await login(page, 'admin', { ...baseOptions(), stockReceipts: LIST_RECEIPTS });
  for (const viewport of [
    { width: 1440, height: 1000 },
    { width: 1280, height: 900 },
    { width: 1024, height: 900 },
    { width: 768, height: 900 },
    { width: 375, height: 900 },
  ]) {
    await page.setViewportSize(viewport);
    await page.goto('/#/stock/receipts');
    await expect(page.getByText('Найдено: 2')).toBeVisible();
    await assertNoHorizontalOverflow(
      page,
      '[data-qa="stock-receipts-page"], [data-qa="stock-receipts-table"], [data-qa="stock-receipts-cards"], [data-qa="stock-receipts-date-filter"]',
      `receipts-${viewport.width}`,
    );

    await page.goto('/#/stock/receipts/new');
    await expect(qa(page, 'stock-receipt-form-page')).toBeVisible();
    await expect(qa(page, 'stock-receipt-number').locator('input')).toHaveValue(/^ПР-/);
    await assertNoHorizontalOverflow(
      page,
      '[data-qa="stock-receipt-form-page"], [data-qa="stock-receipt-items"], [data-qa="stock-receipt-totals"], [data-qa="stock-receipt-actions"]',
      `receipt-form-${viewport.width}`,
    );
    await page.screenshot({
      path: testInfo.outputPath(`stock-receipt-form-${viewport.width}.png`),
      fullPage: false,
    });
  }
});

test('new receipt workspace uses 80/20 two columns on desktop without overlap', async ({ page }, testInfo) => {
  const viewport = { width: 1280, height: 900 };
  await page.setViewportSize(viewport);
  await login(page, 'admin', baseOptions());
  await page.goto('/#/stock/receipts/new');

  await expect(qa(page, 'stock-receipt-form-page')).toBeVisible();
  await expect(qa(page, 'stock-receipt-items')).toBeVisible();
  await expect(qa(page, 'stock-receipt-totals')).toBeVisible();
  await expect(qa(page, 'stock-receipt-files-dropzone')).toBeVisible();

  // Основные данные на десктопе: 4 поля в одну строку, примерно по 25% ширины.
  const mainFieldNames = [
    'stock-receipt-number',
    'stock-receipt-date',
    'stock-receipt-warehouse',
    'stock-receipt-counterparty',
  ] as const;
  const mainFieldBoxes = await Promise.all(
    mainFieldNames.map((name) => layoutBox(closestField(qa(page, name)), name)),
  );
  const mainRowTop = Math.min(...mainFieldBoxes.map((box) => box.y));
  const mainRowLeft = Math.min(...mainFieldBoxes.map((box) => box.x));
  const mainRowRight = Math.max(...mainFieldBoxes.map((box) => box.x + box.width));
  const mainRowWidth = mainRowRight - mainRowLeft;
  mainFieldBoxes.forEach((box, index) => {
    const name = mainFieldNames[index];
    expect(Math.abs(box.y - mainRowTop), `${name} aligned in one row`).toBeLessThanOrEqual(1);
    expect(box.width / mainRowWidth, `${name} quarter of main row`).toBeGreaterThan(0.22);
    expect(box.width / mainRowWidth, `${name} quarter of main row`).toBeLessThan(0.28);
  });
  for (let index = 1; index < mainFieldBoxes.length; index += 1) {
    expect(
      mainFieldBoxes[index].x,
      `${mainFieldNames[index]} placed after previous field`,
    ).toBeGreaterThan(mainFieldBoxes[index - 1].x);
  }

  const leftCardBox = await layoutBox(
    closestCard(qa(page, 'stock-receipt-items')),
    'positions card',
  );
  const rightCardBox = await layoutBox(
    closestCard(qa(page, 'stock-receipt-files')),
    'documents card',
  );
  const documentsBox = await layoutBox(qa(page, 'stock-receipt-files'), 'documents content');
  const totals = qa(page, 'stock-receipt-totals');
  const totalsCardBox = await layoutBox(closestCard(totals), 'totals card');

  // Позиции (80%) и итоги (20%) в одной строке, итоги справа от позиций.
  expect(
    Math.abs(leftCardBox.y - totalsCardBox.y),
    'positions and totals cards are top aligned',
  ).toBeLessThanOrEqual(1);
  const columnGap = totalsCardBox.x - (leftCardBox.x + leftCardBox.width);
  expect(columnGap, 'gap between positions and totals').toBeGreaterThan(0);
  expect(leftCardBox.x, 'positions card is left of totals card').toBeLessThan(totalsCardBox.x);
  const widthRatio = leftCardBox.width / totalsCardBox.width;
  expect(widthRatio, 'workspace column width ratio 80:20').toBeGreaterThan(3.2);
  expect(widthRatio, 'workspace column width ratio 80:20').toBeLessThan(4.8);
  const workspaceRowWidth = leftCardBox.width + columnGap + totalsCardBox.width;
  expect(leftCardBox.width / workspaceRowWidth, 'positions ~80% of row').toBeGreaterThan(0.75);
  expect(leftCardBox.width / workspaceRowWidth, 'positions ~80% of row').toBeLessThan(0.85);
  expect(totalsCardBox.width / workspaceRowWidth, 'totals ~20% of row').toBeGreaterThan(0.15);
  expect(totalsCardBox.width / workspaceRowWidth, 'totals ~20% of row').toBeLessThan(0.25);

  // Документы ниже позиций и итогов, на всю ширину рабочей области.
  expect(documentsBox.width, 'documents panel has width').toBeGreaterThan(0);
  expect(rightCardBox.y, 'documents card is below positions and totals').toBeGreaterThanOrEqual(
    Math.max(leftCardBox.y + leftCardBox.height, totalsCardBox.y + totalsCardBox.height) - 1,
  );
  expect(
    Math.abs(rightCardBox.x - leftCardBox.x),
    'documents card aligned with positions left edge',
  ).toBeLessThanOrEqual(1);
  expect(
    Math.abs(rightCardBox.width - workspaceRowWidth),
    'documents card spans full workspace width',
  ).toBeLessThanOrEqual(2);

  await assertNoHorizontalOverflow(page, WORKSPACE_OVERFLOW_SELECTORS, 'two-columns-1280');

  // Внизу страницы sticky-действия не перекрывают итоги и остаются в viewport.
  await scrollToBottom(page);
  const totalsAtBottom = await layoutBox(totals, 'totals at bottom');
  const actions = qa(page, 'stock-receipt-actions');
  await expect(actions).toBeVisible();
  const actionsBox = await layoutBox(actions, 'actions at bottom');
  expect(
    totalsAtBottom.y + totalsAtBottom.height,
    'totals are not overlapped by sticky actions',
  ).toBeLessThanOrEqual(actionsBox.y + 1);
  expect(actionsBox.x, 'actions inside viewport').toBeGreaterThanOrEqual(-1);
  expect(actionsBox.x + actionsBox.width, 'actions inside viewport').toBeLessThanOrEqual(
    viewport.width + 1,
  );
  expect(actionsBox.y, 'actions inside viewport').toBeGreaterThanOrEqual(-1);
  expect(actionsBox.y + actionsBox.height, 'actions inside viewport').toBeLessThanOrEqual(
    viewport.height + 1,
  );
  for (const actionName of ['stock-receipt-cancel', 'stock-receipt-save', 'stock-receipt-post']) {
    const action = qa(page, actionName);
    await expect(action, `${actionName} visible`).toBeVisible();
    const box = await layoutBox(action, actionName);
    expect(box.x, `${actionName} inside actions`).toBeGreaterThanOrEqual(actionsBox.x - 1);
    expect(box.x + box.width, `${actionName} inside actions`).toBeLessThanOrEqual(
      actionsBox.x + actionsBox.width + 1,
    );
  }

  await page.screenshot({
    path: testInfo.outputPath('stock-receipt-two-columns-1280.png'),
    fullPage: true,
  });
});

test('new receipt workspace stacks into one column on tablet and mobile', async ({ page }, testInfo) => {
  await login(page, 'admin', baseOptions());
  for (const viewport of [
    { width: 1024, height: 900 },
    { width: 375, height: 900 },
  ]) {
    await page.setViewportSize(viewport);
    await page.goto('/#/stock/receipts/new');
    await expect(qa(page, 'stock-receipt-form-page')).toBeVisible();
    await expect(qa(page, 'stock-receipt-items')).toBeVisible();
    await expect(qa(page, 'stock-receipt-totals')).toBeVisible();
    await expect(qa(page, 'stock-receipt-files-dropzone')).toBeVisible();

    const leftCardBox = await layoutBox(
      closestCard(qa(page, 'stock-receipt-items')),
      `positions card ${viewport.width}`,
    );
    const documentsCardBox = await layoutBox(
      closestCard(qa(page, 'stock-receipt-files')),
      `documents card ${viewport.width}`,
    );
    const totals = qa(page, 'stock-receipt-totals');
    const totalsBox = await layoutBox(totals, `totals ${viewport.width}`);

    expect(leftCardBox.y, `positions above documents (${viewport.width})`).toBeLessThan(
      documentsCardBox.y,
    );
    expect(totalsBox.y, `totals below positions (${viewport.width})`).toBeGreaterThanOrEqual(
      leftCardBox.y + leftCardBox.height - 1,
    );
    expect(
      totalsBox.y + totalsBox.height,
      `documents below totals (${viewport.width})`,
    ).toBeLessThanOrEqual(documentsCardBox.y + 1);
    expect(
      Math.abs(leftCardBox.x - documentsCardBox.x),
      `cards have the same left edge (${viewport.width})`,
    ).toBeLessThanOrEqual(1);
    expect(
      Math.abs(leftCardBox.width - documentsCardBox.width),
      `cards have the same width (${viewport.width})`,
    ).toBeLessThanOrEqual(1);

    await assertNoHorizontalOverflow(page, WORKSPACE_OVERFLOW_SELECTORS, `stacked-${viewport.width}`);
    const documentOverflow = await page.evaluate(() => {
      const doc = document.documentElement;
      return doc.scrollWidth - doc.clientWidth;
    });
    expect(documentOverflow, `document horizontal overflow (${viewport.width})`).toBeLessThanOrEqual(
      1,
    );

    await scrollToBottom(page);
    const totalsAtBottom = await layoutBox(totals, `totals at bottom ${viewport.width}`);
    const actions = qa(page, 'stock-receipt-actions');
    await expect(actions).toBeVisible();
    const actionsBox = await layoutBox(actions, `actions at bottom ${viewport.width}`);
    expect(
      totalsAtBottom.y + totalsAtBottom.height,
      `totals are not overlapped by sticky actions (${viewport.width})`,
    ).toBeLessThanOrEqual(actionsBox.y + 1);
    expect(actionsBox.x, `actions inside viewport (${viewport.width})`).toBeGreaterThanOrEqual(-1);
    expect(
      actionsBox.x + actionsBox.width,
      `actions inside viewport (${viewport.width})`,
    ).toBeLessThanOrEqual(viewport.width + 1);
    expect(actionsBox.y, `actions inside viewport (${viewport.width})`).toBeGreaterThanOrEqual(-1);
    expect(
      actionsBox.y + actionsBox.height,
      `actions inside viewport (${viewport.width})`,
    ).toBeLessThanOrEqual(viewport.height + 1);

    for (const actionName of ['stock-receipt-cancel', 'stock-receipt-save', 'stock-receipt-post']) {
      const action = qa(page, actionName);
      await expect(action, `${actionName} visible at ${viewport.width}`).toBeVisible();
      const box = await layoutBox(action, `${actionName} ${viewport.width}`);
      expect(box.width, `${actionName} width (${viewport.width})`).toBeGreaterThan(0);
      expect(box.height, `${actionName} height (${viewport.width})`).toBeGreaterThan(0);
      expect(box.x, `${actionName} left inside actions (${viewport.width})`).toBeGreaterThanOrEqual(
        actionsBox.x - 1,
      );
      expect(
        box.x + box.width,
        `${actionName} right inside actions (${viewport.width})`,
      ).toBeLessThanOrEqual(actionsBox.x + actionsBox.width + 1);
      expect(box.y, `${actionName} top inside actions (${viewport.width})`).toBeGreaterThanOrEqual(
        actionsBox.y - 1,
      );
      expect(
        box.y + box.height,
        `${actionName} bottom inside viewport (${viewport.width})`,
      ).toBeLessThanOrEqual(viewport.height + 1);
    }

    if (viewport.width === 375) {
      await page.screenshot({
        path: testInfo.outputPath('stock-receipt-two-columns-375.png'),
        fullPage: true,
      });
    }
  }
});

test('receipts navigation uses canonical hash route and legacy hash still opens list', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', { ...baseOptions(), stockReceipts: LIST_RECEIPTS });
  await page.goto('/#/stock/receipts');
  await expect(qa(page, 'stock-receipts-page')).toBeVisible();

  await page.goto('/');
  await page.locator('[data-qa="navbar-sidebar-toggle"]').click();
  const navItem = page.getByText('Приёмки товаров', { exact: true }).first();
  if (!(await navItem.isVisible().catch(() => false))) {
    await page.getByText('Склад', { exact: true }).first().click();
  }
  await expect(navItem).toBeVisible();
  await navItem.click();
  await expect(page).toHaveURL(/#\/stock\/receipts$/);
  await expect(qa(page, 'stock-receipts-page')).toBeVisible();
  await expect(qa(page, 'not-found-page')).toHaveCount(0);

  await page.goto('/#/stock-receipts');
  await expect(qa(page, 'stock-receipts-page')).toBeVisible();
  await page.goto('/#/stock-receipts/new');
  await expect(qa(page, 'stock-receipt-form-page')).toBeVisible();
  await expect(qa(page, 'not-found-page')).toHaveCount(0);
});
