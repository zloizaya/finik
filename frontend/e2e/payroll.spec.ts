/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login, qa, selectGravityOption } from './support/ui';

test('Зарплата: календарь, профили, удержания, НДФЛ и отчёт по ФОТ', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/#/payroll');

  await expect(page.locator('[data-qa="payroll-page-header"]')).toContainText('Зарплата');
  await expect(page.getByRole('tab', { name: 'Начисления' })).toHaveAttribute('aria-selected', 'true');
  await expect(page.locator('[data-qa="payroll-accruals-panel"]')).toBeVisible();

  // Календарь: месяц → год, редактирование и массовое изменение с сохранением по API.
  await page.getByRole('tab', { name: 'Календарь' }).click();
  await expect(page.locator('[data-qa="payroll-calendar-panel"]')).toBeVisible();
  await expect(page.getByText('Дней:')).toBeVisible();
  await page.locator('[data-qa="payroll-calendar-view-year"]').click();
  await expect(page.locator('[data-qa="payroll-calendar-year-grid"]')).toBeVisible();
  await expect(page.locator('[data-qa="payroll-calendar-month-1"]')).toBeVisible();
  await page.locator('[data-qa="payroll-calendar-view-month"]').click();

  await page.locator('[data-qa="payroll-calendar-edit"]').click();
  await expect(page.locator('[data-qa="payroll-calendar-edit-toolbar"]')).toBeVisible();
  await page.locator('[data-qa^="payroll-calendar-day-"]').first().locator('button').first().click();
  await expect(page.getByText('Выбрано дней: 1')).toBeVisible();
  await page.getByRole('button', { name: 'Сделать сокращённым' }).click();
  await expect(page.locator('.g-dialog')).toContainText('Будет изменено дней: 1');
  await page.locator('.g-dialog').getByRole('button', { name: 'Применить' }).click();
  await page.locator('[data-qa="payroll-calendar-save"]').click();
  await expect(page.locator('[data-qa="payroll-calendar-edit"]')).toBeVisible();

  // Профили: пустое состояние, выбор сотрудника, валидация коэффициента и сохранение.
  await page.getByRole('tab', { name: 'Профили' }).click();
  await expect(page.getByText('Сотрудник не выбран')).toBeVisible();
  await selectGravityOption(page, 'payroll-profile-employee', 'Смирнова Анна Сергеевна');
  await expect(page.getByText('Налоговый статус').first()).toBeVisible();
  const coefficient = page.locator('[data-qa="payroll-profile-coefficient"] input, input[data-qa="payroll-profile-coefficient"]').first();
  await coefficient.fill('1.15');
  await coefficient.blur();
  await expect(page.getByRole('button', { name: /Сохранить профиль/ })).toBeEnabled();
  await page.getByRole('button', { name: /Сохранить профиль/ }).click();
  await expect(page.getByText(/Сохранено в \d{2}:\d{2}/)).toBeVisible();

  // Удержания: нейтральные пустые состояния, счета и подсказка экспорта.
  await page.getByRole('tab', { name: 'Удержания' }).click();
  await expect(page.locator('[data-qa="enforcement-panel"]')).toBeVisible();
  await expect(page.getByText('Исполнительных документов пока нет')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Добавить исполнительный лист' })).toBeVisible();
  await expect(page.getByText('Удержаний пока нет')).toBeVisible();
  await expect(page.locator('[data-qa="enforcement-export-hint"]')).toContainText('CSV/JSON');

  // НДФЛ: человеческие замечания, формирование XML и результат со скачиванием.
  await page.getByRole('tab', { name: 'Отчётность НДФЛ' }).click();
  await expect(page.locator('[data-qa="ndfl-local-info"]')).toContainText('Только локальный предпросмотр');
  await expect(page.getByText('Готово к выгрузке: 1 сотрудников · Требуют внимания: 1')).toBeVisible();
  await expect(page.getByText('Не заполнен ИНН').first()).toBeVisible();
  await page.getByRole('button', { name: 'Сформировать XML' }).click();
  await expect(page.locator('[data-qa="ndfl-export-result"]')).toContainText('Файл сформирован');
  await expect(page.locator('[data-qa="ndfl-export-result"]').getByRole('button', { name: 'Скачать' })).toBeVisible();
  await page.getByRole('tab', { name: '2-НДФЛ' }).click();
  await expect(page.getByText(/Не заполнен ИНН — укажите в документе вида «ИНН»/).first()).toBeVisible();

  // Отчёт по ФОТ: KPI-карточки и итоговая строка.
  await page.getByRole('tab', { name: 'Отчёт по ФОТ' }).click();
  await expect(qa(page, 'payroll-report-kpi-total-cost')).toBeVisible();
  await expect(qa(page, 'payroll-report-totals-row')).toContainText('Итого');
});

test('Зарплата: бухгалтер видит политики только для чтения и календарь без редактирования', async ({ page }) => {
  await login(page, 'accountant');
  await page.goto('/#/payroll?tab=policies');

  await expect(page.getByRole('tab', { name: 'Политики' })).toHaveAttribute('aria-selected', 'true');
  await expect(page.getByText('Режим только чтения: у вас нет прав на изменение политик ФОТ')).toBeVisible();
  await expect(page.locator('[data-qa="payroll-policy-create"]')).toBeDisabled();
  await expect(page.locator('[data-qa="payroll-policy-edit-1"]')).toBeDisabled();

  await page.getByRole('tab', { name: 'Календарь' }).click();
  await expect(page.locator('[data-qa="payroll-calendar-panel"]')).toBeVisible();
  await expect(page.locator('[data-qa="payroll-calendar-edit"]')).toBeDisabled();
});

test('Зарплата: больничный — создание, предварительный расчёт, сохранение и список', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/#/payroll?tab=sick-leaves');
  await expect(page.locator('[data-qa="sick-leaves-panel"]')).toBeVisible();

  await page.locator('[data-qa="sick-leave-create"]').click();
  await expect(page).toHaveURL(/#\/payroll\/sick-leaves\/new/);
  await expect(page.getByRole('heading', { name: 'Новый больничный' })).toBeVisible();
  await expect(page.getByRole('navigation', { name: 'Хлебные крошки' })).toContainText('Больничные');

  await selectGravityOption(page, 'sick-leave-employee', 'Смирнова Анна Сергеевна');
  const cert = page
    .locator('[data-qa="sick-leave-certificate"] input, input[data-qa="sick-leave-certificate"]')
    .first();
  await cert.fill('ЭЛН-777888');

  await page.getByRole('button', { name: 'Рассчитать предварительно' }).click();
  await expect(page.locator('[data-qa="sick-leave-result"]')).toBeVisible();
  await expect(page.locator('[data-qa="sick-leave-kpi-sfr"]')).toContainText('справочно');
  await expect(page.getByText(/Доля СФР справочная/)).toBeVisible();

  await page.getByRole('button', { name: 'Сохранить' }).click();
  await page.waitForURL((url) => url.hash === '#/payroll?tab=sick-leaves');
  await expect(page.locator('[data-qa="sick-leaves-panel"]')).toContainText('ЭЛН-777888');

  await page.locator('[data-qa="sick-leave-edit-1"]').click();
  await expect(page).toHaveURL(/#\/payroll\/sick-leaves\/1\/edit/);
  await expect(page.getByRole('heading', { name: 'Больничный лист №ЭЛН-777888' })).toBeVisible();
  await expect(page.locator('[data-qa="sick-leave-employee"]')).toContainText('Смирнова Анна Сергеевна');

  // Грязная форма: уход по «Назад»/«Отмена» требует подтверждения.
  await cert.fill('ЭЛН-999000');
  await page.getByRole('button', { name: 'Назад' }).click();
  await expect(page.getByText('Выйти без сохранения?')).toBeVisible();
  await page.getByRole('button', { name: 'Остаться' }).click();
  await expect(page.getByText('Выйти без сохранения?')).toBeHidden();
  await expect(page).toHaveURL(/#\/payroll\/sick-leaves\/1\/edit/);

  await page.getByRole('button', { name: 'Отмена' }).click();
  await expect(page.getByText('Выйти без сохранения?')).toBeVisible();
  await page.getByRole('button', { name: 'Выйти без сохранения' }).click();
  await page.waitForURL((url) => url.hash === '#/payroll?tab=sick-leaves');
});

test('Зарплата: больничный — просмотр утверждённого листа только для чтения', async ({ page }) => {
  await login(page, 'admin', {
    sickLeaves: [
      {
        id: 4,
        employeeId: 1,
        certificateNumber: 'ЭЛН-READONLY',
        issueDate: '2026-04-01',
        startDate: '2026-04-01',
        endDate: '2026-04-10',
        cause: 'general_illness',
        status: 'approved',
      },
    ],
  });
  await page.goto('/#/payroll/sick-leaves/4/edit');
  await expect(page.getByRole('heading', { name: 'Больничный лист №ЭЛН-READONLY' })).toBeVisible();
  await expect(page.locator('[data-qa="sick-leave-readonly-banner"]')).toContainText(
    'доступен только для просмотра',
  );
  await expect(page.locator('[data-qa="sick-leave-submit"]')).toBeDisabled();
  await expect(page.locator('[data-qa="sick-leave-certificate"] input, input[data-qa="sick-leave-certificate"]').first()).toBeDisabled();

  await page.getByRole('button', { name: 'Назад' }).click();
  await page.waitForURL((url) => url.hash === '#/payroll?tab=sick-leaves');
  await expect(page.locator('[data-qa="sick-leaves-panel"]')).toContainText('ЭЛН-READONLY');
});

test('Зарплата: больничный на мобильном — одна колонка, карточки месяцев и без горизонтального скролла', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page, 'admin');
  await page.goto('/#/payroll/sick-leaves/new?employeeId=1');
  await expect(page.getByRole('heading', { name: 'Новый больничный' })).toBeVisible();

  const cert = page
    .locator('[data-qa="sick-leave-certificate"] input, input[data-qa="sick-leave-certificate"]')
    .first();
  await cert.fill('ЭЛН-MOB1');
  await page.getByRole('button', { name: 'Рассчитать предварительно' }).click();
  await expect(page.locator('[data-qa="sick-leave-result"]')).toBeVisible();
  await expect(page.locator('[data-qa="sick-leave-months-cards"]')).toBeVisible();
  await expect(page.locator('[data-qa="sick-leave-months-table"]')).toBeHidden();
  await expect(page.locator('[data-qa="sick-leave-action-bar"]')).toBeVisible();

  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - window.innerWidth,
  );
  expect(overflow).toBeLessThanOrEqual(1);
});
