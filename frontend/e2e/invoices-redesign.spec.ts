/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import type { Invoice } from '../src/finik/entities/invoice';
import { asKopecks } from '../src/finik/shared/lib/money';
import { login, qa, selectGravityOption } from './support/ui';

function invoice(id: number, overrides: Partial<Invoice> = {}): Invoice {
  const kind: Invoice['kind'] = id % 3 === 0 ? 'payable' : 'receivable';
  const status: Invoice['status'] = id === 1 ? 'draft' : id === 2 ? 'paid' : 'sent';
  return {
    id,
    number: `СЧ-2026-${String(id).padStart(4, '0')}`,
    counterpartyId: 1,
    counterpartyName: 'ООО Ромашка',
    contactId: null,
    contactName: null,
    contractId: null,
    kind,
    status,
    issuedAt: '2026-03-10',
    dueAt: '2026-04-10',
    amount: asKopecks(10000000 + id * 1000),
    paidAmount: asKopecks(id === 2 ? 10000000 + id * 1000 : 0),
    outstanding: asKopecks(id === 2 ? 0 : 10000000 + id * 1000),
    currency: 'RUB',
    description: id === 1 ? 'Основной счёт' : null,
    projectId: null,
    legalEntityId: null,
    departmentId: null,
    createdAt: '2026-03-10T10:00:00+00:00',
    updatedAt: null,
    ...overrides,
  };
}

const INVOICES = [
  invoice(1),
  invoice(2, { status: 'paid', counterpartyId: 2, counterpartyName: 'ИП Иванов' }),
  invoice(3, { status: 'overdue', issuedAt: '2026-02-01', dueAt: '2026-02-10' }),
  ...Array.from({ length: 22 }, (_, index) => invoice(index + 4, { issuedAt: `2026-02-${String((index % 20) + 1).padStart(2, '0')}` })),
];

const NUMBERING = [
  {
    documentType: 'invoice',
    enabled: true,
    template: '{prefix}{separator}{yy}{month}{separator}{number}',
    prefix: 'СЧ',
    padding: 4,
    startNumber: 1,
    resetPeriod: 'monthly',
    separator: '-',
    example: 'СЧ-2612-0001',
  },
];

test('Invoices filters, chips, URL sync, pagination and auto-numbering form', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', { invoices: INVOICES, documentNumbering: NUMBERING });
  await page.goto('/#/invoices');

  await expect(qa(page, 'invoices-table')).toBeVisible();
  await expect(qa(page, 'invoices-pagination')).toContainText('Показано 1–20 из 25');
  await expect(qa(page, 'invoice-create-button')).toBeVisible();

  await qa(page, 'invoice-search').locator('input').fill('Иванов');
  await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('q=');
  await expect(qa(page, 'invoices-table')).toContainText('ИП Иванов');
  await expect(qa(page, 'invoices-table')).not.toContainText('ООО Ромашка');
  await expect(qa(page, 'invoices-active-count')).toContainText('1');
  await expect(qa(page, 'invoices-chip-q')).toBeVisible();

  await qa(page, 'invoices-chip-q').click();
  await expect(qa(page, 'invoices-active-count')).toContainText('0');
  await expect(qa(page, 'invoices-pagination')).toContainText('из 25');

  await selectGravityOption(page, 'invoice-kind-select', 'Дебиторка');
  await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('kind=receivable');
  await expect(qa(page, 'invoices-chip-kind')).toContainText('Дебиторка');

  await qa(page, 'invoice-preset-year').click();
  await expect(qa(page, 'invoices-chip-period')).toBeVisible();
  await qa(page, 'invoices-reset-filters').click();
  await expect(qa(page, 'invoices-active-count')).toContainText('0');

  await qa(page, 'invoices-filter-toggle').count();
  await qa(page, 'invoice-create-button').click();
  await expect(qa(page, 'invoice-auto-number')).toBeVisible();
  await expect(qa(page, 'invoice-auto-number').locator('input')).toHaveValue('СЧ-2612-0001');
  await expect(qa(page, 'invoice-number-input')).toHaveCount(0);
});

test('Invoices bulk selection and delete with confirmation', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', { invoices: INVOICES });
  await page.goto('/#/invoices');
  await expect(qa(page, 'invoices-table')).toBeVisible();

  await qa(page, 'invoice-select-1').click();
  await expect(qa(page, 'invoices-bulk-bar')).toContainText('Выбрано: 1');
  await qa(page, 'invoices-bulk-delete').click();
  await expect(qa(page, 'invoices-bulk-delete-confirm')).toBeVisible();
  await qa(page, 'invoices-bulk-delete-confirm').getByRole('button', { name: 'Удалить' }).click();
  await expect(qa(page, 'invoices-table')).not.toContainText('СЧ-2026-0001');
  await expect(qa(page, 'invoices-bulk-bar')).toHaveCount(0);
});

test('Invoices responsive layout and mobile cards', async ({ page }, testInfo) => {
  await login(page, 'admin', { invoices: INVOICES });
  for (const viewport of [
    { width: 1440, height: 1000 },
    { width: 1280, height: 900 },
    { width: 1024, height: 900 },
    { width: 768, height: 900 },
    { width: 375, height: 900 },
  ]) {
    await page.setViewportSize(viewport);
    await page.goto('/#/invoices');
    await expect(qa(page, 'invoices-filters')).toBeVisible();
    if (viewport.width <= 767) {
      await expect(qa(page, 'invoices-cards')).toBeVisible();
      await expect(qa(page, 'invoices-filters-toggle')).toBeVisible();
      await qa(page, 'invoices-filters-toggle').click();
      await expect(qa(page, 'invoice-search')).toBeVisible();
    } else {
      await expect(qa(page, 'invoices-table')).toBeVisible();
    }
    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow, `overflow ${viewport.width}`).toBeLessThanOrEqual(1);
    await page.screenshot({ path: testInfo.outputPath(`invoices-${viewport.width}.png`), fullPage: true });
  }
});
