/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { expect, test } from '@playwright/test';
import { login } from './support/ui';

const CONTACTS = [{ id: 1, fullName: 'Иван Петров', counterpartyId: null }];
const PROJECTS = [{ id: 42, name: 'Проект «Альфа»', code: 'ALPHA' }];

async function openInvoiceForm(page: import('@playwright/test').Page): Promise<void> {
  await page.goto('/#/invoices');
  await expect(page.locator('[data-qa="invoice-create-button"]')).toBeVisible();
  await page.locator('[data-qa="invoice-create-button"]').click();
  await expect(page.locator('[data-qa="invoice-form-dialog"]')).toBeVisible();
}

test('при выключенном контрагенте счёт создаётся на контакт', async ({ page }) => {
  await login(page, 'admin', {
    modules: { counterparty: false, contact: true },
    contacts: CONTACTS,
  });

  await page.locator('[data-qa="navbar-sidebar-toggle"]').click();
  await expect(page.getByText('Контрагенты', { exact: true })).toHaveCount(0);
  await expect(page.getByText('Контакты', { exact: true }).first()).toBeVisible();

  await openInvoiceForm(page);

  await expect(page.locator('[data-qa="invoice-counterparty-select"]')).toHaveCount(0);
  await expect(page.locator('[data-qa="invoice-contact-select"]')).toBeVisible();

  await page.locator('[data-qa="invoice-number-input"] input').fill('С-2026-001');
  await page.locator('[data-qa="invoice-amount-input"] input').fill('1000');
  await page.locator('[data-qa="invoice-contact-select"]').click();
  await page.locator('[role="option"]', { hasText: 'Иван Петров' }).first().click({ force: true });

  await expect(page.getByRole('button', { name: 'Создать' })).toBeEnabled();
});

test('при выключенных контрагенте и контакте создание счёта заблокировано', async ({ page }) => {
  await login(page, 'admin', {
    modules: { counterparty: false, contact: false },
  });

  await page.locator('[data-qa="navbar-sidebar-toggle"]').click();
  await expect(page.getByText('Контрагенты', { exact: true })).toHaveCount(0);
  await expect(page.getByText('Контакты', { exact: true })).toHaveCount(0);

  await openInvoiceForm(page);

  await expect(page.locator('[data-qa="invoice-counterparty-select"]')).toHaveCount(0);
  await expect(page.locator('[data-qa="invoice-contact-select"]')).toHaveCount(0);

  await page.locator('[data-qa="invoice-number-input"] input').fill('С-2026-002');
  await page.locator('[data-qa="invoice-amount-input"] input').fill('1000');

  await expect(page.getByRole('button', { name: 'Создать' })).toBeDisabled();
});

test('после включения модулей поля контрагента и контакта возвращаются', async ({ page }) => {
  await login(page, 'admin', {
    modules: { counterparty: true, contact: true },
    counterparties: [{ id: 7, name: 'ООО «Ромашка»' }],
    contacts: CONTACTS,
  });

  await openInvoiceForm(page);

  await expect(page.locator('[data-qa="invoice-counterparty-select"]')).toBeVisible();
  await expect(page.locator('[data-qa="invoice-contact-select"]')).toBeVisible();
});

test('при выключенном модуле проектов пункт меню скрыт, прямой переход перенаправляется', async ({
  page,
}) => {
  const requests: string[] = [];
  await login(page, 'admin', {
    modules: { project: false },
    projects: PROJECTS,
    requestLog: requests,
  });

  // Карта модулей применяется до RBAC-проб: выключенный project не запрашивается.
  expect(requests.some((request) => request.startsWith('GET /projects'))).toBe(false);

  await page.locator('[data-qa="navbar-sidebar-toggle"]').click();
  await expect(page.getByText('Проекты', { exact: true })).toHaveCount(0);

  await page.goto('/#/projects');

  await expect.poll(() => new URL(page.url()).hash).toBe('#/');
  await expect(page.getByRole('heading', { name: 'Дашборд', exact: true })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Модуль отключён' })).toHaveCount(0);
  await expect(page.locator('[data-qa="project-create-button"]')).toHaveCount(0);
  await expect(page.locator('[data-qa="project-card"]')).toHaveCount(0);
});

test('при выключенном модуле проектов форма счёта не показывает поле проекта', async ({ page }) => {
  await login(page, 'admin', {
    modules: { project: false, counterparty: true, contact: true },
    counterparties: [{ id: 7, name: 'ООО «Ромашка»' }],
    contacts: CONTACTS,
  });

  await openInvoiceForm(page);

  await expect(page.locator('[data-qa="invoice-project-select"]')).toHaveCount(0);
  await expect(page.getByText('Проект (необязательно)', { exact: true })).toHaveCount(0);
  await expect(page.locator('[data-qa="invoice-counterparty-select"]')).toBeVisible();
  await expect(page.locator('[data-qa="invoice-contact-select"]')).toBeVisible();
});

test('проект не удаляется при выключенном модуле и возвращается после включения', async ({
  page,
  browser,
}) => {
  await login(page, 'admin', {
    modules: { project: false },
    projects: PROJECTS,
  });

  await page.locator('[data-qa="navbar-sidebar-toggle"]').click();
  await expect(page.getByText('Проекты', { exact: true })).toHaveCount(0);

  await page.goto('/#/projects');
  await expect.poll(() => new URL(page.url()).hash).toBe('#/');
  await expect(page.getByRole('heading', { name: 'Дашборд', exact: true })).toBeVisible();
  await expect(page.locator('[data-qa="project-card"]')).toHaveCount(0);

  // Повторный вход после включения модуля — в чистом контексте, чтобы
  // состояния сессии и модулей не переиспользовались.
  const reenabled = await browser.newContext({ baseURL: new URL(page.url()).origin });
  const reenabledPage = await reenabled.newPage();
  try {
    await login(reenabledPage, 'admin', {
      modules: { project: true },
      projects: PROJECTS,
    });

    await reenabledPage.locator('[data-qa="navbar-sidebar-toggle"]').click();
    await expect(reenabledPage.getByText('Проекты', { exact: true })).toBeVisible();

    await reenabledPage.goto('/#/projects');
    const projectCard = reenabledPage.locator('[data-qa="project-card"]', {
      hasText: 'Проект «Альфа»',
    });
    await expect(projectCard).toBeVisible();

    await openInvoiceForm(reenabledPage);
    const projectSelect = reenabledPage.locator('[data-qa="invoice-project-select"]');
    await expect(projectSelect).toBeVisible();
    await projectSelect.click();
    const listbox = reenabledPage.locator('[role="listbox"]');
    await expect(listbox).toBeVisible();
    await expect(listbox.locator('[role="option"]', { hasText: 'Проект «Альфа»' })).toBeVisible();
  } finally {
    await reenabled.close();
  }
});
