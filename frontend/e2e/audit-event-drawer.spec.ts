/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test, type Page } from '@playwright/test';
import { login, qa } from './support/ui';

const LONG_VALUE =
  'Очень длинное описание изменения, которое обрезается в таблице и раскрывается по кнопке Показать полностью.';

function richChanges(): Record<string, unknown> {
  return {
    status: { old: 'open', new: 'won' },
    title: { old: 'Старый заголовок', new: 'Новый заголовок' },
    description: { old: 'Короткое', new: LONG_VALUE },
    averageDailyMoscowContributions: { old: '0', new: '372896' },
    grossAmount: { old: '100000', new: '120000' },
    netAmount: { old: '87000', new: '104400' },
    startDate: { old: '2026-01-01', new: '2026-02-01' },
    endDate: { old: '2026-01-31', new: '2026-02-28' },
    conditions: {
      old: { field: 'amount', op: 'gt' },
      new: { field: 'amount', op: 'lt' },
    },
  };
}

async function assertNoPageOverflow(page: Page): Promise<void> {
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
  );
  expect(overflow).toBeLessThanOrEqual(1);
}

test('audit event drawer: metadata, changes, copy, footer and no clipping at desktop', async ({
  page,
  context,
}) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write']);
  await page.setViewportSize({ width: 1440, height: 900 });
  await login(page, 'admin', {
    auditEntries: [
      {
        id: 501,
        entityType: 'employee',
        entityId: '8',
        action: 'update',
        userName: 'Абрамов Алексей Викторович',
        userEmail: 'admin@finik.local',
        createdAt: '2026-12-30T10:00:00+00:00',
        changes: richChanges(),
      },
    ],
  });
  await page.goto('/#/audit');

  const openButton = qa(page, 'audit-details-501');
  await expect(openButton).toBeVisible();
  await openButton.click();

  const drawer = qa(page, 'audit-detail-drawer');
  await expect(drawer).toBeVisible();
  await expect(drawer).toContainText('Событие аудита');
  await expect(drawer).toContainText('Запись #501');
  await expect(qa(page, 'audit-detail-action-badge')).toContainText('Изменение');

  const meta = qa(page, 'audit-details-meta');
  await expect(meta).toContainText('Основное');
  await expect(meta).toContainText('Сотрудник');
  await expect(meta).toContainText('ID сущности');
  await expect(meta).toContainText('Пользователь');
  await expect(meta).toContainText('Абрамов Алексей Викторович');
  await expect(meta).toContainText('admin@finik.local');
  await expect(meta).not.toContainText('Запись #501');
  await expect(qa(page, 'audit-entity-link')).toHaveAttribute('href', '#/employees/8');

  // Геометрия панели: ширина 480–560, шапка/закрытие не перекрываются, футер виден.
  const geometry = await page.evaluate(() => {
    const rect = (el: Element | null | undefined) => {
      if (!el) return null;
      const r = el.getBoundingClientRect();
      return { left: r.left, right: r.right, top: r.top, bottom: r.bottom, width: r.width, height: r.height };
    };
    const drawer = document.querySelector('[data-qa="audit-detail-drawer"]');
    const title = document.querySelector('#audit-detail-title');
    const close = document.querySelector('[data-qa="audit-detail-close"]');
    const header = drawer?.querySelector('header');
    const footer = drawer?.querySelector('footer');
    const body = document.querySelector('[data-qa="audit-details-body"]');
    return {
      drawer: rect(drawer),
      title: rect(title),
      close: rect(close),
      header: rect(header),
      footer: rect(footer),
      bodyOverflowY: body ? getComputedStyle(body).overflowY : null,
      docOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
    };
  });
  expect(geometry.drawer).not.toBeNull();
  expect(geometry.close).not.toBeNull();
  if (geometry.drawer && geometry.close && geometry.title && geometry.header && geometry.footer) {
    expect(geometry.drawer.width).toBeGreaterThanOrEqual(480);
    expect(geometry.drawer.width).toBeLessThanOrEqual(560);
    expect(geometry.drawer.right).toBeCloseTo(1440, 0);
    expect(geometry.close.width).toBeGreaterThanOrEqual(36);
    expect(geometry.close.height).toBeGreaterThanOrEqual(36);
    expect(geometry.close.right).toBeLessThanOrEqual(geometry.drawer.right);
    expect(geometry.title.right).toBeLessThanOrEqual(geometry.close.left);
    expect(geometry.header.top).toBeGreaterThanOrEqual(geometry.drawer.top);
    expect(geometry.footer.bottom).toBeLessThanOrEqual(geometry.drawer.bottom + 1);
    expect(geometry.footer.top).toBeGreaterThan(geometry.header.top);
  }
  expect(geometry.bodyOverflowY).toBe('auto');
  expect(geometry.docOverflow).toBeLessThanOrEqual(1);

  // Изменения: счётчик, таблица, «Показать все», длинные значения, JSON.
  await expect(qa(page, 'audit-changes-count')).toHaveText('9');
  await expect(page.getByRole('table', { name: 'Изменённые поля' })).toBeVisible();
  await expect(page.locator('[data-qa^="audit-change-"]')).toHaveCount(8);
  await qa(page, 'audit-changes-show-all').click();
  await expect(page.locator('[data-qa^="audit-change-"]')).toHaveCount(9);
  await page.getByRole('button', { name: 'Показать полностью' }).first().click();
  await expect(page.getByRole('button', { name: 'Свернуть' }).first()).toBeVisible();
  await expect(page.getByText('JSON изменений')).toBeVisible();
  await expect(qa(page, 'audit-changes-json')).toContainText('"op": "lt"');

  // Копирование с тостом.
  await qa(page, 'audit-copy-id').click();
  await expect(page.getByText('ID события скопирован').first()).toBeVisible();
  await qa(page, 'audit-entity-open').click();
  await expect(page).toHaveURL(/#\/employees\/8/);
});

test('audit event drawer: mobile full-screen layout and Escape closes with no overflow', async ({
  page,
}) => {
  await page.setViewportSize({ width: 375, height: 900 });
  await login(page, 'admin', {
    auditEntries: [
      {
        id: 502,
        entityType: 'deal',
        entityId: '42',
        action: 'update',
        userName: 'Очень длинное имя пользователя для проверки переноса и обрезки',
        userEmail: 'very.long.email.address@example.test',
        createdAt: '2026-12-30T11:00:00+00:00',
        changes: richChanges(),
      },
    ],
  });
  await page.goto('/#/audit');
  await qa(page, 'audit-details-502').click();

  const drawer = qa(page, 'audit-detail-drawer');
  await expect(drawer).toBeVisible();
  await assertNoPageOverflow(page);

  const geometry = await page.evaluate(() => {
    const drawer = document.querySelector('[data-qa="audit-detail-drawer"]');
    const close = document.querySelector('[data-qa="audit-detail-close"]');
    const footer = drawer?.querySelector('footer');
    const r = (el: Element | null | undefined) => {
      if (!el) return null;
      const b = el.getBoundingClientRect();
      return { left: b.left, right: b.right, top: b.top, bottom: b.bottom, width: b.width, height: b.height };
    };
    const d = r(drawer);
    return {
      drawer: d,
      close: r(close),
      footer: r(footer),
      docOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      footerOverflow: footer ? footer.scrollWidth - footer.clientWidth : 0,
    };
  });
  expect(geometry.drawer).not.toBeNull();
  if (geometry.drawer && geometry.close && geometry.footer) {
    expect(geometry.drawer.width).toBeGreaterThanOrEqual(374);
    expect(geometry.drawer.left).toBeLessThanOrEqual(1);
    expect(geometry.drawer.right).toBeGreaterThanOrEqual(374);
    expect(geometry.close.right).toBeLessThanOrEqual(geometry.drawer.right + 1);
    expect(geometry.footer.bottom).toBeLessThanOrEqual(900 + 1);
    expect(geometry.footer.width).toBeLessThanOrEqual(375 + 1);
  }
  expect(geometry.docOverflow).toBeLessThanOrEqual(1);
  expect(geometry.footerOverflow).toBeLessThanOrEqual(1);

  await page.keyboard.press('Escape');
  await expect(drawer).toBeHidden();
});

for (const width of [1280, 1024, 768]) {
  test(`audit event drawer fits viewport without overflow at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await login(page, 'admin', {
      auditEntries: [
        {
          id: 503,
          entityType: 'employee',
          entityId: '8',
          action: 'update',
          changes: richChanges(),
          createdAt: '2026-12-30T12:00:00+00:00',
        },
      ],
    });
    await page.goto('/#/audit');
    await qa(page, 'audit-details-503').click();
    await expect(qa(page, 'audit-detail-drawer')).toBeVisible();
    await assertNoPageOverflow(page);

    const widthInfo = await page.evaluate(() => {
      const drawer = document.querySelector('[data-qa="audit-detail-drawer"]');
      if (!drawer) return null;
      const r = drawer.getBoundingClientRect();
      return { width: r.width, left: r.left, right: r.right };
    });
    expect(widthInfo).not.toBeNull();
    if (widthInfo) {
      expect(widthInfo.width).toBeGreaterThanOrEqual(width >= 1024 ? 480 : Math.floor(width * 0.7));
      expect(widthInfo.width).toBeLessThanOrEqual(width + 1);
      expect(widthInfo.right).toBeCloseTo(width, 0);
    }
  });
}

test('audit event drawer shows error retry and disabled entity action tooltip', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  const options = {
    auditDetailError: true,
    auditEntries: [
      {
        id: 504,
        entityType: 'production_calendar',
        entityId: '2027',
        action: 'sync' as const,
        changes: { year: 2027 },
        createdAt: '2026-12-30T13:00:00+00:00',
      },
    ],
  };
  await login(page, 'admin', options);
  await page.goto('/#/audit');
  await qa(page, 'audit-details-504').click();

  const drawer = qa(page, 'audit-detail-drawer');
  await expect(drawer).toBeVisible();
  await expect(drawer).toContainText('Не удалось загрузить полную запись');
  await expect(drawer).toContainText('Показаны данные из журнала');
  await expect(qa(page, 'audit-entity-open')).toBeDisabled();
  await expect(qa(page, 'audit-entity-open').locator('xpath=..')).toHaveAttribute(
    'aria-label',
    'Карточка для этого типа сущности недоступна',
  );

  // Данные строки остаются видны, а повтор загружает полную запись.
  await expect(drawer).toContainText('Производственный календарь');
  options.auditDetailError = false;
  await qa(page, 'audit-detail-retry').click();
  await expect(drawer).not.toContainText('Не удалось загрузить полную запись');

  // Закрытие кнопкой в футере.
  await drawer.getByRole('button', { name: 'Закрыть', exact: true }).click();
  await expect(drawer).toBeHidden();
});
