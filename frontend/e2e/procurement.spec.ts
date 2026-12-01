/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login } from './support/ui';

const PRODUCTS = [
  {
    id: 1,
    name: 'Бумага А4',
    sku: 'PAPER-A4',
    unit: 'пачка',
    isActive: true,
    costPrice: 45_000,
    salePrice: 55_000,
    vatRate: 22,
  },
];

test('менеджер согласует чужую заявку из очереди', async ({ page }) => {
  await login(page, 'manager', {
    products: PRODUCTS,
    purchaseRequests: [
      {
        id: 2,
        number: 'PRQ-20261130-002',
        status: 'new',
        priority: 'high',
        requestedByUserId: 1,
        requestedByName: 'Абрамов Алексей',
        items: [
          {
            id: 21,
            productId: 1,
            quantity: 3,
            unit: 'пачка',
            estimatedUnitPrice: 45_000,
          },
        ],
      },
    ],
  });

  await page.goto('/#/purchase-requests');
  await expect(page.locator('[data-qa="purchase-requests-table"]')).toBeVisible();

  await page.getByText('На согласовании', { exact: true }).click();
  const queue = page.locator('[data-qa="purchase-approval-queue-table"]');
  await expect(queue).toContainText('PRQ-20261130-002');

  await queue.locator('tbody tr').first().click();
  const dialog = page.locator('[data-qa="purchase-request-decide-dialog"]');
  await expect(dialog).toBeVisible();

  await dialog.locator('textarea').fill('Согласовано для склада');
  await dialog.locator('[data-qa="purchase-request-approve-confirm"]').click();

  await expect(dialog).toHaveCount(0);
  await expect(page.getByText('Очередь пуста')).toBeVisible();
});

test('закупщик собирает партию из согласованной заявки', async ({ page }) => {
  await login(page, 'manager', {
    products: PRODUCTS,
    purchaseRequests: [
      {
        id: 3,
        number: 'PRQ-20261130-003',
        status: 'approved',
        priority: 'normal',
        requestedByUserId: 1,
        requestedByName: 'Абрамов Алексей',
        items: [
          {
            id: 31,
            productId: 1,
            quantity: 4,
            unit: 'пачка',
            estimatedUnitPrice: 45_000,
          },
        ],
      },
    ],
  });

  await page.goto('/#/procurement');
  await expect(page.locator('[data-qa="procurement-requests-table"]')).toContainText(
    'PRQ-20261130-003',
  );

  await page.locator('[data-qa="procurement-select-request-3"]').click();
  await page.locator('[data-qa="purchase-batch-create-button"]').click();

  const dialog = page.locator('[data-qa="purchase-batch-form-dialog"]');
  await expect(dialog).toBeVisible();
  await expect(dialog).toContainText('Бумага А4');
  await expect(dialog).toContainText('1 800,00 ₽');

  await dialog.locator('[data-qa="purchase-batch-submit"]').click();

  await expect(page).toHaveURL(/#\/procurement\/batches\/1$/);
  await expect(page.locator('[data-qa="purchase-batch-detail"]')).toContainText(
    'PB-20261130-001',
  );
});

test('партия без поставщика скачивает PDF и отмечается отправленной', async ({ page }) => {
  await login(page, 'manager', {
    products: PRODUCTS,
    purchaseBatches: [
      {
        id: 7,
        number: 'PB-20261130-007',
        status: 'draft',
        warehouseName: 'Основной склад',
        buyerName: 'Борисов Борис',
        supplierId: null,
        supplierName: null,
        items: [
          {
            id: 71,
            productId: 1,
            quantity: 2,
            unit: 'пачка',
            estimatedUnitPrice: 45_000,
          },
        ],
      },
    ],
  });

  await page.goto('/#/procurement/batches/7');
  const detail = page.locator('[data-qa="purchase-batch-detail"]');
  await expect(detail).toContainText('PB-20261130-007');
  await expect(detail).toContainText('Поставщик не указан');

  const downloadPromise = page.waitForEvent('download');
  await page.locator('[data-qa="purchase-batch-pdf-button"]').click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toBe('purchase-batch-PB-20261130-007.pdf');
  await expect(page.getByText('PDF сформирован', { exact: true }).first()).toBeVisible();

  await page.locator('[data-qa="purchase-batch-mark-sent-button"]').click();
  const dialog = page.locator('[data-qa="confirm-dialog"]');
  await expect(dialog).toBeVisible();
  await dialog.getByRole('button', { name: 'Отметить отправленной' }).click();

  await expect(dialog).toHaveCount(0);
  await expect(page.locator('[data-qa="purchase-batch-mark-sent-button"]')).toHaveCount(0);
  await expect(page.getByText('Отправлена', { exact: true }).first()).toBeVisible();
});

test('менеджер отправляет PDF партии по email', async ({ page }) => {
  await login(page, 'manager', {
    purchaseBatches: [
      {
        id: 9,
        number: 'PB-20261130-009',
        status: 'pdf_generated',
        supplierId: 4,
        supplierName: 'ООО Поставка',
        supplierEmail: 'supplier@example.com',
        buyerName: 'Борисов Борис',
        items: [],
      },
    ],
  });

  await page.goto('/#/procurement/batches/9');
  await page.locator('[data-qa="purchase-batch-email-button"]').click();

  const dialog = page.locator('[data-qa="purchase-batch-email-dialog"]');
  await expect(dialog).toBeVisible();
  await expect(dialog.locator('[data-qa="purchase-batch-email-recipient"] input')).toHaveValue(
    'supplier@example.com',
  );

  await dialog.locator('[data-qa="purchase-batch-email-submit"]').click();
  await expect(dialog).toHaveCount(0);
  await expect(page.getByText('PDF отправлен по email', { exact: true }).first()).toBeVisible();
});

test('менеджер создаёт заявку на отдельной странице', async ({ page }) => {
  await login(page, 'manager', { products: PRODUCTS });

  await page.goto('/#/purchase-requests');
  await page.locator('[data-qa="purchase-request-create-button"]').click();

  await expect(page).toHaveURL(/#\/purchase-requests\/new$/);
  const formPage = page.locator('[data-qa="purchase-request-form-page"]');
  await expect(formPage).toBeVisible();
  // Форма разделена на три смысловые секции.
  await expect(formPage.getByRole('heading', { name: 'Параметры заявки' })).toBeVisible();
  await expect(formPage.getByRole('heading', { name: 'Позиции' })).toBeVisible();
  await expect(formPage.getByRole('heading', { name: 'Обоснование' })).toBeVisible();
  // Пустая форма не отправляется, пока не выбраны товар и количество.
  await expect(formPage.locator('[data-qa="purchase-request-submit"]')).toBeDisabled();
  // Цена и НДС больше не редактируются в форме.
  await expect(formPage.locator('[data-qa="purchase-request-price-0"]')).toHaveCount(0);
  await expect(formPage.locator('[data-qa="purchase-request-vat-0"]')).toHaveCount(0);

  const productInput = formPage.locator('[data-qa="purchase-request-product-search-0"] input');
  await productInput.fill('Бумага');
  await formPage.getByRole('option', { name: /Бумага А4/ }).click();

  // Единица и цена подставляются из карточки товара и доступны только для чтения.
  await expect(formPage.locator('[data-qa="purchase-request-unit-0"] input')).toHaveValue('пачка');
  await expect(formPage.locator('[data-qa="purchase-request-unit-0"] input')).toHaveAttribute(
    'readonly',
    '',
  );
  await expect(formPage.locator('[data-qa="purchase-request-line-price-0"] input')).toHaveValue(
    /450,00/,
  );

  await formPage.locator('[data-qa="purchase-request-quantity-0"] input').fill('3');
  await expect(formPage.locator('[data-qa="purchase-request-line-total-0"] input')).toHaveValue(
    /1\s?350,00/,
  );
  await expect(formPage.locator('[data-qa="purchase-request-totals"]')).toContainText(
    'Итого с НДС',
  );
  await formPage.locator('[data-qa="purchase-request-note-0"] textarea').fill('Срочная позиция');
  await formPage
    .locator('[data-qa="purchase-request-justification-input"] textarea')
    .fill('Нужно для склада');
  await expect(formPage.locator('[data-qa="purchase-request-submit"]')).toBeEnabled();

  await formPage.locator('[data-qa="purchase-request-submit"]').click();

  await expect(page).toHaveURL(/#\/purchase-requests\/1$/);
  const detail = page.locator('[data-qa="purchase-request-detail"]');
  await expect(detail).toContainText('Нужно для склада');
  await expect(detail).toContainText('Срочная позиция');
  await expect(detail).toContainText('1 350,00 ₽');
});

test('менеджер редактирует и удаляет свою заявку', async ({ page }) => {
  await login(page, 'manager', {
    products: PRODUCTS,
    purchaseRequests: [
      {
        id: 12,
        number: 'PRQ-20261130-012',
        status: 'new',
        priority: 'normal',
        requestedByUserId: 2,
        requestedByName: 'Борисов Борис',
        justification: 'Старое обоснование',
        items: [
          {
            id: 121,
            productId: 1,
            quantity: 2,
            unit: 'пачка',
            estimatedUnitPrice: 45_000,
          },
        ],
      },
    ],
  });

  await page.goto('/#/purchase-requests/12');
  await page.locator('[data-qa="purchase-request-edit-button"]').click();

  await expect(page).toHaveURL(/#\/purchase-requests\/12\/edit$/);
  const formPage = page.locator('[data-qa="purchase-request-form-page"]');
  await expect(formPage).toBeVisible();
  await formPage.locator('[data-qa="purchase-request-justification-input"] textarea').fill(
    'Новое обоснование',
  );
  await formPage.locator('[data-qa="purchase-request-submit"]').click();

  await expect(page).toHaveURL(/#\/purchase-requests\/12$/);
  await expect(page.locator('[data-qa="purchase-request-detail"]')).toContainText(
    'Новое обоснование',
  );

  await page.locator('[data-qa="purchase-request-delete-button"]').click();
  const deleteDialog = page.locator('[data-qa="confirm-dialog"]');
  await expect(deleteDialog).toBeVisible();
  await deleteDialog.getByRole('button', { name: 'Удалить заявку' }).click();

  await expect(page).toHaveURL(/#\/purchase-requests$/);
});
