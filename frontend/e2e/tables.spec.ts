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
import { asKopecks } from '../src/finik/shared/lib/money';
import { login } from './support/ui';
import type { MockInvoice } from './support/api-mock';

/**
 * Кликабельные таблицы (регресс DropdownMenu): клик по кнопке «…» не должен
 * уводить на карточку (isInteractiveRowClick), клик по строке — открывает.
 */

const INVOICE = {
  id: 5,
  number: 'С-2026-005',
  counterpartyId: 1,
  counterpartyName: 'ООО Ромашка',
  contactId: null,
  contactName: null,
  contractId: null,
  kind: 'receivable',
  status: 'sent',
  issuedAt: '2026-01-15',
  dueAt: null,
  amount: asKopecks(100000),
  paidAmount: asKopecks(0),
  outstanding: asKopecks(100000),
  currency: 'RUB',
  description: null,
  projectId: null,
  legalEntityId: 1,
  createdAt: '2026-01-15T00:00:00+00:00',
  updatedAt: null,
  departmentId: null,
} satisfies MockInvoice;

test('меню действий в таблице счетов не открывает карточку, клик по строке открывает', async ({ page }) => {
  await login(page, 'admin', { invoices: [INVOICE] });

  await page.goto('/#/invoices');
  const row = page.locator('[data-qa="invoices-table"] tbody tr').first();
  await expect(row).toContainText('С-2026-005');

  // клик по триггеру меню — без перехода
  const trigger = row.locator('button').first();
  await trigger.click();
  await expect(page.getByText('Скачать PDF')).toBeVisible();
  await expect(page).not.toHaveURL(/#\/invoices\/5/);

  // закрыть меню и кликнуть по ячейке строки
  await page.keyboard.press('Escape');
  await row.locator('td').first().click();

  await expect(page).toHaveURL(/#\/invoices\/5$/);
  await expect(page.locator('[data-qa="forbidden-page"]')).toHaveCount(0);
});