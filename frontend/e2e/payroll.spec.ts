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

  // Календарь: по умолчанию открывается текущий месяц текущего года, URL
  // сохраняет год/месяц и прочие параметры.
  await page.getByRole('tab', { name: 'Календарь' }).click();
  await expect(page.locator('[data-qa="payroll-calendar-panel"]')).toBeVisible();
  await expect(page.getByText('Дней:')).toBeVisible();
  const now = new Date();
  await expect.poll(() => new URL(page.url()).hash).toContain(`year=${now.getFullYear()}`);
  await expect.poll(() => new URL(page.url()).hash).toContain(`month=${now.getMonth() + 1}`);
  await expect.poll(() => new URL(page.url()).hash).toContain('tab=calendar');

  await page.locator('[data-qa="payroll-calendar-view-year"]').click();
  await expect(page.locator('[data-qa="payroll-calendar-year-grid"]')).toBeVisible();
  await expect(page.locator('[data-qa="payroll-calendar-month-1"]')).toBeVisible();
  await page.locator('[data-qa="payroll-calendar-view-month"]').click();

  await page.locator('[data-qa="payroll-calendar-edit"]').click();
  await expect(page.locator('[data-qa="payroll-calendar-edit-toolbar"]')).toBeVisible();

  // Редактор дня: один диалог, выбор типа не закрывает его, «Применить» сохраняет.
  await page.locator('[data-qa^="payroll-calendar-edit-day-"]').first().click();
  const dayDialog = page.getByRole('dialog');
  await expect(dayDialog).toHaveCount(1);
  await expect(dayDialog).toContainText('Редактировать день');
  await selectGravityOption(page, 'payroll-calendar-day-type', 'Сокращённый', dayDialog);
  await expect(dayDialog).toBeVisible();
  await expect(dayDialog.locator('[data-qa="payroll-calendar-day-hours"] input')).toHaveValue('7');
  await expect(dayDialog.getByRole('button', { name: 'Применить' })).toBeEnabled();
  await dayDialog.getByRole('button', { name: 'Применить' }).click();
  await expect(page.getByRole('dialog')).toHaveCount(0);

  await page.locator('[data-qa^="payroll-calendar-day-"]').first().locator('button').first().click();
  await expect(page.getByText('Выбрано дней: 1')).toBeVisible();
  await page.getByRole('button', { name: 'Сделать сокращённым' }).click();
  await expect(page.getByRole('dialog')).toContainText('Будет изменено дней: 1');
  await page.getByRole('dialog').getByRole('button', { name: 'Применить' }).click();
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

  // Отчёт по ФОТ: KPI-карточки, новые колонки «ИТОГО» и итоговая строка.
  await page.getByRole('tab', { name: 'Отчёт по ФОТ' }).click();
  await expect(qa(page, 'payroll-report-kpi-total-cost')).toContainText('ИТОГО');
  await expect(qa(page, 'payroll-report-kpi-gross')).toContainText('Начислено');
  await expect(qa(page, 'payroll-report-kpi-net')).toContainText('К выплате');
  const reportTable = qa(page, 'payroll-report-table');
  await expect(reportTable).toContainText('Начислено');
  await expect(reportTable).toContainText('ИТОГО');
  await expect(reportTable).toContainText('К выплате (gross)');
  await expect(qa(page, 'payroll-report-totals-row')).toContainText('Итого');
});

test('Зарплата: таблица начислений без горизонтального скролла, история сотрудника', async ({ page }) => {
  await login(page, 'admin');

  const panel = page.locator('[data-qa="payroll-accruals-panel"]');
  const table = page.locator('table[aria-label="Начисления ФОТ"]');
  for (const width of [1440, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/#/payroll');
    await expect(panel).toBeVisible();
    await expect(table).toBeVisible();
    await expect(table).toContainText('Смирнова Анна Сергеевна');
    await expect(table).toContainText('К выплате (gross)');
    await expect(table).toContainText('НДФЛ:');
    await expect(table).toContainText('Остаток:');
    await expect(table).toContainText('Выплачено:');

    const overflow = await table.evaluate((el) => {
      const wrapper = el.parentElement;
      const cells = Array.from(el.querySelectorAll('td'));
      const clippedCells = cells
        .map((cell) => ({
          text: cell.textContent?.trim() ?? '',
          overX: cell.scrollWidth - cell.clientWidth,
          overY: cell.scrollHeight - cell.clientHeight,
        }))
        .filter((cell) => cell.overX > 1 || cell.overY > 1);
      return {
        table: el.scrollWidth - el.clientWidth,
        wrapper: wrapper ? wrapper.scrollWidth - wrapper.clientWidth : 0,
        page: document.documentElement.scrollWidth - window.innerWidth,
        clippedCells,
      };
    });
    expect(overflow.table).toBeLessThanOrEqual(1);
    expect(overflow.wrapper).toBeLessThanOrEqual(1);
    expect(overflow.page).toBeLessThanOrEqual(1);
    expect(overflow.clippedCells).toEqual([]);

    const action = table.locator('[data-qa="payroll-row-actions-101"]');
    await expect(action).toBeVisible();
    const tableBox = await table.boundingBox();
    const actionBox = await action.boundingBox();
    expect(tableBox).not.toBeNull();
    expect(actionBox).not.toBeNull();
    if (tableBox && actionBox) {
      expect(actionBox.x + actionBox.width).toBeLessThanOrEqual(tableBox.x + tableBox.width + 1);
      expect(actionBox.y + actionBox.height).toBeLessThanOrEqual(tableBox.y + tableBox.height + 1);
    }
  }

  await page.setViewportSize({ width: 1440, height: 900 });
  await panel.getByRole('button', { name: 'Смирнова Анна Сергеевна', exact: true }).click();
  await expect(page).toHaveURL(/#\/payroll\/employees\/1$/);
  await expect(page.locator('[data-qa="payroll-employee-history-page"]')).toBeVisible();
  await expect(page.locator('[data-qa="payroll-history-total-RUB"]')).toContainText('Остаток к выплате');
  await expect(page.locator('table[aria-label="История начислений и выплат"]')).toContainText(
    'Начисление ФОТ за 2026-01',
  );
  await expect(page.locator('table[aria-label="История начислений и выплат"]')).toContainText(
    'Выплата по документу',
  );
  await expect(page.locator('table[aria-label="История начислений и выплат"]')).toContainText(
    '01.2026',
  );

  await page.locator('[data-qa="payroll-history-back"]').click();
  await page.waitForURL(/#\/payroll$/);
});

test('Зарплата: изменение оклада синхронизирует основной договор и предлагает пересчёт', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/#/employees/2');

  const source = page.locator('[data-qa="employee-payroll-salary-source"]');
  await expect(source).toContainText(/90.000,00/);
  await page.locator('[data-qa="employee-edit-button"]').click();
  await page.locator('[data-qa="employee-salary-input"] input').fill('35 000');
  await page.locator('[data-qa="employee-submit"]').click();

  const recalcDialog = page.locator('[data-qa="employee-recalc-dialog"]');
  await expect(recalcDialog).toBeVisible();
  await expect(recalcDialog).toContainText('Пересчитать начисления?');
  await recalcDialog.getByRole('button', { name: 'Пересчитать' }).click();
  await expect(page.getByText('Начисления пересчитаны')).toBeVisible();

  await expect(source).toContainText(/35.000,00/);
  await expect(source).toContainText('основной договор');
  await expect(page.locator('[data-qa="employee-salary-mismatch"]')).toHaveCount(0);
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
  await expect(page.locator('[data-qa="payroll-calendar-sync"]')).toBeDisabled();
});

test('Зарплата: пустой календарь загружается из источника', async ({ page }) => {
  await login(page, 'admin', {
    payrollCalendar: { source: 'isdayoff.ru', empty: true },
  });
  await page.goto('/#/payroll?tab=calendar');
  await expect(page.locator('[data-qa="payroll-calendar-panel"]')).toBeVisible();
  await expect(page.getByRole('button', { name: /Загрузить производственный календарь/ })).toBeEnabled();
  await page.getByRole('button', { name: /Загрузить производственный календарь/ }).click();
  await expect(page.locator('[data-qa="payroll-calendar-source"]')).toHaveText('isdayoff.ru');
  await expect(page.getByText('Дней:', { exact: true })).toBeVisible();
  await expect(page.getByRole('dialog')).toHaveCount(0);
});

test('Зарплата: конфликт ручных правок при обновлении календаря', async ({ page }) => {
  const year = new Date().getFullYear();
  await login(page, 'admin', {
    payrollCalendar: { source: 'xmlcalendar.ru', conflicts: [`${year}-01-01`] },
  });
  await page.goto('/#/payroll?tab=calendar');
  await page.getByRole('button', { name: /Обновить из открытых источников/ }).click();
  const conflictDialog = page.getByRole('dialog');
  await expect(conflictDialog).toContainText('Обнаружены ручные правки');
  await expect(conflictDialog.getByRole('button', { name: 'Сохранить ручные правки' })).toBeVisible();
  await expect(conflictDialog.getByRole('button', { name: 'Перезаписать все' })).toBeVisible();
  await expect(conflictDialog.getByRole('button', { name: 'Отмена' })).toBeVisible();
  await conflictDialog.getByRole('button', { name: 'Сохранить ручные правки' }).click();
  await expect(page.getByRole('dialog')).toHaveCount(0);
  await expect(page.locator('[data-qa="payroll-calendar-source"]')).toHaveText('xmlcalendar.ru');
});

test('Зарплата: предупреждение и загрузка прогнозного календаря', async ({ page }) => {
  await login(page, 'admin', {
    payrollCalendar: { source: 'forecast', forecast: true },
  });
  await page.goto('/#/payroll?tab=calendar');
  await page.getByRole('button', { name: /Обновить из открытых источников/ }).click();
  const forecastDialog = page.getByRole('dialog');
  await expect(forecastDialog).toContainText('прогноз');
  await forecastDialog.getByRole('button', { name: 'Продолжить' }).click();
  await expect(page.getByRole('dialog')).toHaveCount(0);
  await expect(page.locator('[data-qa="payroll-calendar-source"]')).toHaveText('прогноз');
  await expect(page.locator('[data-qa="payroll-calendar-source-info"]')).toContainText('Прогноз');
});

test('Зарплата: ошибка источника показывает понятное сообщение и не блокирует ручное редактирование', async ({ page }) => {
  await login(page, 'admin', { payrollCalendar: { previewError: true } });
  await page.goto('/#/payroll?tab=calendar');
  await page.getByRole('button', { name: /Обновить из открытых источников/ }).click();
  await expect(page.locator('[data-qa="payroll-calendar-sync-error"]')).toContainText(
    'Не удалось загрузить производственный календарь из открытых источников',
  );
  await expect(page.locator('body')).not.toContainText('calendar_source_unavailable');
  await expect(page.locator('[data-qa="payroll-calendar-sync-retry"]')).toBeVisible();
  await expect(page.locator('[data-qa="payroll-calendar-edit"]')).toBeEnabled();
});

test('Зарплата: менеджер видит только вкладку календаря и может его редактировать', async ({ page }) => {
  await login(page, 'manager');
  await page.locator('[data-qa="navbar-sidebar-toggle"]').click();
  await expect(page.getByText('Зарплата', { exact: true }).first()).toBeVisible();

  await page.goto('/#/payroll');
  await expect(page.locator('[data-qa="payroll-page"]')).toBeVisible();
  await expect(page.getByRole('tab')).toHaveCount(1);
  await expect(page.getByRole('tab', { name: 'Календарь' })).toHaveAttribute('aria-selected', 'true');
  await expect(page.locator('[data-qa="payroll-calendar-panel"]')).toBeVisible();
  await expect(page.locator('[data-qa="payroll-calendar-edit"]')).toBeEnabled();
  await expect(page.locator('[data-qa="payroll-calendar-sync"]')).toBeEnabled();

  await page.goto('/#/payroll?tab=payments');
  await expect(page.locator('[data-qa="payroll-tab-access-denied"]')).toBeVisible();
  await page.locator('[data-qa="payroll-access-denied-back"]').click();
  await expect(page.getByRole('tab', { name: 'Календарь' })).toHaveAttribute('aria-selected', 'true');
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
