/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test, type Locator, type Page } from '@playwright/test';
import { login, qa } from './support/ui';
import { waitForApiCall, type MockAbsenceType } from './support/api-mock';

const CUSTOM_ABSENCE_TYPES: MockAbsenceType[] = [
  { id: 1, name: 'Отпуск', code: 'vacation', color: '#4CAF50', isActive: true, sortOrder: 10 },
  { id: 2, name: 'Больничный', code: 'sick_leave', color: '#F44336', isActive: true, sortOrder: 20 },
  { id: 4, name: 'Архивный', code: 'archived', color: '#9E9E9E', isActive: false, sortOrder: 40 },
];

function localDate(date: Date): string {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function currentMonthStart(): string {
  const now = new Date();
  return localDate(new Date(now.getFullYear(), now.getMonth(), 1));
}

async function openAbsenceCreate(page: Page): Promise<Locator> {
  await page.goto('/#/absences');
  await expect(qa(page, 'absence-calendar')).toBeVisible();
  await qa(page, 'absence-create').click();
  const dialog = qa(page, 'absence-dialog');
  await expect(dialog).toBeVisible();
  return dialog;
}

test('absence modal: active types, top-layer popup, mouse and search create', async ({ page }) => {
  await login(page, 'admin', { absenceTypes: CUSTOM_ABSENCE_TYPES });
  const dialog = await openAbsenceCreate(page);

  const typeControl = dialog.locator('[data-qa="absence-type"]');
  await expect(typeControl).toHaveAttribute('aria-haspopup', 'listbox');
  await expect(typeControl).toHaveAttribute('aria-expanded', 'false');
  await typeControl.click();

  const listbox = page.locator('[role="listbox"]');
  await expect(listbox).toBeVisible();
  await expect(typeControl).toHaveAttribute('aria-expanded', 'true');
  const controlsId = await typeControl.getAttribute('aria-controls');
  expect(controlsId).toBeTruthy();
  expect(await listbox.getAttribute('id')).toBe(controlsId);

  // Попап порталится внутрь нативного <dialog> (top layer), а не под него.
  const portalInsideDialog = await page.evaluate(() => {
    const list = document.querySelector('[role="listbox"]');
    const modal = document.querySelector('[data-qa="absence-dialog"]');
    return Boolean(list && modal && modal.contains(list) && list.closest('dialog') === modal);
  });
  expect(portalInsideDialog).toBe(true);

  await expect(listbox.getByRole('option', { name: /Отпуск/ })).toBeVisible();
  await expect(listbox.getByRole('option', { name: /Больничный/ })).toBeVisible();
  await expect(listbox.getByRole('option', { name: /Архивный/ })).toHaveCount(0);

  const vacationOption = listbox.getByRole('option', { name: /Отпуск/ });
  await expect(vacationOption.locator('span[style*="background-color"]').first()).toHaveCSS(
    'background-color',
    'rgb(76, 175, 80)',
  );

  await page.getByPlaceholder('Поиск типа…').fill('Отп');
  await expect(listbox.getByRole('option', { name: /Отпуск/ })).toBeVisible();
  await expect(listbox.getByRole('option', { name: /Больничный/ })).toHaveCount(0);
  await vacationOption.click();
  await expect(listbox).toBeHidden();
  await expect(typeControl).toContainText('Отпуск');
  await expect(typeControl).toHaveAttribute('aria-expanded', 'false');

  // Единый FormSelect: поиск сотрудника сохранён.
  const employeeControl = dialog.locator('[data-qa="absence-employee"]');
  await employeeControl.click();
  await expect(listbox).toBeVisible();
  await page.getByPlaceholder('Поиск сотрудника…').fill('Кузнецов');
  await listbox.getByRole('option', { name: /Кузнецов Дмитрий Игоревич/ }).click();
  await expect(listbox).toBeHidden();
  await expect(employeeControl).toContainText('Кузнецов Дмитрий Игоревич');

  await dialog.locator('textarea').fill('Плановый отпуск');

  const createCall = await waitForApiCall(page, '/absences');
  await qa(page, 'absence-submit').click();
  await createCall.fulfilled;

  expect(createCall.method()).toBe('POST');
  const body = JSON.parse(createCall.postData() ?? '{}') as Record<string, unknown>;
  expect(body).toMatchObject({
    employeeId: 2,
    typeId: 1,
    comment: 'Плановый отпуск',
  });
  expect(typeof body.startDate).toBe('string');
  expect(typeof body.endDate).toBe('string');

  await expect(dialog).toBeHidden();
  const startDate = body.startDate as string;
  await expect(qa(page, `absence-block-1-${startDate}`)).toContainText('Отпуск');
});

test('absence modal: edit prefilled and change type via keyboard', async ({ page }) => {
  const startDate = currentMonthStart();
  await login(page, 'manager', {
    absences: [
      {
        id: 501,
        employeeId: 1,
        typeId: 1,
        startDate,
        endDate: startDate,
        comment: 'Плановый',
      },
    ],
  });

  await page.goto('/#/absences');
  const block = page.locator(`[data-qa="absence-block-501-${startDate}"]`);
  await expect(block).toBeVisible();
  await block.click();

  const dialog = qa(page, 'absence-dialog');
  await expect(dialog).toBeVisible();
  const typeControl = dialog.locator('[data-qa="absence-type"]');
  const employeeControl = dialog.locator('[data-qa="absence-employee"]');
  await expect(typeControl).toContainText('Отпуск');
  await expect(employeeControl).toContainText('Смирнова Анна Сергеевна');
  await expect(dialog.locator('textarea')).toHaveValue('Плановый');

  // Клавиатура: открытие клавишей, поиск набором текста, выбор Enter.
  await typeControl.focus();
  await page.keyboard.press('ArrowDown');
  const listbox = page.locator('[role="listbox"]');
  await expect(listbox).toBeVisible();
  await page.keyboard.type('Больничный');
  await page.keyboard.press('Enter');
  await expect(listbox).toBeHidden();
  await expect(typeControl).toContainText('Больничный');

  const updateCall = await waitForApiCall(page, '/absences/501');
  await qa(page, 'absence-submit').click();
  await updateCall.fulfilled;

  expect(updateCall.method()).toBe('PATCH');
  const body = JSON.parse(updateCall.postData() ?? '{}') as Record<string, unknown>;
  expect(body).toMatchObject({ employeeId: 1, typeId: 2, startDate, endDate: startDate });

  await expect(dialog).toBeHidden();
  await expect(block).toContainText('Больничный');
});

test('absence modal: empty types state and admin configure navigation', async ({ page }) => {
  await login(page, 'admin', { absenceTypes: [] });
  const dialog = await openAbsenceCreate(page);

  const emptyState = qa(page, 'absence-types-empty');
  await expect(emptyState).toBeVisible();
  await expect(emptyState).toContainText('Нет доступных типов отсутствия');
  await expect(dialog.locator('[data-qa="absence-type"]')).toBeDisabled();

  await qa(page, 'absence-types-configure').click();
  await expect(dialog).toBeHidden();
  await expect(page).toHaveURL(/#\/settings\?tab=absences/);
  await expect(qa(page, 'settings-tabs')).toContainText('Отсутствия');
});

test('absence modal: manager without settings access does not see configure button', async ({ page }) => {
  await login(page, 'manager', { absenceTypes: [] });
  const dialog = await openAbsenceCreate(page);

  await expect(qa(page, 'absence-types-empty')).toBeVisible();
  await expect(qa(page, 'absence-types-configure')).toHaveCount(0);
  await expect(dialog.locator('[data-qa="absence-type"]')).toBeDisabled();
});

test('absence modal: types error state offers retry', async ({ page }) => {
  await login(page, 'admin', { absenceTypesError: true });
  const dialog = await openAbsenceCreate(page);

  const errorState = qa(page, 'absence-types-error');
  await expect(errorState).toBeVisible();
  await expect(errorState).toContainText('Не удалось загрузить типы отсутствия');
  await expect(dialog.locator('[data-qa="absence-type"]')).toBeDisabled();

  const retryCall = await waitForApiCall(page, '/absence-types');
  await qa(page, 'absence-types-retry').click();
  await retryCall.fulfilled;
  await expect(errorState).toBeVisible();
});
