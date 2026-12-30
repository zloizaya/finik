/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test, type Page } from '@playwright/test';
import { login, qa } from './support/ui';

const WALLETS = [
  { id: 1, name: 'Основной кошелёк', currency: 'RUB', isActive: true },
  { id: 2, name: 'Архивный кошелёк', currency: 'RUB', isActive: false },
];

const FLAT_CALENDAR = {
  rows: [
    { date: '2026-12-01', openingBalance: 90000, inflow: 0, outflow: 0, closingBalance: 90000 },
    { date: '2026-12-02', openingBalance: 90000, inflow: 0, outflow: 0, closingBalance: 90000 },
    { date: '2026-12-03', openingBalance: 90000, inflow: 0, outflow: 0, closingBalance: 90000 },
  ],
  totals: { openingBalance: 90000, totalInflow: 0, totalOutflow: 0, closingBalance: 90000 },
  meta: {
    openingBalanceDate: '2026-12-30',
    actualBalance: 90000,
    actualBalanceDate: '2026-12-30',
    baseCurrency: 'RUB',
    wallets: [
      { id: 1, name: 'Основной кошелёк', currency: 'RUB', balance: 90000, balanceBase: 90000, isActive: true },
    ],
    warnings: [],
  },
};

const MOVEMENT_CALENDAR = {
  rows: [
    { date: '2026-12-01', openingBalance: 90000, inflow: 0, outflow: 0, closingBalance: 90000 },
    { date: '2026-12-02', openingBalance: 90000, inflow: 50000, outflow: 0, closingBalance: 140000 },
    { date: '2026-12-03', openingBalance: 140000, inflow: 0, outflow: 150000, closingBalance: -10000 },
  ],
  totals: { openingBalance: 90000, totalInflow: 50000, totalOutflow: 150000, closingBalance: -10000 },
  meta: {
    openingBalanceDate: '2026-12-01',
    actualBalance: 120000,
    actualBalanceDate: '2026-12-30',
    baseCurrency: 'RUB',
    wallets: [
      { id: 1, name: 'Основной кошелёк', currency: 'RUB', balance: 90000, balanceBase: 90000, isActive: true },
    ],
    warnings: [],
  },
};

const PAYMENT = {
  id: 11,
  dueDate: '2026-12-02',
  amount: 50000,
  currency: 'RUB',
  direction: 'in',
  counterpartyId: 5,
  contractId: null,
  invoiceId: null,
  walletId: 1,
  categoryId: null,
  description: 'Оплата от клиента',
  status: 'planned',
  paidAmount: 0,
  outstanding: 50000,
  projectId: null,
  departmentId: null,
};

async function noOverflow(page: Page): Promise<void> {
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
  );
  expect(overflow).toBeLessThanOrEqual(1);
}

test('payment calendar shows actual balance 900 with empty scheduled payments and neutral empty state', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', {
    wallets: WALLETS,
    paymentCalendar: FLAT_CALENDAR,
    scheduledPayments: [],
  });
  await page.goto('/#/payment-calendar?from=2026-12-01&to=2026-12-03');

  await expect(qa(page, 'payment-calendar-page')).toBeVisible();
  await expect(qa(page, 'payment-calendar-opening-value')).toContainText('900,00');
  await expect(qa(page, 'payment-calendar-opening-date')).toContainText('30.12.2026');
  await expect(qa(page, 'payment-calendar-inflow-value')).toContainText('0,00');
  await expect(qa(page, 'payment-calendar-outflow-value')).toContainText('0,00');
  await expect(qa(page, 'payment-calendar-closing-value')).toContainText('900,00');
  await expect(qa(page, 'payment-calendar-forecast-badge')).toHaveText('Прогноз');
  await expect(qa(page, 'payment-calendar-chart')).toBeVisible();
  await expect(qa(page, 'payment-calendar-table-section')).toBeVisible();
  await expect(qa(page, 'payment-calendar-total-row')).toContainText('900,00');
  await expect(qa(page, 'payment-calendar-total-row')).toContainText('0,00');
  await noOverflow(page);

  // Пустые плановые платежи: нейтральное состояние и CTA.
  await expect(qa(page, 'payment-calendar-payments-empty')).toBeVisible();
  await expect(qa(page, 'payment-calendar-payments-empty')).toContainText('Плановых платежей нет');
  await expect(qa(page, 'payment-calendar-payments-empty')).toContainText(
    'Добавьте плановый платёж, чтобы он участвовал в прогнозе',
  );
  await expect(qa(page, 'payment-calendar-payments-empty-create')).toBeVisible();

  // Пересчёт и экспорт.
  await qa(page, 'payment-calendar-refresh').click();
  await expect(page.getByText('Календарь пересчитан').first()).toBeVisible();
  const downloadPromise = page.waitForEvent('download');
  await qa(page, 'payment-calendar-export').click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toBe('payment-calendar-2026-12-01_2026-12-03.csv');

  // Сброс фильтров.
  await expect(qa(page, 'payment-calendar-active-filters')).toContainText('Активно: 1');
  await qa(page, 'payment-calendar-reset-filters').click();
  await expect(qa(page, 'payment-calendar-active-filters')).toContainText('Активно: 0');
});

test('payment calendar: KPI warning, chart gap, table sorting/show-all, filters and scheduled payments', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', {
    wallets: WALLETS,
    paymentCalendar: MOVEMENT_CALENDAR,
    scheduledPayments: [PAYMENT],
  });
  await page.goto('/#/payment-calendar?from=2026-12-01&to=2026-12-03&walletId=1');

  await expect(qa(page, 'payment-calendar-opening-value')).toContainText('900,00');
  await expect(qa(page, 'payment-calendar-inflow-value')).toContainText('500,00');
  await expect(qa(page, 'payment-calendar-outflow-value')).toContainText('1 500,00');
  await expect(qa(page, 'payment-calendar-closing-value')).toContainText('-100,00');

  // Предупреждение о расхождении с фактическим балансом.
  await expect(qa(page, 'payment-calendar-mismatch-warning')).toBeVisible();
  await expect(qa(page, 'payment-calendar-mismatch-warning')).toContainText('1 200,00');
  await expect(qa(page, 'payment-calendar-recalculate')).toBeVisible();

  // По умолчанию только дни с движениями; переключатель показывает все дни.
  await expect(page.locator('[data-qa^="payment-calendar-day-"]')).toHaveCount(2);
  await expect(qa(page, 'payment-calendar-day-2026-12-02')).toBeVisible();
  await expect(qa(page, 'payment-calendar-day-2026-12-01')).toHaveCount(0);
  await qa(page, 'payment-calendar-show-all-days').check();
  await expect(page.locator('[data-qa^="payment-calendar-day-"]')).toHaveCount(3);
  await expect(qa(page, 'payment-calendar-total-row')).toContainText('-100,00');

  // Сортировка таблицы.
  const inflowSort = page.getByRole('button', { name: 'Поступления: сортировка' });
  await inflowSort.click();
  await expect(inflowSort.locator('xpath=..')).toHaveAttribute('aria-sort', 'ascending');
  await inflowSort.click();
  await expect(inflowSort.locator('xpath=..')).toHaveAttribute('aria-sort', 'descending');

  // Плановые платежи в периоде.
  await expect(qa(page, 'payment-calendar-payments-table')).toBeVisible();
  await expect(qa(page, 'payment-calendar-payments-table')).toContainText('Оплата от клиента');
  await expect(qa(page, 'payment-calendar-payments-table')).toContainText('500,00');
  await expect(qa(page, 'payment-calendar-payments-table')).toContainText('Запланирован');
  await expect(qa(page, 'scheduled-payment-edit-11')).toBeVisible();

  // Пресеты периода меняют URL.
  await qa(page, 'payment-calendar-presets').locator('input[value="quarter"]').check({ force: true });
  await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('from=');
  await expect(qa(page, 'payment-calendar-active-filters')).toContainText('Активно: 2');

  // Переключатель отображения графика/таблицы.
  await qa(page, 'payment-calendar-view-mode').locator('input[value="table"]').check({ force: true });
  await expect(qa(page, 'payment-calendar-chart-card')).toHaveCount(0);
  await qa(page, 'payment-calendar-view-mode').locator('input[value="chart"]').check({ force: true });
  await expect(qa(page, 'payment-calendar-chart-card')).toBeVisible();
  await expect(qa(page, 'payment-calendar-table-section')).toHaveCount(0);
  await noOverflow(page);
});

test('payment calendar explains payments existing only outside the selected period', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', {
    wallets: WALLETS,
    paymentCalendar: FLAT_CALENDAR,
    scheduledPayments: [{ ...PAYMENT, id: 22, dueDate: '2026-11-15', walletId: 1, description: 'Ноябрьский платёж' }],
  });
  await page.goto('/#/payment-calendar?from=2026-12-01&to=2026-12-03&walletId=1');

  await expect(qa(page, 'payment-calendar-payments-empty')).toContainText('платежи есть в других периодах');
  await expect(qa(page, 'payment-calendar-payments-reset-period')).toBeVisible();
});

test('payment calendar error state retries and mobile/tablet layouts have no horizontal overflow', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  const options: {
    wallets: typeof WALLETS;
    paymentCalendar: typeof MOVEMENT_CALENDAR;
    scheduledPayments: typeof PAYMENT[];
    paymentCalendarError?: boolean;
  } = {
    wallets: WALLETS,
    paymentCalendar: MOVEMENT_CALENDAR,
    scheduledPayments: [PAYMENT],
    paymentCalendarError: true,
  };
  await login(page, 'admin', options);
  await page.goto('/#/payment-calendar?from=2026-12-01&to=2026-12-03');

  await expect(qa(page, 'error-state')).toBeVisible();
  options.paymentCalendarError = false;
  await qa(page, 'error-state').getByRole('button', { name: 'Повторить' }).click();
  await expect(qa(page, 'payment-calendar-opening-value')).toContainText('900,00');

  for (const width of [1440, 1024, 768, 375]) {
    await page.setViewportSize({ width, height: 900 });
    await expect(qa(page, 'payment-calendar-page')).toBeVisible();
    await noOverflow(page);
    if (width === 375) {
      await expect(qa(page, 'payment-calendar-filters-toggle')).toBeVisible();
      await qa(page, 'payment-calendar-filters-toggle').click();
      await expect(qa(page, 'payment-calendar-wallet')).toBeVisible();
      await expect(qa(page, 'payment-calendar-chart-toggle')).toBeVisible();
      await noOverflow(page);
    }
  }
});
