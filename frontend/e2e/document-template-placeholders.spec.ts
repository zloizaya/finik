/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test, type Page } from '@playwright/test';
import type {
  PlaceholderDefinition,
  PlaceholdersCatalog,
} from '../src/finik/entities/document-template';
import type { ApiMockOptions, MockDocumentTemplateSeed } from './support/api-mock';
import { login, qa, selectGravityOption } from './support/ui';

const DOCUMENT_TEMPLATES: MockDocumentTemplateSeed[] = [
  {
    id: 1,
    name: 'Шаблон счёта DOCX',
    documentType: 'invoice',
    fileName: 'invoice.docx',
    isActive: true,
  },
  {
    id: 2,
    name: 'Шаблон акта DOCX',
    documentType: 'act',
    fileName: 'act.docx',
    isActive: true,
  },
  {
    id: 3,
    name: 'Шаблон договора DOCX',
    documentType: 'contract',
    fileName: 'contract.docx',
    isActive: true,
  },
];

function def(
  key: string,
  label: string,
  description: string,
  example: string,
): PlaceholderDefinition {
  return { key, label, description, example };
}

const CATALOG: PlaceholdersCatalog = {
  invoice: [
    def('document.number', 'Номер счёта', 'Номер документа.', 'INV-2026-0142'),
    def('document.issued_at', 'Дата выставления', 'Дата счёта.', '01.10.2026'),
    def('legal_entity.name', 'Наименование юрлица', 'Компания-поставщик.', 'ООО «Финик»'),
    def('counterparty.name', 'Контрагент', 'Покупатель.', 'ООО «Ромашка»'),
    def('invoice.qr_code', 'QR-код счёта', 'QR-код с реквизитами счёта.', 'data:image/png;base64,...'),
    def('amount.total', 'Сумма', 'Сумма документа.', '1 234,56 ₽'),
    def('payment.link', 'Ссылка на оплату', 'Ссылка на оплату счёта.', 'https://pay.example/1'),
    def('generated_at', 'Дата формирования', 'Момент выгрузки PDF.', '05.10.2026 14:30'),
  ],
  act: [
    def('document.number', 'Номер акта', 'Номер акта.', 'ACT-2026-0007'),
    def('counterparty.name', 'Контрагент', 'Покупатель.', 'ООО «Ромашка»'),
    def('generated_at', 'Дата формирования', 'Момент выгрузки PDF.', '05.10.2026 14:30'),
  ],
  contract: [
    def('contract.number', 'Номер договора', 'Номер договора.', 'Д-2026-001'),
    def('document.number', 'Номер договора', 'Номер договора.', 'Д-2026-001'),
    def('counterparty.name', 'Контрагент', 'Покупатель.', 'ООО «Ромашка»'),
  ],
};

async function openTemplates(page: Page, options: ApiMockOptions = {}): Promise<void> {
  await login(page, 'admin', {
    documentTemplates: DOCUMENT_TEMPLATES,
    documentTemplatesPlaceholders: CATALOG,
    ...options,
  });
  await page.goto('/#/settings?tab=templates');
  await expect(qa(page, 'document-templates-tab')).toBeVisible();
}

async function assertNoPageOverflow(page: Page, label: string): Promise<void> {
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
  );
  expect(overflow, `document horizontal overflow (${label})`).toBeLessThanOrEqual(1);
}

test('placeholders: linked document-type filter drives catalog caption, query and table filters', async ({
  page,
}) => {
  const requestLog: string[] = [];
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, { requestLog });
  await expect(qa(page, 'document-template-placeholders')).toBeVisible();
  await expect(qa(page, 'document-template-placeholder-type')).toHaveText('Все виды');
  await expect(qa(page, 'document-template-placeholders-all')).toBeVisible();
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Всего: 9');

  await selectGravityOption(page, 'document-template-filter-type', 'Счёт');
  await expect.poll(() => requestLog.some((entry) => entry.includes('/document-templates/placeholders?documentType=invoice'))).toBe(true);
  await expect(qa(page, 'document-template-placeholder-type')).toHaveText('Счёт');
  await expect(qa(page, 'document-template-placeholders-invoice')).toBeVisible();
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Всего: 8');
  await expect(qa(page, 'document-template-filter-chip-type')).toContainText('Вид: Счёт');
  await expect(qa(page, 'document-templates-table')).toContainText('Шаблон счёта DOCX');
  await expect(qa(page, 'document-templates-table')).not.toContainText('Шаблон акта DOCX');

  await selectGravityOption(page, 'document-template-filter-type', 'Акт');
  await expect.poll(() => requestLog.some((entry) => entry.includes('/document-templates/placeholders?documentType=act'))).toBe(true);
  await expect(qa(page, 'document-template-placeholder-type')).toHaveText('Акт');
  await expect(qa(page, 'document-template-placeholders-act')).toBeVisible();
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Всего: 3');
  await expect(qa(page, 'document-template-filter-chip-type')).toContainText('Вид: Акт');
  await expect(qa(page, 'document-template-placeholder-category-document')).toBeVisible();
  await expect(qa(page, 'document-template-placeholder-count-document')).toHaveText('1');
  await expect(qa(page, 'document-template-placeholder-count-invoice')).toHaveCount(0);

  await qa(page, 'document-template-reset-filters').click();
  await expect(qa(page, 'document-template-placeholder-type')).toHaveText('Все виды');
  await expect(qa(page, 'document-template-placeholders-all')).toBeVisible();
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Всего: 9');
  await expect(qa(page, 'document-template-filter-chip-type')).toHaveCount(0);
});

test('placeholders: syntax callout, category counts, collapsible sections and search', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page);
  await expect(qa(page, 'document-template-placeholders')).toBeVisible();

  const syntax = qa(page, 'document-template-placeholders-syntax');
  await expect(syntax).toBeVisible();
  await expect(syntax).toContainText('В файле шаблона ключ подставляется в двойных фигурных скобках');
  await expect(syntax).toContainText('{{document.number}}');
  await expect(syntax).toContainText('заменяется пустой строкой');

  const expectedCounts: Array<[string, string]> = [
    ['document', '2'],
    ['legal_entity', '1'],
    ['counterparty', '1'],
    ['invoice', '1'],
    ['amount', '1'],
    ['payments', '1'],
    ['contract', '1'],
    ['other', '1'],
  ];
  for (const [category, count] of expectedCounts) {
    await expect(qa(page, `document-template-placeholder-category-${category}`)).toBeVisible();
    await expect(qa(page, `document-template-placeholder-count-${category}`)).toHaveText(count);
  }
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Всего: 9');

  const documentCategory = qa(page, 'document-template-placeholder-category-document');
  const documentSummary = qa(page, 'document-template-placeholder-category-document-summary');
  await expect(documentSummary).toHaveAttribute('aria-expanded', 'false');
  await expect(qa(page, 'document-template-placeholder-document.number')).toBeHidden();
  await documentSummary.click();
  await expect(documentSummary).toHaveAttribute('aria-expanded', 'true');
  await expect(qa(page, 'document-template-placeholder-document.number')).toBeVisible();
  await expect(documentCategory).toContainText('Номер счёта');
  await expect(documentCategory).toContainText('Номер документа.');
  await expect(documentCategory).toContainText('Пример:');
  await documentSummary.click();
  await expect(documentSummary).toHaveAttribute('aria-expanded', 'false');

  const search = qa(page, 'document-template-placeholders-search').locator('input');
  await search.fill('QR');
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Найдено: 1 из 9');
  await expect(qa(page, 'document-template-placeholder-copy-invoice.qr_code')).toBeVisible();
  await expect(qa(page, 'document-template-placeholder-copy-document.number')).toHaveCount(0);

  await search.fill('Ссылка на оплату');
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Найдено: 1 из 9');
  await expect(qa(page, 'document-template-placeholder-copy-payment.link')).toBeVisible();
  await expect(qa(page, 'document-template-placeholder-category-payments')).toBeVisible();

  await search.fill('Момент выгрузки');
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Найдено: 1 из 9');
  await expect(qa(page, 'document-template-placeholder-copy-generated_at')).toBeVisible();
  await expect(qa(page, 'document-template-placeholder-category-other')).toBeVisible();

  await search.fill('нет такого');
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Найдено: 0 из 9');
  await expect(page.getByText('Ничего не найдено')).toBeVisible();
  await expect(qa(page, 'document-template-placeholders-clear-search')).toBeVisible();
  await qa(page, 'document-template-placeholders-clear-search').click();
  await expect(search).toHaveValue('');
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Всего: 9');
});

test('placeholders: copy button copies token with toast and example tooltip', async ({ page }) => {
  await page.addInitScript(() => {
    const writes: string[] = [];
    (window as unknown as { __copiedTexts: string[] }).__copiedTexts = writes;
    Object.defineProperty(navigator, 'clipboard', {
      configurable: true,
      value: {
        writeText: async (text: string) => {
          writes.push(text);
        },
      },
    });
  });
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page);
  await expect(qa(page, 'document-template-placeholders')).toBeVisible();

  await qa(page, 'document-template-placeholder-category-document-summary').click();
  const copyButton = qa(page, 'document-template-placeholder-copy-document.number');
  await expect(copyButton).toBeVisible();

  await copyButton.hover();
  await expect(page.getByRole('tooltip')).toContainText('Пример: INV-2026-0142');

  await copyButton.click();
  await expect(page.getByText('Плейсхолдер скопирован').first()).toBeVisible();
  await expect(page.getByText('{{document.number}}').last()).toBeVisible();
  await expect
    .poll(() =>
      page.evaluate(() => (window as unknown as { __copiedTexts: string[] }).__copiedTexts),
    )
    .toEqual(['{{document.number}}']);
});

test('placeholders: show-all toggles preview limit for long categories', async ({ page }) => {
  const longCatalog: PlaceholdersCatalog = {
    invoice: Array.from({ length: 8 }, (_, index) =>
      def(
        `document.field_${index}`,
        `Поле ${index}`,
        `Описание поля ${index}.`,
        `Значение ${index}`,
      ),
    ),
  };
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, { documentTemplatesPlaceholders: longCatalog });
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Всего: 8');
  await expect(qa(page, 'document-template-placeholder-count-document')).toHaveText('8');

  await qa(page, 'document-template-placeholder-category-document-summary').click();
  const items = page.locator('[data-qa^="document-template-placeholder-document."]');
  await expect(items).toHaveCount(6);
  const showAll = qa(page, 'document-template-placeholder-show-all-document');
  await expect(showAll).toHaveText('Показать все (8)');
  await expect(showAll).toHaveAttribute('aria-expanded', 'false');

  await showAll.click();
  await expect(items).toHaveCount(8);
  await expect(showAll).toHaveText('Свернуть список');
  await expect(showAll).toHaveAttribute('aria-expanded', 'true');

  await showAll.click();
  await expect(items).toHaveCount(6);
  await expect(showAll).toHaveText('Показать все (8)');
});

test('placeholders: loading state shows catalog loader', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, { documentTemplatesPlaceholdersDelayMs: 700 });
  await expect(
    page.getByRole('status', { name: 'Загрузка справочника плейсхолдеров' }),
  ).toBeVisible();
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Всего: 9');
});

test('placeholders: error state offers retry and recovers', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  const errorOptions: ApiMockOptions = {
    documentTemplates: DOCUMENT_TEMPLATES,
    documentTemplatesPlaceholders: CATALOG,
    documentTemplatesPlaceholdersError: true,
  };
  await login(page, 'admin', errorOptions);
  await page.goto('/#/settings?tab=templates');
  await expect(qa(page, 'document-templates-tab')).toBeVisible();
  const errorState = qa(page, 'error-state');
  await expect(errorState).toBeVisible();
  await expect(errorState).toContainText('Справочник плейсхолдеров временно недоступен');
  errorOptions.documentTemplatesPlaceholdersError = false;
  await errorState.getByRole('button', { name: 'Повторить' }).click();
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Всего: 9');
});

test('placeholders: empty catalog state', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openTemplates(page, { documentTemplatesPlaceholders: {} });
  await expect(page.getByText('Плейсхолдеры не найдены')).toBeVisible();
  await expect(qa(page, 'error-state')).toHaveCount(0);
  await expect(qa(page, 'document-template-placeholders-search')).toHaveCount(0);
  await expect(qa(page, 'document-template-placeholders-syntax')).toBeVisible();
});

test('placeholders mobile: collapsed accordion opens categories and stays within viewport', async ({
  page,
}) => {
  await page.setViewportSize({ width: 375, height: 900 });
  await openTemplates(page);
  await assertNoPageOverflow(page, '375px initial');

  const panel = qa(page, 'document-template-placeholders-panel');
  await expect(panel).toBeVisible();
  const panelSummary = qa(page, 'document-template-placeholders-panel-summary');
  await expect(panelSummary).toHaveAttribute('aria-expanded', 'false');
  await expect(qa(page, 'document-template-placeholders')).toBeHidden();

  await panelSummary.click();
  await expect(panelSummary).toHaveAttribute('aria-expanded', 'true');
  await expect(qa(page, 'document-template-placeholders')).toBeVisible();
  await expect(qa(page, 'document-template-placeholders-syntax')).toBeVisible();
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Всего: 9');

  await qa(page, 'document-template-placeholder-category-document-summary').click();
  await expect(qa(page, 'document-template-placeholder-copy-document.number')).toBeVisible();
  await expect(qa(page, 'document-template-placeholder-category-document')).toContainText(
    'Номер счёта',
  );

  const search = qa(page, 'document-template-placeholders-search').locator('input');
  await search.fill('QR');
  await expect(qa(page, 'document-template-placeholders-count')).toHaveText('Найдено: 1 из 9');
  await expect(qa(page, 'document-template-placeholder-copy-invoice.qr_code')).toBeVisible();
  await assertNoPageOverflow(page, '375px placeholders expanded');
});
