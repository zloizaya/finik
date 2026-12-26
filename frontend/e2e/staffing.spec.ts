/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test, type Page } from '@playwright/test';
import { login, qa, selectGravityOption } from './support/ui';
import type { ApiMockOptions } from './support/api-mock';

function visibleQa(page: Page, name: string) {
  return page.locator(`[data-qa="${name}"]:visible`);
}

const DEPARTMENTS = [
  { id: 10, name: 'Разработка' },
  { id: 20, name: 'Продажи' },
];

function baseOptions(): ApiMockOptions {
  return {
    departments: DEPARTMENTS,
    staffPositions: [
      {
        id: 1,
        name: 'Инженер-программист',
        code: 'DEV-01',
        departmentId: 10,
        salaryMinKopecks: 15000000,
        salaryMaxKopecks: 20000000,
        rate: '1.00',
        status: 'active',
        sortOrder: 10,
      },
      {
        id: 2,
        name: 'Менеджер по продажам',
        code: 'SALES-01',
        departmentId: 20,
        salaryMinKopecks: 8000000,
        salaryMaxKopecks: 8000000,
        rate: '1.00',
        status: 'active',
        sortOrder: 20,
      },
      {
        id: 3,
        name: 'Архивная должность',
        code: 'OLD-01',
        departmentId: null,
        salaryMinKopecks: 5000000,
        salaryMaxKopecks: 5000000,
        rate: '0.50',
        status: 'archived',
        sortOrder: 30,
      },
      {
        id: 4,
        name: 'Системный администратор',
        code: 'SYS-01',
        departmentId: null,
        salaryMinKopecks: 7000000,
        salaryMaxKopecks: 7000000,
        rate: '1.00',
        status: 'active',
        sortOrder: 40,
      },
    ],
    staffUnits: [
      {
        id: 11,
        positionId: 1,
        employeeId: 1,
        employeeName: 'Смирнова Анна Сергеевна',
        rate: '1.00',
        salaryKopecks: 18000000,
        startDate: '2024-01-15',
      },
      {
        id: 12,
        positionId: 1,
        employeeId: null,
        rate: '0.50',
        salaryKopecks: 9000000,
        startDate: '2024-02-01',
      },
      {
        id: 13,
        positionId: 2,
        employeeId: null,
        rate: '1.00',
        salaryKopecks: 8000000,
        startDate: '2024-03-01',
      },
    ],
  };
}

function dateInputValue(date: Date): string {
  const pad = (value: number): string => String(value).padStart(2, '0');
  return `${pad(date.getDate())}.${pad(date.getMonth() + 1)}.${date.getFullYear()}`;
}

test('Штатное расписание: покрытие, фильтры, URL и выбор должности', async ({ page }) => {
  await login(page, 'admin', baseOptions());
  await page.goto('/#/staffing?foo=bar');

  await expect(page.getByRole('heading', { name: 'Штатное расписание' })).toBeVisible();
  await expect(qa(page, 'staffing-primary-add-unit')).toBeVisible();
  await expect(qa(page, 'staffing-secondary-add-position')).toBeVisible();

  await expect(qa(page, 'staffing-coverage-table')).toBeVisible();
  await expect(qa(page, 'staffing-coverage-totals')).toContainText('Итого');
  await expect(qa(page, 'staffing-coverage-4')).toContainText('Не указано');

  const coverageTable = qa(page, 'staffing-coverage-table');
  const nameHeader = coverageTable.getByRole('columnheader', { name: /Должность/ });
  await expect(nameHeader).toHaveAttribute('aria-sort', 'ascending');
  await coverageTable.getByRole('button', { name: /Единиц: сортировка/ }).click();
  await expect(coverageTable.getByRole('columnheader', { name: /Единиц/ })).toHaveAttribute(
    'aria-sort',
    'descending',
  );

  await qa(page, 'staffing-coverage-select-1').click();
  await expect.poll(() => new URL(page.url()).hash).toContain('positionId=1');
  await expect.poll(() => new URL(page.url()).hash).toContain('foo=bar');
  await expect(qa(page, 'staffing-coverage-1')).toHaveAttribute('data-selected', 'true');
  await expect(qa(page, 'staff-unit-11')).toBeVisible();
  await expect(qa(page, 'staff-unit-13')).toHaveCount(0);

  await qa(page, 'staffing-filters-reset').click();
  await expect.poll(() => new URL(page.url()).hash).not.toContain('positionId');
  await expect.poll(() => new URL(page.url()).hash).toContain('foo=bar');
  await expect(qa(page, 'staffing-filters-count')).toContainText('0');

  await qa(page, 'staffing-filter-search').locator('input').fill('SALES');
  await expect.poll(() => new URL(page.url()).hash, { timeout: 1500 }).toContain('q=SALES');
  await expect(qa(page, 'staffing-coverage-1')).toHaveCount(0);
  await expect(qa(page, 'staffing-coverage-2')).toBeVisible();
  await qa(page, 'staffing-filters-reset').click();

  await selectGravityOption(page, 'staffing-units-filter-status', 'Вакантные');
  await expect(qa(page, 'staff-unit-11')).toHaveCount(0);
  await expect(qa(page, 'staff-unit-12')).toBeVisible();
  await expect(qa(page, 'staffing-units-filters-count')).toContainText('1');
  await qa(page, 'staffing-units-filters-reset').click();
  await expect(qa(page, 'staffing-units-filters-count')).toContainText('0');
  await expect(qa(page, 'staffing-units-filters-reset')).toBeDisabled();
});

test('Штатное расписание: должность — валидация, 409, создание, архив и конфликт удаления', async ({
  page,
}) => {
  await login(page, 'admin', baseOptions());
  await page.goto('/#/staffing');

  await qa(page, 'staffing-secondary-add-position').click();
  const drawer = qa(page, 'staffing-position-drawer');
  await expect(drawer).toBeVisible();
  await expect(drawer.getByRole('heading', { name: 'Новая должность' })).toBeVisible();

  await qa(page, 'staffing-position-submit').click();
  await expect(drawer).toContainText('Введите название должности');
  await expect(drawer).toContainText('Введите код должности');
  await expect(drawer).toContainText('Укажите оклад в рублях');

  await qa(page, 'staffing-position-name').locator('input').fill('Аналитик данных');
  await qa(page, 'staffing-position-code').locator('input').fill('DEV-01');
  await qa(page, 'staffing-position-salary').locator('input').fill('120 000');
  await qa(page, 'staffing-position-submit').click();
  await expect(drawer).toContainText('Код уже используется другой должностью');

  await qa(page, 'staffing-position-code').locator('input').fill('AN-01');
  await qa(page, 'staffing-position-submit').click();
  await expect(page.getByText('Должность создана')).toBeVisible();
  await expect(qa(page, 'staff-position-card-5')).toContainText('Аналитик данных');

  // Редактирование должности с диапазоном окладов.
  await visibleQa(page, 'staff-position-edit-1').click();
  await expect(drawer.getByRole('heading', { name: 'Редактировать должность' })).toBeVisible();
  await expect(qa(page, 'staffing-position-salary-from').locator('input')).toHaveValue(/150/);
  await expect(qa(page, 'staffing-position-salary-to').locator('input')).toHaveValue(/200/);
  await qa(page, 'staffing-position-salary-to').locator('input').fill('210 000');
  await qa(page, 'staffing-position-submit').click();
  await expect(page.getByText('Должность сохранена')).toBeVisible();

  // Архив и восстановление.
  await visibleQa(page, 'staff-position-menu-2').click();
  await qa(page, 'staff-position-archive-2').click({ force: true });
  await expect(page.getByRole('dialog', { name: 'Архивировать должность?' })).toBeVisible();
  await qa(page, 'staffing-position-archive-dialog-confirm').click();
  await expect(page.getByText('Должность архивирована').last()).toBeVisible();
  await expect(qa(page, 'staff-position-status-2')).toContainText('В архиве');

  await visibleQa(page, 'staff-position-menu-2').click();
  await qa(page, 'staff-position-restore-2').click({ force: true });
  await expect(page.getByText('Должность восстановлена')).toBeVisible();
  await expect(qa(page, 'staff-position-status-2')).toContainText('Активна');

  // Удаление используемой должности: 409 usageCount и CTA архива.
  await visibleQa(page, 'staff-position-menu-1').click();
  await qa(page, 'staff-position-delete-1').click({ force: true });
  await expect(page.getByRole('dialog', { name: 'Удалить должность?' })).toBeVisible();
  await qa(page, 'staffing-position-delete-dialog-confirm').click();
  await expect(page.getByRole('dialog', { name: 'Должность используется' })).toBeVisible();
  await expect(page.getByRole('dialog')).toContainText('2 штатные единицы');
  await qa(page, 'staffing-position-usage-dialog-confirm').click();
  await expect(page.getByText('Должность архивирована').last()).toBeVisible();
  await expect(visibleQa(page, 'staff-position-status-1')).toContainText('В архиве');
});

test('Штатное расписание: единица — предзаполнение, 409, закрытие вакансии и освобождение', async ({
  page,
}) => {
  await login(page, 'admin', baseOptions());
  await page.goto('/#/staffing');

  await qa(page, 'staffing-primary-add-unit').click();
  const drawer = qa(page, 'staffing-unit-drawer');
  await expect(drawer.getByRole('heading', { name: 'Новая штатная единица' })).toBeVisible();

  await selectGravityOption(page, 'staffing-unit-position', 'Инженер-программист (DEV-01)', drawer);
  await expect(qa(page, 'staffing-unit-rate').locator('input')).toHaveValue('1,00');
  await expect(qa(page, 'staffing-unit-salary').locator('input')).toHaveValue(/150/);

  await qa(page, 'staffing-unit-employee').click();
  await page.getByRole('option', { name: /Кузнецов Дмитрий Игоревич/ }).click({ force: true });
  await qa(page, 'staffing-unit-submit').click();
  await expect(page.getByText('Штатная единица добавлена')).toBeVisible();
  await expect(qa(page, 'staff-unit-14')).toContainText('Кузнецов Дмитрий Игоревич');

  // Закрытие вакансии: 409 занятого сотрудника мапится в поле.
  await visibleQa(page, 'staff-unit-close-vacancy-12').click();
  await expect(drawer.getByRole('heading', { name: 'Закрыть вакансию' })).toBeVisible();
  await qa(page, 'staffing-unit-employee').click();
  await page.getByRole('option', { name: /Смирнова Анна Сергеевна/ }).click({ force: true });
  await qa(page, 'staffing-unit-submit').click();
  await expect(qa(page, 'staffing-unit-employee-error')).toContainText(
    'У сотрудника уже есть активная штатная единица',
  );

  await qa(page, 'staffing-unit-employee').click();
  await page.getByRole('option', { name: /Волкова Мария Павловна/ }).click({ force: true });
  await expect(qa(page, 'staffing-unit-payroll-salary')).toContainText(/80.000,00/);
  await expect(qa(page, 'staffing-unit-salary-mismatch')).toContainText(/90.000,00/);
  await expect(qa(page, 'staffing-unit-sync-salary')).toBeVisible();
  await qa(page, 'staffing-unit-submit').click();
  await expect(page.getByText('Штатная единица обновлена')).toBeVisible();
  await expect(qa(page, 'staff-unit-12')).toContainText('Волкова Мария Павловна');

  // Освобождение занятой единицы с датой по умолчанию (сегодня).
  await visibleQa(page, 'staff-unit-release-11').click();
  await expect(page.getByRole('dialog', { name: 'Освободить штатную единицу?' })).toBeVisible();
  const releaseInput = page
    .locator('[data-qa="staffing-unit-release-dialog"] input')
    .first();
  const releaseValue = (await releaseInput.inputValue()).replace(/[\u2066-\u2069\u200e\u200f]/g, '');
  expect(releaseValue).toBe(dateInputValue(new Date()));
  await qa(page, 'staffing-unit-release-dialog-confirm').click();
  await expect(page.getByText('Штатная единица освобождена')).toBeVisible();

  // Удаление занятой единицы недоступно с объяснением.
  const occupiedDelete = visibleQa(page, 'staff-unit-delete-11');
  await expect(occupiedDelete).toBeDisabled();
  await expect(occupiedDelete.locator('xpath=..')).toHaveAttribute(
    'title',
    'Нельзя удалить занятую единицу — сначала освободите сотрудника',
  );

  // Удаление вакантной единицы — через подтверждение.
  await visibleQa(page, 'staff-unit-delete-13').click();
  await expect(page.getByRole('dialog', { name: 'Удалить штатную единицу?' })).toBeVisible();
  await qa(page, 'staffing-unit-delete-dialog-confirm').click();
  await expect(page.getByText('Штатная единица удалена')).toBeVisible();
  await expect(qa(page, 'staff-unit-13')).toHaveCount(0);
});

test('Штатное расписание: Escape закрывает Drawer и возвращает фокус на кнопку', async ({
  page,
}) => {
  await login(page, 'admin', baseOptions());
  await page.goto('/#/staffing');

  const trigger = qa(page, 'staffing-secondary-add-position');
  await trigger.click();
  const drawer = qa(page, 'staffing-position-drawer');
  await expect(drawer).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(drawer).toBeHidden();
  await expect(trigger).toBeFocused();
});

test('Штатное расписание: бухгалтер видит страницу только для чтения', async ({ page }) => {
  await login(page, 'accountant', baseOptions());
  await page.goto('/#/staffing');

  await expect(page.getByRole('heading', { name: 'Штатное расписание' })).toBeVisible();
  await expect(qa(page, 'staffing-coverage-table')).toBeVisible();
  await expect(qa(page, 'staffing-positions-table')).toBeVisible();
  await expect(qa(page, 'staffing-units-table')).toBeVisible();

  await expect(qa(page, 'staffing-primary-add-unit')).toHaveCount(0);
  await expect(qa(page, 'staffing-secondary-add-position')).toHaveCount(0);
  await expect(qa(page, 'staffing-position-add')).toHaveCount(0);
  await expect(qa(page, 'staffing-unit-add')).toHaveCount(0);
  await expect(visibleQa(page, 'staff-position-edit-1')).toHaveCount(0);
  await expect(visibleQa(page, 'staff-unit-release-11')).toHaveCount(0);
  await expect(qa(page, 'staff-unit-delete-12')).toHaveCount(0);
});

test('Штатное расписание: пагинация единиц, perPage в URL и сброс страницы фильтром', async ({
  page,
}) => {
  const units = Array.from({ length: 25 }, (_, index) => ({
    id: 100 + index,
    positionId: 2,
    employeeId: null,
    rate: '1.00',
    salaryKopecks: 8000000,
    startDate: '2024-01-01',
  }));
  await login(page, 'admin', { ...baseOptions(), staffUnits: units });
  await page.goto('/#/staffing?page=2&perPage=20');

  await expect(qa(page, 'staffing-units-count')).toContainText('25');
  await expect(qa(page, 'staffing-units-card')).toContainText('Найдено: 25');
  await expect(qa(page, 'staff-unit-120')).toBeVisible();
  await expect(qa(page, 'staff-unit-100')).toHaveCount(0);

  await selectGravityOption(page, 'staffing-units-filter-status', 'Занятые');
  await expect.poll(() => new URL(page.url()).hash).not.toContain('page=2');
  await expect(qa(page, 'staffing-units-empty-filtered')).toBeVisible();
  await qa(page, 'staffing-units-reset').click();
  await expect(qa(page, 'staffing-units-count')).toContainText('25');
});

test('Штатное расписание: мобильные карточки без горизонтальной прокрутки', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await login(page, 'admin', baseOptions());
  await page.goto('/#/staffing');

  await expect(qa(page, 'staffing-coverage-cards')).toBeVisible();
  await expect(qa(page, 'staffing-positions-cards')).toBeVisible();
  await expect(qa(page, 'staffing-units-cards')).toBeVisible();
  await expect(qa(page, 'staffing-coverage-table')).toBeHidden();
  await expect(qa(page, 'staffing-positions-table')).toBeHidden();
  await expect(qa(page, 'staffing-units-table')).toBeHidden();

  const hasHorizontalOverflow = await page.evaluate(
    () => document.documentElement.scrollWidth > window.innerWidth + 1,
  );
  expect(hasHorizontalOverflow).toBe(false);

  await qa(page, 'staffing-secondary-add-position').click();
  await expect(qa(page, 'staffing-position-drawer')).toBeVisible();
  const drawerOverflow = await page.evaluate(
    () => document.documentElement.scrollWidth > window.innerWidth + 1,
  );
  expect(drawerOverflow).toBe(false);
  await page.keyboard.press('Escape');
  await expect(qa(page, 'staffing-position-drawer')).toBeHidden();
});
