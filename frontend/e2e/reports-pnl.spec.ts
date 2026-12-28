/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa } from './support/ui';

const PERIOD = { from: '2026-03-01', to: '2026-03-31' };

function makePnl(overrides: Record<string, unknown> = {}): Record<string, unknown> {
  return {
    period: PERIOD,
    income: 90000000,
    expense: 110000000,
    profit: -20000000,
    ebitda: -10000000,
    ebitdaMarginPercent: -11.1,
    amortization: 6000000,
    taxes: 4000000,
    methodology: {
      amortizationIncluded: true,
      taxesIncluded: true,
      taxesBasis: 'cash',
      interestsIncluded: false,
    },
    incomeByCategory: [
      { categoryId: 1, categoryName: 'Продажи', amount: 30000000 },
      { categoryId: 2, categoryName: 'Услуги', amount: 15000000 },
      { categoryId: 3, categoryName: 'Подписки', amount: 10000000 },
      { categoryId: 4, categoryName: 'Консалтинг', amount: 8000000 },
      { categoryId: 5, categoryName: 'Обучение', amount: 6000000 },
      { categoryId: 6, categoryName: 'Партнёрские программы', amount: 5000000 },
      { categoryId: 7, categoryName: 'Прочие поступления', amount: 4000000 },
      { categoryId: 8, categoryName: 'Возвраты', amount: 3000000 },
      { categoryId: 9, categoryName: 'Компенсации', amount: 2000000 },
      { categoryId: null, categoryName: 'Без категории', amount: 7000000 },
    ],
    expenseByCategory: [
      { categoryId: 21, categoryName: 'Зарплата', amount: 45000000 },
      { categoryId: 22, categoryName: 'Аренда', amount: 25000000 },
      { categoryId: 23, categoryName: 'Маркетинг', amount: 12000000 },
      { categoryId: 24, categoryName: 'Налоги', amount: 8000000 },
      { categoryId: 25, categoryName: 'Подрядчики', amount: 6000000 },
      { categoryId: 26, categoryName: 'Сервисы', amount: 4000000 },
      { categoryId: 27, categoryName: 'Транспорт', amount: 3000000 },
      { categoryId: 28, categoryName: 'Банк', amount: 2000000 },
      { categoryId: 29, categoryName: 'Прочее', amount: 2000000 },
      { categoryId: null, categoryName: 'Без категории', amount: 3000000 },
    ],
    warnings: [],
    ...overrides,
  };
}

const PNL_URL = '/#/reports?tab=pnl&from=2026-03-01&to=2026-03-31&method=accrual';

test('P&L filters, KPI hierarchy, negative states and methodology', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', { reportIncomeStatement: makePnl() });
  await page.goto(PNL_URL);

  await expect(qa(page, 'pnl-section')).toBeVisible();
  await expect(qa(page, 'reports-active-filters-count')).toContainText('2');
  await expect(qa(page, 'reports-filter-chip-period')).toContainText('01.03.2026');
  await expect(qa(page, 'reports-filter-chip-method')).toContainText('Начисления');

  await expect(qa(page, 'pnl-summary-period')).toContainText('01.03.2026');
  await expect(qa(page, 'pnl-summary-period')).toContainText('Начисления');
  await expect(qa(page, 'pnl-kpi-income')).toContainText(/900\s*000/);
  await expect(qa(page, 'pnl-kpi-expense')).toContainText(/1\s*100\s*000/);
  await expect(qa(page, 'pnl-kpi-profit')).toContainText('−');
  await expect(qa(page, 'pnl-kpi-profit-negative')).toContainText('Убыток');
  await expect(qa(page, 'pnl-kpi-ebitda-negative')).toBeVisible();
  await expect(qa(page, 'pnl-ebitda-margin-negative')).toBeVisible();

  await qa(page, 'pnl-methodology').locator('summary').click();
  await expect(qa(page, 'pnl-methodology')).toContainText('Прибыль = доходы − расходы');
  await expect(qa(page, 'pnl-methodology')).toContainText('EBITDA = прибыль + амортизация + налоги');

  await qa(page, 'reports-filter-chip-method').click();
  await expect.poll(() => page.evaluate(() => window.location.hash)).not.toContain('method=accrual');
  await expect(qa(page, 'reports-active-filters-count')).toContainText('1');

  await qa(page, 'report-presets').locator('input[type="radio"][value="month"]').check({ force: true });
  await expect(qa(page, 'reports-active-filters-count')).toContainText('0');
  await expect(qa(page, 'reports-active-filter-chips')).toHaveCount(0);
  await expect.poll(() => page.evaluate(() => window.location.hash)).not.toContain('from=2026-03-01');
});

test('P&L category tables sort, collapse, show uncategorized and export CSV', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', { reportIncomeStatement: makePnl() });
  await page.goto(PNL_URL);
  await expect(qa(page, 'pnl-section')).toBeVisible();

  const incomeCard = qa(page, 'pnl-table-income-card');
  const expenseCard = qa(page, 'pnl-table-expense-card');
  await expect(incomeCard).toBeVisible();
  await expect(expenseCard).toBeVisible();
  await expect(incomeCard.getByText('Итого')).toBeVisible();
  await expect(expenseCard.getByText('Итого')).toBeVisible();
  await expect(incomeCard.locator('[title="Операции без категории"]')).toBeVisible();
  await expect(page.locator('[data-qa="pnl-table-income"] tbody tr')).toHaveCount(9);

  await qa(page, 'pnl-table-income-show-all').click();
  await expect(page.locator('[data-qa="pnl-table-income"] tbody tr')).toHaveCount(11);

  const categorySort = incomeCard.getByRole('button', { name: /Категория: сортировка/ });
  await categorySort.click();
  await expect(categorySort.locator('xpath=ancestor::th')).toHaveAttribute('aria-sort', 'ascending');
  await expect(page.locator('[data-qa="pnl-table-income"] tbody tr').first()).toContainText(
    'Без категории',
  );

  const [download] = await Promise.all([
    page.waitForEvent('download'),
    qa(page, 'pnl-table-income-export').click(),
  ]);
  expect(download.suggestedFilename()).toBe('pnl-income-2026-03-01_2026-03-31.csv');
  await expect(page.getByText('Экспорт CSV').last()).toBeVisible();
});

test('P&L error state retries', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', {
    reportIncomeStatement: makePnl(),
    reportIncomeStatementError: true,
  });
  await page.goto(PNL_URL);
  await expect(page.getByRole('button', { name: 'Повторить' })).toBeVisible();
  await expect(page.getByText('Не удалось загрузить данные')).toBeVisible();
});

test('P&L empty state offers filter reset', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', {
    reportIncomeStatement: makePnl({
      income: 0,
      expense: 0,
      profit: 0,
      ebitda: 0,
      ebitdaMarginPercent: null,
      amortization: 0,
      taxes: 0,
      incomeByCategory: [],
      expenseByCategory: [],
    }),
  });
  await page.goto(PNL_URL);
  await expect(page.getByText('Нет данных за период').first()).toBeVisible();
  await expect(page.getByRole('button', { name: 'Сбросить фильтры' }).first()).toBeVisible();
});

test('P&L shows loading and non-blocking update indicator on filter change', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', {
    reportIncomeStatement: makePnl(),
    reportIncomeStatementDelayMs: 600,
  });
  await page.goto(PNL_URL);
  await expect(page.getByRole('status', { name: /Загрузка отчёта/ })).toBeVisible();
  await expect(qa(page, 'pnl-section')).toBeVisible();

  await qa(page, 'report-presets').locator('input[type="radio"][value="year"]').check({ force: true });
  await expect(qa(page, 'pnl-updating')).toBeVisible();
  await expect(qa(page, 'pnl-kpi-income')).toBeVisible();
  await expect(qa(page, 'pnl-updating')).toHaveCount(0, { timeout: 5000 });
});

test('P&L responsive layout across desktop, tablet and mobile', async ({ page }, testInfo) => {
  await login(page, 'admin', { reportIncomeStatement: makePnl() });
  const viewports = [
    { width: 1440, height: 1000 },
    { width: 1280, height: 900 },
    { width: 1024, height: 900 },
    { width: 768, height: 900 },
    { width: 375, height: 900 },
  ];

  for (const viewport of viewports) {
    await page.setViewportSize(viewport);
    await page.goto(PNL_URL);
    await expect(qa(page, 'pnl-section')).toBeVisible();

    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow, `horizontal overflow at ${viewport.width}px`).toBeLessThanOrEqual(1);

    if (viewport.width <= 767) {
      await expect(qa(page, 'reports-filters-toggle')).toBeVisible();
      await expect(qa(page, 'reports-filters-grid')).toBeHidden();
      await qa(page, 'reports-filters-toggle').click();
      await expect(qa(page, 'reports-filters-grid')).toBeVisible();
      await expect(qa(page, 'reports-filter-chip-period')).toBeVisible();

      const tableOverflow = await qa(page, 'pnl-table-income-scroll').evaluate(
        (element) => getComputedStyle(element).overflowX,
      );
      expect(tableOverflow).toBe('auto');

      const cards = await page.evaluate(() => {
        const income = document.querySelector('[data-qa="pnl-table-income-card"]')?.getBoundingClientRect();
        const expense = document.querySelector('[data-qa="pnl-table-expense-card"]')?.getBoundingClientRect();
        return { income, expense };
      });
      expect(cards.income && cards.expense).toBeTruthy();
      if (cards.income && cards.expense) {
        expect(cards.expense.top).toBeGreaterThanOrEqual(cards.income.bottom - 1);
      }
    } else {
      await expect(qa(page, 'reports-filters-grid')).toBeVisible();
    }

    await page.screenshot({
      path: testInfo.outputPath(`reports-pnl-${viewport.width}.png`),
      fullPage: true,
    });
  }
});
