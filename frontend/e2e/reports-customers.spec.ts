/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa } from './support/ui';

const PERIOD = { from: '2026-03-01', to: '2026-03-31' };
const LONG_NAME =
  'Общество с ограниченной ответственностью «Очень длинное название контрагента для проверки обрезки и подсказки»';
const escapeRegExp = (value: string) => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const headerMatcher = (label: string) => new RegExp(`^${escapeRegExp(label)}(?::|$)`);

const CUSTOMER_URL = '/#/reports?tab=customers&from=2026-03-01&to=2026-03-31&method=accrual';

interface CustomerRow {
  counterpartyId: number;
  counterpartyName: string;
  income: number;
  directExpense: number;
  margin: number;
  marginPercent: number | null;
  invoiceCount: number;
  avgInvoiceAmount: number;
  firstIncomeAt: string | null;
  lastIncomeAt: string | null;
  lifetimeDays: number | null;
  currency: string;
  warning: string | null;
}

function makeRows(): CustomerRow[] {
  const rows: CustomerRow[] = [
    {
      counterpartyId: 1,
      counterpartyName: 'ООО Ромашка',
      income: 5000000,
      directExpense: 4000000,
      margin: 1000000,
      marginPercent: 20,
      invoiceCount: 8,
      avgInvoiceAmount: 625000,
      firstIncomeAt: '2026-01-10',
      lastIncomeAt: '2026-03-15',
      lifetimeDays: 64,
      currency: 'RUB',
      warning: null,
    },
    {
      counterpartyId: 2,
      counterpartyName: LONG_NAME,
      income: 100000,
      directExpense: 409000,
      margin: -309000,
      marginPercent: -309,
      invoiceCount: 3,
      avgInvoiceAmount: 33333,
      firstIncomeAt: '2026-02-01',
      lastIncomeAt: '2026-03-20',
      lifetimeDays: 47,
      currency: 'RUB',
      warning: null,
    },
    {
      counterpartyId: 3,
      counterpartyName: 'ИП Петров',
      income: 0,
      directExpense: 1000000,
      margin: -1000000,
      marginPercent: null,
      invoiceCount: 1,
      avgInvoiceAmount: 0,
      firstIncomeAt: null,
      lastIncomeAt: null,
      lifetimeDays: null,
      currency: 'USD',
      warning: 'Нет курса USD',
    },
  ];
  for (let id = 4; id <= 12; id += 1) {
    rows.push({
      counterpartyId: id,
      counterpartyName: `Контрагент ${id}`,
      income: 100000,
      directExpense: 110000,
      margin: -10000,
      marginPercent: -10,
      invoiceCount: id,
      avgInvoiceAmount: 120000,
      firstIncomeAt: '2026-02-10',
      lastIncomeAt: '2026-03-10',
      lifetimeDays: 28,
      currency: 'RUB',
      warning: null,
    });
  }
  return rows;
}

const ROWS = makeRows();
const TOTALS = ROWS.reduce(
  (acc, row) => ({
    income: acc.income + row.income,
    expense: acc.expense + row.directExpense,
    margin: acc.margin + row.margin,
    customers: acc.customers + 1,
  }),
  { income: 0, expense: 0, margin: 0, customers: 0 },
);
const TOTALS_RESPONSE = {
  ...TOTALS,
  marginPercent: Number(((TOTALS.margin / TOTALS.income) * 100).toFixed(1)),
};

function profitabilityMock(url: URL): Record<string, unknown> {
  const page = Math.max(1, Number(url.searchParams.get('page') ?? 1) || 1);
  const perPage = Math.max(1, Number(url.searchParams.get('perPage') ?? 50) || 50);
  const sort = url.searchParams.get('sort') ?? 'margin';
  const sorted = [...ROWS].sort((left, right) => {
    if (sort === 'income') return right.income - left.income;
    if (sort === 'ltv') return right.margin - left.margin;
    return right.margin - left.margin;
  });
  const start = (page - 1) * perPage;
  return {
    from: url.searchParams.get('from') ?? PERIOD.from,
    to: url.searchParams.get('to') ?? PERIOD.to,
    baseCurrency: 'RUB',
    methodology: 'direct_costs_only',
    totals: TOTALS_RESPONSE,
    byCounterparty: sorted.slice(start, start + perPage),
    warnings: [],
    page,
    perPage,
    total: sorted.length,
    pages: Math.max(1, Math.ceil(sorted.length / perPage)),
  };
}

const COHORTS = {
  from: PERIOD.from,
  to: PERIOD.to,
  baseCurrency: 'RUB',
  months: ['2026-01', '2026-02', '2026-03'],
  cohorts: [
    {
      cohortMonth: '2026-01',
      month: '2026-01',
      newCustomers: 10,
      activeCustomers: 8,
      retainedCustomers: 7,
      retentionPercent: 70,
      income: 700000,
      margin: 350000,
      ltv: 70000,
    },
    {
      cohortMonth: '2026-01',
      month: '2026-02',
      newCustomers: 0,
      activeCustomers: 5,
      retainedCustomers: 4,
      retentionPercent: 57.1,
      income: 400000,
      margin: -15000,
      ltv: 40000,
    },
    {
      cohortMonth: '2026-02',
      month: '2026-02',
      newCustomers: 6,
      activeCustomers: 6,
      retainedCustomers: 6,
      retentionPercent: 100,
      income: 600000,
      margin: 200000,
      ltv: 100000,
    },
    {
      cohortMonth: '2026-02',
      month: '2026-03',
      newCustomers: 0,
      activeCustomers: 4,
      retainedCustomers: 3,
      retentionPercent: 50,
      income: 300000,
      margin: 50000,
      ltv: 50000,
    },
  ],
  warnings: [],
};

test('Customers filters, KPI hierarchy, negative labels and tooltips', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', {
    reportCustomerProfitability: profitabilityMock,
    reportCustomerCohorts: COHORTS,
  });
  await page.goto(CUSTOMER_URL);

  await expect(qa(page, 'customers-summary')).toBeVisible();
  await expect(qa(page, 'reports-active-filters-count')).toContainText('2');
  await expect(qa(page, 'reports-filter-chip-period')).toContainText('01.03.2026');
  await expect(qa(page, 'reports-filter-chip-method')).toContainText('Начисления');

  await expect(qa(page, 'customers-summary-period')).toContainText('01.03.2026');
  await expect(qa(page, 'customers-summary-period')).toContainText('Начисления');
  await expect(qa(page, 'customers-kpi-income')).toContainText(/60\s*000/);
  await expect(qa(page, 'customers-kpi-margin')).toContainText('−');
  await expect(qa(page, 'customers-kpi-margin')).toContainText('Отрицательная маржа');
  await expect(qa(page, 'customers-kpi-margin-percent')).toContainText('Отрицательная рентабельность');
  await expect(
    page.getByText('Только прямые расходы по контрагенту — косвенные расходы здесь не распределяются.'),
  ).toBeVisible();

  await qa(page, 'report-method-select').locator('span').first().hover();
  await expect(
    page.getByText('Кассовый — по оплате, Начисления — по отгрузке'),
  ).toBeVisible();

  await qa(page, 'reports-filter-chip-method').click();
  await expect.poll(() => page.evaluate(() => window.location.hash)).not.toContain('method=accrual');
  await expect(qa(page, 'reports-active-filters-count')).toContainText('1');

  await qa(page, 'report-presets').locator('input[type="radio"][value="month"]').check({ force: true });
  await expect(qa(page, 'reports-active-filters-count')).toContainText('0');
  await expect(qa(page, 'reports-active-filter-chips')).toHaveCount(0);
});

test('Customers desktop: all columns, sorting, export and cohort chart/table', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', {
    reportCustomerProfitability: profitabilityMock,
    reportCustomerCohorts: COHORTS,
  });
  await page.goto(CUSTOMER_URL);
  await expect(qa(page, 'customers-table')).toBeVisible();

  for (const header of [
    'Контрагент',
    'Доход',
    'Прямые расходы',
    'Маржа',
    'Маржа, %',
    'Оплат',
    'Средний чек',
    'Первая оплата',
    'Последняя оплата',
    'Жизнь, дн.',
    'Валюта',
  ]) {
    await expect(qa(page, 'customers-table').getByRole('columnheader', { name: headerMatcher(header) })).toBeVisible();
  }
  await expect(qa(page, 'customers-table').locator(`[title="${LONG_NAME}"]`).first()).toBeVisible();
  await expect(qa(page, 'customers-warning-3')).toBeVisible();

  const sortButton = qa(page, 'customers-table').getByRole('button', {
    name: /Контрагент: сортировка/,
  });
  await sortButton.click();
  await expect(sortButton.locator('xpath=ancestor::th')).toHaveAttribute('aria-sort', 'ascending');

  const [download] = await Promise.all([
    page.waitForEvent('download'),
    qa(page, 'customers-export').click(),
  ]);
  expect(download.suggestedFilename()).toBe('customers-2026-03-01_2026-03-31.csv');
  await expect(page.getByText('Экспорт CSV').last()).toBeVisible();

  const cohorts = qa(page, 'cohort-card');
  await expect(cohorts).toBeVisible();
  await expect(qa(page, 'cohort-chart')).toBeVisible();
  await expect(qa(page, 'cohort-table')).toBeVisible();
  await expect(qa(page, 'cohort-table').getByRole('columnheader', { name: headerMatcher('Retention, %') })).toBeVisible();
  await expect(qa(page, 'cohort-table').getByRole('columnheader', { name: headerMatcher('LTV') })).toBeVisible();
  await expect(qa(page, 'cohort-table').getByText('−').first()).toBeVisible();

  const [cohortExport] = await Promise.all([
    page.waitForEvent('download'),
    qa(page, 'cohorts-export').click(),
  ]);
  expect(cohortExport.suggestedFilename()).toBe('cohorts-2026-03-01_2026-03-31.csv');

  await assertNoHorizontalOverflow(page, 'customers-1440');
  await page.screenshot({ path: testInfo.outputPath('reports-customers-1440.png'), fullPage: true });
});

test('Customers tablet: merged secondary columns without horizontal scroll', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1024, height: 900 });
  await login(page, 'admin', {
    reportCustomerProfitability: profitabilityMock,
    reportCustomerCohorts: COHORTS,
  });
  await page.goto(CUSTOMER_URL);
  await expect(qa(page, 'customers-table')).toBeVisible();

  for (const header of ['Контрагент', 'Доход', 'Прямые расходы', 'Маржа', 'Маржа, %']) {
    await expect(qa(page, 'customers-table').getByRole('columnheader', { name: headerMatcher(header) })).toBeVisible();
  }
  await expect(qa(page, 'customers-table').getByRole('columnheader', { name: 'Средний чек' })).toHaveCount(0);
  await expect(qa(page, 'customers-table').getByText(/Средний чек/).first()).toBeVisible();

  await expect(qa(page, 'cohort-table')).toBeVisible();
  await expect(qa(page, 'cohort-table').getByRole('columnheader', { name: headerMatcher('Клиенты') })).toBeVisible();
  await expect(qa(page, 'cohort-table').getByRole('columnheader', { name: headerMatcher('Удержание') })).toBeVisible();
  await expect(qa(page, 'cohort-table').getByRole('columnheader', { name: /^Новых/ })).toHaveCount(0);

  await assertNoHorizontalOverflow(page, 'customers-1024');
  await page.screenshot({ path: testInfo.outputPath('reports-customers-1024.png'), fullPage: true });
});

test('Customers mobile: cards, expandable names and cohort cards without horizontal scroll', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 375, height: 900 });
  await login(page, 'admin', {
    reportCustomerProfitability: profitabilityMock,
    reportCustomerCohorts: COHORTS,
  });
  await page.goto(CUSTOMER_URL);
  await expect(qa(page, 'customers-cards')).toBeVisible();
  await expect(qa(page, 'customers-table')).toHaveCount(0);

  const card = qa(page, 'customer-card-2');
  await expect(card).toBeVisible();
  await expect(card).toContainText('Очень длинное название');
  await expect(card).toContainText('−');
  await expect(card).toContainText('Убыток по контрагенту');
  await expect(card).toContainText('Средний чек');
  await expect(card).toContainText('Оплат');

  const nullPercentCard = qa(page, 'customer-card-3');
  await expect(nullPercentCard).toContainText('—');
  await expect(nullPercentCard).toContainText('USD');

  await expect(qa(page, 'reports-filters-grid')).toBeHidden();
  await qa(page, 'reports-filters-toggle').click();
  await expect(qa(page, 'reports-filters-grid')).toBeVisible();
  await expect(qa(page, 'reports-filter-chip-period')).toBeVisible();
  await expect(qa(page, 'reports-filter-chip-method')).toBeVisible();

  await expect(qa(page, 'cohort-cards')).toBeVisible();
  await expect(qa(page, 'cohort-table')).toHaveCount(0);
  await expect(qa(page, 'cohort-card-2026-01-2026-01')).toBeVisible();
  await expect(qa(page, 'cohort-card-2026-01-2026-01')).toContainText('Retention');
  await expect(qa(page, 'cohort-card-2026-01-2026-01')).toContainText('LTV');

  await assertNoHorizontalOverflow(page, 'customers-375');
  await page.screenshot({ path: testInfo.outputPath('reports-customers-375.png'), fullPage: true });
});

test('Customers empty and error states', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', {
    reportCustomerProfitability: {
      from: PERIOD.from,
      to: PERIOD.to,
      baseCurrency: 'RUB',
      methodology: 'direct_costs_only',
      totals: { income: 0, expense: 0, margin: 0, marginPercent: null, customers: 0 },
      byCounterparty: [],
      warnings: [],
      page: 1,
      perPage: 50,
      total: 0,
      pages: 0,
    },
    reportCustomerCohorts: { ...COHORTS, cohorts: [] },
  });
  await page.goto(CUSTOMER_URL);
  await expect(page.getByText('Нет клиентов')).toBeVisible();
  await expect(page.getByText('Когорт пока нет')).toBeVisible();
});

test('Customers error states retry', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page, 'admin', {
    reportCustomerProfitabilityError: true,
    reportCustomerCohortsError: true,
  });
  await page.goto(CUSTOMER_URL);
  await expect(page.getByText('Не удалось загрузить данные').first()).toBeVisible();
  await expect(page.getByRole('button', { name: 'Повторить' }).first()).toBeVisible();
});

test('Customers responsive viewports have no horizontal overflow', async ({ page }, testInfo) => {
  await login(page, 'admin', {
    reportCustomerProfitability: profitabilityMock,
    reportCustomerCohorts: COHORTS,
  });
  for (const viewport of [
    { width: 1440, height: 1000 },
    { width: 1280, height: 900 },
    { width: 1024, height: 900 },
    { width: 768, height: 900 },
    { width: 375, height: 900 },
  ]) {
    await page.setViewportSize(viewport);
    await page.goto(CUSTOMER_URL);
    await expect(qa(page, 'customers-summary')).toBeVisible();
    await expect(qa(page, 'cohort-card')).toBeVisible();
    await assertNoHorizontalOverflow(page, `customers-${viewport.width}`);
    await page.screenshot({
      path: testInfo.outputPath(`reports-customers-${viewport.width}.png`),
      fullPage: false,
    });
  }
});

async function assertNoHorizontalOverflow(page: import('@playwright/test').Page, label: string) {
  const result = await page.evaluate(() => {
    const doc = document.documentElement;
    const nodes = Array.from(
      document.querySelectorAll<HTMLElement>(
        '[data-qa="customers-card"], [data-qa="customers-table"], [data-qa="customers-cards"], [data-qa="cohort-card"]',
      ),
    );
    return {
      docOverflow: doc.scrollWidth - doc.clientWidth,
      nodes: nodes.map((node) => {
        const nodeRect = node.getBoundingClientRect();
        const offenders = Array.from(node.querySelectorAll<HTMLElement>('*'))
          .map((el) => {
            const r = el.getBoundingClientRect();
            return {
              tag: el.tagName,
              cls: (el.className && typeof el.className === 'string' ? el.className : '').slice(0, 80),
              qa: el.getAttribute('data-qa'),
              right: Math.round(r.right - nodeRect.right),
              width: Math.round(r.width),
            };
          })
          .filter((item) => item.right > 1)
          .sort((a, b) => b.right - a.right)
          .slice(0, 5);
        return {
          qa: node.getAttribute('data-qa'),
          overflow: node.scrollWidth - node.clientWidth,
          clientWidth: node.clientWidth,
          offenders,
        };
      }),
    };
  });
  expect(result.docOverflow, `document horizontal overflow (${label})`).toBeLessThanOrEqual(1);
  for (const node of result.nodes) {
    expect(node.overflow, `${node.qa} horizontal overflow (${label}): ${JSON.stringify(node)}`).toBeLessThanOrEqual(1);
  }
}
