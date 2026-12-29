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

async function openDealFieldsSettings(page: import('@playwright/test').Page): Promise<void> {
  await page.goto('/#/settings');
  await expect(qa(page, 'settings-tabs')).toBeVisible();
  await qa(page, 'settings-tabs').getByText('CRM', { exact: true }).click();
  await expect(qa(page, 'crm-settings-tabs')).toBeVisible();
  await qa(page, 'crm-settings-tabs').getByText('Дополнительные поля', { exact: true }).click();
  await expect(qa(page, 'crm-custom-fields-entity-tabs')).toBeVisible();
  await qa(page, 'crm-custom-fields-entity-tabs').getByText('Сделка', { exact: true }).click();
  await expect(qa(page, 'crm-deal-field-create')).toBeVisible();
}

test('admin: create custom field, edit deal value, see it in card and automation', async ({ page }) => {
  const requestLog: string[] = [];
  await login(page, 'admin', { requestLog });
  await openDealFieldsSettings(page);

  await qa(page, 'crm-deal-field-create').click();
  await expect(qa(page, 'crm-deal-field-dialog')).toBeVisible();
  await qa(page, 'crm-deal-field-name').locator('input').fill('Бюджет клиента');
  await qa(page, 'crm-deal-field-code').locator('input').fill('client_budget');
  await selectGravityOption(page, 'crm-deal-field-type', 'Деньги');
  await qa(page, 'crm-deal-field-default').locator('input').fill('1000');
  await qa(page, 'crm-deal-field-submit').click();

  await expect(qa(page, 'crm-deal-fields-table')).toContainText('Бюджет клиента');
  await expect(qa(page, 'crm-deal-fields-table')).toContainText('client_budget');
  await expect(qa(page, 'crm-deal-fields-table')).toContainText('Деньги');

  await gotoHash(page, '#/deals/1');
  await expect(qa(page, 'deal-detail-page')).toBeVisible();
  await qa(page, 'deal-edit').click();
  await expect(qa(page, 'deal-form-dialog')).toBeVisible();
  await expect(qa(page, 'deal-custom-fields-section')).toBeVisible();
  await expect(qa(page, 'deal-custom-field-client_budget')).toBeVisible();

  await qa(page, 'deal-custom-field-client_budget').locator('input').fill('1500,50');
  const updateCall = await waitForApiCall(page, '/deals/1');
  await qa(page, 'deal-form-submit').click();
  await updateCall.fulfilled;

  const updateBody = updateCall.postData() ?? '';
  expect(updateCall.method()).toBe('PATCH');
  expect(updateBody).toContain('"customFields"');
  expect(updateBody).toContain('"client_budget":150050');

  await expect(qa(page, 'deal-additional-summary')).toBeVisible();
  await qa(page, 'deal-additional-summary').click();
  await expect(qa(page, 'deal-custom-fields-card')).toBeVisible();
  await expect(qa(page, 'deal-custom-fields-card')).toContainText('Бюджет клиента');
  await expect(qa(page, 'deal-custom-fields-card')).toContainText(/1\s*500,50/);

  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-create')).toBeVisible();
  await qa(page, 'automation-create').click();
  await qa(page, 'automation-name').locator('input').fill('E2E: бюджет клиента');

  await qa(page, 'conditions-add-condition').click();
  await selectGravityOption(page, 'conditions.0-field', 'Бюджет клиента');
  await selectGravityOption(page, 'conditions.0-operator', 'больше');
  await qa(page, 'conditions.0-value').locator('input').fill('1000');

  await selectGravityOption(page, 'actions-add', 'Установить поле');
  await selectGravityOption(page, 'actions.0.params-field', 'Бюджет клиента');
  await qa(page, 'actions.0.params-value').locator('input').fill('2000');

  const createCall = await waitForApiCall(page, '/crm/automation/rules');
  await qa(page, 'automation-save').click();
  await createCall.fulfilled;
  const createBody = createCall.postData() ?? '';
  expect(createBody).toContain('"field":"custom.client_budget"');
  expect(createBody).toContain('"value":100000');
  expect(createBody).toContain('"value":200000');

  await page.waitForFunction(() => /#\/crm\/automation\/rules\/\d+/.test(window.location.hash));
  await qa(page, 'automation-dry-run-entity-id').locator('input').fill('1');
  await qa(page, 'automation-dry-run-test').click();
  await expect(qa(page, 'automation-dry-run-result')).toBeVisible();
  await expect(qa(page, 'automation-dry-run-actions')).toContainText('Установить поле');
});

test('crm settings: deal entity is hidden when the deal module is disabled', async ({ page }) => {
  await login(page, 'admin', {
    modules: { deal: false, crm: true, contact: true, counterparty: true },
  });
  await page.goto('/#/settings');
  await expect(qa(page, 'settings-tabs')).toBeVisible();
  await qa(page, 'settings-tabs').getByText('CRM', { exact: true }).click();
  await expect(qa(page, 'crm-settings-tabs')).toBeVisible();
  await qa(page, 'crm-settings-tabs').getByText('Дополнительные поля', { exact: true }).click();
  await expect(qa(page, 'crm-custom-fields-entity-tabs')).toBeVisible();
  await expect(
    qa(page, 'crm-custom-fields-entity-tabs').getByText('Сделка', { exact: true }),
  ).toHaveCount(0);
  await expect(
    qa(page, 'crm-custom-fields-entity-tabs').getByText('Контакт', { exact: true }),
  ).toBeVisible();
});

test('crm settings: custom fields tab is hidden when all entity modules are disabled', async ({ page }) => {
  await login(page, 'admin', {
    modules: { deal: false, contact: false, counterparty: false, crm: true },
  });
  await page.goto('/#/settings');
  await expect(qa(page, 'settings-tabs')).toBeVisible();
  await qa(page, 'settings-tabs').getByText('CRM', { exact: true }).click();
  await expect(qa(page, 'crm-settings-tabs')).toBeVisible();
  await expect(
    qa(page, 'crm-settings-tabs').getByText('Дополнительные поля', { exact: true }),
  ).toHaveCount(0);
});

test('manager: CRM custom fields settings stay admin-only', async ({ page }) => {
  await login(page, 'manager');
  await page.goto('/#/settings');
  await expect(qa(page, 'settings-tabs')).toBeVisible();
  await expect(qa(page, 'settings-tabs').getByText('CRM', { exact: true })).toHaveCount(0);
  await expect(page.getByText('Дополнительные поля', { exact: true })).toHaveCount(0);
});
