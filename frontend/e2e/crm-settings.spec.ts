/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa } from './support/ui';

/** Настройки → CRM: подвкладки и справочники (admin-only). */
test('CRM settings tabs: general, pipelines, dictionaries, 1C', async ({ page }) => {
  await login(page, 'admin');

  await page.goto('/#/settings');
  await qa(page, 'settings-tabs').getByText('CRM', { exact: true }).click();
  await expect(qa(page, 'crm-settings-tabs')).toBeVisible();

  await qa(page, 'crm-settings-tabs').getByText('Воронки и стадии', { exact: true }).click();
  await expect(qa(page, 'crm-pipeline-1')).toBeVisible();
  await expect(qa(page, 'crm-stage-1')).toBeVisible();

  await qa(page, 'crm-settings-tabs').getByText('Типы', { exact: true }).click();
  await expect(qa(page, 'crm-deal-types-table')).toBeVisible();

  await qa(page, 'crm-settings-tabs').getByText('Валюты', { exact: true }).click();
  await expect(qa(page, 'crm-currencies-table')).toBeVisible();

  await qa(page, 'crm-settings-tabs').getByText('1С', { exact: true }).click();
  await expect(qa(page, 'crm-onec-mode')).toBeVisible();
});
