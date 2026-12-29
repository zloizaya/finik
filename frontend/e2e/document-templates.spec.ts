/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test, type Page } from '@playwright/test';
import type { ApiMockOptions, MockDocumentTemplateSeed } from './support/api-mock';
import { login, qa, selectGravityOption } from './support/ui';

const BASE_TEMPLATES: MockDocumentTemplateSeed[] = [
  {
    id: 1,
    name: 'Шаблон счёта DOCX',
    documentType: 'invoice',
    fileName: 'invoice.docx',
    isActive: true,
    uploadedBy: 'Иван Петров',
    createdAt: '2026-01-10T10:00:00+00:00',
    updatedAt: '2026-03-05T12:30:00+00:00',
  },
  {
    id: 2,
    name: 'Шаблон акта XLSX',
    documentType: 'act',
    fileName: 'act.xlsx',
    isActive: false,
    uploadedBy: 'Пётр Сидоров',
    createdAt: '2026-01-11T10:00:00+00:00',
    updatedAt: '2026-03-04T09:15:00+00:00',
  },
  {
    id: 3,
    name: 'Шаблон договора HTML',
    documentType: 'contract',
    fileName: 'contract.html',
    mimeType: 'text/html',
    isActive: true,
    uploadedBy: 'Анна Смирнова',
    createdAt: '2026-01-12T10:00:00+00:00',
    updatedAt: '2026-03-03T08:00:00+00:00',
  },
  {
    id: 4,
    name: 'Архивный шаблон счёта',
    documentType: 'invoice',
    fileName: 'invoice-archive.docx',
    isActive: false,
    uploadedBy: 'Иван Петров',
    createdAt: '2026-01-09T10:00:00+00:00',
    updatedAt: '2026-03-02T08:00:00+00:00',
  },
  {
    id: 5,
    name: 'Шаблон акта HTML',
    documentType: 'act',
    fileName: 'act.html',
    mimeType: 'text/html',
    isActive: true,
    uploadedBy: 'Анна Смирнова',
    createdAt: '2026-01-08T10:00:00+00:00',
    updatedAt: '2026-03-01T08:00:00+00:00',
  },
];

function makeManyTemplates(count: number): MockDocumentTemplateSeed[] {
  return Array.from({ length: count }, (_, index) => {
    const number = index + 1;
    return {
      id: number,
      name: `Шаблон ${String(number).padStart(2, '0')}`,
      documentType: 'invoice',
      fileName: `template-${number}.docx`,
      isActive: true,
      uploadedBy: 'Иван Петров',
      createdAt: '2026-01-01T10:00:00+00:00',
      updatedAt: `2026-02-${String(number).padStart(2, '0')}T10:00:00+00:00`,
    };
  });
}

async function hashParam(page: Page, key: string): Promise<string | null> {
  return page.evaluate((name) => {
    const queryIndex = window.location.hash.indexOf('?');
    if (queryIndex === -1) return null;
    return new URLSearchParams(window.location.hash.slice(queryIndex + 1)).get(name);
  }, key);
}

async function openTemplates(page: Page, role: 'admin' | 'accountant' = 'admin', options: ApiMockOptions = {}) {
  await login(page, role, options);
  await page.goto('/#/settings?tab=templates');
  await expect(qa(page, 'document-templates-tab')).toBeVisible();
}

async function assertNoPageOverflow(page: Page, label: string): Promise<void> {
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
  );
  expect(overflow, `document horizontal overflow (${label})`).toBeLessThanOrEqual(1);
}

function tooltipAnchor(page: Page, qaName: string) {
  return qa(page, qaName).locator('xpath=ancestor::span[contains(@class,"tooltipAnchor")]');
}

test('templates: PageHeader upload CTA creates a template via modal', async ({ page }) => {
  const requestLog: string[] = [];
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, 'admin', { documentTemplates: BASE_TEMPLATES, requestLog });
  await expect(qa(page, 'document-templates-table')).toBeVisible();

  const headerCta = page
    .locator('[data-qa="document-templates-tab"] header')
    .locator('[data-qa="document-template-create"]');
  await expect(headerCta).toBeVisible();
  await expect(headerCta).toContainText('Загрузить шаблон');

  await headerCta.click();
  const modal = qa(page, 'document-template-modal');
  await expect(modal).toBeVisible();
  await expect(modal).toContainText('Новый шаблон документа');

  // Файл обязателен — показываем inline-ошибку без запроса.
  await modal.locator('[data-qa="document-template-name"] input').fill('Без файла');
  await modal.getByRole('button', { name: 'Загрузить', exact: true }).click();
  await expect(modal.locator('[data-qa="document-template-file-error"]')).toContainText(
    'Выберите файл шаблона',
  );
  expect(requestLog.some((entry) => entry.startsWith('POST /document-templates'))).toBe(false);

  await modal.locator('[data-qa="document-template-file-input"]').setInputFiles({
    name: 'new-invoice.docx',
    mimeType: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    buffer: Buffer.from('PK mock docx template', 'utf8'),
  });
  const nameInput = modal.locator('[data-qa="document-template-name"] input');
  await expect(nameInput).toHaveValue('new-invoice');
  await nameInput.fill('Новый шаблон счёта');
  await modal.getByRole('button', { name: 'Загрузить', exact: true }).click();

  await expect(modal).toHaveCount(0);
  await expect(page.getByText('Шаблон загружен').first()).toBeVisible();
  await expect(qa(page, 'document-templates-table')).toContainText('Новый шаблон счёта');
  expect(requestLog.some((entry) => entry.startsWith('POST /document-templates'))).toBe(true);
});

test('templates filters: debounced name search, type/status selects, chips, reset and URL sync', async ({
  page,
}) => {
  const requestLog: string[] = [];
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, 'admin', { documentTemplates: BASE_TEMPLATES, requestLog });
  const table = qa(page, 'document-templates-table');
  await expect(table).toBeVisible();

  await expect(qa(page, 'document-template-filter-count')).toHaveText('Активных фильтров: 0');
  await expect(qa(page, 'document-template-reset-filters')).toBeDisabled();
  await expect(qa(page, 'document-template-filter-chips')).toHaveCount(0);

  const search = qa(page, 'document-template-filter-search').locator('input');
  await search.fill('XLSX');
  await expect.poll(() => hashParam(page, 'q')).toBe('XLSX');
  await expect(table).toContainText('Шаблон акта XLSX');
  await expect(table).not.toContainText('Шаблон счёта DOCX');
  await expect(qa(page, 'document-template-filter-count')).toHaveText('Активных фильтров: 1');
  await expect(qa(page, 'document-template-filter-chip-q')).toContainText('Поиск: «XLSX»');
  await expect(qa(page, 'document-template-reset-filters')).toBeEnabled();
  expect(
    requestLog.some(
      (entry) => entry.startsWith('GET /document-templates') && entry.includes('q='),
    ),
  ).toBe(false);

  await qa(page, 'document-template-filter-chip-q').click();
  await expect.poll(() => hashParam(page, 'q')).toBeNull();
  await expect(search).toHaveValue('');
  await expect(qa(page, 'document-template-filter-count')).toHaveText('Активных фильтров: 0');
  await expect(qa(page, 'document-template-reset-filters')).toBeDisabled();

  await selectGravityOption(page, 'document-template-filter-type', 'Счёт');
  await expect.poll(() => hashParam(page, 'type')).toBe('invoice');
  await expect(qa(page, 'document-template-filter-chip-type')).toContainText('Вид: Счёт');
  await expect(qa(page, 'document-template-filter-count')).toHaveText('Активных фильтров: 1');
  await expect(table).toContainText('Шаблон счёта DOCX');
  await expect(table).toContainText('Архивный шаблон счёта');
  await expect(table).not.toContainText('Шаблон акта XLSX');

  await selectGravityOption(page, 'document-template-filter-status', 'Архивные');
  await expect.poll(() => hashParam(page, 'status')).toBe('archive');
  await expect(qa(page, 'document-template-filter-chip-status')).toContainText(
    'Статус: Архивные',
  );
  await expect(qa(page, 'document-template-filter-count')).toHaveText('Активных фильтров: 2');
  await expect(table).toContainText('Архивный шаблон счёта');
  await expect(table).not.toContainText('Шаблон счёта DOCX');

  await qa(page, 'document-template-filter-chip-type').click();
  await expect.poll(() => hashParam(page, 'type')).toBeNull();
  await expect(qa(page, 'document-template-filter-count')).toHaveText('Активных фильтров: 1');
  await expect(qa(page, 'document-template-filter-chip-type')).toHaveCount(0);

  await qa(page, 'document-template-reset-filters').click();
  await expect.poll(() => hashParam(page, 'q')).toBeNull();
  await expect.poll(() => hashParam(page, 'type')).toBeNull();
  await expect.poll(() => hashParam(page, 'status')).toBeNull();
  await expect(qa(page, 'document-template-filter-count')).toHaveText('Активных фильтров: 0');
  await expect(qa(page, 'document-template-filter-chips')).toHaveCount(0);
  await expect(qa(page, 'document-template-reset-filters')).toBeDisabled();
  await expect(table).toContainText('Шаблон счёта DOCX');
  await expect.poll(() => hashParam(page, 'tab')).toBe('templates');
});

test('templates URL deep link restores filters, sort and perPage', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, 'admin', { documentTemplates: BASE_TEMPLATES });
  await page.goto(
    '/#/settings?tab=templates&type=invoice&status=archive&q=Архив&sort=name&order=asc&perPage=20',
  );
  await expect(qa(page, 'document-templates-table')).toBeVisible();

  await expect(qa(page, 'document-template-filter-search').locator('input')).toHaveValue('Архив');
  await expect(qa(page, 'document-template-filter-type')).toContainText('Счёт');
  await expect(qa(page, 'document-template-filter-status')).toContainText('Архивные');
  await expect(qa(page, 'document-template-filter-count')).toHaveText('Активных фильтров: 3');
  await expect(qa(page, 'document-template-filter-chip-q')).toContainText('Поиск: «Архив»');
  await expect(qa(page, 'document-template-filter-chip-type')).toContainText('Вид: Счёт');
  await expect(qa(page, 'document-template-filter-chip-status')).toContainText(
    'Статус: Архивные',
  );
  await expect(
    qa(page, 'document-template-sort-name').locator('xpath=ancestor::th'),
  ).toHaveAttribute('aria-sort', 'ascending');
  await expect(qa(page, 'document-template-pagination-range')).toHaveText('Показано 1–1 из 1');
  await expect(qa(page, 'document-template-pagination')).toHaveCount(0);

  expect(await hashParam(page, 'type')).toBe('invoice');
  expect(await hashParam(page, 'status')).toBe('archive');
  expect(await hashParam(page, 'q')).toBe('Архив');
  expect(await hashParam(page, 'sort')).toBe('name');
  expect(await hashParam(page, 'order')).toBe('asc');
  expect(await hashParam(page, 'perPage')).toBe('20');
});

test('templates table: columns, sticky header, hover and ascending sort', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, 'admin', { documentTemplates: makeManyTemplates(12) });
  const table = qa(page, 'document-templates-table');
  await expect(table).toBeVisible();
  await expect(qa(page, 'document-template-name-12')).toBeVisible();

  for (const header of ['Название', 'Вид документа', 'Файл', 'Статус', 'Обновлён', 'Загрузил', 'Действия']) {
    await expect(table.getByRole('columnheader', { name: header })).toBeVisible();
  }
  for (const field of ['name', 'documentType', 'file', 'status', 'updatedAt']) {
    await expect(qa(page, `document-template-sort-${field}`)).toBeVisible();
  }

  await expect(
    qa(page, 'document-template-sort-updatedAt').locator('xpath=ancestor::th'),
  ).toHaveAttribute('aria-sort', 'descending');
  const stickyPosition = await table
    .locator('thead th')
    .first()
    .evaluate((element) => getComputedStyle(element).position);
  expect(stickyPosition).toBe('sticky');

  const firstRow = table.locator('tbody tr').first();
  const firstCell = firstRow.locator('td').first();
  const backgroundBeforeHover = await firstCell.evaluate(
    (element) => getComputedStyle(element).backgroundColor,
  );
  await firstRow.hover();
  await expect
    .poll(() => firstCell.evaluate((element) => getComputedStyle(element).backgroundColor))
    .not.toBe(backgroundBeforeHover);

  await qa(page, 'document-template-sort-name').click();
  await expect.poll(() => hashParam(page, 'sort')).toBe('name');
  await expect.poll(() => hashParam(page, 'order')).toBe('asc');
  await expect(
    qa(page, 'document-template-sort-name').locator('xpath=ancestor::th'),
  ).toHaveAttribute('aria-sort', 'ascending');
  await expect(qa(page, 'document-template-name-1')).toBeVisible();
  const rowsAsc = await table.locator('tbody tr').evaluateAll((rows) =>
    rows.map((row) => row.querySelector('[data-qa^="document-template-name-"]')?.getAttribute('data-qa')),
  );
  expect(rowsAsc[0]).toBe('document-template-name-1');
});

test('templates sort: descending direction persists after second click on asc-default field', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, 'admin', { documentTemplates: makeManyTemplates(12) });
  const table = qa(page, 'document-templates-table');
  await expect(table).toBeVisible();

  await qa(page, 'document-template-sort-name').click();
  await expect.poll(() => hashParam(page, 'sort')).toBe('name');
  await expect.poll(() => hashParam(page, 'order')).toBe('asc');
  await qa(page, 'document-template-sort-name').click();
  await expect.poll(() => hashParam(page, 'order')).toBe('desc');
  await expect(
    qa(page, 'document-template-sort-name').locator('xpath=ancestor::th'),
  ).toHaveAttribute('aria-sort', 'descending');
  const rowsDesc = await table.locator('tbody tr').evaluateAll((rows) =>
    rows.map((row) => row.querySelector('[data-qa^="document-template-name-"]')?.getAttribute('data-qa')),
  );
  expect(rowsDesc[0]).toBe('document-template-name-12');
});

test('templates loads every page via fetchAllPages when server caps perPage', async ({ page }) => {
  const requestLog: string[] = [];
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, 'admin', {
    documentTemplates: makeManyTemplates(5),
    documentTemplatesMaxPerPage: 2,
    requestLog,
  });
  await expect(qa(page, 'document-templates-table')).toBeVisible();
  await expect(qa(page, 'document-template-name-5')).toBeVisible();
  await expect(qa(page, 'document-template-pagination-range')).toHaveText('Показано 1–5 из 5');

  const listRequests = requestLog.filter((entry) =>
    entry.startsWith('GET /document-templates?'),
  );
  for (const expectedPage of [1, 2, 3]) {
    expect(
      listRequests.some(
        (entry) => entry.includes(`page=${expectedPage}`) && entry.includes('perPage=200'),
      ),
    ).toBe(true);
  }
});

test('templates pagination: next/previous, perPage URL sync and hide single page', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, 'admin', { documentTemplates: makeManyTemplates(12) });
  const table = qa(page, 'document-templates-table');
  await expect(table).toBeVisible();
  await expect(qa(page, 'document-template-pagination-range')).toHaveText('Показано 1–10 из 12');
  const pagination = qa(page, 'document-template-pagination');
  await expect(pagination).toBeVisible();

  await pagination.locator('[data-qa="pagination-button-next"]').click();
  await expect.poll(() => hashParam(page, 'page')).toBe('2');
  await expect(qa(page, 'document-template-pagination-range')).toHaveText('Показано 11–12 из 12');
  await expect(pagination.locator('[data-qa="pagination-button-next"]')).toBeDisabled();
  await expect(pagination.locator('[data-qa="pagination-button-previous"]')).toBeEnabled();

  await pagination.locator('[data-qa="pagination-button-previous"]').click();
  await expect.poll(() => hashParam(page, 'page')).toBeNull();
  await expect(qa(page, 'document-template-pagination-range')).toHaveText('Показано 1–10 из 12');

  await selectGravityOption(page, 'pagination-page-sizer', '20');
  await expect.poll(() => hashParam(page, 'perPage')).toBe('20');
  await expect.poll(() => hashParam(page, 'page')).toBeNull();
  await expect(qa(page, 'document-template-pagination-range')).toHaveText('Показано 1–12 из 12');
  await expect(qa(page, 'document-template-pagination')).toHaveCount(0);
});

test('templates row actions: download, toggle confirm, edit, replace and delete confirm', async ({
  page,
}) => {
  const requestLog: string[] = [];
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, 'admin', { documentTemplates: BASE_TEMPLATES, requestLog });
  const table = qa(page, 'document-templates-table');
  await expect(table).toBeVisible();
  await expect(qa(page, 'document-template-pagination')).toHaveCount(0);
  await expect(qa(page, 'document-template-pagination-range')).toHaveText('Показано 1–5 из 5');

  const downloadPromise = page.waitForEvent('download');
  await qa(page, 'document-template-download-1').click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toBe('invoice.docx');
  await expect.poll(() => requestLog.some((entry) => entry.includes('/document-templates/1/download'))).toBe(true);

  await qa(page, 'document-template-toggle-1').click();
  const toggleDialog = qa(page, 'document-template-toggle-confirm');
  await expect(toggleDialog).toBeVisible();
  await expect(toggleDialog).toContainText('Сделать шаблон неактивным?');
  await toggleDialog.getByRole('button', { name: 'Сделать неактивным' }).click();
  await expect(toggleDialog).toHaveCount(0);
  await expect(page.getByText('Шаблон деактивирован').first()).toBeVisible();
  await expect(qa(page, 'document-template-status-1')).toHaveText('Неактивен');

  // Активация другого шаблона того же вида деактивирует прежний активный.
  await qa(page, 'document-template-toggle-2').click();
  const activateDialog = qa(page, 'document-template-toggle-confirm');
  await expect(activateDialog).toContainText('Сделать шаблон активным?');
  await activateDialog.getByRole('button', { name: 'Сделать активным' }).click();
  await expect(activateDialog).toHaveCount(0);
  await expect(page.getByText('Шаблон активирован').first()).toBeVisible();
  await expect(qa(page, 'document-template-status-2')).toHaveText('Активен');
  await expect(qa(page, 'document-template-status-5')).toHaveText('Неактивен');

  await qa(page, 'document-template-edit-1').click();
  const editModal = qa(page, 'document-template-modal');
  await expect(editModal).toBeVisible();
  await expect(editModal).toContainText('Изменить шаблон');
  const nameInput = editModal.locator('[data-qa="document-template-name"] input');
  await expect(nameInput).toHaveValue('Шаблон счёта DOCX');
  await nameInput.fill('Шаблон счёта обновлён');
  await editModal.getByRole('button', { name: 'Сохранить', exact: true }).click();
  await expect(editModal).toHaveCount(0);
  await expect(page.getByText('Шаблон обновлён').first()).toBeVisible();
  await expect(table).toContainText('Шаблон счёта обновлён');
  expect(requestLog.some((entry) => entry.startsWith('PATCH /document-templates/1'))).toBe(true);

  await qa(page, 'document-template-replace-1').click();
  const replaceModal = qa(page, 'document-template-replace-modal');
  await expect(replaceModal).toBeVisible();
  await expect(replaceModal).toContainText('Заменить файл шаблона');
  await replaceModal.locator('[data-qa="document-template-replace-file-input"]').setInputFiles({
    name: 'invoice-v2.docx',
    mimeType: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    buffer: Buffer.from('PK mock docx v2', 'utf8'),
  });
  await replaceModal.getByRole('button', { name: 'Заменить', exact: true }).click();
  await expect(replaceModal).toHaveCount(0);
  await expect(page.getByText('Файл шаблона заменён').first()).toBeVisible();
  await expect(table).toContainText('invoice-v2.docx');
  expect(requestLog.some((entry) => entry.startsWith('POST /document-templates/1/file'))).toBe(true);

  await qa(page, 'document-template-actions-2').click();
  await expect(qa(page, 'document-template-delete-2')).toBeVisible();
  await qa(page, 'document-template-delete-2').click();
  const deleteDialog = qa(page, 'document-template-delete-confirm');
  await expect(deleteDialog).toBeVisible();
  await expect(deleteDialog).toContainText('Удалить шаблон?');
  await expect(deleteDialog).toContainText('Шаблон акта XLSX');
  await deleteDialog.getByRole('button', { name: 'Удалить', exact: true }).click();
  await expect(deleteDialog).toHaveCount(0);
  await expect(page.getByText('Шаблон удалён').first()).toBeVisible();
  await expect(qa(page, 'document-template-name-2')).toHaveCount(0);
  expect(requestLog.some((entry) => entry.startsWith('DELETE /document-templates/2'))).toBe(true);
});

test('templates delete error keeps the row and shows error toast', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, 'admin', {
    documentTemplates: BASE_TEMPLATES,
    documentTemplateErrors: { delete: true },
  });
  await expect(qa(page, 'document-templates-table')).toBeVisible();
  await qa(page, 'document-template-actions-1').click();
  await qa(page, 'document-template-delete-1').click();
  const deleteDialog = qa(page, 'document-template-delete-confirm');
  await expect(deleteDialog).toBeVisible();
  await deleteDialog.getByRole('button', { name: 'Удалить', exact: true }).click();
  await expect(deleteDialog).toHaveCount(0);
  await expect(page.getByText('Не удалось удалить шаблон').first()).toBeVisible();
  await expect(qa(page, 'document-template-name-1')).toBeVisible();
});

test('templates built-in rows: badge, limited actions and disabled edit/replace/delete tooltips', async ({
  page,
}) => {
  const builtin: MockDocumentTemplateSeed[] = [
    {
      id: 'builtin-invoice',
      name: 'Встроенный шаблон счёта',
      documentType: 'invoice',
      fileName: '',
      originalName: 'invoice-builtin.html',
      mimeType: 'text/html',
      size: 4200,
      isActive: true,
      isBuiltin: true,
      uploadedBy: '',
      createdAt: '2026-01-01T00:00:00+00:00',
      updatedAt: '2026-01-01T00:00:00+00:00',
    },
  ];
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, 'admin', { documentTemplates: builtin });
  const table = qa(page, 'document-templates-table');
  await expect(table).toBeVisible();

  await expect(qa(page, 'document-template-name-builtin-invoice')).toContainText(
    'Встроенный шаблон счёта',
  );
  await expect(qa(page, 'document-template-builtin-builtin-invoice')).toHaveText('встроенный');
  await expect(qa(page, 'document-template-format-builtin-invoice')).toHaveText('HTML');
  await expect(table).toContainText('invoice-builtin.html');

  await expect(qa(page, 'document-template-download-builtin-invoice')).toBeEnabled();
  await expect(qa(page, 'document-template-file-download-builtin-invoice')).toBeEnabled();
  await expect(qa(page, 'document-template-toggle-builtin-invoice')).toBeEnabled();
  await expect(qa(page, 'document-template-edit-builtin-invoice')).toBeDisabled();
  await expect(qa(page, 'document-template-replace-builtin-invoice')).toBeDisabled();
  await expect(qa(page, 'document-template-actions-builtin-invoice')).toBeDisabled();

  await tooltipAnchor(page, 'document-template-edit-builtin-invoice').hover();
  await expect(page.getByRole('tooltip').last()).toContainText('Встроенный шаблон нельзя изменить');
  await tooltipAnchor(page, 'document-template-replace-builtin-invoice').hover();
  await expect(page.getByRole('tooltip').last()).toContainText('Встроенный шаблон нельзя заменить');
  await tooltipAnchor(page, 'document-template-actions-builtin-invoice').hover();
  await expect(page.getByRole('tooltip').last()).toContainText('Встроенный шаблон нельзя удалить');

  await qa(page, 'document-template-toggle-builtin-invoice').click();
  const toggleDialog = qa(page, 'document-template-toggle-confirm');
  await expect(toggleDialog).toBeVisible();
  await toggleDialog.getByRole('button', { name: 'Сделать неактивным' }).click();
  await expect(toggleDialog).toHaveCount(0);
  await expect(qa(page, 'document-template-status-builtin-invoice')).toHaveText('Неактивен');
});

test('templates RBAC: read-only role sees disabled actions with permission tooltips', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, 'accountant', {
    documentTemplates: BASE_TEMPLATES,
    permissions: [
      'setting/index',
      'document-template/index',
      'document-template/placeholders',
      'document-template/view',
      'document-template/download',
    ],
  });
  await expect(qa(page, 'document-templates-table')).toBeVisible();
  await expect(page.locator('[data-qa="forbidden-page"]')).toHaveCount(0);

  await expect(qa(page, 'document-template-create')).toBeDisabled();
  await expect(qa(page, 'document-template-download-1')).toBeEnabled();
  await expect(qa(page, 'document-template-toggle-1')).toBeDisabled();
  await expect(qa(page, 'document-template-edit-1')).toBeDisabled();
  await expect(qa(page, 'document-template-replace-1')).toBeDisabled();
  await expect(qa(page, 'document-template-actions-1')).toBeDisabled();

  await tooltipAnchor(page, 'document-template-create').hover();
  await expect(page.getByRole('tooltip').last()).toContainText('Недостаточно прав для загрузки шаблона');
  await tooltipAnchor(page, 'document-template-toggle-1').hover();
  await expect(page.getByRole('tooltip').last()).toContainText(
    'Недостаточно прав для изменения активности шаблона',
  );
  await tooltipAnchor(page, 'document-template-edit-1').hover();
  await expect(page.getByRole('tooltip').last()).toContainText(
    'Недостаточно прав для изменения шаблона',
  );
  await tooltipAnchor(page, 'document-template-replace-1').hover();
  await expect(page.getByRole('tooltip').last()).toContainText('Недостаточно прав для замены файла');
  await tooltipAnchor(page, 'document-template-actions-1').hover();
  await expect(page.getByRole('tooltip').last()).toContainText('Недостаточно прав для удаления шаблона');
});

test('templates loading skeleton while list is loading', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  const loadingOptions: ApiMockOptions = {
    documentTemplates: BASE_TEMPLATES,
    documentTemplatesDelayMs: 700,
  };
  await openTemplates(page, 'admin', loadingOptions);
  await expect(page.getByRole('status', { name: 'Загрузка шаблонов документов' })).toBeVisible();
  await expect(qa(page, 'document-templates-table')).toBeVisible();
});

test('templates error state offers retry and recovers', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  const options: ApiMockOptions = { documentTemplates: BASE_TEMPLATES, documentTemplatesError: true };
  await openTemplates(page, 'admin', options);
  const errorState = qa(page, 'error-state');
  await expect(errorState).toBeVisible();
  await expect(errorState).toContainText('Не удалось загрузить данные');
  await expect(errorState).toContainText('Шаблоны документов временно недоступны');

  options.documentTemplatesError = false;
  await errorState.getByRole('button', { name: 'Повторить' }).click();
  await expect(qa(page, 'document-templates-table')).toBeVisible();
  await expect(qa(page, 'document-template-name-1')).toBeVisible();
});

test('templates empty state and filtered empty state with reset', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, 'admin', { documentTemplates: [] });
  await expect(page.getByText('Шаблонов пока нет')).toBeVisible();
  await expect(qa(page, 'empty-state')).toContainText('Шаблонов пока нет');
  await expect(qa(page, 'document-template-empty-create')).toBeVisible();
  await expect(qa(page, 'document-template-create')).toBeVisible();
  await expect(qa(page, 'document-template-reset-filters')).toBeDisabled();
  await expect(qa(page, 'document-template-pagination-range')).toHaveCount(0);
  await expect(qa(page, 'document-templates-table')).toHaveCount(0);

  await page.goto('/#/settings?tab=templates&q=несуществующий');
  // Переход по hash не перемонтирует страницу, но перечитывает фильтры.
  await expect(page.getByText('Ничего не найдено')).toBeVisible();
  await expect(qa(page, 'empty-state')).toContainText('Ничего не найдено');
  const emptyReset = qa(page, 'document-template-empty-reset');
  await expect(emptyReset).toBeVisible();
  await expect(qa(page, 'document-template-filter-chip-q')).toContainText(
    'Поиск: «несуществующий»',
  );
  expect(await hashParam(page, 'q')).toBe('несуществующий');

  await emptyReset.click();
  await expect.poll(() => hashParam(page, 'q')).toBeNull();
  await expect(qa(page, 'document-template-filter-search').locator('input')).toHaveValue('');
  await expect(qa(page, 'document-template-filter-count')).toHaveText('Активных фильтров: 0');
  await expect(qa(page, 'document-template-empty-reset')).toHaveCount(0);
});

const RESPONSIVE_VIEWPORTS = [1440, 1280, 1024, 768, 375];
const RESPONSIVE_PLACEHOLDERS = {
  invoice: [
    {
      key: 'document.number',
      label: 'Номер счёта',
      description: 'Номер документа.',
      example: 'INV-2026-0142',
    },
  ],
  act: [
    {
      key: 'document.number',
      label: 'Номер акта',
      description: 'Номер акта.',
      example: 'ACT-2026-0007',
    },
  ],
};

for (const width of RESPONSIVE_VIEWPORTS) {
  test(`templates responsive ${width}px: table/cards, filters accordion, placeholders panel and no overflow`, async ({
    page,
  }) => {
    await page.setViewportSize({ width, height: 900 });
    await login(page, 'admin', {
      documentTemplates: BASE_TEMPLATES,
      documentTemplatesPlaceholders: RESPONSIVE_PLACEHOLDERS,
    });
    await page.goto('/#/settings?tab=templates');
    await expect(qa(page, 'document-templates-tab')).toBeVisible();
    await assertNoPageOverflow(page, `${width}px initial`);

    if (width < 768) {
      await expect(qa(page, 'document-templates-cards')).toBeVisible();
      await expect(qa(page, 'document-template-card-1')).toBeVisible();
      await expect(qa(page, 'document-templates-table')).toHaveCount(0);
    } else {
      await expect(qa(page, 'document-templates-table')).toBeVisible();
      await expect(qa(page, 'document-templates-cards')).toHaveCount(0);
    }

    if (width < 1024) {
      const filtersDisclosure = qa(page, 'document-template-filters-disclosure');
      await expect(filtersDisclosure).toBeVisible();
      const filtersSummary = qa(page, 'document-template-filters-disclosure-summary');
      await expect(filtersSummary).toHaveAttribute('aria-expanded', 'false');
      await filtersSummary.click();
      await expect(filtersSummary).toHaveAttribute('aria-expanded', 'true');
      await expect(qa(page, 'document-template-filter-search')).toBeVisible();
      await assertNoPageOverflow(page, `${width}px filters open`);
    } else {
      await expect(qa(page, 'document-template-filters-disclosure')).toHaveCount(0);
      await expect(qa(page, 'document-template-filter-search')).toBeVisible();
    }

    if (width < 1280) {
      const panel = qa(page, 'document-template-placeholders-panel');
      await expect(panel).toBeVisible();
      const panelSummary = qa(page, 'document-template-placeholders-panel-summary');
      await expect(panelSummary).toHaveAttribute('aria-expanded', 'false');
      await expect(qa(page, 'document-template-placeholders')).toBeHidden();
      await panelSummary.click();
      await expect(panelSummary).toHaveAttribute('aria-expanded', 'true');
      await expect(qa(page, 'document-template-placeholders')).toBeVisible();
      await assertNoPageOverflow(page, `${width}px placeholders open`);
    } else {
      await expect(qa(page, 'document-template-placeholders-panel')).toHaveCount(0);
      await expect(qa(page, 'document-template-placeholders')).toBeVisible();
    }
  });
}
