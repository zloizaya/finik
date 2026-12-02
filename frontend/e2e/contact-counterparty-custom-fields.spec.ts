/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa, selectGravityOption } from './support/ui';
import { waitForApiCall } from './support/api-mock';

async function gotoHash(page: import('@playwright/test').Page, hash: string): Promise<void> {
  await page.evaluate((nextHash) => {
    window.location.hash = nextHash;
  }, hash);
}

async function openCustomFieldsSettings(
  page: import('@playwright/test').Page,
  entityLabel: 'Контакт' | 'Контрагент',
): Promise<void> {
  await page.goto('/#/settings');
  await expect(qa(page, 'settings-tabs')).toBeVisible();
  await qa(page, 'settings-tabs').getByText('CRM', { exact: true }).click();
  await expect(qa(page, 'crm-settings-tabs')).toBeVisible();
  await qa(page, 'crm-settings-tabs').getByText('Дополнительные поля', { exact: true }).click();
  await expect(qa(page, 'crm-custom-fields-entity-tabs')).toBeVisible();
  await qa(page, 'crm-custom-fields-entity-tabs').getByText(entityLabel, { exact: true }).click();
}

test('contact custom field: create in CRM, fill in form, see in detail card', async ({ page }) => {
  await login(page, 'admin', {
    contacts: [{ id: 1, fullName: 'Иван Петров' }],
  });
  await openCustomFieldsSettings(page, 'Контакт');

  await qa(page, 'crm-contact-field-create').click();
  await expect(qa(page, 'crm-contact-field-dialog')).toBeVisible();
  await qa(page, 'crm-contact-field-name').locator('input').fill('Сегмент клиента');
  await qa(page, 'crm-contact-field-code').locator('input').fill('client_segment');
  await qa(page, 'crm-contact-field-submit').click();

  await expect(qa(page, 'crm-contact-fields-table')).toContainText('Сегмент клиента');
  await expect(qa(page, 'crm-contact-fields-table')).toContainText('client_segment');

  await gotoHash(page, '#/contacts/1');
  await expect(qa(page, 'contact-edit')).toBeVisible();
  await qa(page, 'contact-edit').click();
  await expect(qa(page, 'contact-form-dialog')).toBeVisible();
  await expect(qa(page, 'contact-custom-fields-section')).toBeVisible();

  const fieldInput = qa(page, 'contact-custom-field-client_segment').locator('input');
  await expect(fieldInput).toBeVisible();
  await fieldInput.fill('VIP');

  const updateCall = await waitForApiCall(page, '/contacts/1');
  await qa(page, 'contact-submit').click();
  await updateCall.fulfilled;

  expect(updateCall.method()).toBe('PATCH');
  expect(updateCall.postData() ?? '').toContain('"customFields"');
  expect(updateCall.postData() ?? '').toContain('"client_segment":"VIP"');

  await expect(qa(page, 'contact-custom-fields-card')).toBeVisible();
  await expect(qa(page, 'contact-custom-fields-card')).toContainText('Сегмент клиента');
  await expect(qa(page, 'contact-custom-fields-card')).toContainText('VIP');
});

test('counterparty custom field: money value in form and detail card', async ({ page }) => {
  await login(page, 'admin', {
    counterparties: [{ id: 1, name: 'ООО Ромашка' }],
  });
  await openCustomFieldsSettings(page, 'Контрагент');

  await qa(page, 'crm-counterparty-field-create').click();
  await expect(qa(page, 'crm-counterparty-field-dialog')).toBeVisible();
  await qa(page, 'crm-counterparty-field-name').locator('input').fill('Кредитный лимит');
  await qa(page, 'crm-counterparty-field-code').locator('input').fill('credit_limit');
  await selectGravityOption(page, 'crm-counterparty-field-type', 'Деньги');
  await qa(page, 'crm-counterparty-field-submit').click();

  await expect(qa(page, 'crm-counterparty-fields-table')).toContainText('Кредитный лимит');

  await gotoHash(page, '#/counterparties/1');
  await expect(qa(page, 'counterparty-requisites')).toBeVisible();
  await qa(page, 'counterparty-edit').click();
  await expect(qa(page, 'counterparty-edit-dialog')).toBeVisible();
  await expect(qa(page, 'counterparty-custom-fields-section')).toBeVisible();

  const fieldInput = qa(page, 'counterparty-custom-field-credit_limit').locator('input');
  await expect(fieldInput).toBeVisible();
  await fieldInput.fill('2500,50');

  const updateCall = await waitForApiCall(page, '/counterparties/1');
  await qa(page, 'counterparty-edit-submit').click();
  await updateCall.fulfilled;

  expect(updateCall.method()).toBe('PATCH');
  expect(updateCall.postData() ?? '').toContain('"customFields"');
  expect(updateCall.postData() ?? '').toContain('"credit_limit":250050');

  await expect(qa(page, 'counterparty-custom-fields-card')).toBeVisible();
  await expect(qa(page, 'counterparty-custom-fields-card')).toContainText('Кредитный лимит');
  await expect(qa(page, 'counterparty-custom-fields-card')).toContainText(/2\s*500,50/);
});

test('counterparty create form sends custom fields', async ({ page }) => {
  await login(page, 'admin');
  await openCustomFieldsSettings(page, 'Контрагент');

  await qa(page, 'crm-counterparty-field-create').click();
  await qa(page, 'crm-counterparty-field-name').locator('input').fill('Сегмент контрагента');
  await qa(page, 'crm-counterparty-field-code').locator('input').fill('partner_segment');
  await qa(page, 'crm-counterparty-field-submit').click();

  await gotoHash(page, '#/counterparties');
  await expect(qa(page, 'counterparty-create-button')).toBeVisible();
  await qa(page, 'counterparty-create-button').click();
  await expect(qa(page, 'counterparty-form-dialog')).toBeVisible();
  await qa(page, 'counterparty-name-input').locator('input').fill('ООО Новый партнёр');
  await expect(qa(page, 'counterparty-custom-fields-section')).toBeVisible();
  await qa(page, 'counterparty-custom-field-partner_segment')
    .locator('input')
    .fill('ключевой');

  const createCall = await waitForApiCall(page, '/counterparties');
  await qa(page, 'counterparty-submit').click();
  await createCall.fulfilled;

  expect(createCall.method()).toBe('POST');
  expect(createCall.postData() ?? '').toContain('"customFields"');
  expect(createCall.postData() ?? '').toContain('"partner_segment":"ключевой"');
});

test('contact custom fields section is hidden when the contact module is disabled', async ({ page }) => {
  await login(page, 'admin', {
    modules: { contact: false, counterparty: true, deal: true, crm: true },
  });
  await page.goto('/#/settings');
  await expect(qa(page, 'settings-tabs')).toBeVisible();
  await qa(page, 'settings-tabs').getByText('CRM', { exact: true }).click();
  await qa(page, 'crm-settings-tabs').getByText('Дополнительные поля', { exact: true }).click();
  await expect(
    qa(page, 'crm-custom-fields-entity-tabs').getByText('Контакт', { exact: true }),
  ).toHaveCount(0);
  await expect(
    qa(page, 'crm-custom-fields-entity-tabs').getByText('Контрагент', { exact: true }),
  ).toBeVisible();
});
