/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Buffer } from 'node:buffer';
import { expect, test, type Page } from '@playwright/test';
import { asKopecks } from '../src/finik/shared/lib/money';
import type {
  ApiMockOptions,
  MockDocumentSeed,
  MockInvoice,
  MockInvoicePaymentSeed,
} from './support/api-mock';
import { login, qa, selectGravityOption } from './support/ui';
import { waitForApiCall } from './support/api-mock';

function makeInvoice(overrides: Partial<MockInvoice> = {}): MockInvoice {
  const id = overrides.id ?? 1;
  const amount = overrides.amount ?? asKopecks(100000);
  const paidAmount = overrides.paidAmount ?? asKopecks(0);
  return {
    id,
    number: `СЧ-2026-${String(id).padStart(4, '0')}`,
    counterpartyId: 1,
    counterpartyName: 'ООО Ромашка',
    contactId: null,
    contactName: null,
    contractId: null,
    dealId: 1,
    kind: 'receivable',
    status: 'sent',
    issuedAt: '2026-12-01',
    dueAt: null,
    amount,
    paidAmount,
    outstanding: overrides.outstanding ?? asKopecks(Math.max(0, amount - paidAmount)),
    currency: 'RUB',
    description: null,
    projectId: null,
    legalEntityId: null,
    departmentId: null,
    createdAt: '2026-12-01T10:00:00+00:00',
    updatedAt: null,
    discountPercent: 0,
    subtotal: amount,
    lineDiscountAmount: asKopecks(0),
    invoiceDiscountAmount: asKopecks(0),
    vatAmount: asKopecks(0),
    totalAmount: amount,
    ...overrides,
  };
}

function makeDealDoc(overrides: Partial<MockDocumentSeed> = {}): MockDocumentSeed {
  return {
    id: 1,
    number: 'DOC-0001',
    kind: 'contract',
    status: 'draft',
    issuedAt: '2026-12-01',
    title: 'Договор по сделке',
    sourceEntityType: 'deal',
    sourceEntityId: 1,
    extra: { template_id: 1, template_name: 'Шаблон договора DOCX' },
    ...overrides,
  };
}

const WALLETS = [{ id: 1, name: 'Основной', currency: 'RUB', isActive: true }];
const COUNTERPARTIES = [
  {
    id: 1,
    name: 'ООО Ромашка',
    phone: '+7 999 000-00-01',
    email: 'client@example.com',
    isCustomer: true,
  },
];
const PRODUCTS: NonNullable<ApiMockOptions['products']> = [
  {
    id: 1,
    name: 'Услуга внедрения',
    sku: 'SKU-1',
    unit: 'шт',
    isActive: true,
    costPrice: 0,
    costPriceSet: false,
    salePrice: 100000,
    vatRate: 20,
    vatEnabled: true,
    quantity: 0,
  },
];

const UIS_CALL: NonNullable<ApiMockOptions['uisCallLogs']>[number] = {
  id: 1,
  direction: 'in',
  status: 'completed',
  fromNumber: '+7 999 111-22-33',
  dealId: 1,
  startedAt: '2026-12-28T10:15:00+00:00',
  durationSeconds: 120,
};

const IMBOX_CONVERSATION = {
  id: 501,
  provider: 'wazzup',
  providerLabel: 'Wazzup',
  channel: 'whatsapp',
  channelLabel: 'WhatsApp',
  status: 'open',
  statusLabel: 'Открыто',
  subject: 'Вопрос по сделке',
  lastMessageAt: '2026-12-28T12:00:00+00:00',
  lastMessagePreview: 'Здравствуйте!',
  unreadCount: 2,
  contactName: 'Иван Петров',
  dealId: 1,
  createdAt: '2026-12-28T11:00:00+00:00',
};

async function openDeal(page: Page, hash = '#/deals/1'): Promise<void> {
  await page.goto(`/${hash}`);
  await expect(qa(page, 'deal-detail-page')).toBeVisible();
}

test('deal header: inline title edit, dirty guard and delete confirmation', async ({ page }) => {
  await login(page, 'manager');
  await openDeal(page);

  await expect(qa(page, 'deal-header-actions')).toBeVisible();
  await expect(qa(page, 'deal-edit')).toBeEnabled();
  await expect(qa(page, 'deal-title-edit')).toBeEnabled();
  await expect(qa(page, 'deal-documents-menu')).toBeVisible();
  await expect(qa(page, 'deal-more-actions')).toBeVisible();

  await qa(page, 'deal-documents-menu').click();
  await expect(qa(page, 'deal-document-open')).toBeVisible();
  await expect(qa(page, 'deal-document-upload-header')).toBeVisible();
  await page.keyboard.press('Escape');

  await qa(page, 'deal-title-edit').click();
  const titleInput = qa(page, 'deal-title-input').locator('input');
  await expect(titleInput).toHaveValue('Внедрение CRM');
  await titleInput.fill('Внедрение CRM 2');
  await expect(qa(page, 'deal-title-dirty')).toBeVisible();
  await qa(page, 'deal-title-cancel').click();
  await expect(qa(page, 'deal-detail-page')).toContainText('Внедрение CRM');
  await expect(qa(page, 'deal-title-dirty')).toHaveCount(0);

  await qa(page, 'deal-title-edit').click();
  await qa(page, 'deal-title-input').locator('input').fill('Внедрение CRM 2');
  const patch = await waitForApiCall(page, '/deals/1');
  await qa(page, 'deal-title-save').click();
  await patch.fulfilled;
  expect(patch.method()).toBe('PATCH');
  expect(patch.postData() ?? '').toContain('"title":"Внедрение CRM 2"');
  await expect(qa(page, 'deal-title-edit')).toBeVisible();
  await expect(qa(page, 'deal-detail-page')).toContainText('Внедрение CRM 2');

  // Несохранённое название не даёт уйти со страницы без подтверждения.
  await qa(page, 'deal-title-edit').click();
  await qa(page, 'deal-title-input').locator('input').fill('Черновик названия');
  await expect(qa(page, 'deal-title-dirty')).toBeVisible();
  await page.getByRole('link', { name: 'Сделки' }).click();
  const leaveDialog = qa(page, 'deal-unsaved-leave-dialog');
  await expect(leaveDialog).toBeVisible();
  await leaveDialog.getByRole('button', { name: 'Остаться' }).click();
  await expect(leaveDialog).toBeHidden();
  await expect(qa(page, 'deal-detail-page')).toBeVisible();

  await page.getByRole('link', { name: 'Сделки' }).click();
  await expect(leaveDialog).toBeVisible();
  await leaveDialog.getByRole('button', { name: 'Покинуть' }).click();
  await expect(page).toHaveURL(/#\/deals$/);

  // Удаление — только из меню «…» и с подтверждением.
  await openDeal(page);
  await qa(page, 'deal-more-actions').click();
  await page.getByText('Удалить сделку', { exact: true }).click();
  const deleteDialog = qa(page, 'deal-delete-dialog');
  await expect(deleteDialog).toBeVisible();
  await deleteDialog.getByRole('button', { name: 'Удалить' }).click();
  await expect(page).toHaveURL(/#\/deals$/);
});

test('deal stages: quick switch and terminal stage confirmation', async ({ page }) => {
  await login(page, 'manager');
  await openDeal(page);

  await expect(qa(page, 'deal-progress-stage-1')).toHaveAttribute('aria-current', 'step');
  await qa(page, 'deal-progress-stage-2').click();
  await expect(qa(page, 'deal-progress-stage-2')).toHaveAttribute('aria-current', 'step');
  await expect(qa(page, 'deal-detail-page')).toContainText('Переговоры · Продажи');

  await qa(page, 'deal-progress-stage-3').click();
  const confirm = qa(page, 'deal-stage-terminal-confirm');
  await expect(confirm).toBeVisible();
  await expect(confirm).toContainText('Перевести сделку в успешный этап?');
  await confirm.getByRole('button', { name: 'Отмена' }).click();
  await expect(qa(page, 'deal-progress-stage-2')).toHaveAttribute('aria-current', 'step');

  await qa(page, 'deal-progress-stage-4').click();
  await expect(confirm).toBeVisible();
  await expect(confirm).toContainText('Закрыть сделку как проигранную?');
  await confirm.getByRole('button', { name: 'Сменить этап' }).click();
  await expect(qa(page, 'deal-progress-stage-4')).toHaveAttribute('aria-current', 'step');
  await expect(qa(page, 'deal-status-badge')).toContainText('Провал');
});

test('deal sidebar: finance, UIS/Imbox slots, accordions, responsible and automation', async ({
  page,
}) => {
  await login(page, 'admin', {
    wallets: WALLETS,
    counterparties: COUNTERPARTIES,
    invoices: [makeInvoice({ id: 1, dealId: 1 })],
    dealDetail: { responsible: null, responsibleId: null },
    dealCustomFields: [
      {
        id: 1,
        code: 'budget',
        name: 'Бюджет клиента',
        type: 'money',
        showInCard: true,
      },
    ],
    dealCustomFieldValues: { budget: 150050 },
    uisCallLogs: [UIS_CALL],
    imboxConversations: [IMBOX_CONVERSATION],
  });
  await openDeal(page);

  await expect(qa(page, 'deal-sidebar')).toBeVisible();
  await expect(qa(page, 'deal-finance-block')).toContainText('Финансы');
  const summary = qa(page, 'deal-payments-summary-sidebar');
  await expect(summary).toBeVisible();
  await expect(summary).toContainText(/1\s*500,00/);
  await expect(summary).toContainText(/0,00/);
  await expect(qa(page, 'deal-accept-payment')).toBeVisible();

  const contact = qa(page, 'deal-sidebar-contact');
  await expect(contact).toBeVisible();
  await expect(qa(page, 'deal-uis-call')).toBeVisible();
  await expect(qa(page, 'uis-deal-call-summary')).toContainText('+7 999 111-22-33');
  await expect(qa(page, 'imbox-deal-summary')).toContainText('Иван Петров');
  await expect(qa(page, 'imbox-deal-summary')).toContainText('WhatsApp');
  await qa(page, 'deal-calls-journal-open').click();
  const journal = qa(page, 'deal-calls-journal-dialog');
  await expect(journal).toBeVisible();
  await expect(journal).toContainText('+7 999 111-22-33');
  await page.keyboard.press('Escape');
  await expect(journal).toBeHidden();

  await expect(qa(page, 'deal-key-requisites')).toContainText('ООО Ромашка');
  await qa(page, 'deal-all-requisites-summary').click();
  await expect(qa(page, 'deal-all-requisites')).toBeVisible();
  await expect(qa(page, 'deal-all-requisites')).toContainText('Создана');

  await expect(qa(page, 'deal-additional-summary')).toContainText('1 из 1 заполнено');
  await qa(page, 'deal-additional-summary').click();
  await expect(qa(page, 'deal-additional-fields')).toContainText('Бюджет клиента');
  await expect(qa(page, 'deal-custom-fields-card')).toContainText(/1\s*500,50/);

  await expect(qa(page, 'deal-field-responsible')).toContainText('Не назначен');
  await qa(page, 'deal-responsible-assign').click();
  await selectGravityOption(page, 'deal-responsible-select', 'Волков Виктор');
  await expect(qa(page, 'deal-field-responsible')).toContainText('Волков Виктор');

  const automation = qa(page, 'deal-automation-paused');
  await expect(automation).toBeVisible();
  await automation.click();
  await expect(page.getByText('Автоматизация приостановлена').first()).toBeVisible();
  await expect(automation.getByRole('switch')).toBeChecked();
});

test('deal tabs: URL sync and legacy tab redirects', async ({ page }) => {
  await login(page, 'manager');

  await page.goto('/#/deals/1?tab=items');
  await expect(qa(page, 'deal-tab-items')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'deal-items-tab')).toBeVisible();

  await qa(page, 'deal-tab-history').click();
  await expect(qa(page, 'deal-tab-history')).toHaveAttribute('aria-selected', 'true');
  await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('tab=history');
  await expect(qa(page, 'deal-history')).toBeVisible();

  await page.goto('/#/deals/1?tab=tasks');
  await expect
    .poll(() => page.evaluate(() => window.location.hash))
    .toContain('tab=activities');
  expect(await page.evaluate(() => window.location.hash)).toContain('segment=tasks');
  await expect(qa(page, 'deal-tab-activities')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'deal-task-quick-input')).toBeVisible();
  await expect(qa(page, 'deal-comment-input')).toHaveCount(0);

  await page.goto('/#/deals/1?tab=comments');
  await expect
    .poll(() => page.evaluate(() => window.location.hash))
    .toContain('tab=activities');
  expect(await page.evaluate(() => window.location.hash)).toContain('segment=comments');
  await expect(qa(page, 'deal-comment-input')).toBeVisible();
  await expect(qa(page, 'deal-task-quick-input')).toHaveCount(0);

  await page.goto('/#/deals/1?tab=postings');
  await expect
    .poll(() => page.evaluate(() => window.location.hash))
    .toContain('tab=payments');
  await expect(qa(page, 'deal-tab-payments')).toHaveAttribute('aria-selected', 'true');
  await expect(qa(page, 'deal-payments-tab')).toBeVisible();

  await page.goto('/#/deals/1?tab=unknown');
  await expect
    .poll(() => page.evaluate(() => window.location.hash))
    .toContain('tab=activities');
  await expect(qa(page, 'deal-tab-activities')).toHaveAttribute('aria-selected', 'true');
});

test('deal activities: segments, search, task create/complete and comment', async ({ page }) => {
  await login(page, 'manager', {
    tasks: [
      {
        id: 1,
        title: 'Открытая задача',
        description: 'Позвонить',
        status: 'todo',
        dueDate: '2026-12-20',
        entityType: 'deal',
        entityId: 1,
        typeId: 1,
        createdAt: '2026-12-01T10:00:00+00:00',
      },
      {
        id: 2,
        title: 'Завершённая задача',
        status: 'done',
        entityType: 'deal',
        entityId: 1,
        createdAt: '2026-11-30T10:00:00+00:00',
      },
    ],
    dealComments: [
      {
        id: 1,
        dealId: 1,
        content: 'Комментарий клиента',
        authorId: 2,
        createdAt: '2026-12-02T10:00:00+00:00',
      },
    ],
  });
  await openDeal(page, '#/deals/1?tab=activities');

  await expect(qa(page, 'deal-activities-tab')).toBeVisible();
  await expect(qa(page, 'deal-activity-timeline')).toBeVisible();
  await expect(qa(page, 'deal-activity-task-1')).toBeVisible();
  await expect(qa(page, 'deal-activity-task-2')).toBeVisible();
  await expect(qa(page, 'deal-comment-item-1')).toContainText('Комментарий клиента');
  const eventItems = page.locator('[data-qa^="deal-activity-event-"]');
  await expect(eventItems.first()).toBeVisible();

  const segments = qa(page, 'deal-activity-segments');
  await segments.getByRole('radio', { name: 'Задачи' }).check({ force: true });
  await expect(qa(page, 'deal-activity-task-1')).toBeVisible();
  await expect(qa(page, 'deal-comment-item-1')).toHaveCount(0);
  await segments.getByRole('radio', { name: 'Комментарии' }).check({ force: true });
  await expect(qa(page, 'deal-comment-item-1')).toBeVisible();
  await expect(qa(page, 'deal-activity-task-1')).toHaveCount(0);
  await segments.getByRole('radio', { name: 'События' }).check({ force: true });
  await expect(eventItems.first()).toBeVisible();
  await expect(qa(page, 'deal-activity-task-1')).toHaveCount(0);

  await segments.getByRole('radio', { name: 'Все' }).check({ force: true });
  await qa(page, 'deal-activity-search').locator('input').fill('клиента');
  await expect(qa(page, 'deal-comment-item-1')).toBeVisible();
  await expect(qa(page, 'deal-activity-task-1')).toHaveCount(0);
  await qa(page, 'deal-activity-search').locator('input').fill('');
  await expect(qa(page, 'deal-activity-task-1')).toBeVisible();

  await qa(page, 'deal-activity-open-only').getByRole('checkbox').check({ force: true });
  await expect(qa(page, 'deal-activity-task-1')).toBeVisible();
  await expect(qa(page, 'deal-activity-task-2')).toHaveCount(0);
  await qa(page, 'deal-activity-open-only').getByRole('checkbox').uncheck({ force: true });

  await qa(page, 'deal-task-quick-input').locator('input').fill('Позвонить клиенту');
  await selectGravityOption(page, 'deal-task-type', 'Звонок');
  const createTask = await waitForApiCall(page, '/tasks');
  await qa(page, 'deal-task-quick-create').click();
  await createTask.fulfilled;
  expect(createTask.method()).toBe('POST');
  expect(createTask.postData() ?? '').toContain('"entity_type":"deal"');
  expect(createTask.postData() ?? '').toContain('"typeId":1');
  await expect(qa(page, 'deal-activity-task-3')).toContainText('Позвонить клиенту');
  await expect(qa(page, 'deal-task-type-3')).toContainText('Звонок');

  await qa(page, 'deal-comment-input').locator('textarea').fill('Новый комментарий');
  const createComment = await waitForApiCall(page, '/deals/1/comments');
  await qa(page, 'deal-comment-submit').click();
  await createComment.fulfilled;
  expect(createComment.method()).toBe('POST');
  expect(createComment.postData() ?? '').toContain('"content":"Новый комментарий"');
  await expect(qa(page, 'deal-comment-item-2')).toContainText('Новый комментарий');

  const completeTask = await waitForApiCall(page, '/tasks/1/complete');
  await qa(page, 'deal-task-complete-1').click();
  await completeTask.fulfilled;
  await expect(qa(page, 'deal-task-complete-1')).toBeDisabled();
  await expect(qa(page, 'deal-activity-task-1')).toContainText('Завершена');
});

test('deal items: empty state, catalog add, discounts, totals and save', async ({ page }) => {
  await login(page, 'manager', { products: PRODUCTS });
  await openDeal(page, '#/deals/1?tab=items');

  await expect(qa(page, 'deal-items-empty')).toBeVisible();
  await qa(page, 'deal-item-add-empty').click();
  await expect(qa(page, 'deal-item-row-0')).toBeVisible();

  await qa(page, 'deal-item-name-0').locator('input').fill('Разработка');
  await qa(page, 'deal-item-quantity-0').locator('input').fill('2');
  await qa(page, 'deal-item-price-0').locator('input').fill('1000');
  await qa(page, 'deal-item-discount-0').locator('input').fill('10');
  await selectGravityOption(page, 'deal-item-vat-0', 'НДС 20%');

  await expect(qa(page, 'deal-item-amount-0')).toContainText(/1\s*800,00/);
  await expect(qa(page, 'deal-items-totals')).toContainText(/2\s*000,00/);
  await expect(qa(page, 'deal-items-totals')).toContainText(/200,00/);
  await expect(qa(page, 'deal-items-totals')).toContainText(/300,00/);
  await expect(qa(page, 'deal-items-total')).toContainText(/1\s*800,00/);

  await selectGravityOption(page, 'deal-item-product', 'SKU-1 · Услуга внедрения');
  await expect(qa(page, 'deal-item-row-1')).toBeVisible();
  await expect(qa(page, 'deal-item-name-1').locator('input')).toHaveValue('Услуга внедрения');
  await expect(qa(page, 'deal-item-amount-1')).toContainText(/1\s*000,00/);
  await expect(qa(page, 'deal-items-total')).toContainText(/2\s*800,00/);
  await expect(qa(page, 'deal-items-dirty')).toBeVisible();

  const save = await waitForApiCall(page, '/deals/1/items');
  await qa(page, 'deal-items-save').click();
  await save.fulfilled;
  expect(save.method()).toBe('PUT');
  expect(save.postData() ?? '').toContain('"discountPercent":10');
  await expect(qa(page, 'deal-items-dirty')).toHaveCount(0);
  await expect(page.getByText('Позиции сделки сохранены').first()).toBeVisible();
  await expect(qa(page, 'deal-items-total')).toContainText(/2\s*800,00/);
  await expect(qa(page, 'deal-finance-block')).toContainText(/2\s*800,00/);

  await qa(page, 'deal-item-add').click();
  await expect(qa(page, 'deal-items-dirty')).toBeVisible();
  await qa(page, 'deal-items-discard').click();
  await expect(qa(page, 'deal-items-dirty')).toHaveCount(0);
  await expect(qa(page, 'deal-item-row-2')).toHaveCount(0);
});

test('deal items: validation, delete confirmation and save error retry', async ({ page }) => {
  const options: ApiMockOptions = {
    dealItems: [
      {
        id: 1,
        dealId: 1,
        name: 'Строка сделки',
        quantity: '1',
        price: 100000,
        discountPercent: 0,
        vatRate: null,
        sortOrder: 0,
      },
    ],
  };
  await login(page, 'manager', options);
  await openDeal(page, '#/deals/1?tab=items');

  await expect(qa(page, 'deal-item-row-0')).toBeVisible();
  await qa(page, 'deal-item-add').click();
  await qa(page, 'deal-items-save').click();
  await expect(page.getByText('Укажите наименование').first()).toBeVisible();
  await expect(page.getByText('Укажите цену').first()).toBeVisible();

  await qa(page, 'deal-item-name-1').locator('input').fill('Новая строка');
  await qa(page, 'deal-item-price-1').locator('input').fill('100');
  await qa(page, 'deal-item-discount-1').locator('input').fill('150');
  await expect(page.getByText('Скидка должна быть от 0 до 100%').first()).toBeVisible();

  await qa(page, 'deal-item-delete-1').click();
  const deleteDialog = qa(page, 'deal-item-delete-dialog');
  await expect(deleteDialog).toBeVisible();
  await deleteDialog.getByRole('button', { name: 'Отмена' }).click();
  await expect(qa(page, 'deal-item-row-0')).toBeVisible();
  await qa(page, 'deal-item-delete-1').click();
  await deleteDialog.getByRole('button', { name: 'Удалить' }).click();
  await expect(qa(page, 'deal-item-row-1')).toHaveCount(0);
  await expect(qa(page, 'deal-item-row-0')).not.toContainText('Строка сделки');

  await qa(page, 'deal-items-discard').click();
  await expect(qa(page, 'deal-item-row-0')).toBeVisible();
  await expect(qa(page, 'deal-item-row-1')).toHaveCount(0);

  await qa(page, 'deal-item-discount-0').locator('input').fill('5');
  options.dealItemsSaveError = true;
  await qa(page, 'deal-items-save').click();
  await expect(qa(page, 'deal-items-error')).toContainText('Не удалось сохранить позиции');
  await expect(qa(page, 'deal-items-dirty')).toBeVisible();

  options.dealItemsSaveError = false;
  await qa(page, 'deal-items-save').click();
  await expect(page.getByText('Позиции сделки сохранены').first()).toBeVisible();
  await expect(qa(page, 'deal-items-dirty')).toHaveCount(0);
});

test('deal invoices: linked list, PDF, free window and create from deal', async ({ page }) => {
  const requestLog: string[] = [];
  await login(page, 'manager', {
    requestLog,
    invoices: [
      makeInvoice({ id: 1, dealId: 1 }),
      makeInvoice({ id: 2, dealId: 2, number: 'СЧ-2026-0002' }),
    ],
    dealItems: [
      {
        id: 1,
        dealId: 1,
        name: 'Разработка',
        quantity: '2',
        price: 50000,
        discountPercent: 10,
        vatRate: 20,
      },
    ],
  });
  await openDeal(page, '#/deals/1?tab=invoices');

  await expect(qa(page, 'deal-invoices-table')).toBeVisible();
  await expect(qa(page, 'deal-invoice-row-1')).toBeVisible();
  await expect(qa(page, 'deal-invoice-row-2')).toHaveCount(0);
  expect(requestLog.some((entry) => entry.startsWith('GET /invoices') && entry.includes('dealId=1'))).toBe(true);
  await expect(qa(page, 'deal-invoice-open-1')).toHaveAttribute('href', '#/invoices/1');
  await expect(qa(page, 'deal-invoice-pdf-1')).toBeVisible();
  await expect(qa(page, 'deal-invoice-pay-1')).toBeVisible();

  await qa(page, 'deal-invoice-pdf-1').click();
  await expect(page.getByText('Счёт: PDF скачан').first()).toBeVisible();

  const fromDeal = await waitForApiCall(page, '/invoices/from-deal/1');
  await qa(page, 'deal-invoice-from-deal').click();
  await fromDeal.fulfilled;
  expect(fromDeal.method()).toBe('POST');
  await page.waitForFunction(() => /#\/invoices\/3$/.test(window.location.hash));

  await openDeal(page, '#/deals/1?tab=invoices');
  await expect(qa(page, 'deal-invoice-row-3')).toBeVisible();
  await expect(qa(page, 'deal-invoice-row-3')).toContainText(/900,00/);
});

test('deal invoices: create via form and pay existing invoice', async ({ page }) => {
  const options: ApiMockOptions = {
    wallets: WALLETS,
    counterparties: COUNTERPARTIES,
  };
  await login(page, 'manager', options);
  await openDeal(page, '#/deals/1?tab=invoices');

  await expect(qa(page, 'deal-invoices-empty')).toBeVisible();
  await qa(page, 'deal-invoice-create').click();
  const dialog = qa(page, 'invoice-form-dialog');
  await expect(dialog).toBeVisible();
  await expect(dialog.locator('[data-qa="invoice-counterparty-select"]')).toContainText('ООО Ромашка');
  await qa(page, 'invoice-number-input').locator('input').fill('СЧ-Д-1');
  await qa(page, 'invoice-amount-input').locator('input').fill('1000');

  const create = await waitForApiCall(page, '/invoices');
  await dialog.getByRole('button', { name: 'Создать', exact: true }).click();
  await create.fulfilled;
  expect(create.method()).toBe('POST');
  expect(create.postData() ?? '').toContain('"dealId":1');
  await expect(dialog).toBeHidden();

  await expect(qa(page, 'deal-invoice-row-1')).toBeVisible();
  await qa(page, 'deal-invoice-pay-1').click();
  const paymentDialog = qa(page, 'invoice-payment-dialog');
  await expect(paymentDialog).toBeVisible();
  await selectGravityOption(page, 'invoice-payment-wallet-select', 'Основной (RUB)', paymentDialog);
  await qa(page, 'invoice-payment-amount-input').locator('input').fill('400');
  await paymentDialog.getByRole('button', { name: 'Зарегистрировать' }).click();
  await expect(paymentDialog).toBeHidden();
  await expect(page.getByText('Платёж зарегистрирован').first()).toBeVisible();
  await expect(qa(page, 'deal-invoice-row-1')).toContainText('Частично оплачен');
});

test('deal invoices: auto-number from settings is prefilled in create dialog', async ({ page }) => {
  await login(page, 'manager', {
    wallets: WALLETS,
    counterparties: COUNTERPARTIES,
    documentNumbering: [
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
    ],
  });
  await openDeal(page, '#/deals/1?tab=invoices');

  await qa(page, 'deal-invoice-create').click();
  await expect(qa(page, 'invoice-form-dialog')).toBeVisible();
  await expect(qa(page, 'invoice-auto-number')).toBeVisible();
  await expect(qa(page, 'invoice-auto-number').locator('input')).toHaveValue('СЧ-2612-0001');
  await expect(qa(page, 'invoice-number-input')).toHaveCount(0);
});

test('deal documents: shared invoice documents, 422 banner, generation and upload', async ({ page }) => {
  const requestLog: string[] = [];
  const options: ApiMockOptions = {
    requestLog,
    invoices: [makeInvoice({ id: 1, dealId: 1 })],
    documents: [],
    documentTemplateMissing: true,
  };
  await login(page, 'manager', options);
  await openDeal(page, '#/deals/1?tab=documents');

  await expect(qa(page, 'deal-documents-no-invoice')).toHaveCount(0);
  const sharedSection = qa(page, 'deal-document-invoice-documents');
  await expect(sharedSection).toBeVisible();
  await expect(sharedSection).toContainText('Сформированные документы');
  await expect(qa(page, 'invoice-documents-empty')).toBeVisible();
  await expect(qa(page, 'deal-document-generate')).toHaveCount(0);

  const emptyGenerate = qa(page, 'invoice-documents-empty-generate');
  await expect(emptyGenerate).toBeVisible();
  await emptyGenerate.scrollIntoViewIfNeeded();
  await emptyGenerate.click();
  await expect(qa(page, 'invoice-doc-generate-invoice')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-act')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-upd')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-contract')).toBeVisible();
  await expect(qa(page, 'invoice-doc-generate-vat-invoice')).toBeVisible();
  await qa(page, 'invoice-doc-generate-invoice').click();
  await expect(page.getByText('Счёт сформирован').first()).toBeVisible();

  const docRow = sharedSection
    .locator('[data-qa^="invoice-document-row-"]')
    .filter({ hasText: 'Документ по счёту СЧ-2026-0001' });
  await expect(docRow).toBeVisible();
  await expect(docRow).toContainText('СЧ-2026-0001');
  await expect(docRow).not.toContainText('DOC-');
  const pdfButton = docRow.locator('[data-qa^="invoice-doc-pdf-"]');
  await expect(pdfButton).toBeEnabled();
  await pdfButton.click();
  const banner = qa(page, 'invoice-template-required');
  await expect(banner).toBeVisible();
  await expect(banner).toContainText('Для печати не выбран шаблон документа.');
  await expect(qa(page, 'invoice-documents-templates-link')).toHaveAttribute(
    'href',
    '#/settings?tab=templates',
  );
  await expect(page.getByText('Шаблон документа не выбран').first()).toBeVisible();

  options.documentTemplateMissing = false;
  const downloadPromise = page.waitForEvent('download');
  await pdfButton.click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toMatch(/\.pdf$/);
  await expect(page.getByText('Счёт: PDF скачан').first()).toBeVisible();
  await expect(qa(page, 'invoice-template-required')).toHaveCount(0);

  await qa(page, 'deal-document-file-input').setInputFiles({
    name: 'dogovor.pdf',
    mimeType: 'application/pdf',
    buffer: Buffer.from('%PDF-1.4 mock upload', 'utf8'),
  });
  await expect(page.getByText('Документ загружен').first()).toBeVisible();
  await expect(qa(page, 'deal-document-row-2')).toContainText('dogovor.pdf');
  expect(requestLog.some((entry) => entry.startsWith('POST /documents'))).toBe(true);
  expect(requestLog.some((entry) => entry.startsWith('POST /attachments'))).toBe(true);
});

test('deal payments: summary list and accept payment via dialog', async ({ page }) => {
  const payments: MockInvoicePaymentSeed[] = [
    {
      id: 1,
      invoiceId: 1,
      amount: 50000,
      source: 'deal',
      method: 'manual',
      paidAt: '2026-12-01',
    },
  ];
  await login(page, 'manager', {
    wallets: WALLETS,
    counterparties: COUNTERPARTIES,
    invoices: [makeInvoice({ id: 1, dealId: 1, paidAmount: asKopecks(50000), outstanding: asKopecks(100000) })],
    invoicePayments: payments,
  });
  await openDeal(page, '#/deals/1?tab=payments');

  const meta = qa(page, 'deal-payments-meta');
  await expect(meta).toContainText(/500,00/);
  await expect(meta).toContainText(/1\s*000,00/);
  await expect(qa(page, 'deal-payments-table')).toBeVisible();
  await expect(qa(page, 'deal-payment-row-1')).toContainText(/500,00/);

  await qa(page, 'deal-payments-accept').click();
  const dialog = qa(page, 'deal-payment-dialog');
  await expect(dialog).toBeVisible();
  await expect(dialog).toContainText('Оплата будет привязана к сделке и счёту');
  await qa(page, 'deal-payment-amount').locator('input').fill('500');
  const register = await waitForApiCall(page, '/invoices/1/payments');
  await qa(page, 'deal-payment-submit').click();
  await register.fulfilled;
  expect(register.method()).toBe('POST');
  expect(register.postData() ?? '').toContain('"source":"deal"');
  expect(register.postData() ?? '').toContain('"amount":50000');
  await expect(dialog).toBeHidden();
  await expect(page.getByText('Оплата принята').first()).toBeVisible();
  await expect(meta).toContainText(/1\s*000,00/);
  await expect(meta).toContainText(/500,00/);
  await expect(qa(page, 'deal-payment-row-2')).toBeVisible();
});

test('deal history: filters, details collapse and URL params', async ({ page }) => {
  await login(page, 'manager');
  await openDeal(page, '#/deals/1?tab=history');

  await expect(qa(page, 'deal-history')).toBeVisible();
  await expect(qa(page, 'deal-history-timeline')).toBeVisible();
  await expect(qa(page, 'deal-history-timeline')).toContainText('Сменил стадию');

  const details = page.locator('[data-qa^="deal-history-details-toggle-"]').first();
  await details.click();
  await expect(details).toHaveAttribute('aria-expanded', 'true');
  await expect(qa(page, 'deal-history')).toContainText('Переговоры');
  await details.click();
  await expect(details).toHaveAttribute('aria-expanded', 'false');

  await selectGravityOption(page, 'deal-history-type-filter', 'Стадия');
  await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('historyType=stage');
  await expect(qa(page, 'deal-history-timeline')).toContainText('Сменил стадию');
  await expect(qa(page, 'deal-history-timeline')).not.toContainText('Создал сделку');

  await qa(page, 'deal-history-reset').click();
  await selectGravityOption(page, 'deal-history-author-filter', 'Система');
  await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('historyUser=system');
  await expect(qa(page, 'deal-history-timeline')).toContainText('Сгенерировал документ');
  await expect(qa(page, 'deal-history-timeline')).not.toContainText('Создал сделку');

  await selectGravityOption(page, 'deal-history-type-filter', 'Платёж');
  await expect(qa(page, 'deal-history-filtered-empty')).toBeVisible();
  await qa(page, 'deal-history').getByRole('button', { name: 'Сбросить фильтры' }).click();
  await expect(qa(page, 'deal-history-timeline')).toContainText('Создал сделку');

  await selectGravityOption(page, 'deal-history-period-filter', 'За 30 дней');
  await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('historyPeriod=30d');
  await expect(qa(page, 'deal-history')).toBeVisible();
});

test('deal RBAC: accountant is read-only across card sections', async ({ page }) => {
  await login(page, 'accountant', {
    invoices: [makeInvoice({ id: 1, dealId: 1 })],
    dealItems: [
      {
        id: 1,
        dealId: 1,
        name: 'Позиция бухгалтера',
        quantity: '1',
        price: 100000,
        discountPercent: 0,
      },
    ],
    tasks: [
      {
        id: 1,
        title: 'Задача для просмотра',
        status: 'todo',
        entityType: 'deal',
        entityId: 1,
      },
    ],
  });
  await openDeal(page);

  await expect(qa(page, 'deal-detail-page')).toBeVisible();
  await expect(qa(page, 'deal-title-edit')).toBeDisabled();
  await expect(qa(page, 'deal-edit')).toBeDisabled();
  await expect(qa(page, 'deal-documents-menu')).toBeDisabled();
  await expect(qa(page, 'deal-task-quick-input')).toHaveCount(0);
  await expect(qa(page, 'deal-comment-input')).toHaveCount(0);
  await expect(qa(page, 'deal-task-complete-1')).toBeDisabled();
  await expect(qa(page, 'deal-accept-payment-disabled')).toBeDisabled();

  await qa(page, 'deal-more-actions').click();
  await expect(qa(page, 'deal-delete')).toHaveClass(/g-menu__item_disabled/);
  await page.keyboard.press('Escape');

  await qa(page, 'deal-tab-items').click();
  await expect(qa(page, 'deal-items-tab')).toContainText('Только просмотр');
  await expect(qa(page, 'deal-item-add')).toHaveCount(0);
  await expect(qa(page, 'deal-items-save')).toHaveCount(0);
  await expect(qa(page, 'deal-item-row-0')).toContainText('Позиция бухгалтера');

  await qa(page, 'deal-tab-invoices').click();
  await expect(qa(page, 'deal-invoice-create')).toBeDisabled();
  await expect(qa(page, 'deal-invoice-from-deal')).toBeDisabled();
  await expect(qa(page, 'deal-invoice-open-1')).toBeVisible();
  await expect(qa(page, 'deal-invoice-pay-1')).toHaveCount(0);

  await qa(page, 'deal-tab-documents').click();
  await expect(qa(page, 'deal-document-generate')).toHaveCount(0);
  await expect(qa(page, 'deal-document-upload')).toBeDisabled();
  await expect(qa(page, 'deal-document-invoice-documents')).toBeVisible();

  await qa(page, 'deal-tab-payments').click();
  await expect(qa(page, 'deal-payments-accept')).toBeDisabled();

  const mutationStatus = await page.evaluate(async () => {
    const response = await fetch('/finik-api/deals/1', {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ title: 'Недоступно' }),
    });
    return response.status;
  });
  expect(mutationStatus).toBe(403);
});

test('deal card is responsive and has no horizontal overflow at 1440/1280/1024/768/375', async ({
  page,
}) => {
  await login(page, 'manager', {
    products: PRODUCTS,
    invoices: [makeInvoice({ id: 1, dealId: 1 })],
    documents: [makeDealDoc()],
    dealItems: [
      {
        id: 1,
        dealId: 1,
        name: 'Очень длинное наименование позиции сделки для проверки переноса',
        quantity: '2',
        price: 50000,
        discountPercent: 10,
        vatRate: 20,
      },
    ],
  });
  await openDeal(page, '#/deals/1?tab=items');

  for (const viewport of [
    { width: 1440, height: 1000 },
    { width: 1280, height: 900 },
    { width: 1024, height: 900 },
    { width: 768, height: 900 },
    { width: 375, height: 900 },
  ]) {
    await page.setViewportSize(viewport);
    await expect(qa(page, 'deal-detail-page')).toBeVisible();

    if (viewport.width >= 1200) {
      await expect(qa(page, 'deal-sidebar')).toBeVisible();
      await expect(qa(page, 'deal-mobile-finance')).toBeHidden();
    } else {
      await expect(qa(page, 'deal-sidebar')).toBeHidden();
      await expect(qa(page, 'deal-mobile-finance')).toBeVisible();
    }

    if (viewport.width <= 767) {
      await expect(qa(page, 'deal-item-card-0')).toBeVisible();
      await expect(qa(page, 'deal-items-table')).toHaveCount(0);
    } else {
      await expect(qa(page, 'deal-items-table')).toBeVisible();
    }

    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow, `items overflow at ${viewport.width}`).toBeLessThanOrEqual(1);
  }

  // На мобильном свойства и финансы открываются в offcanvas.
  await qa(page, 'deal-properties-open').click();
  const drawer = qa(page, 'deal-properties-drawer');
  await expect(drawer).toBeVisible();
  await expect(drawer).toContainText('Финансы');
  await expect(drawer).toContainText('Ключевые реквизиты');
  await page.keyboard.press('Escape');
  await expect(drawer).toBeHidden();

  await qa(page, 'deal-tab-activities').click();
  const activitiesOverflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
  );
  expect(activitiesOverflow, 'activities overflow at 375').toBeLessThanOrEqual(1);
});

test('deal states: skeleton, detail/feed/items/payments/history errors and retry', async ({ page }) => {
  const options: ApiMockOptions = {
    dealDetailDelayMs: 500,
    dealDetailError: true,
    dealFeedError: true,
    dealItemsError: true,
    dealPaymentsError: true,
    dealHistoryError: true,
  };
  await login(page, 'manager', options);
  await page.goto('/#/deals/1');

  await expect(qa(page, 'deal-detail-skeleton')).toBeVisible();
  await expect(qa(page, 'error-state')).toBeVisible();
  options.dealDetailError = false;
  await qa(page, 'error-state').getByRole('button', { name: 'Повторить' }).click();
  await expect(qa(page, 'deal-detail-page')).toBeVisible();

  // Активности: ошибка ленты и повтор.
  await expect(qa(page, 'deal-activities-tab').locator('[data-qa="error-state"]')).toBeVisible();
  options.dealFeedError = false;
  await qa(page, 'deal-activities-tab').getByRole('button', { name: 'Повторить' }).first().click();
  await expect(qa(page, 'deal-activity-timeline')).toBeVisible();

  // Товары: ошибка загрузки и повтор -> пустое состояние.
  await qa(page, 'deal-tab-items').click();
  await expect(page.locator('#deal-panel-items [data-qa="error-state"]')).toBeVisible();
  options.dealItemsError = false;
  await qa(page, 'deal-items-tab').getByRole('button', { name: 'Повторить' }).click();
  await expect(qa(page, 'deal-items-empty')).toBeVisible();

  // Платежи: ошибка загрузки и повтор -> пустое состояние.
  await qa(page, 'deal-tab-payments').click();
  await expect(page.locator('#deal-panel-payments [data-qa="error-state"]')).toBeVisible();
  options.dealPaymentsError = false;
  await qa(page, 'deal-payments-tab').getByRole('button', { name: 'Повторить' }).click();
  await expect(qa(page, 'deal-payments-empty')).toBeVisible();

  // История: ошибка загрузки и повтор -> лента событий.
  await qa(page, 'deal-tab-history').click();
  await expect(page.locator('#deal-panel-history [data-qa="error-state"]')).toBeVisible();
  options.dealHistoryError = false;
  await qa(page, 'deal-history').getByRole('button', { name: 'Повторить' }).click();
  await expect(qa(page, 'deal-history-timeline')).toBeVisible();
});
