/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Buffer } from 'node:buffer';
import { expect, test, type Locator, type Page } from '@playwright/test';
import {
  type ApiMockOptions,
  type MockAttachment,
  type MockAuditEntrySeed,
  type MockDealItemSeed,
  type MockDocumentSeed,
  type MockInvoice,
  type MockInvoiceItemInput,
  type MockInvoicePaymentSeed,
  type MockProduct,
  type MockVatInvoiceSeed,
} from './support/api-mock';
import { asKopecks } from '../src/finik/shared/lib/money';
import { login, qa, selectGravityOption } from './support/ui';

const WALLETS = [{ id: 1, name: 'Основной', currency: 'RUB', isActive: true }];
const COUNTERPARTIES = [{ id: 1, name: 'ООО Ромашка', isCustomer: true }];
const PRODUCTS: MockProduct[] = [
  {
    id: 1,
    name: 'Товар А',
    sku: 'SKU-001',
    unit: 'шт',
    isActive: true,
    costPrice: 10000,
    costPriceSet: true,
    salePrice: 50000,
    vatRate: 20,
    vatEnabled: true,
    quantity: 10,
  },
  {
    id: 2,
    name: 'Услуга Б',
    sku: 'SKU-002',
    unit: 'усл',
    isActive: true,
    costPrice: 0,
    costPriceSet: false,
    salePrice: 100000,
    vatRate: null,
    vatEnabled: false,
    quantity: 0,
  },
];

const BASE_ITEMS: MockInvoiceItemInput[] = [
  {
    invoiceId: 1,
    productId: 1,
    name: 'Разработка',
    unit: 'ч',
    quantity: '2',
    price: 50000,
    vatRate: 20,
    discountPercent: 0,
    sortOrder: 0,
  },
  {
    invoiceId: 1,
    name: 'Консультация',
    unit: 'шт',
    quantity: '1',
    price: 20000,
    vatRate: 10,
    discountPercent: 0,
    sortOrder: 10,
  },
];

function makeInvoice(overrides: Partial<MockInvoice> = {}): MockInvoice {
  return {
    id: 1,
    number: 'СЧ-2026-0001',
    counterpartyId: 1,
    counterpartyName: 'ООО Ромашка',
    contactId: 2,
    contactName: 'Иван Петров',
    contractId: 2,
    kind: 'receivable',
    status: 'sent',
    issuedAt: '2026-03-01',
    dueAt: '2099-12-31',
    amount: asKopecks(108000),
    paidAmount: asKopecks(0),
    outstanding: asKopecks(108000),
    currency: 'RUB',
    description: 'Основной счёт',
    projectId: null,
    legalEntityId: null,
    departmentId: null,
    createdAt: '2026-03-01T10:00:00+00:00',
    updatedAt: null,
    discountPercent: 10,
    subtotal: asKopecks(120000),
    lineDiscountAmount: asKopecks(0),
    invoiceDiscountAmount: asKopecks(12000),
    vatAmount: asKopecks(16636),
    totalAmount: asKopecks(108000),
    ...overrides,
  };
}

const BASE_INVOICE = makeInvoice();
const PAYMENT_INVOICE = makeInvoice({
  id: 2,
  number: 'СЧ-2026-0002',
  status: 'partially_paid',
  discountPercent: 0,
  subtotal: asKopecks(100000),
  invoiceDiscountAmount: asKopecks(0),
  vatAmount: asKopecks(0),
  totalAmount: asKopecks(100000),
  amount: asKopecks(100000),
  paidAmount: asKopecks(30000),
  outstanding: asKopecks(70000),
});

const PAYMENT_SEED: MockInvoicePaymentSeed[] = [
  {
    id: 1,
    invoiceId: 2,
    transactionId: 777,
    amount: asKopecks(30000),
    source: 'bank',
    method: 'modulbank',
    status: 'completed',
    paidAt: '2026-03-05',
    createdAt: '2026-03-05T10:00:00+00:00',
  },
];

function baseOptions(overrides: Partial<ApiMockOptions> = {}): ApiMockOptions {
  return {
    invoices: [BASE_INVOICE],
    invoiceItems: BASE_ITEMS,
    products: PRODUCTS,
    wallets: WALLETS,
    counterparties: COUNTERPARTIES,
    invoicePayments: [],
    invoiceVatInvoices: [],
    documents: [],
    attachments: [],
    ...overrides,
  };
}

function norm(text: string): string {
  return text.replace(/[\u00a0\u202f]/g, ' ').replace(/\s+/g, ' ').trim();
}

async function textOf(locator: Locator): Promise<string> {
  return norm(await locator.innerText());
}

async function expectText(locator: Locator, expected: string): Promise<void> {
  await expect.poll(async () => textOf(locator)).toContain(expected);
}

async function fillInput(root: Page | Locator, qaName: string, value: string): Promise<void> {
  const locator = root.locator(`[data-qa="${qaName}"]`).locator('input, textarea').first();
  await locator.fill(value);
}

async function closeToasts(page: Page): Promise<void> {
  const closeButtons = page.getByRole('button', { name: 'Закрыть' });
  for (let attempt = 0; attempt < 4; attempt += 1) {
    if ((await closeButtons.count()) === 0) return;
    await closeButtons.first().click({ force: true }).catch(() => undefined);
    await closeButtons
      .first()
      .waitFor({ state: 'hidden', timeout: 1000 })
      .catch(() => undefined);
  }
}

async function scrollToCenter(locator: Locator): Promise<void> {
  await locator.evaluate((element) => element.scrollIntoView({ block: 'center' }));
}

test('invoice card header, KPI summary, always-visible positions, details and tab navigation', async ({
  page,
  context,
}) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write']);
  await page.setViewportSize({ width: 1440, height: 1000 });
  const longDescription = `${'Длинное описание счёта для проверки сворачивания текста. '.repeat(6)}\nВторая строка\nТретья строка\nЧетвёртая строка\nПятая строка`;
  await login(
    page,
    'admin',
    baseOptions({
      invoices: [
        makeInvoice({
          description: longDescription,
          status: 'partially_paid',
          dueAt: '2020-01-01',
          paidAmount: asKopecks(30000),
          outstanding: asKopecks(78000),
        }),
      ],
    }),
  );
  await page.goto('/#/invoices/1');

  await expect(qa(page, 'invoice-detail-page')).toBeVisible();
  await expect(qa(page, 'invoice-breadcrumbs')).toContainText('Счета');
  const currentCrumb = qa(page, 'invoice-breadcrumbs').locator('[aria-current="page"]');
  await expect(currentCrumb).toHaveText('Счёт СЧ-2026-0001');
  await expectText(qa(page, 'invoice-detail-status'), 'Частично оплачен');
  await expect(qa(page, 'invoice-detail-page')).toContainText('ООО Ромашка · Иван Петров');
  await expect(qa(page, 'invoice-detail-page')).toContainText('просрочен на');

  // Header documents dropdown was removed.
  await expect(qa(page, 'invoice-documents-button')).toHaveCount(0);
  await expect(page.locator('[data-qa^="invoice-menu-"]')).toHaveCount(0);

  // KPI summary.
  await expect(qa(page, 'invoice-summary')).toBeVisible();
  await expectText(qa(page, 'invoice-kpi-total'), '1 080,00');
  await expectText(qa(page, 'invoice-kpi-paid'), '300,00');
  await expectText(qa(page, 'invoice-kpi-outstanding'), '780,00');
  await expectText(qa(page, 'invoice-kpi-due'), '01.01.2020');
  await expect(qa(page, 'invoice-overdue-badge')).toContainText(/Просрочено на \d+ (день|дня|дней)/);
  await expectText(qa(page, 'invoice-summary'), 'Скидка 120,00');
  await expectText(qa(page, 'invoice-summary'), 'НДС 166,36');
  const progress = page.getByRole('progressbar', { name: 'Прогресс оплаты счёта' });
  await expect(progress).toHaveAttribute('aria-valuenow', '28');
  await expect(progress).toHaveAttribute('aria-valuetext', /27,8% оплачено/);
  await expectText(qa(page, 'invoice-summary'), '27,8%');

  // No duplicate payment summary card below KPI cards.
  await expect(page.getByText('Оплата счёта', { exact: true })).toHaveCount(0);

  // Positions are always visible full-width between KPI summary and details/tabs grid.
  await expect(qa(page, 'invoice-positions-tab')).toBeVisible();
  await expect(qa(page, 'invoice-positions-tab').getByRole('heading', { name: 'Позиции' })).toBeVisible();
  await expect(qa(page, 'invoice-positions-count')).toHaveText('Позиций: 2 · Единиц: 3');
  await expect(qa(page, 'invoice-items-table').locator('tbody tr')).toHaveCount(2);
  const summaryRect = await qa(page, 'invoice-summary').boundingBox();
  const positionsRect = await qa(page, 'invoice-positions-tab').boundingBox();
  const detailsRect = await page.locator('[aria-label="Реквизиты счёта"]').boundingBox();
  const tabsRect = await page.locator('[data-qa="invoice-tabs"]').boundingBox();
  expect(summaryRect).not.toBeNull();
  expect(positionsRect).not.toBeNull();
  expect(detailsRect).not.toBeNull();
  expect(tabsRect).not.toBeNull();
  if (summaryRect && positionsRect && detailsRect && tabsRect) {
    expect(positionsRect.y).toBeGreaterThanOrEqual(summaryRect.y + summaryRect.height - 1);
    expect(detailsRect.y).toBeGreaterThanOrEqual(positionsRect.y + positionsRect.height - 1);
    expect(Math.abs(positionsRect.width - summaryRect.width)).toBeLessThanOrEqual(4);
    expect(tabsRect.x).toBeGreaterThan(detailsRect.x + detailsRect.width - 1);
    expect(Math.abs(tabsRect.y - detailsRect.y)).toBeLessThan(120);
  }

  // Prioritized details and copy action.
  await expect(qa(page, 'invoice-detail-number')).toContainText('СЧ-2026-0001');
  await expect(qa(page, 'invoice-detail-issued-at')).toContainText('01.03.2026');
  await expectText(qa(page, 'invoice-detail-due-at'), '01.01.2020');
  await expectText(qa(page, 'invoice-detail-due-at'), 'просрочено на');
  await expect(qa(page, 'invoice-detail-counterparty')).toContainText('ООО Ромашка');
  await expect(qa(page, 'invoice-detail-contact')).toContainText('Иван Петров');
  await expect(qa(page, 'invoice-detail-contract')).toContainText('№ 2');
  await expect(qa(page, 'invoice-detail-currency')).toContainText('RUB');
  await expect(qa(page, 'invoice-detail-kind')).toContainText('Дебиторка');
  await expect(qa(page, 'invoice-detail-status')).toContainText('Частично оплачен');
  await expect(qa(page, 'invoice-detail-created-at')).toContainText('01.03.2026 10:00');

  await qa(page, 'invoice-detail-number-copy').click();
  await expect(page.getByText(/Скопировано|Не удалось скопировать/).first()).toBeVisible();

  // Collapsible description.
  const descriptionToggle = qa(page, 'invoice-description-toggle');
  await expect(descriptionToggle).toHaveText('Показать полностью');
  await expect(descriptionToggle).toHaveAttribute('aria-expanded', 'false');
  await descriptionToggle.click();
  await expect(descriptionToggle).toHaveText('Свернуть');
  await expect(descriptionToggle).toHaveAttribute('aria-expanded', 'true');
  await expect(qa(page, 'invoice-description')).toContainText('Пятая строка');
  await descriptionToggle.click();
  await expect(descriptionToggle).toHaveText('Показать полностью');

  // Tabs: 3 tabs, payments default, URL sync, ARIA and keyboard navigation.
  const tablist = page.getByRole('tablist', { name: 'Разделы счёта' });
  await expect(tablist).toBeVisible();
  const tabs = tablist.getByRole('tab');
  await expect(tabs).toHaveCount(3);
  await expect(tabs).toHaveText(['Платежи', 'Документы', 'История']);
  await expect(qa(page, 'invoice-tab-payments')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'invoice-tab-positions')).toHaveCount(0);
  await expect(qa(page, 'invoice-tab-attachments')).toHaveCount(0);
  const paymentsPanel = page.getByRole('tabpanel', { name: 'Платежи' });
  await expect(paymentsPanel).toHaveAttribute('id', 'invoice-panel-payments');
  await expect(paymentsPanel).toBeVisible();

  await qa(page, 'invoice-tab-documents').click();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('tab=documents');
  await expect(qa(page, 'invoice-tab-documents')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'invoice-documents-tab')).toBeVisible();
  // Positions remain visible and editable above tab panels.
  await expect(qa(page, 'invoice-positions-tab')).toBeVisible();
  await expect(qa(page, 'invoice-items-table')).toBeVisible();

  await qa(page, 'invoice-tab-payments').click();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/invoices/1');
  await expect(qa(page, 'invoice-tab-payments')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'invoice-payments-tab')).toBeVisible();

  await qa(page, 'invoice-tab-payments').focus();
  await page.keyboard.press('ArrowRight');
  await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('tab=documents');
  await expect(qa(page, 'invoice-tab-documents')).toBeFocused();
  await expect(qa(page, 'invoice-tab-documents')).toHaveAttribute('aria-selected', 'true');

  await page.keyboard.press('End');
  await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('tab=history');
  await expect(qa(page, 'invoice-tab-history')).toBeFocused();
  await expect(qa(page, 'invoice-positions-tab')).toBeVisible();
  await page.keyboard.press('Home');
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/invoices/1');
  await expect(qa(page, 'invoice-tab-payments')).toHaveAttribute('aria-selected', 'true');

  // Direct URL tab deep link.
  await page.goto('/#/invoices/1?tab=documents');
  await expect(qa(page, 'invoice-tab-documents')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'invoice-documents-tab')).toBeVisible();
  await expect(qa(page, 'invoice-positions-tab')).toBeVisible();

  await closeToasts(page);
  // Counterparty navigation from details.
  await page.goto('/#/invoices/1');
  await qa(page, 'invoice-detail-counterparty').getByRole('button').click();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/counterparties/1');
});

test('inline edit: number and date save via Enter, cancel via Escape, persist after reload and update docs/PDF', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1280, height: 1000 });
  const documents: MockDocumentSeed[] = [
    {
      id: 10,
      number: 'DOC-OLD',
      kind: 'invoice',
      status: 'draft',
      issuedAt: '2026-03-01',
      invoiceId: 1,
      sourceEntityType: 'invoice',
      sourceEntityId: 1,
      title: 'Документ по счёту СЧ-2026-0001',
      amount: 108000,
    },
    {
      id: 11,
      number: 'ACT-OLD',
      kind: 'act',
      status: 'draft',
      issuedAt: '2026-03-01',
      invoiceId: 1,
      sourceEntityType: 'invoice',
      sourceEntityId: 1,
      title: 'Акт по счёту',
      amount: 108000,
    },
    {
      id: 12,
      number: 'UPD-OLD',
      kind: 'upd',
      status: 'draft',
      issuedAt: '2026-03-01',
      invoiceId: 1,
      sourceEntityType: 'invoice',
      sourceEntityId: 1,
      title: 'УПД по счёту',
      amount: 108000,
    },
  ];
  await login(page, 'admin', baseOptions({ invoices: [BASE_INVOICE], documents }));
  await page.goto('/#/invoices/1');
  await expect(qa(page, 'invoice-detail-page')).toBeVisible();

  // Edit number: Escape cancels and restores the previous value.
  await qa(page, 'invoice-inline-number-value').click();
  const numberInput = qa(page, 'invoice-inline-number-input').locator('input').first();
  await expect(numberInput).toBeVisible();
  await numberInput.fill('СЧ-2026-9999');
  await numberInput.press('Escape');
  await expect(qa(page, 'invoice-inline-number-input')).toHaveCount(0);
  await expect(qa(page, 'invoice-detail-number')).toContainText('СЧ-2026-0001');

  // Edit number: Enter saves and updates header/breadcrumbs/copy.
  await qa(page, 'invoice-inline-number-edit').click();
  await numberInput.fill('СЧ-2026-0100');
  await numberInput.press('Enter');
  await expect(page.getByText('Номер счёта обновлён').first()).toBeVisible();
  await expect(qa(page, 'invoice-breadcrumbs')).toContainText('Счёт СЧ-2026-0100');
  await expect(page.locator('h1')).toBeVisible();
  await expect(qa(page, 'invoice-detail-page')).toContainText('Счёт СЧ-2026-0100');

  // Edit date: calendar selection saves, header and due date remain consistent.
  await qa(page, 'invoice-inline-date-edit').click();
  const dateInput = qa(page, 'invoice-inline-date-input').locator('input').first();
  await expect(dateInput).toBeVisible();
  await qa(page, 'invoice-inline-date-input').locator('button[aria-haspopup="dialog"]').click();
  await page.getByRole('button', { name: /(15 марта 2026|March 15, 2026)/ }).click();
  await expect(page.getByText('Дата счёта обновлена').first()).toBeVisible();
  await expect(qa(page, 'invoice-detail-issued-at')).toContainText('15.03.2026');
  await expect(qa(page, 'invoice-detail-page')).toContainText('от 15.03.2026');
  await expect(qa(page, 'invoice-detail-due-at')).toContainText('31.12.2099');

  // Reload persists values; edit modal opens with the same invoice.
  await page.reload();
  await expect(qa(page, 'invoice-detail-number')).toContainText('СЧ-2026-0100');
  await expect(qa(page, 'invoice-detail-issued-at')).toContainText('15.03.2026');
  await qa(page, 'invoice-edit-button').click();
  const editDialog = qa(page, 'invoice-form-dialog');
  await expect(editDialog).toBeVisible();
  await expect(editDialog.locator('[data-qa="invoice-number-input"] input')).toHaveValue('СЧ-2026-0100');
  await editDialog.getByRole('button', { name: 'Отмена' }).click();
  await expect(editDialog).toBeHidden();

  // Documents tab shows the current invoice number and date for all linked documents.
  await qa(page, 'invoice-tab-documents').click();
  const row = qa(page, 'invoice-document-row-10');
  await expect(row).toContainText('СЧ-2026-0100');
  await expect(row).toContainText('Документ по счёту СЧ-2026-0100');
  await expect(row).not.toContainText('СЧ-2026-0001');
  await expect(row.locator('td[data-label="Дата"]')).toHaveText('15.03.2026');
  for (const id of [11, 12]) {
    const linkedRow = qa(page, `invoice-document-row-${id}`);
    await expect(linkedRow.locator('td[data-label="Дата"]')).toHaveText('15.03.2026');
    await expect(linkedRow).not.toContainText('01.03.2026');
  }

  const downloadPromise = page.waitForEvent('download');
  await row.locator('[data-qa^="invoice-doc-pdf-"]').click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toBe('Счет СЧ-2026-0100 от 15.03.2026.pdf');

  const actDownloadPromise = page.waitForEvent('download');
  await qa(page, 'invoice-doc-pdf-11').click();
  const actDownload = await actDownloadPromise;
  expect(actDownload.suggestedFilename()).toBe('Акт ACT-OLD от 15.03.2026.pdf');

  const updDownloadPromise = page.waitForEvent('download');
  await qa(page, 'invoice-doc-pdf-12').click();
  const updDownload = await updDownloadPromise;
  expect(updDownload.suggestedFilename()).toBe('УПД UPD-OLD от 15.03.2026.pdf');
});

test('manually edited act date stays authoritative in Documents tab and PDF after invoice date edit', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1280, height: 1000 });
  const documents: MockDocumentSeed[] = [
    {
      id: 11,
      number: '110',
      kind: 'act',
      status: 'draft',
      issuedAt: '2026-12-31',
      invoiceId: 1,
      sourceEntityType: 'invoice',
      sourceEntityId: 1,
      title: 'Документ по счёту 132',
      amount: 108000,
    },
  ];
  await login(
    page,
    'admin',
    baseOptions({
      invoices: [makeInvoice({ number: '132', issuedAt: '2027-01-01', dueAt: '2027-01-08' })],
      documents,
    }),
  );
  await page.goto('/#/invoices/1?tab=documents');
  const row = qa(page, 'invoice-document-row-11');
  await expect(row).toContainText('110');
  await expect(row.locator('td[data-label="Дата"]')).toHaveText('31.12.2026');
  const downloadPromise = page.waitForEvent('download');
  await qa(page, 'invoice-doc-pdf-11').click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toBe('Акт 110 от 31.12.2026.pdf');
});

test('legacy invoice tab URLs redirect: positions/items -> payments, attachments -> documents', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', baseOptions());

  await page.goto('/#/invoices/1?tab=positions');
  await expect(qa(page, 'invoice-tab-payments')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'invoice-payments-tab')).toBeVisible();
  await expect(qa(page, 'invoice-positions-tab')).toBeVisible();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/invoices/1');

  await page.evaluate(() => {
    window.history.replaceState(null, '', '#/invoices/1?tab=items');
    window.dispatchEvent(new HashChangeEvent('hashchange'));
  });
  await expect(qa(page, 'invoice-tab-payments')).toHaveAttribute('aria-selected', 'true');
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/invoices/1');

  await page.goto('/#/invoices/1?tab=items');
  // Reload models opening a legacy bookmark in a fresh document.
  await page.reload();
  await expect(qa(page, 'invoice-tab-payments')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'invoice-payments-tab')).toBeVisible();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/invoices/1');

  await page.goto('/#/invoices/1?tab=attachments');
  await expect(qa(page, 'invoice-tab-documents')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'invoice-documents-tab')).toBeVisible();
  await expect(qa(page, 'invoice-uploads-section')).toBeVisible();
  await expect(qa(page, 'attachments-panel')).toBeVisible();
  await expect(qa(page, 'invoice-tab-attachments')).toHaveCount(0);
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/invoices/1?tab=documents');
});

test('positions editing: manual and catalog items, discounts, live totals, dirty KPI preview, save and persistence', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  const requestLog: string[] = [];
  await login(page, 'admin', baseOptions({ requestLog }));
  await page.goto('/#/invoices/1');

  await expect(qa(page, 'invoice-positions-tab')).toBeVisible();
  await expect(qa(page, 'invoice-positions-count')).toHaveText('Позиций: 2 · Единиц: 3');
  await expect(qa(page, 'invoice-items-table').locator('tbody tr')).toHaveCount(2);
  await expectText(qa(page, 'invoice-totals-subtotal'), '1 200,00');
  await expectText(qa(page, 'invoice-totals-line-discount'), '0,00');
  await expectText(qa(page, 'invoice-totals-invoice-discount'), '−120,00');
  await expectText(qa(page, 'invoice-totals-vat'), '166,36');
  await expectText(qa(page, 'invoice-totals-total'), '1 080,00');
  await expectText(qa(page, 'invoice-totals-paid'), '0,00');
  await expectText(qa(page, 'invoice-totals-remaining'), '1 080,00');
  // Save/Cancel and the dirty indicator render only when the draft is dirty.
  await expect(qa(page, 'invoice-items-save')).toHaveCount(0);
  await expect(qa(page, 'invoice-items-discard')).toHaveCount(0);
  await expect(qa(page, 'invoice-summary-dirty')).toHaveCount(0);

  // Manual line.
  await qa(page, 'invoice-item-add').click();
  await expect(qa(page, 'invoice-item-row-2')).toBeVisible();
  await fillInput(page, 'invoice-item-name-2', 'Доп. работа');
  await fillInput(page, 'invoice-item-quantity-2', '2');
  await fillInput(page, 'invoice-item-price-2', '100');
  await fillInput(page, 'invoice-item-discount-2', '5');
  await selectGravityOption(page, 'invoice-item-vat-2', 'НДС 20%');

  await expect(qa(page, 'invoice-positions-count')).toHaveText('Позиций: 3 · Единиц: 5');
  await expectText(qa(page, 'invoice-item-amount-2'), '171,00');
  await expectText(qa(page, 'invoice-totals-subtotal'), '1 400,00');
  await expectText(qa(page, 'invoice-totals-line-discount'), '−10,00');
  await expectText(qa(page, 'invoice-totals-invoice-discount'), '−139,00');
  await expectText(qa(page, 'invoice-totals-vat'), '194,86');
  await expectText(qa(page, 'invoice-totals-total'), '1 251,00');
  await expectText(qa(page, 'invoice-totals-remaining'), '1 251,00');
  const dirtyIndicator = qa(page, 'invoice-summary-dirty');
  await expect(dirtyIndicator).toBeVisible();
  await expect(dirtyIndicator).toHaveAttribute('role', 'status');
  await expect(dirtyIndicator).toHaveText('Есть несохранённые изменения');
  await expectText(qa(page, 'invoice-kpi-total'), '1 251,00');
  await expectText(qa(page, 'invoice-kpi-outstanding'), '1 251,00');
  await expect(qa(page, 'invoice-items-save')).toBeVisible();
  await expect(qa(page, 'invoice-items-save')).toBeEnabled();
  await expect(qa(page, 'invoice-items-discard')).toBeVisible();
  await expect(qa(page, 'invoice-items-discard')).toBeEnabled();

  // Catalog line.
  const catalogTrigger = page
    .locator('[data-qa="invoice-item-product"][role="combobox"], [data-qa="invoice-item-product"] [role="combobox"]')
    .first();
  await catalogTrigger.click();
  await page.keyboard.type('Товар');
  const listbox = page.locator('[role="listbox"]').filter({ visible: true });
  await expect(listbox).toBeVisible();
  const productOption = listbox.locator('[role="option"]', { hasText: 'Товар А' }).first();
  await expect(productOption).toBeVisible({ timeout: 5000 });
  await productOption.click({ force: true });
  await expect(listbox).toBeHidden().catch(() => undefined);
  await expect(qa(page, 'invoice-items-table').locator('tbody tr')).toHaveCount(4);
  await expect(qa(page, 'invoice-positions-count')).toHaveText('Позиций: 4 · Единиц: 6');
  // Product default: qty 1, price 500,00, VAT 20%, discount 0.
  await expect(qa(page, 'invoice-item-name-3')).toBeVisible();

  // Save persists to mock and reload shows saved totals.
  await qa(page, 'invoice-items-save').click();
  await expect(page.getByText('Позиции счёта сохранены').first()).toBeVisible();
  await expect.poll(() => requestLog.some((entry) => entry.startsWith('PUT /invoices/1/items'))).toBe(true);
  await expect(qa(page, 'invoice-summary-dirty')).toHaveCount(0);
  await expect(qa(page, 'invoice-items-save')).toHaveCount(0);
  await expect(qa(page, 'invoice-items-discard')).toHaveCount(0);
  await expectText(qa(page, 'invoice-kpi-total'), '1 701,00');

  await page.reload();
  await expect(qa(page, 'invoice-positions-tab')).toBeVisible();
  await expect(qa(page, 'invoice-items-table').locator('tbody tr')).toHaveCount(4);
  await expect(qa(page, 'invoice-item-name-2').locator('input')).toHaveValue('Доп. работа');
  await expect(qa(page, 'invoice-item-price-2').locator('input')).toHaveValue('100,00');
  await expectText(qa(page, 'invoice-totals-total'), '1 701,00');
  await expectText(qa(page, 'invoice-kpi-total'), '1 701,00');
});

test('positions empty state, validation errors, discard and unsaved changes leave guard', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 1000 });
  const emptyInvoice = makeInvoice({
    id: 3,
    number: 'СЧ-2026-0003',
    discountPercent: 0,
    subtotal: asKopecks(50000),
    invoiceDiscountAmount: asKopecks(0),
    vatAmount: asKopecks(0),
    totalAmount: asKopecks(50000),
    amount: asKopecks(50000),
    outstanding: asKopecks(50000),
  });
  await login(page, 'admin', baseOptions({ invoices: [emptyInvoice], invoiceItems: [] }));
  await page.goto('/#/invoices/3');

  await expect(qa(page, 'invoice-items-empty')).toBeVisible();
  await expect(qa(page, 'invoice-items-empty')).toContainText('Позиций пока нет');
  await expect(qa(page, 'invoice-positions-count')).toHaveText('Позиций: 0 · Единиц: 0');
  // Empty state has a single primary add CTA; header add appears only once rows exist.
  await expect(qa(page, 'invoice-items-empty-add')).toBeVisible();
  await expect(qa(page, 'invoice-item-add')).toHaveCount(0);
  await expect(qa(page, 'invoice-item-product')).toBeVisible();
  await expectText(qa(page, 'invoice-totals-total'), '500,00');
  await qa(page, 'invoice-items-empty-add').click();
  await expect(qa(page, 'invoice-item-row-0')).toBeVisible();
  await expect(qa(page, 'invoice-items-empty')).toHaveCount(0);
  await expect(qa(page, 'invoice-item-add')).toBeVisible();

  await fillInput(page, 'invoice-item-name-0', 'Проверка');
  await fillInput(page, 'invoice-item-quantity-0', '0');
  await fillInput(page, 'invoice-item-price-0', '-5');
  await expect(qa(page, 'invoice-items-save')).toBeVisible();
  await qa(page, 'invoice-items-save').click();

  await expect(page.getByText('Количество > 0, до 4 знаков после запятой')).toBeVisible();
  await expect(page.getByText('Цена должна быть неотрицательным числом')).toBeVisible();
  await expect(qa(page, 'invoice-items-error')).toHaveCount(0);

  // Fix line, verify dirty preview, then discard resets draft and action buttons.
  await fillInput(page, 'invoice-item-quantity-0', '1');
  await fillInput(page, 'invoice-item-price-0', '100');
  await expect(qa(page, 'invoice-summary-dirty')).toBeVisible();
  await expectText(qa(page, 'invoice-kpi-total'), '100,00');
  await expect(qa(page, 'invoice-items-save')).toBeVisible();
  await expect(qa(page, 'invoice-items-discard')).toBeVisible();
  await qa(page, 'invoice-items-discard').click();
  await expect(qa(page, 'invoice-items-empty')).toBeVisible();
  await expect(qa(page, 'invoice-summary-dirty')).toHaveCount(0);
  await expect(qa(page, 'invoice-items-save')).toHaveCount(0);
  await expect(qa(page, 'invoice-items-discard')).toHaveCount(0);
  await expectText(qa(page, 'invoice-kpi-total'), '500,00');

  // Dirty draft survives tab switches without a tab-switch dialog.
  await qa(page, 'invoice-items-empty-add').click();
  await fillInput(page, 'invoice-item-name-0', 'Проверка 2');
  await fillInput(page, 'invoice-item-price-0', '100');
  await expect(qa(page, 'invoice-summary-dirty')).toBeVisible();
  await expect(qa(page, 'invoice-items-save')).toBeVisible();
  await qa(page, 'invoice-tab-documents').click();
  await expect(qa(page, 'invoice-tab-documents')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'invoice-unsaved-tab-dialog')).toHaveCount(0);
  await expect(qa(page, 'invoice-unsaved-leave-dialog')).toHaveCount(0);
  await expect(qa(page, 'invoice-positions-tab')).toBeVisible();
  await expect(qa(page, 'invoice-summary-dirty')).toBeVisible();
  await expect(qa(page, 'invoice-items-save')).toBeVisible();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('tab=documents');

  await qa(page, 'invoice-tab-payments').click();
  await expect(qa(page, 'invoice-tab-payments')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'invoice-payments-tab')).toBeVisible();
  await expect(qa(page, 'invoice-positions-tab')).toBeVisible();
  await expect(qa(page, 'invoice-summary-dirty')).toBeVisible();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/invoices/3');

  // Navigation away from the dirty card asks for confirmation.
  await qa(page, 'invoice-breadcrumbs').getByRole('link', { name: 'Счета' }).click();
  const leaveDialog = qa(page, 'invoice-unsaved-leave-dialog');
  await expect(leaveDialog).toBeVisible();
  await expect(leaveDialog).toContainText('Покинуть карточку счёта?');
  await expect(leaveDialog).toContainText('В позициях счёта есть несохранённые изменения. Они будут потеряны.');
  await leaveDialog.getByRole('button', { name: 'Остаться' }).click();
  await expect(leaveDialog).toBeHidden();
  await expect(qa(page, 'invoice-detail-page')).toBeVisible();
  await expect(qa(page, 'invoice-summary-dirty')).toBeVisible();

  await qa(page, 'invoice-back-button').click();
  await expect(leaveDialog).toBeVisible();
  await leaveDialog.getByRole('button', { name: 'Покинуть' }).click();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/invoices');
});

test('positions paid-amount floor is shown and enforced by mock', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  const paidInvoice = makeInvoice({
    id: 4,
    number: 'СЧ-2026-0004',
    status: 'partially_paid',
    dueAt: '2099-12-31',
    paidAmount: asKopecks(80000),
    outstanding: asKopecks(20000),
    discountPercent: 0,
    subtotal: asKopecks(100000),
    invoiceDiscountAmount: asKopecks(0),
    vatAmount: asKopecks(0),
    totalAmount: asKopecks(100000),
    amount: asKopecks(100000),
  });
  await login(
    page,
    'admin',
    baseOptions({
      invoices: [paidInvoice],
      invoiceItems: [
        {
          invoiceId: 4,
          name: 'Товар',
          unit: 'шт',
          quantity: '1',
          price: 100000,
          vatRate: null,
          discountPercent: 0,
          sortOrder: 0,
        },
      ],
    }),
  );
  await page.goto('/#/invoices/4');
  await expect(qa(page, 'invoice-positions-tab')).toBeVisible();
  await expect(qa(page, 'invoice-items-save')).toHaveCount(0);
  await fillInput(page, 'invoice-discount-percent', '30');
  await expect(qa(page, 'invoice-positions-tab')).toBeVisible();
  await expect(qa(page, 'invoice-summary-dirty')).toBeVisible();
  await expect(qa(page, 'invoice-items-save')).toBeVisible();
  await expect(qa(page, 'invoice-totals-below-paid')).toBeVisible();
  await expect(qa(page, 'invoice-totals-below-paid')).toContainText('меньше оплаченной суммы');
  await qa(page, 'invoice-items-save').click();
  await expect(qa(page, 'invoice-items-error')).toContainText('меньше оплаченной суммы');
  await expect(qa(page, 'invoice-items-error')).toContainText('800,00');

  const response = await page.evaluate(async () => {
    const res = await fetch('/finik-api/invoices/4', {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ amount: 5000 }),
    });
    return { status: res.status, body: (await res.json()) as { error_message?: string } };
  });
  expect(response.status).toBe(422);
  expect(response.body.error_message).toContain('меньше оплаченной суммы');
});

test('paid invoice shows positions read-only with reason and without edit actions', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  const paidInvoice = makeInvoice({
    id: 6,
    number: 'СЧ-2026-0006',
    status: 'paid',
    dueAt: '2099-12-31',
    paidAmount: asKopecks(108000),
    outstanding: asKopecks(0),
  });
  await login(
    page,
    'admin',
    baseOptions({
      invoices: [paidInvoice],
      invoiceItems: BASE_ITEMS.map((item) => ({ ...item, invoiceId: 6 })),
    }),
  );
  await page.goto('/#/invoices/6');

  await expect(qa(page, 'invoice-positions-readonly')).toBeVisible();
  await expect(qa(page, 'invoice-positions-readonly')).toContainText(
    'Оплаченный или отменённый счёт нельзя редактировать.',
  );
  await expect(qa(page, 'invoice-items-table').locator('tbody tr')).toHaveCount(2);
  await expect(qa(page, 'invoice-items-table').locator('input')).toHaveCount(0);
  await expect(qa(page, 'invoice-item-add')).toHaveCount(0);
  await expect(qa(page, 'invoice-item-product')).toHaveCount(0);
  await expect(qa(page, 'invoice-items-save')).toHaveCount(0);
});

test('positions load from deal lazily with overwrite confirmation, draft preview and save', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1280, height: 1000 });
  const requestLog: string[] = [];
  const dealInvoice = makeInvoice({
    id: 5,
    number: 'СЧ-2026-0005',
    dealId: 1,
    discountPercent: 0,
    lineDiscountAmount: asKopecks(0),
    invoiceDiscountAmount: asKopecks(0),
    subtotal: asKopecks(120000),
    totalAmount: asKopecks(120000),
    amount: asKopecks(120000),
    outstanding: asKopecks(120000),
  });
  const dealItems: MockDealItemSeed[] = [
    {
      id: 1,
      dealId: 1,
      name: 'Позиция сделки 1',
      unit: 'шт',
      quantity: '2',
      price: 30000,
      discountPercent: 5,
      vatRate: 20,
      sortOrder: 0,
    },
    {
      id: 2,
      dealId: 1,
      name: 'Позиция сделки 2',
      unit: 'усл',
      quantity: '1',
      price: 10000,
      vatRate: null,
      sortOrder: 10,
    },
  ];
  await login(
    page,
    'admin',
    baseOptions({
      requestLog,
      invoices: [dealInvoice],
      invoiceItems: BASE_ITEMS.map((item) => ({ ...item, invoiceId: 5 })),
      dealItems,
    }),
  );
  await page.goto('/#/invoices/5');

  await expect(qa(page, 'invoice-items-table').locator('tbody tr')).toHaveCount(2);
  await expect(qa(page, 'invoice-deal-load-button')).toBeVisible();
  expect(requestLog.some((entry) => entry.startsWith('GET /deals/1/items'))).toBe(false);

  // Cancel overwrite keeps current draft untouched.
  await qa(page, 'invoice-deal-load-button').click();
  const dealDialog = qa(page, 'invoice-deal-items-dialog');
  await expect(dealDialog).toBeVisible();
  await expect(dealDialog).toContainText(
    'Текущие позиции счёта будут заменены позициями сделки № 1 (2 поз.).',
  );
  await expect
    .poll(() => requestLog.some((entry) => entry.startsWith('GET /deals/1/items')))
    .toBe(true);
  await dealDialog.getByRole('button', { name: 'Отмена' }).click();
  await expect(dealDialog).toBeHidden();
  await expect(qa(page, 'invoice-item-name-0').locator('input')).toHaveValue('Разработка');
  await expect(qa(page, 'invoice-summary-dirty')).toHaveCount(0);
  await expect(qa(page, 'invoice-items-save')).toHaveCount(0);

  // Confirm overwrite replaces the draft with deal lines.
  await qa(page, 'invoice-deal-load-button').click();
  await expect(dealDialog).toBeVisible();
  await expect(dealDialog).toContainText('Текущие позиции счёта будут заменены позициями сделки');
  await dealDialog.getByRole('button', { name: 'Загрузить' }).click();
  await expect(dealDialog).toBeHidden();

  await expect(qa(page, 'invoice-items-table').locator('tbody tr')).toHaveCount(2);
  await expect(qa(page, 'invoice-item-name-0').locator('input')).toHaveValue('Позиция сделки 1');
  await expect(qa(page, 'invoice-item-name-1').locator('input')).toHaveValue('Позиция сделки 2');
  await expect(qa(page, 'invoice-item-quantity-0').locator('input')).toHaveValue('2');
  await expect(qa(page, 'invoice-item-price-0').locator('input')).toHaveValue('300,00');
  await expect(qa(page, 'invoice-item-discount-0').locator('input')).toHaveValue('5');
  await expect(qa(page, 'invoice-positions-count')).toHaveText('Позиций: 2 · Единиц: 3');
  await expect(qa(page, 'invoice-summary-dirty')).toBeVisible();
  await expect(qa(page, 'invoice-items-save')).toBeVisible();
  await expect(qa(page, 'invoice-items-discard')).toBeVisible();
  await expectText(qa(page, 'invoice-totals-subtotal'), '700,00');
  await expectText(qa(page, 'invoice-totals-line-discount'), '−30,00');
  await expectText(qa(page, 'invoice-totals-invoice-discount'), '0,00');
  await expectText(qa(page, 'invoice-totals-vat'), '95,00');
  await expectText(qa(page, 'invoice-totals-total'), '670,00');
  await expectText(qa(page, 'invoice-kpi-total'), '670,00');
  await expectText(qa(page, 'invoice-kpi-outstanding'), '670,00');

  await qa(page, 'invoice-items-save').click();
  await expect(page.getByText('Позиции счёта сохранены').first()).toBeVisible();
  await expect
    .poll(() => requestLog.some((entry) => entry.startsWith('PUT /invoices/5/items')))
    .toBe(true);
  await expect(qa(page, 'invoice-summary-dirty')).toHaveCount(0);
  await expect(qa(page, 'invoice-items-save')).toHaveCount(0);

  await page.reload();
  await expect(qa(page, 'invoice-items-table').locator('tbody tr')).toHaveCount(2);
  await expect(qa(page, 'invoice-item-name-0').locator('input')).toHaveValue('Позиция сделки 1');
  await expectText(qa(page, 'invoice-totals-total'), '670,00');
  await expectText(qa(page, 'invoice-kpi-total'), '670,00');
});
test('payments tab: bank source, modal validation, partial and full payment update KPI and history', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1280, height: 1000 });
  await login(
    page,
    'admin',
    baseOptions({
      invoices: [PAYMENT_INVOICE],
      invoiceItems: [],
      invoicePayments: PAYMENT_SEED,
    }),
  );
  await page.goto('/#/invoices/2?tab=payments');

  await expect(qa(page, 'invoice-payments-tab')).toBeVisible();
  await expect(qa(page, 'invoice-payments-table')).toBeVisible();
  await expect(qa(page, 'invoice-payment-row-1')).toContainText('300,00');
  await expect(qa(page, 'invoice-payment-source-1')).toHaveText('Банк');
  await expect(qa(page, 'invoice-payment-transaction-1')).toHaveAttribute(
    'href',
    '#/transactions/777',
  );
  await expectText(qa(page, 'invoice-kpi-paid'), '300,00');
  await expectText(qa(page, 'invoice-kpi-outstanding'), '700,00');
  await expectText(qa(page, 'invoice-detail-status'), 'Частично оплачен');

  // Open modal from header.
  await qa(page, 'invoice-pay-button').click();
  const dialog = qa(page, 'invoice-payment-dialog');
  await expect(dialog).toBeVisible();
  await expectText(qa(page, 'invoice-payment-outstanding'), '700,00');

  await selectGravityOption(page, 'invoice-payment-wallet-select', 'Основной (RUB)', dialog);
  await fillInput(dialog, 'invoice-payment-amount-input', '800');
  await dialog.getByRole('button', { name: 'Зарегистрировать' }).click();
  await expect(dialog.getByText(/Сумма превышает остаток к оплате/)).toBeVisible();
  await expect(dialog).toBeVisible();

  // Partial payment.
  await fillInput(dialog, 'invoice-payment-amount-input', '400');
  await dialog.getByRole('button', { name: 'Зарегистрировать' }).click();
  await expect(dialog).toBeHidden();
  await expect(page.getByText('Платёж зарегистрирован').first()).toBeVisible();
  await expect(qa(page, 'invoice-payment-row-2')).toContainText('400,00');
  await expectText(qa(page, 'invoice-kpi-paid'), '700,00');
  await expectText(qa(page, 'invoice-kpi-outstanding'), '300,00');
  await expectText(qa(page, 'invoice-detail-status'), 'Частично оплачен');
  await expect(page.getByRole('progressbar', { name: 'Прогресс оплаты счёта' })).toHaveAttribute(
    'aria-valuenow',
    '70',
  );

  // Full payment via tab button.
  await qa(page, 'invoice-payment-add-button').click();
  await expect(dialog).toBeVisible();
  await expectText(qa(page, 'invoice-payment-outstanding'), '300,00');
  await selectGravityOption(page, 'invoice-payment-wallet-select', 'Основной (RUB)', dialog);
  await fillInput(dialog, 'invoice-payment-amount-input', '300');
  await dialog.getByRole('button', { name: 'Зарегистрировать' }).click();
  await expect(dialog).toBeHidden();
  await expectText(qa(page, 'invoice-kpi-paid'), '1 000,00');
  await expectText(qa(page, 'invoice-kpi-outstanding'), 'Оплачен полностью');
  await expectText(qa(page, 'invoice-detail-status'), 'Оплачен');
  await expect(page.getByRole('progressbar', { name: 'Прогресс оплаты счёта' })).toHaveAttribute(
    'aria-valuenow',
    '100',
  );
  await expect(qa(page, 'invoice-pay-button')).toHaveCount(0);
  await expect(qa(page, 'invoice-payment-add-button')).toHaveCount(0);

  // Payment was written to history.
  await qa(page, 'invoice-tab-history').click();
  await expect(qa(page, 'audit-history-table')).toBeVisible();
  await expect(qa(page, 'audit-history-table')).toContainText('Изменение');
  await expect(qa(page, 'audit-history-table')).toContainText('Статус');
});

test('documents tab: linked documents, PDF, generation, VAT invoice dialog and navigation', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  const documents: MockDocumentSeed[] = [
    {
      id: 10,
      number: 'UPD-СЧ-2026-0001',
      kind: 'upd',
      status: 'signed',
      issuedAt: '2026-03-05',
      invoiceId: 1,
      sourceEntityType: 'invoice',
      sourceEntityId: 1,
      contractId: 2,
      title: 'УПД по счёту',
      amount: 108000,
    },
    {
      id: 11,
      number: 'ACT-СЧ-2026-0001',
      kind: 'act',
      status: 'draft',
      issuedAt: '2026-03-05',
      invoiceId: 1,
      sourceEntityType: 'invoice',
      sourceEntityId: 1,
      contractId: 2,
      title: 'Акт по счёту',
      amount: 108000,
    },
    {
      id: 12,
      number: 'CONTRACT-2',
      kind: 'contract',
      status: 'ready',
      issuedAt: '2026-03-01',
      invoiceId: 1,
      sourceEntityType: 'invoice',
      sourceEntityId: 1,
      contractId: 2,
      title: 'Договор № 2',
      amount: 108000,
    },
  ];
  const vatInvoices: MockVatInvoiceSeed[] = [
    {
      id: 5,
      number: 'СФ-2026-0005',
      kind: 'sale',
      status: 'issued',
      issuedAt: '2026-03-06',
      counterpartyId: 1,
      invoiceId: 1,
      netAmount: 90000,
      vatRate: 20,
    },
  ];
  await login(
    page,
    'admin',
    baseOptions({
      invoices: [BASE_INVOICE],
      documents,
      invoiceVatInvoices: vatInvoices,
    }),
  );
  await page.goto('/#/invoices/1?tab=documents');
  await expect(qa(page, 'invoice-tab-documents')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'invoice-documents-tab')).toBeVisible();

  // Унифицированный блок сформированных документов.
  await expect(page.getByRole('heading', { name: 'Печатные формы' })).toHaveCount(0);
  await expect(page.getByRole('heading', { name: 'Счета-фактуры' })).toHaveCount(0);
  await expect(qa(page, 'invoice-doc-invoice-pdf')).toHaveCount(0);
  await expect(qa(page, 'invoice-doc-act-pdf')).toHaveCount(0);
  await expect(qa(page, 'invoice-doc-contract-row')).toHaveCount(0);
  await expect(qa(page, 'invoice-vat-table')).toHaveCount(0);
  await expect(qa(page, 'invoice-vat-create-button')).toHaveCount(0);
  const templatesLink = qa(page, 'invoice-documents-templates-link');
  await expect(templatesLink).toBeVisible();
  await expect(templatesLink).toHaveAttribute('href', '#/settings?tab=templates');

  const docsTable = qa(page, 'invoice-documents-table');
  await expect(docsTable).toBeVisible();
  await expect(qa(page, 'invoice-document-row-10')).toContainText('UPD-СЧ-2026-0001');
  await expect(qa(page, 'invoice-document-row-10')).toContainText('Подписан');
  await expect(qa(page, 'invoice-document-row-11')).toContainText('Акт по счёту');
  await expect(qa(page, 'invoice-document-row-12')).toContainText('CONTRACT-2');
  await expect(qa(page, 'invoice-vat-row-5')).toContainText('СФ-2026-0005');
  await expect(qa(page, 'invoice-vat-row-5')).toContainText('Счёт-фактура');
  await expect(qa(page, 'invoice-vat-row-5')).toContainText('Выставлен');
  await expectText(qa(page, 'invoice-vat-row-5'), '1 080,00');
  await expect(qa(page, 'invoice-doc-open-10')).toBeVisible();
  await expect(qa(page, 'invoice-doc-pdf-10')).toBeVisible();
  await expect(qa(page, 'invoice-vat-open-5')).toBeVisible();
  await expect(qa(page, 'invoice-vat-pdf-5')).toBeVisible();

  const actDownloadPromise = page.waitForEvent('download');
  await qa(page, 'invoice-doc-pdf-11').click();
  const actDownload = await actDownloadPromise;
  expect(actDownload.suggestedFilename()).toMatch(/\.pdf$/);
  await expect(page.getByText('Акт: PDF скачан').first()).toBeVisible();
  await closeToasts(page);

  const generateMenu = qa(page, 'invoice-doc-generate-menu');
  await expect(qa(page, 'invoice-doc-generate-invoice')).toHaveCount(0);
  await scrollToCenter(generateMenu);
  await generateMenu.click();
  await expect(qa(page, 'invoice-doc-generate-invoice')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-act')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-upd')).toContainText('Сформировать заново');
  await expect(qa(page, 'invoice-doc-generate-contract')).toContainText('Сформировать заново');
  await expect(qa(page, 'invoice-doc-generate-vat-invoice')).toContainText('Создать счёт-фактуру');

  const rowsBefore = await docsTable.locator('tbody tr').count();
  await qa(page, 'invoice-doc-generate-invoice').click();
  await expect(page.getByText('Счёт сформирован').first()).toBeVisible();
  await expect(docsTable.locator('tbody tr')).toHaveCount(rowsBefore + 1);
  const invoiceDocRow = docsTable
    .locator('[data-qa^="invoice-document-row-"]')
    .filter({ hasText: 'Документ по счёту СЧ-2026-0001' });
  await expect(invoiceDocRow).toContainText('Счёт');
  await expect(invoiceDocRow.locator('[data-qa^="invoice-doc-open-"]')).toBeVisible();
  await expect(invoiceDocRow.locator('[data-qa^="invoice-doc-pdf-"]')).toBeVisible();
  await closeToasts(page);

  const invoiceDownloadPromise = page.waitForEvent('download');
  await invoiceDocRow.locator('[data-qa^="invoice-doc-pdf-"]').click();
  const invoiceDownload = await invoiceDownloadPromise;
  expect(invoiceDownload.suggestedFilename()).toMatch(/\.pdf$/);
  await expect(page.getByText('Счёт: PDF скачан').first()).toBeVisible();
  await closeToasts(page);

  await scrollToCenter(generateMenu);
  await generateMenu.click();
  await qa(page, 'invoice-doc-generate-upd').click();
  const regenerateDialog = qa(page, 'invoice-document-regenerate-dialog');
  await expect(regenerateDialog).toBeVisible();
  await regenerateDialog.getByRole('button', { name: 'Сформировать заново' }).click();
  await expect(page.getByText('УПД сформирован').first()).toBeVisible();
  await expect(docsTable.locator('tbody tr')).toHaveCount(rowsBefore + 2);
  await closeToasts(page);

  await scrollToCenter(generateMenu);
  await generateMenu.click();
  await qa(page, 'invoice-doc-generate-vat-invoice').click();
  const vatDialog = qa(page, 'invoice-vat-create-dialog');
  await expect(vatDialog).toBeVisible();
  await fillInput(vatDialog, 'invoice-vat-net-input', '1000');
  await expect(vatDialog).toContainText('НДС: 200,00');
  await expect(vatDialog).toContainText('Итого с НДС: 1 200,00');
  await vatDialog.getByRole('button', { name: 'Создать' }).click();
  await expect(vatDialog).toBeHidden();
  await expect(page.getByText('Счёт-фактура создан').first()).toBeVisible();
  await closeToasts(page);
  await expect(docsTable).toContainText('СФ-СЧ-2026-0001');
  await expect(qa(page, 'invoice-vat-row-6')).toContainText('Счёт-фактура');
  await expect(qa(page, 'invoice-vat-row-6')).toContainText('Черновик');
  await expectText(qa(page, 'invoice-vat-row-6'), '1 200,00');

  await qa(page, 'invoice-vat-open-5').click();
  const vatDetails = qa(page, 'invoice-vat-details-dialog');
  await expect(vatDetails).toBeVisible();
  await expect(vatDetails).toContainText('СФ-2026-0005');
  await page.keyboard.press('Escape');
  await expect(vatDetails).toBeHidden();

  const vatDownloadPromise = page.waitForEvent('download');
  await qa(page, 'invoice-vat-pdf-5').click();
  const vatDownload = await vatDownloadPromise;
  expect(vatDownload.suggestedFilename()).toMatch(/\.pdf$/);
  await expect(page.getByText('Счёт-фактура: PDF скачан').first()).toBeVisible();
  await closeToasts(page);

  await qa(page, 'invoice-doc-open-12').click();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/documents/12');
});

test('documents tab empty state offers generate CTA and shows header menu after first document', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', baseOptions());
  await page.goto('/#/invoices/1?tab=documents');
  await expect(qa(page, 'invoice-documents-tab')).toBeVisible();

  const emptyPanel = qa(page, 'invoice-documents-empty');
  await expect(emptyPanel).toBeVisible();
  await expect(emptyPanel).toContainText('Документы ещё не сформированы');
  await expect(qa(page, 'invoice-documents-templates-link')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-menu')).toHaveCount(0);
  await expect(qa(page, 'invoice-doc-generate-upd')).toHaveCount(0);

  const emptyGenerate = qa(page, 'invoice-documents-empty-generate');
  await expect(emptyGenerate).toBeVisible();
  await scrollToCenter(emptyGenerate);
  await emptyGenerate.click();
  await expect(qa(page, 'invoice-doc-generate-invoice')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-upd')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-act')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-contract')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-vat-invoice')).toBeVisible();

  await qa(page, 'invoice-doc-generate-upd').click();
  await expect(page.getByText('УПД сформирован').first()).toBeVisible();
  await expect(qa(page, 'invoice-documents-empty')).toHaveCount(0);
  await expect(qa(page, 'invoice-documents-table')).toBeVisible();
  await expect(qa(page, 'invoice-documents-table')).toContainText('Документ по счёту СЧ-2026-0001');
  await expect(qa(page, 'invoice-doc-generate-menu')).toBeVisible();
});

test('documents missing template response shows warning banner and settings link', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', baseOptions({ documentTemplateMissing: true }));
  await page.goto('/#/invoices/1?tab=documents');
  await expect(qa(page, 'invoice-documents-tab')).toBeVisible();

  const emptyGenerate = qa(page, 'invoice-documents-empty-generate');
  await expect(emptyGenerate).toBeVisible();
  await scrollToCenter(emptyGenerate);
  await emptyGenerate.click();
  await qa(page, 'invoice-doc-generate-invoice').click();
  await expect(page.getByText('Счёт сформирован').first()).toBeVisible();

  const docRow = qa(page, 'invoice-documents-table')
    .locator('[data-qa^="invoice-document-row-"]')
    .filter({ hasText: 'Документ по счёту СЧ-2026-0001' });
  await docRow.locator('[data-qa^="invoice-doc-pdf-"]').click();

  const banner = qa(page, 'invoice-template-required');
  await expect(banner).toBeVisible();
  await expect(banner).toContainText('Для печати не выбран шаблон документа.');
  const templatesLink = banner.getByRole('link', { name: 'Открыть шаблоны документов' });
  await expect(templatesLink).toBeVisible();
  await expect(templatesLink).toHaveAttribute('href', '#/settings?tab=templates');
  await expect(page.getByText('Шаблон документа не выбран').first()).toBeVisible();

  const toastAction = page.getByRole('button', { name: 'Открыть шаблоны' });
  await expect(toastAction).toBeVisible();
  await toastAction.click();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('/settings?tab=templates');
});

test('documents PDF error shows error toast without download', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', baseOptions({ invoicePdfError: true }));
  await page.goto('/#/invoices/1?tab=documents');
  await expect(qa(page, 'invoice-documents-tab')).toBeVisible();

  const emptyGenerate = qa(page, 'invoice-documents-empty-generate');
  await expect(emptyGenerate).toBeVisible();
  await scrollToCenter(emptyGenerate);
  await emptyGenerate.click();
  const actItem = qa(page, 'invoice-doc-generate-act');
  await expect(actItem).toBeVisible();
  await actItem.click();
  await expect(page.getByText('Акт сформирован').first()).toBeVisible();

  const pdfButton = qa(page, 'invoice-documents-table')
    .locator('[data-qa^="invoice-doc-pdf-"]')
    .first();
  await pdfButton.click();
  await expect(page.getByText('Не удалось сформировать PDF.').first()).toBeVisible();
  await expect(qa(page, 'invoice-template-required')).toHaveCount(0);
});

test('documents tab attachments: embedded upload buffer, metadata, download and delete confirmation', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 1000 });
  const attachments: MockAttachment[] = [
    {
      id: '10',
      entityType: 'invoice',
      entityId: '1',
      fileName: 'dogovor.pdf',
      mimeType: 'application/pdf',
      size: 2048,
      uploadedBy: '1',
      createdAt: '2026-03-02T10:00:00+00:00',
    },
  ];
  await login(page, 'admin', baseOptions({ attachments }));
  await page.goto('/#/invoices/1?tab=documents');

  await expect(qa(page, 'invoice-documents-tab')).toBeVisible();
  await expect(qa(page, 'invoice-uploads-section')).toBeVisible();
  await expect(qa(page, 'invoice-uploads-section')).toContainText('Загруженные файлы');
  const panel = qa(page, 'attachments-panel');
  await expect(panel).toBeVisible();
  await expect(panel).toContainText('dogovor.pdf');
  await expect(panel).toContainText('PDF');
  await expect(panel).toContainText('2,0 КБ');
  await expect(panel).toContainText('Загружен');

  const downloadPromise = page.waitForEvent('download');
  await qa(page, 'attachment-download').click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toBe('dogovor.pdf');

  await qa(page, 'attachments-file-input').setInputFiles({
    name: 'schet.pdf',
    mimeType: 'application/pdf',
    buffer: Buffer.from('%PDF-1.4\n% test attachment\n'),
  });
  await expect(page.getByText('Файл «schet.pdf» загружен').first()).toBeVisible();
  await expect(panel).toContainText('schet.pdf');
  await expect(panel.locator('[data-qa="attachment-item"]')).toHaveCount(2);
  await closeToasts(page);

  await panel
    .locator('[data-qa="attachment-item"]')
    .filter({ hasText: 'schet.pdf' })
    .locator('[data-qa="attachment-delete"]')
    .click({ force: true });
  const confirm = qa(page, 'confirm-dialog');
  await expect(confirm).toBeVisible();
  await expect(confirm).toContainText('Удалить вложение?');
  await confirm.getByRole('button', { name: 'Удалить' }).click();
  await expect(page.getByText('Вложение «schet.pdf» удалено').first()).toBeVisible();
  await expect(panel).not.toContainText('schet.pdf');
  await expect(panel).toContainText('dogovor.pdf');
});

test('documents tab embedded attachments empty state uses dropzone picker without duplicate CTA', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', baseOptions({ attachments: [] }));
  await page.goto('/#/invoices/1?tab=documents');

  await expect(qa(page, 'invoice-uploads-section')).toBeVisible();
  const panel = qa(page, 'attachments-panel');
  await expect(panel).toContainText('Вложений пока нет');
  await expect(qa(page, 'attachments-empty-pick')).toHaveCount(0);
  await expect(qa(page, 'attachments-dropzone')).toBeVisible();
  await expect(qa(page, 'attachments-pick-files')).toBeVisible();

  await qa(page, 'attachments-file-input').setInputFiles({
    name: 'novyi.pdf',
    mimeType: 'application/pdf',
    buffer: Buffer.from('%PDF-1.4\n% empty state upload\n'),
  });
  await expect(page.getByText('Файл «novyi.pdf» загружен').first()).toBeVisible();
  await expect(panel).toContainText('novyi.pdf');
  await expect(panel.locator('[data-qa="attachment-item"]')).toHaveCount(1);
});

test('documents tab attachments error state retries and loads seeded list', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  const options = baseOptions({
    attachments: [
      {
        id: '1',
        entityType: 'invoice',
        entityId: '1',
        fileName: 'scan.png',
        mimeType: 'image/png',
        size: 12,
      },
    ],
    attachmentsError: true,
  });
  await login(page, 'admin', options);
  await page.goto('/#/invoices/1?tab=documents');
  await expect(qa(page, 'invoice-uploads-section')).toBeVisible();
  await expect(page.getByText('Не удалось загрузить список вложений')).toBeVisible();
  const retry = page.getByRole('button', { name: 'Повторить' });
  await expect(retry).toBeVisible();
  options.attachmentsError = false;
  await retry.click();
  await expect(qa(page, 'attachments-panel')).toContainText('scan.png');
});

test('history tab: entries table, detail modal, empty state and error retry', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 1000 });
  const auditEntries: MockAuditEntrySeed[] = [
    {
      id: 101,
      entityType: 'invoice',
      entityId: '1',
      action: 'create',
      userId: '1',
      userName: 'Абрамов Алексей',
      userEmail: 'admin@finik.local',
      changes: {},
      createdAt: '2026-03-01 10:00:00',
    },
    {
      id: 102,
      entityType: 'invoice',
      entityId: '1',
      action: 'update',
      userId: '1',
      userName: 'Абрамов Алексей',
      userEmail: 'admin@finik.local',
      changes: { status: { from: 'draft', to: 'sent' } },
      createdAt: '2026-03-02 11:00:00',
    },
    {
      id: 103,
      entityType: 'invoice',
      entityId: '1',
      action: 'update',
      userId: '2',
      userName: 'Борисов Борис',
      userEmail: 'manager@finik.local',
      changes: { status: { from: 'sent', to: 'partially_paid' } },
      createdAt: '2026-03-03 12:30:00',
    },
  ];
  await login(
    page,
    'admin',
    baseOptions({
      invoices: [BASE_INVOICE],
      auditEntries,
    }),
  );
  await page.goto('/#/invoices/1?tab=history');
  const table = qa(page, 'audit-history-table');
  await expect(table).toBeVisible();
  await expect(table).toContainText('Создание');
  await expect(table).toContainText('Изменение');
  await expect(table).toContainText('Абрамов Алексей');
  await expect(table).toContainText('Борисов Борис');

  await table.getByText('Борисов Борис').click();
  const drawer = qa(page, 'audit-detail-drawer').or(qa(page, 'audit-detail-dialog'));
  await expect(drawer).toBeVisible();
  await expect(drawer).toContainText('Событие аудита');
  await expect(drawer).toContainText('Запись #103');
  await drawer.getByRole('button', { name: 'Закрыть', exact: true }).click();
  await expect(drawer).toBeHidden();

});

test('history tab: error retry loads empty history state', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 1000 });
  const options = baseOptions({
    invoices: [BASE_INVOICE],
    auditEntries: [],
    invoiceHistoryError: true,
  });
  await login(page, 'admin', options);
  await page.goto('/#/invoices/1?tab=history');
  await expect(page.getByText(/Не удалось загрузить историю/)).toBeVisible();
  const retry = page.getByRole('button', { name: 'Повторить' });
  await expect(retry).toBeVisible();
  options.invoiceHistoryError = false;
  await retry.click();
  await expect(page.getByText('История пока пуста')).toBeVisible();
});

test('RBAC: accountant is read-only across invoice tabs but can view documents, PDF, attachments and history', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1280, height: 1000 });
  const documents: MockDocumentSeed[] = [
    {
      id: 10,
      number: 'UPD-СЧ-2026-0002',
      kind: 'invoice',
      status: 'signed',
      issuedAt: '2026-03-05',
      invoiceId: 2,
      sourceEntityType: 'invoice',
      sourceEntityId: 2,
    },
  ];
  await login(
    page,
    'accountant',
    baseOptions({
      invoices: [PAYMENT_INVOICE],
      invoiceItems: [],
      invoicePayments: PAYMENT_SEED,
      documents,
      invoiceVatInvoices: [
        {
          id: 5,
          number: 'СФ-2026-0005',
          kind: 'sale',
          status: 'issued',
          issuedAt: '2026-03-06',
          counterpartyId: 1,
          invoiceId: 2,
          netAmount: 90000,
          vatRate: 20,
        },
      ],
      attachments: [
        {
          id: '1',
          entityType: 'invoice',
          entityId: '2',
          fileName: 'scan.pdf',
          mimeType: 'application/pdf',
          size: 1024,
        },
      ],
      auditEntries: [
        {
          id: 201,
          entityType: 'invoice',
          entityId: '2',
          action: 'create',
          changes: {},
          createdAt: '2026-03-01 10:00:00',
        },
      ],
    }),
  );
  await page.goto('/#/invoices/2');

  // Header mutation controls are disabled, not actionable; documents dropdown is gone.
  await expect(qa(page, 'invoice-edit-button')).toBeVisible();
  await expect(qa(page, 'invoice-edit-button')).toBeDisabled();
  await expect(qa(page, 'invoice-pay-button')).toBeVisible();
  await expect(qa(page, 'invoice-pay-button')).toBeDisabled();
  await expect(qa(page, 'invoice-documents-button')).toHaveCount(0);
  await expect(qa(page, 'invoice-tab-history')).toBeVisible();

  // Positions are always visible and read-only with a reason.
  await expect(qa(page, 'invoice-positions-tab')).toBeVisible();
  await expect(qa(page, 'invoice-positions-readonly')).toBeVisible();
  await expect(qa(page, 'invoice-positions-readonly')).toHaveText(
    'Недостаточно прав для редактирования позиций и скидок счёта.',
  );
  await expect(qa(page, 'invoice-item-add')).toHaveCount(0);
  await expect(qa(page, 'invoice-item-product')).toHaveCount(0);
  await expect(qa(page, 'invoice-items-save')).toHaveCount(0);

  // Payments are the default tab, visible with add button disabled.
  await expect(qa(page, 'invoice-tab-payments')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'invoice-payments-table')).toBeVisible();
  await expect(qa(page, 'invoice-payment-row-1')).toBeVisible();
  await expect(qa(page, 'invoice-payment-add-button')).toBeDisabled();

  // Documents and PDF remain available; generation is disabled.
  await qa(page, 'invoice-tab-documents').click();
  await expect(qa(page, 'invoice-documents-templates-link')).toBeVisible();
  await expect(qa(page, 'invoice-documents-table')).toBeVisible();
  await expect(qa(page, 'invoice-doc-pdf-10')).toBeEnabled();
  await expect(qa(page, 'invoice-doc-generate-menu')).toBeDisabled();
  await expect(qa(page, 'invoice-doc-generate-upd')).toHaveCount(0);
  await expect(qa(page, 'invoice-vat-create-button')).toHaveCount(0);
  await expect(qa(page, 'invoice-vat-table')).toHaveCount(0);
  await expect(qa(page, 'invoice-vat-row-5')).toContainText('СФ-2026-0005');

  const pdfDownload = page.waitForEvent('download');
  await qa(page, 'invoice-doc-pdf-10').click();
  await pdfDownload;

  // Attachments live inside Documents: view/download, no upload or delete.
  await expect(qa(page, 'invoice-uploads-section')).toBeVisible();
  await expect(qa(page, 'attachments-panel')).toContainText('scan.pdf');
  await expect(qa(page, 'attachments-dropzone')).toHaveCount(0);
  await expect(qa(page, 'attachment-delete')).toHaveCount(0);
  await expect(page.getByText('Загрузка вложений недоступна для вашей роли')).toBeVisible();

  // History is readable as well.
  await qa(page, 'invoice-tab-history').click();
  await expect(qa(page, 'audit-history-table')).toBeVisible();
  await expect(qa(page, 'audit-history-table')).toContainText('Создание');
});

test('RBAC: manager can edit invoice positions', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 1000 });
  await login(page, 'manager', baseOptions());
  await page.goto('/#/invoices/1');
  await expect(qa(page, 'invoice-edit-button')).toBeEnabled();
  await expect(qa(page, 'invoice-pay-button')).toBeVisible();
  await expect(qa(page, 'invoice-pay-button')).toBeEnabled();
  await expect(qa(page, 'invoice-item-add')).toBeVisible();
  await qa(page, 'invoice-item-add').click();
  await fillInput(page, 'invoice-item-name-2', 'Работа менеджера');
  await fillInput(page, 'invoice-item-price-2', '100');
  await expect(qa(page, 'invoice-summary-dirty')).toBeVisible();
  await expect(qa(page, 'invoice-items-save')).toBeVisible();
  await qa(page, 'invoice-items-save').click();
  await expect(page.getByText('Позиции счёта сохранены').first()).toBeVisible();
});

test('RBAC: admin has all invoice actions enabled', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 1000 });
  await login(
    page,
    'admin',
    baseOptions({
      documents: [
        {
          id: 10,
          number: 'UPD-СЧ-2026-0001',
          kind: 'upd',
          status: 'signed',
          issuedAt: '2026-03-05',
          invoiceId: 1,
          sourceEntityType: 'invoice',
          sourceEntityId: 1,
        },
      ],
    }),
  );
  await page.goto('/#/invoices/1?tab=payments');
  await expect(qa(page, 'invoice-pay-button')).toBeEnabled();
  await expect(qa(page, 'invoice-payment-add-button')).toBeEnabled();
  await expect(qa(page, 'invoice-edit-button')).toBeEnabled();
  await expect(qa(page, 'invoice-documents-button')).toHaveCount(0);
  await qa(page, 'invoice-tab-documents').click();
  await expect(qa(page, 'invoice-documents-templates-link')).toBeVisible();
  await expect(qa(page, 'invoice-documents-table')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-menu')).toBeEnabled();
  await expect(qa(page, 'invoice-vat-create-button')).toHaveCount(0);
  await expect(qa(page, 'attachments-dropzone')).toBeVisible();
  await scrollToCenter(qa(page, 'invoice-doc-generate-menu'));
  await qa(page, 'invoice-doc-generate-menu').click();
  await expect(qa(page, 'invoice-doc-generate-vat-invoice')).toBeVisible();
  await page.keyboard.press('Escape');
});

test('actions: header send, documents tab download, edit modal, cancel/delete confirmations and tooltips', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1280, height: 1000 });
  const draftInvoice = makeInvoice({
    id: 20,
    number: 'СЧ-2026-0020',
    status: 'draft',
    discountPercent: 0,
    subtotal: asKopecks(50000),
    invoiceDiscountAmount: asKopecks(0),
    vatAmount: asKopecks(0),
    totalAmount: asKopecks(50000),
    amount: asKopecks(50000),
    outstanding: asKopecks(50000),
    contractId: null,
    description: 'Черновик',
  });
  const deleteInvoice = makeInvoice({
    id: 21,
    number: 'СЧ-2026-0021',
    status: 'sent',
    discountPercent: 0,
    subtotal: asKopecks(50000),
    invoiceDiscountAmount: asKopecks(0),
    vatAmount: asKopecks(0),
    totalAmount: asKopecks(50000),
    amount: asKopecks(50000),
    outstanding: asKopecks(50000),
  });
  const partiallyPaidInvoice = makeInvoice({
    id: 22,
    number: 'СЧ-2026-0022',
    status: 'partially_paid',
    discountPercent: 0,
    subtotal: asKopecks(100000),
    invoiceDiscountAmount: asKopecks(0),
    vatAmount: asKopecks(0),
    totalAmount: asKopecks(100000),
    amount: asKopecks(100000),
    paidAmount: asKopecks(20000),
    outstanding: asKopecks(80000),
  });
  const options = baseOptions({
    invoices: [draftInvoice, deleteInvoice, partiallyPaidInvoice],
    invoiceItems: [],
    invoicePayments: [
      {
        id: 1,
        invoiceId: 22,
        transactionId: 900,
        amount: asKopecks(20000),
        source: 'invoice',
        method: 'manual',
        status: 'completed',
        paidAt: '2026-03-05',
      },
    ],
  });
  await login(page, 'admin', options);
  await page.goto('/#/invoices/20');

  // Draft header; the header documents dropdown was removed.
  await expect(qa(page, 'invoice-send-button')).toBeEnabled();
  await expect(qa(page, 'invoice-pay-button')).toHaveCount(0);
  await expect(qa(page, 'invoice-edit-button')).toBeEnabled();
  await expect(qa(page, 'invoice-documents-button')).toHaveCount(0);
  await expect(page.locator('[data-qa^="invoice-menu-"]')).toHaveCount(0);

  // Documents tab: empty-state generate dropdown (items only in DOM when open), no print forms.
  await qa(page, 'invoice-tab-documents').click();
  await expect(qa(page, 'invoice-documents-tab')).toBeVisible();
  await expect(qa(page, 'invoice-documents-empty')).toBeVisible();
  await expect(qa(page, 'invoice-doc-contract-row')).toHaveCount(0);
  await expect(qa(page, 'invoice-doc-invoice-pdf')).toHaveCount(0);
  await expect(qa(page, 'invoice-doc-generate-menu')).toHaveCount(0);
  await expect(qa(page, 'invoice-doc-generate-upd')).toHaveCount(0);
  const emptyGenerate = qa(page, 'invoice-documents-empty-generate');
  await expect(emptyGenerate).toBeVisible();
  await scrollToCenter(emptyGenerate);
  await emptyGenerate.click();
  await expect(qa(page, 'invoice-doc-generate-invoice')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-upd')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-act')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-contract')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-vat-invoice')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(qa(page, 'invoice-doc-generate-upd')).toHaveCount(0);

  // Edit modal updates description.
  await qa(page, 'invoice-edit-button').click();
  const editDialog = qa(page, 'invoice-form-dialog');
  await expect(editDialog).toBeVisible();
  await fillInput(editDialog, 'invoice-description-input', 'Обновлённое описание');
  await editDialog.getByRole('button', { name: 'Сохранить' }).click();
  await expect(editDialog).toBeHidden();
  await expect(page.getByText('Счёт обновлён').first()).toBeVisible();
  await expect(qa(page, 'invoice-description')).toHaveText('Обновлённое описание');

  // Send confirmation.
  await qa(page, 'invoice-send-button').click();
  const sendDialog = qa(page, 'confirm-dialog');
  await expect(sendDialog).toContainText('Отправить счёт?');
  await expect(sendDialog).toContainText('Счёт СЧ-2026-0020 перейдёт в статус «Отправлен».');
  await sendDialog.getByRole('button', { name: 'Отправить' }).click();
  await expect(page.getByText('Счёт отправлен').first()).toBeVisible();
  await expectText(qa(page, 'invoice-detail-status'), 'Отправлен');
  await expect(qa(page, 'invoice-send-button')).toHaveCount(0);
  await expect(qa(page, 'invoice-pay-button')).toBeEnabled();

  // Cancel confirmation and consequences.
  await qa(page, 'invoice-actions-button').click();
  await page.getByText('Отменить счёт', { exact: true }).click();
  const cancelDialog = qa(page, 'confirm-dialog');
  await expect(cancelDialog).toContainText('Отменить счёт?');
  await expect(cancelDialog).toContainText('Отменить действие нельзя');
  await expect(cancelDialog).toContainText('оплатить отменённый счёт невозможно');
  await cancelDialog.getByRole('button', { name: 'Отменить счёт' }).click();
  await expect(page.getByText('Счёт отменён').first()).toBeVisible();
  await expectText(qa(page, 'invoice-detail-status'), 'Отменён');
  await expect(qa(page, 'invoice-pay-button')).toHaveCount(0);
  await expect(qa(page, 'invoice-edit-button')).toHaveCount(0);

  // Delete via overflow menu with confirmation.
  await page.goto('/#/invoices/21');
  await expect(qa(page, 'invoice-detail-page')).toBeVisible();
  await qa(page, 'invoice-actions-button').click();
  await page.getByText('Удалить счёт', { exact: true }).click();
  const deleteDialog = qa(page, 'confirm-dialog');
  await expect(deleteDialog).toContainText('Удалить счёт?');
  await expect(deleteDialog).toContainText('Счёт СЧ-2026-0021 будет удалён безвозвратно.');
  await expect(deleteDialog).toContainText('Вложения счёта будут удалены');
  await deleteDialog.getByRole('button', { name: 'Удалить' }).click();
  await expect(page.getByText('Счёт удалён').first()).toBeVisible();
  await expect.poll(() => page.evaluate(() => window.location.hash)).toBe('#/invoices');

  // Paid/partially paid invoice: delete and cancel are disabled with reasons.
  await page.goto('/#/invoices/22');
  await expect(qa(page, 'invoice-detail-page')).toBeVisible();
  await qa(page, 'invoice-actions-button').click();
  const cancelItem = page.locator('[data-qa="invoice-cancel-button"]');
  const deleteItem = page.locator('[data-qa="invoice-delete-button"]');
  await expect(cancelItem).toBeVisible();
  await expect(deleteItem).toBeVisible();
  await expect(cancelItem).toHaveClass(/disabled/);
  await expect(cancelItem).toHaveAttribute(
    'title',
    'Нельзя отменить счёт с оплатой или в статусе «Частично оплачен»',
  );
  await expect(deleteItem).toHaveClass(/disabled/);
  await expect(deleteItem).toHaveAttribute('title', 'Нельзя удалить счёт с оплатами');
  await page.keyboard.press('Escape');
});

test('invoice detail responsive layouts 1440/1280/1024/768/375 without document overflow', async ({
  page,
}) => {
  await login(page, 'admin', baseOptions());
  for (const viewport of [
    { width: 1440, height: 1000 },
    { width: 1280, height: 900 },
    { width: 1024, height: 900 },
    { width: 768, height: 900 },
    { width: 375, height: 900 },
  ]) {
    await page.setViewportSize(viewport);
    await page.goto('/#/invoices/1');
    await expect(qa(page, 'invoice-detail-page')).toBeVisible();
    await expect(qa(page, 'invoice-summary')).toBeVisible();
    await expect(qa(page, 'invoice-tabs')).toBeVisible();
    await expect(qa(page, 'invoice-items-table')).toBeVisible();

    const overflow = await page.evaluate(() => {
      const doc = document.documentElement;
      const main = document.querySelector<HTMLElement>('[data-qa="invoice-detail-page"]');
      const cards = Array.from(document.querySelectorAll<HTMLElement>('[data-qa="content-card"]'));
      return {
        doc: doc.scrollWidth - doc.clientWidth,
        main: main ? main.scrollWidth - main.clientWidth : 0,
        cards: cards.map((card) => ({
          qa: card.getAttribute('data-qa'),
          overflow: card.scrollWidth - card.clientWidth,
        })),
      };
    });
    expect(overflow.doc, `document overflow ${viewport.width}`).toBeLessThanOrEqual(1);
    expect(overflow.main, `main overflow ${viewport.width}`).toBeLessThanOrEqual(1);
    for (const card of overflow.cards) {
      expect(card.overflow, `content-card overflow ${viewport.width}`).toBeLessThanOrEqual(1);
    }

    if (viewport.width === 375) {
      const tabsFit = await page.evaluate(() => {
        const tablist = document.querySelector<HTMLElement>('[data-qa="invoice-tabs"]');
        const wrap = tablist?.parentElement;
        if (!tablist || !wrap) return null;
        return {
          count: tablist.querySelectorAll('[role="tab"]').length,
          tablistWidth: tablist.scrollWidth,
          wrapWidth: wrap.clientWidth,
        };
      });
      expect(tabsFit).not.toBeNull();
      if (!tabsFit) return;
      expect(tabsFit.count).toBe(3);
      expect(tabsFit.tablistWidth).toBeLessThanOrEqual(tabsFit.wrapWidth + 1);
      // Internal table scroll is allowed.
      const tableScroll = await page.evaluate(() => {
        const table = document.querySelector<HTMLElement>('[data-qa="invoice-items-table"]');
        const scroller = table?.parentElement ?? null;
        return scroller ? scroller.scrollWidth > scroller.clientWidth : false;
      });
      expect(tableScroll).toBe(true);
    }
  }
});

test('loading skeleton and error states retry for invoice card and tabs', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  const options = baseOptions({
    invoiceDetailDelayMs: 700,
    invoiceItemsError: true,
    invoicePaymentsError: true,
    invoiceDocumentsError: true,
  });
  await login(page, 'admin', options);
  await page.goto('/#/invoices/1');
  const skeleton = qa(page, 'invoice-detail-skeleton');
  await expect(skeleton).toBeVisible();
  await expect(skeleton).toHaveAttribute('aria-busy', 'true');
  await expect(qa(page, 'invoice-summary')).toBeVisible();
  options.invoiceDetailDelayMs = 0;

  // Items error + retry (positions are always visible outside the tabs).
  await expect(qa(page, 'invoice-positions-tab')).toContainText(
    'Не удалось загрузить позиции: Позиции временно недоступны',
  );
  options.invoiceItemsError = false;
  await qa(page, 'invoice-positions-tab').getByRole('button', { name: 'Повторить' }).click();
  await expect(qa(page, 'invoice-items-table')).toBeVisible();

  // Payments error + retry (default tab).
  await expect(qa(page, 'invoice-tab-payments')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'invoice-payments-tab')).toContainText(
    'Не удалось загрузить платежи: Платежи временно недоступны',
  );
  options.invoicePaymentsError = false;
  await qa(page, 'invoice-payments-tab').getByRole('button', { name: 'Повторить' }).click();
  await expect(qa(page, 'invoice-payments-tab')).toContainText('Платежей пока нет');

  // Documents error + retry.
  await qa(page, 'invoice-tab-documents').click();
  await expect(qa(page, 'invoice-documents-tab')).toContainText(
    'Не удалось загрузить документы: Документы временно недоступны',
  );
  options.invoiceDocumentsError = false;
  await qa(page, 'invoice-documents-tab').getByRole('button', { name: 'Повторить' }).click();
  await expect(qa(page, 'invoice-documents-empty')).toBeVisible();

});

test('invoice detail error state retries and loads card', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  const detailErrorOptions = baseOptions({ invoiceDetailError: true });
  await login(page, 'admin', detailErrorOptions);
  await page.goto('/#/invoices/1');
  await expect(page.getByText('Не удалось загрузить счёт: Счёт временно недоступен')).toBeVisible();
  const retry = page.getByRole('button', { name: 'Повторить' });
  await expect(retry).toBeVisible();
  detailErrorOptions.invoiceDetailError = false;
  await retry.click();
  await expect(qa(page, 'invoice-summary')).toBeVisible();
});
