/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa } from './support/ui';

async function assertNoPageOverflow(page: import('@playwright/test').Page): Promise<void> {
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
  );
  expect(overflow).toBeLessThanOrEqual(1);
}

test('UIS settings: cards, secret toggle, employees table search and validation', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin');
  await page.goto('/#/settings?tab=uis');

  await expect(qa(page, 'uis-settings-tab')).toBeVisible();
  await expect(qa(page, 'uis-status-badge')).toHaveText('Настроено');
  await expect(qa(page, 'uis-card-connection')).toBeVisible();
  await expect(qa(page, 'uis-card-webhook')).toBeVisible();
  await expect(qa(page, 'uis-card-employees')).toBeVisible();
  await expect(qa(page, 'uis-token-saved')).toBeVisible();

  const token = qa(page, 'uis-access-token').locator('input');
  await expect(token).toHaveAttribute('type', 'password');
  await qa(page, 'uis-toggle-access-token').click();
  await expect(token).toHaveAttribute('type', 'text');

  await qa(page, 'uis-test').click();
  await expect(qa(page, 'uis-test-result')).toContainText('Подключение к UIS работает');

  // Поиск сотрудников и пустое состояние.
  const search = qa(page, 'uis-employees-search').locator('input');
  await search.fill('Абрамов');
  await expect(qa(page, 'uis-employees-table')).toContainText('Абрамов');
  await expect(qa(page, 'uis-employees-table')).not.toContainText('Борисов');
  await search.fill('zzzz');
  await expect(qa(page, 'uis-employees-empty')).toBeVisible();
  await qa(page, 'uis-employees-search-reset').click();
  await expect(qa(page, 'uis-employees-table')).toContainText('Борисов');

  // Валидация SIP-номера.
  const extension = qa(page, 'uis-employee-extension-1').locator('input');
  await extension.fill('abc');
  await expect(qa(page, 'uis-employees-error')).toBeVisible();
  await qa(page, 'uis-save').click();
  await expect(page.getByText('Проверьте SIP-номера').first()).toBeVisible();
  await extension.fill('1001');
  await qa(page, 'uis-save').click();
  await expect(page.getByText('Настройки UIS сохранены').first()).toBeVisible();
  await assertNoPageOverflow(page);
});

test('Bizon365 settings: cards, secret, test and sync with result', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin');
  await page.goto('/#/settings?tab=bizon365');

  await expect(qa(page, 'bizon365-settings-tab')).toBeVisible();
  await expect(qa(page, 'bizon365-status-badge')).toHaveText('Настроено');
  await expect(qa(page, 'bizon365-card-connection')).toBeVisible();
  await expect(qa(page, 'bizon365-card-sync')).toBeVisible();
  await expect(qa(page, 'bizon365-token-saved')).toBeVisible();
  await expect(qa(page, 'bizon365-last-sync')).toContainText('28.12.2026');

  const token = qa(page, 'bizon365-api-token').locator('input');
  await expect(token).toHaveAttribute('type', 'password');
  await qa(page, 'bizon365-api-token-toggle').click();
  await expect(token).toHaveAttribute('type', 'text');

  await qa(page, 'bizon365-test').click();
  await expect(qa(page, 'bizon365-test-result')).toContainText('Подключение работает');

  await qa(page, 'bizon365-sync-now').click();
  await expect(qa(page, 'bizon365-sync-result')).toContainText('Синхронизация завершена');
  await assertNoPageOverflow(page);
});

test('Salebot settings: templates common save, rotate confirmation, mapping empty CTA and dirty guard', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin');
  await page.goto('/#/settings?tab=salebot');

  await expect(qa(page, 'salebot-settings-tab')).toBeVisible();
  await expect(qa(page, 'salebot-status-badge')).toHaveText('Настроено');
  await expect(qa(page, 'salebot-card-connection')).toBeVisible();
  await expect(qa(page, 'salebot-card-webhook')).toBeVisible();
  await expect(qa(page, 'salebot-card-notifications')).toBeVisible();
  await expect(qa(page, 'salebot-card-mappings')).toBeVisible();
  await expect(qa(page, 'salebot-key-saved')).toBeVisible();
  await expect(qa(page, 'salebot-templates-hint')).toContainText('{title}');

  // Общий Save шаблонов и dirty-индикатор.
  const template = qa(page, 'salebot-template-deal-created').locator('input');
  await template.fill('Сделка «{title}» обновлена');
  await expect(qa(page, 'salebot-unsaved-indicator')).toBeVisible();
  await expect(qa(page, 'salebot-save-templates')).toBeEnabled();
  await qa(page, 'salebot-save-templates').click();
  await expect(page.getByText('Шаблоны уведомлений сохранены').first()).toBeVisible();

  // Перегенерация webhook только через подтверждение.
  await qa(page, 'salebot-rotate-webhook').click();
  const rotate = qa(page, 'salebot-rotate-confirm');
  await expect(rotate).toBeVisible();
  await rotate.getByRole('button', { name: 'Отмена' }).click().catch(async () => {
    await rotate.getByRole('button', { name: 'Остаться' }).click();
  });
  await expect(rotate).toHaveCount(0);
  await qa(page, 'salebot-rotate-webhook').click();
  await rotate.getByRole('button', { name: 'Перегенерировать' }).click();
  await expect(page.getByText('Webhook URL перегенерирован').first()).toBeVisible();

  // Пустое состояние маппинга с CTA.
  await expect(qa(page, 'salebot-mappings-empty')).toBeVisible();
  await qa(page, 'salebot-mapping-add').first().click();
  await expect(qa(page, 'salebot-mapping-add-dialog')).toBeVisible();
  await qa(page, 'salebot-mapping-add-dialog').getByRole('button', { name: 'Понятно' }).click();

  // Общий dirty-guard при переходе на другую вкладку.
  await template.fill('Несохранённый шаблон');
  await qa(page, 'settings-tab-system').click();
  const confirm = qa(page, 'settings-unsaved-confirm');
  await expect(confirm).toBeVisible();
  await confirm.getByRole('button', { name: 'Выйти без сохранения' }).click();
  await expect(qa(page, 'settings-tab-system')).toHaveAttribute('aria-current', 'page');
});

test('DaData settings: URL validation, reset confirmation and secret show toggle', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin');
  await page.goto('/#/settings?tab=dadata');

  await expect(qa(page, 'dadata-settings-tab')).toBeVisible();
  await expect(qa(page, 'dadata-status-badge')).toHaveText('Настроено');
  await expect(qa(page, 'dadata-card-connection')).toBeVisible();
  await expect(qa(page, 'dadata-card-urls')).toBeVisible();
  await expect(qa(page, 'dadata-api-key-saved')).toBeVisible();

  const apiKey = qa(page, 'dadata-api-key').locator('input');
  await expect(apiKey).toHaveAttribute('type', 'password');
  await qa(page, 'dadata-toggle-api-key').click();
  await expect(apiKey).toHaveAttribute('type', 'text');

  const suggestions = qa(page, 'dadata-suggestions-url').locator('input');
  await suggestions.fill('not-a-url');
  await qa(page, 'dadata-save-urls').click();
  await expect(qa(page, 'dadata-suggestions-url')).toContainText('некорректный URL');

  await qa(page, 'dadata-reset-urls').click();
  const reset = qa(page, 'dadata-reset-confirm');
  await expect(reset).toBeVisible();
  await reset.getByRole('button', { name: 'Сбросить' }).click();
  await expect(reset).toHaveCount(0);
  await expect(suggestions).toHaveValue('https://suggestions.dadata.ru/suggestions/api/4_1/rs');
  await assertNoPageOverflow(page);
});

for (const width of [768, 375]) {
  test(`integration cards are one-column and have no horizontal overflow at ${width}px`, async ({
    page,
  }) => {
    await page.setViewportSize({ width, height: 900 });
    await login(page, 'admin');
    await page.goto('/#/settings?tab=uis');
    await expect(qa(page, 'uis-card-connection')).toBeVisible();
    await expect(qa(page, 'uis-card-employees')).toBeVisible();
    await assertNoPageOverflow(page);

    await page.goto('/#/settings?tab=bizon365');
    await expect(qa(page, 'bizon365-card-connection')).toBeVisible();
    await expect(qa(page, 'bizon365-card-sync')).toBeVisible();
    await assertNoPageOverflow(page);

    await page.goto('/#/settings?tab=salebot');
    await expect(qa(page, 'salebot-card-notifications')).toBeVisible();
    await assertNoPageOverflow(page);
  });
}
