/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test, type Page } from '@playwright/test';
import { login, qa } from './support/ui';

const GROUPS: Array<{ id: string; label: string; count: number }> = [
  { id: 'general', label: 'Общее', count: 4 },
  { id: 'integrations', label: 'Интеграции', count: 9 },
  { id: 'workflows', label: 'Рабочие процессы', count: 2 },
  { id: 'documents', label: 'Документы', count: 2 },
  { id: 'security', label: 'Безопасность', count: 1 },
];

const VIEWPORTS = [1440, 1280, 1024, 768, 375];

async function hashParam(page: Page, key: string): Promise<string | null> {
  return page.evaluate((name) => {
    const queryIndex = window.location.hash.indexOf('?');
    if (queryIndex === -1) return null;
    return new URLSearchParams(window.location.hash.slice(queryIndex + 1)).get(name);
  }, key);
}

async function storedTab(page: Page): Promise<string | null> {
  return page.evaluate(() => window.localStorage.getItem('finik.settings.tab'));
}

async function assertNoPageOverflow(page: Page): Promise<void> {
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
  );
  expect(overflow).toBeLessThanOrEqual(1);
}

test('desktop settings navigation: 5 groups / 18 tabs, active tab, URL and localStorage, legacy alias', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin');
  await page.goto('/#/settings');

  await expect(qa(page, 'settings-nav')).toBeVisible();
  await expect(qa(page, 'settings-mobile-nav')).toHaveCount(0);
  await expect(qa(page, 'settings-tabs')).toBeVisible();
  await expect(qa(page, 'settings-content')).toBeVisible();

  for (const group of GROUPS) {
    await expect(qa(page, `settings-group-${group.id}`)).toBeVisible();
    await expect(qa(page, `settings-group-${group.id}`)).toContainText(group.label);
    await expect(qa(page, `settings-group-count-${group.id}`)).toHaveText(String(group.count));
  }
  await expect(page.locator('[data-qa^="settings-tab-"]')).toHaveCount(18);

  await expect(qa(page, 'settings-tab-system')).toHaveAttribute('aria-current', 'page');
  await expect(qa(page, 'settings-tab-system')).toContainText('Системные');
  await expect.poll(() => hashParam(page, 'tab')).toBe('system');
  expect(await storedTab(page)).toBe('system');

  await qa(page, 'settings-tab-crm').click();
  await expect(qa(page, 'crm-settings-tabs')).toBeVisible();
  await expect(qa(page, 'settings-tab-crm')).toHaveAttribute('aria-current', 'page');
  await expect(qa(page, 'settings-tab-system')).not.toHaveAttribute('aria-current', 'page');
  await expect.poll(() => hashParam(page, 'tab')).toBe('crm');
  expect(await storedTab(page)).toBe('crm');

  // Перезагрузка сохраняет активную вкладку из hash.
  await page.reload();
  await expect(qa(page, 'settings-tab-crm')).toHaveAttribute('aria-current', 'page');
  await expect(qa(page, 'crm-settings-tabs')).toBeVisible();

  // Без ?tab= активная вкладка восстанавливается из localStorage и возвращается в URL.
  await page.goto('/#/settings');
  await page.reload();
  await expect(qa(page, 'settings-tab-crm')).toHaveAttribute('aria-current', 'page');
  await expect(qa(page, 'crm-settings-tabs')).toBeVisible();
  await expect.poll(() => hashParam(page, 'tab')).toBe('crm');
  expect(await storedTab(page)).toBe('crm');

  // Клавиатурная активация вкладки.
  await qa(page, 'settings-tab-system').focus();
  await page.keyboard.press('Enter');
  await expect(qa(page, 'settings-tab-system')).toHaveAttribute('aria-current', 'page');
  await expect.poll(() => hashParam(page, 'tab')).toBe('system');
  expect(await storedTab(page)).toBe('system');

  // Legacy-алиас document-templates открывает вкладку templates и нормализует URL.
  await page.goto('/#/settings?tab=document-templates');
  await expect(qa(page, 'settings-tab-templates')).toHaveAttribute('aria-current', 'page');
  await expect(qa(page, 'document-templates-tab')).toBeVisible();
  await expect.poll(() => hashParam(page, 'tab')).toBe('templates');
  expect(await storedTab(page)).toBe('templates');
});

test('desktop settings search: tab, group, metadata, keywords; Enter, Escape and clear', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin');
  await page.goto('/#/settings');

  const search = qa(page, 'settings-search').locator('input');
  await expect(search).toBeVisible();

  // Поиск по вкладке / ключевому слову.
  await search.fill('wazzup');
  await expect(qa(page, 'settings-search-results')).toBeVisible();
  await expect(qa(page, 'settings-search-item-wazzup')).toBeVisible();
  await expect(qa(page, 'settings-search-group-integrations')).toBeVisible();
  await expect(qa(page, 'settings-search-item-crm')).toHaveCount(0);

  // Поиск по названию группы возвращает все её вкладки.
  await search.fill('Интеграции');
  await expect(qa(page, 'settings-search-item-crm')).toBeVisible();
  await expect(qa(page, 'settings-search-item-wazzup')).toBeVisible();
  await expect(qa(page, 'settings-search-item-system')).toHaveCount(0);

  // Поиск по метаданным настройки (label из settings-metadata).
  await search.fill('Автопровал');
  await expect(qa(page, 'settings-search-item-crm')).toBeVisible();
  await expect(qa(page, 'settings-search-item-system')).toHaveCount(0);

  await search.fill('ставка ндс');
  await expect(qa(page, 'settings-search-item-system')).toBeVisible();
  await expect(qa(page, 'settings-search-item-crm')).toHaveCount(0);

  // Поиск по дополнительным ключевым словам.
  await search.fill('whatsapp');
  await expect(qa(page, 'settings-search-item-wazzup')).toBeVisible();
  await expect(qa(page, 'settings-search-item-system')).toHaveCount(0);

  // Escape очищает поиск и возвращает обычную группировку.
  await search.fill('crm');
  await expect(qa(page, 'settings-search-item-crm')).toBeVisible();
  await search.press('Escape');
  await expect(search).toHaveValue('');
  await expect(qa(page, 'settings-search-results')).toHaveCount(0);
  await expect(qa(page, 'settings-group-general')).toBeVisible();

  // Enter выбирает первый результат, очищает поиск и обновляет URL/storage.
  await search.fill('wazzup');
  await expect(qa(page, 'settings-search-item-wazzup')).toBeVisible();
  await search.press('Enter');
  await expect(qa(page, 'settings-tab-wazzup')).toHaveAttribute('aria-current', 'page');
  await expect(qa(page, 'wazzup-settings')).toBeVisible();
  await expect(search).toHaveValue('');
  await expect(qa(page, 'settings-search-results')).toHaveCount(0);
  await expect.poll(() => hashParam(page, 'tab')).toBe('wazzup');
  expect(await storedTab(page)).toBe('wazzup');

  // Подсветка совпадения в результатах поиска.
  await search.fill('crm');
  await expect(qa(page, 'settings-search-item-crm').locator('mark')).toHaveText('CRM');

  // Пустой результат и кнопка «Сбросить поиск».
  await search.fill('zzzz-not-found');
  await expect(qa(page, 'settings-search-empty')).toBeVisible();
  await expect(qa(page, 'settings-search-item-system')).toHaveCount(0);
  await expect(qa(page, 'settings-search-reset')).toHaveText('Сбросить поиск');
  await qa(page, 'settings-search-reset').click();
  await expect(search).toHaveValue('');
  await expect(qa(page, 'settings-group-general')).toBeVisible();

  // Клик по результату поиска выбирает вкладку и сбрасывает запрос.
  await search.fill('безопасность');
  await expect(qa(page, 'settings-search-item-security')).toBeVisible();
  await qa(page, 'settings-search-item-security').click();
  await expect(qa(page, 'settings-tab-security')).toHaveAttribute('aria-current', 'page');
  await expect(search).toHaveValue('');
  await expect.poll(() => hashParam(page, 'tab')).toBe('security');
});

for (const width of VIEWPORTS) {
  test(`settings navigation responsive ${width}px: collapsed sidebar / drawer and no horizontal overflow`, async ({
    page,
  }) => {
    await page.setViewportSize({ width, height: 900 });
    await login(page, 'admin');
    await page.goto('/#/settings?tab=system');
    await expect(qa(page, 'settings-content')).toBeVisible();
    await assertNoPageOverflow(page);

    if (width >= 1024) {
      await expect(qa(page, 'settings-nav')).toBeVisible();
      await expect(qa(page, 'settings-mobile-nav')).toHaveCount(0);
      await expect(page.locator('[data-qa^="settings-tab-"]')).toHaveCount(18);
      for (const group of GROUPS) {
        await expect(qa(page, `settings-group-${group.id}`)).toBeVisible();
      }
      return;
    }

    if (width >= 768) {
      // Tablet: боковая панель свёрнута по умолчанию, группы открываются popover-ом.
      await expect(qa(page, 'settings-nav')).toBeVisible();
      await expect(qa(page, 'settings-mobile-nav')).toHaveCount(0);
      await expect(qa(page, 'settings-nav-collapse')).toHaveAttribute('aria-expanded', 'false');
      await expect(page.locator('[data-qa^="settings-group-icon-"]')).toHaveCount(5);
      await expect(qa(page, 'settings-group-icon-general')).toHaveAttribute('data-active', 'true');

      await qa(page, 'settings-group-icon-integrations').click();
      await expect(qa(page, 'settings-collapsed-group-integrations')).toBeVisible();
      await expect(
        qa(page, 'settings-collapsed-group-integrations').locator('[data-qa^="settings-tab-"]'),
      ).toHaveCount(9);
      await qa(page, 'settings-tab-wazzup').click();
      await expect(qa(page, 'wazzup-settings')).toBeVisible();
      await expect(qa(page, 'settings-group-icon-integrations')).toHaveAttribute('data-active', 'true');
      await expect.poll(() => hashParam(page, 'tab')).toBe('wazzup');
      await assertNoPageOverflow(page);

      // Разворачивание панели и сохранение состояния.
      await qa(page, 'settings-nav-collapse').click();
      await expect(qa(page, 'settings-nav-collapse')).toHaveAttribute('aria-expanded', 'true');
      expect(
        await page.evaluate(() => window.localStorage.getItem('finik.settings.nav.collapsed')),
      ).toBe('0');
      await expect(qa(page, 'settings-tab-wazzup')).toHaveAttribute('aria-current', 'page');
      return;
    }

    // Mobile: offcanvas-drawer.
    await expect(qa(page, 'settings-mobile-open')).toBeVisible();
    await expect(qa(page, 'settings-mobile-nav')).toHaveCount(0);
    await qa(page, 'settings-mobile-open').click();
    await expect(qa(page, 'settings-mobile-overlay')).toBeVisible();
    await expect(qa(page, 'settings-mobile-nav')).toBeVisible();
    await expect(qa(page, 'settings-mobile-groups')).toBeVisible();
    await expect(page.locator('[data-qa^="settings-mobile-group-"]')).toHaveCount(5);
    await expect(qa(page, 'settings-mobile-group-general')).toHaveAttribute('aria-pressed', 'true');
    await expect(qa(page, 'settings-tabs')).toHaveAttribute('role', 'tablist');
    await expect(page.locator('[data-qa^="settings-tab-"]')).toHaveCount(4);
    await expect(qa(page, 'settings-tab-wazzup')).toHaveCount(0);

    await qa(page, 'settings-mobile-group-integrations').click();
    await expect(qa(page, 'settings-mobile-group-integrations')).toHaveAttribute(
      'aria-pressed',
      'true',
    );
    await expect(page.locator('[data-qa^="settings-tab-"]')).toHaveCount(9);
    await expect(qa(page, 'settings-tab-wazzup')).toBeVisible();

    const tabBounds = await page.locator('[data-qa^="settings-tab-"]').evaluateAll((elements) =>
      elements.map((element) => {
        const rect = element.getBoundingClientRect();
        return { left: rect.left, right: rect.right, width: rect.width };
      }),
    );
    for (const bound of tabBounds) {
      expect(bound.width).toBeGreaterThan(0);
      expect(bound.left).toBeGreaterThanOrEqual(-1);
      expect(bound.right).toBeLessThanOrEqual(width + 1);
    }

    const groupsMetrics = await qa(page, 'settings-mobile-groups').evaluate((element) => ({
      overflowX: getComputedStyle(element).overflowX,
      scrollWidth: element.scrollWidth,
      clientWidth: element.clientWidth,
    }));
    expect(groupsMetrics.overflowX).toBe('auto');
    expect(groupsMetrics.scrollWidth).toBeGreaterThan(groupsMetrics.clientWidth);

    await qa(page, 'settings-tab-wazzup').click();
    await expect(qa(page, 'wazzup-settings')).toBeVisible();
    await expect(qa(page, 'settings-mobile-overlay')).toHaveCount(0);
    await expect.poll(() => hashParam(page, 'tab')).toBe('wazzup');
    await assertNoPageOverflow(page);
  });
}

test('mobile settings search shows grouped results and selects a tab', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 900 });
  await login(page, 'admin');
  await page.goto('/#/settings?tab=system');
  await qa(page, 'settings-mobile-open').click();
  await expect(qa(page, 'settings-mobile-nav')).toBeVisible();

  const search = qa(page, 'settings-search').locator('input');
  await search.fill('crm');
  await expect(qa(page, 'settings-mobile-search')).toBeVisible();
  await expect(qa(page, 'settings-mobile-groups')).toHaveCount(0);
  await expect(qa(page, 'settings-search-group-integrations')).toBeVisible();
  await expect(qa(page, 'settings-search-item-crm')).toBeVisible();
  await assertNoPageOverflow(page);

  await qa(page, 'settings-search-item-crm').click();
  await expect(qa(page, 'settings-mobile-overlay')).toHaveCount(0);
  await expect(qa(page, 'crm-settings-tabs')).toBeVisible();
  await expect.poll(() => hashParam(page, 'tab')).toBe('crm');
  await assertNoPageOverflow(page);

  // Повторное открытие drawer: поиск сбросился после выбора раздела.
  await qa(page, 'settings-mobile-open').click();
  await expect(qa(page, 'settings-search').locator('input')).toHaveValue('');
  await page.keyboard.press('Escape');
  await expect(qa(page, 'settings-mobile-overlay')).toHaveCount(0);
});

for (const role of ['manager', 'accountant'] as const) {
  test(`settings RBAC: ${role} sees only the read-only tasks tab and no forbidden content`, async ({
    page,
  }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await login(page, role);
    await page.goto('/#/settings');

    await expect(page.locator('[data-qa="forbidden-page"]')).toHaveCount(0);
    await expect(qa(page, 'settings-content')).toBeVisible();
    await expect(page.locator('[data-qa^="settings-tab-"]')).toHaveCount(1);
    await expect(qa(page, 'settings-tab-tasks')).toHaveAttribute('aria-current', 'page');
    await expect(qa(page, 'settings-group-workflows')).toBeVisible();
    for (const hiddenGroup of ['general', 'integrations', 'documents', 'security']) {
      await expect(qa(page, `settings-group-${hiddenGroup}`)).toHaveCount(0);
    }
    for (const hiddenTab of ['system', 'wazzup', 'crm', 'templates', 'numbering', 'security']) {
      await expect(qa(page, `settings-tab-${hiddenTab}`)).toHaveCount(0);
    }
    await expect(qa(page, 'task-types-table')).toBeVisible();
    await expect(qa(page, 'task-type-create')).toHaveCount(0);
    await expect(qa(page, 'wazzup-settings')).toHaveCount(0);
    await expect(qa(page, 'document-templates-tab')).toHaveCount(0);
    await expect(qa(page, 'settings-table')).toHaveCount(0);

    await expect.poll(() => hashParam(page, 'tab')).toBe('tasks');
    expect(await storedTab(page)).toBe('tasks');

    const search = qa(page, 'settings-search').locator('input');
    await search.fill('wazzup');
    await expect(qa(page, 'settings-search-empty')).toBeVisible();
    await expect(qa(page, 'settings-search-results')).toHaveCount(0);
    await expect(qa(page, 'settings-search-item-wazzup')).toHaveCount(0);
  });
}

test('settings RBAC: disabled modules hide tabs and exclude them from search', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin', {
    modules: {
      wazzup: false,
      crm: false,
      bank: false,
      bot: false,
      'document-template': false,
      absence: false,
      task: false,
    },
  });
  await page.goto('/#/settings');
  await expect(qa(page, 'settings-content')).toBeVisible();
  for (const hiddenTab of ['wazzup', 'crm', 'bank', 'bots', 'templates', 'absences', 'tasks']) {
    await expect(qa(page, `settings-tab-${hiddenTab}`)).toHaveCount(0);
  }
  await expect(qa(page, 'settings-tab-system')).toBeVisible();
  await expect(qa(page, 'settings-tab-numbering')).toBeVisible();

  const search = qa(page, 'settings-search').locator('input');
  await search.fill('wazzup');
  await expect(qa(page, 'settings-search-empty')).toBeVisible();
  await expect(qa(page, 'settings-search-results')).toHaveCount(0);
});

test('dirty guard confirms leaving Wazzup settings with an unsaved API key', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin');
  await page.goto('/#/settings?tab=wazzup');
  await expect(qa(page, 'wazzup-settings')).toBeVisible();

  const keyInput = qa(page, 'wazzup-api-key').locator('input');
  await keyInput.fill('unsaved-key');
  await expect(qa(page, 'wazzup-unsaved-indicator')).toBeVisible();

  await qa(page, 'settings-tab-system').click();
  const confirm = qa(page, 'wazzup-unsaved-confirm');
  await expect(confirm).toBeVisible();
  await expect(confirm).toContainText('Выйти из настроек Wazzup?');
  await confirm.getByRole('button', { name: 'Остаться' }).click();
  await expect(confirm).toHaveCount(0);
  await expect(qa(page, 'settings-tab-wazzup')).toHaveAttribute('aria-current', 'page');
  await expect(keyInput).toHaveValue('unsaved-key');
  await expect.poll(() => hashParam(page, 'tab')).toBe('wazzup');

  await qa(page, 'settings-tab-system').click();
  await expect(confirm).toBeVisible();
  await confirm.getByRole('button', { name: 'Выйти без сохранения' }).click();
  await expect(confirm).toHaveCount(0);
  await expect(qa(page, 'settings-tab-system')).toHaveAttribute('aria-current', 'page');
  await expect(qa(page, 'wazzup-settings')).toHaveCount(0);
  await expect.poll(() => hashParam(page, 'tab')).toBe('system');
  expect(await storedTab(page)).toBe('system');
});

test('dirty guard confirms leaving document numbering with unsaved draft', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin');
  await page.goto('/#/settings?tab=numbering');
  await expect(qa(page, 'document-numbering-tab')).toBeVisible();

  await qa(page, 'numbering-edit-invoice').click();
  await expect(qa(page, 'numbering-drawer')).toBeVisible();
  await qa(page, 'numbering-prefix').locator('input').fill('СЧ');
  await expect(qa(page, 'numbering-preview')).toContainText('СЧ');

  // Drawer — модальный top-layer; клик по вкладке эмулируем программно,
  // чтобы проверить именно guard страницы настроек.
  const clickTab = async (tab: string) => {
    await page
      .locator(`[data-qa="settings-tab-${tab}"]`)
      .evaluate((element) => (element as HTMLElement).click());
  };

  await clickTab('system');
  const confirm = qa(page, 'numbering-unsaved-confirm');
  await expect(confirm).toBeVisible();
  await expect(confirm).toContainText('Выйти из раздела настроек?');
  await expect(confirm).toContainText('Изменения настроек нумерации не сохранены');
  await confirm.getByRole('button', { name: 'Остаться' }).click();
  await expect(confirm).toHaveCount(0);
  await expect(qa(page, 'document-numbering-tab')).toBeVisible();
  await expect(qa(page, 'numbering-drawer')).toBeVisible();
  await expect(qa(page, 'settings-tab-numbering')).toHaveAttribute('aria-current', 'page');
  await expect.poll(() => hashParam(page, 'tab')).toBe('numbering');

  await clickTab('system');
  await expect(confirm).toBeVisible();
  await confirm.getByRole('button', { name: 'Выйти без сохранения' }).click();
  await expect(confirm).toHaveCount(0);
  await expect(qa(page, 'settings-tab-system')).toHaveAttribute('aria-current', 'page');
  await expect(qa(page, 'document-numbering-tab')).toHaveCount(0);
  await expect(qa(page, 'numbering-drawer')).toHaveCount(0);
  await expect.poll(() => hashParam(page, 'tab')).toBe('system');
  expect(await storedTab(page)).toBe('system');
});

test('desktop settings navigation persists collapse and group accordions, supports keyboard', async ({
  page,
}) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin');
  await page.goto('/#/settings?tab=wazzup');

  // Прямая ссылка раскрывает группу активной вкладки и прокручивает к ней.
  await expect(qa(page, 'settings-tab-wazzup')).toHaveAttribute('aria-current', 'page');
  await expect(qa(page, 'settings-group-integrations')).toBeVisible();

  // Аккордеон группы: сворачиваем неактивную группу, проверяем память после reload.
  await qa(page, 'settings-group-toggle-general').click();
  await expect(qa(page, 'settings-tab-system')).toHaveCount(0);
  await page.reload();
  await expect(qa(page, 'settings-tab-system')).toHaveCount(0);
  await expect(qa(page, 'settings-tab-wazzup')).toHaveAttribute('aria-current', 'page');
  await qa(page, 'settings-group-toggle-general').click();
  await expect(qa(page, 'settings-tab-system')).toBeVisible();

  // Сворачивание меню сохраняется в localStorage.
  await qa(page, 'settings-nav-collapse').click();
  await expect(qa(page, 'settings-nav-collapse')).toHaveAttribute('aria-expanded', 'false');
  await page.reload();
  await expect(qa(page, 'settings-nav-collapse')).toHaveAttribute('aria-expanded', 'false');
  await expect(qa(page, 'settings-group-icon-integrations')).toHaveAttribute('data-active', 'true');
  await qa(page, 'settings-nav-collapse').click();

  // Стрелки перемещают фокус по пунктам меню.
  await qa(page, 'settings-tab-system').focus();
  await page.keyboard.press('ArrowDown');
  await expect(qa(page, 'settings-tab-payroll')).toBeFocused();
  await page.keyboard.press('ArrowUp');
  await expect(qa(page, 'settings-tab-system')).toBeFocused();
});
