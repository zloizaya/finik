/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test, type Page } from '@playwright/test';
import { login, qa } from './support/ui';

interface RectMetric {
  qa: string;
  left: number;
  top: number;
  right: number;
  bottom: number;
  width: number;
  height: number;
}

interface LabelMetric extends RectMetric {
  textOverflow: string;
  whiteSpace: string;
  overflowX: string;
  parentLeft: number;
  parentRight: number;
}

interface GroupHeaderMetric {
  group: string;
  rect: RectMetric;
  toggle: RectMetric | null;
  count: RectMetric | null;
}

interface NavMetrics {
  scope: RectMetric;
  items: RectMetric[];
  toggles: RectMetric[];
  labels: LabelMetric[];
  groupHeaders: GroupHeaderMetric[];
}

async function assertNoPageOverflow(page: Page): Promise<void> {
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
  );
  expect(overflow).toBeLessThanOrEqual(1);
}

async function collectNavMetrics(
  page: Page,
  scopeSelector: string,
  itemSelector = '[data-qa^="settings-tab-"]',
): Promise<NavMetrics> {
  const metrics = await page.evaluate(
    ({ scopeSelector, itemSelector }) => {
      const scope = document.querySelector(scopeSelector);
      if (!(scope instanceof HTMLElement)) return null;

      const isVisible = (element: HTMLElement): boolean => {
        const style = getComputedStyle(element);
        const rect = element.getBoundingClientRect();
        return (
          style.display !== 'none'
          && style.visibility !== 'hidden'
          && rect.width > 0
          && rect.height > 0
        );
      };

      const rectOf = (element: HTMLElement): RectMetric => {
        const rect = element.getBoundingClientRect();
        return {
          qa: element.getAttribute('data-qa') ?? '',
          left: rect.left,
          top: rect.top,
          right: rect.right,
          bottom: rect.bottom,
          width: rect.width,
          height: rect.height,
        };
      };

      const items = Array.from(scope.querySelectorAll<HTMLElement>(itemSelector))
        .filter(isVisible)
        .map(rectOf);
      const toggles = Array.from(
        scope.querySelectorAll<HTMLElement>('[data-qa^="settings-group-toggle-"]'),
      )
        .filter(isVisible)
        .map(rectOf);

      const labels = Array.from(
        scope.querySelectorAll<HTMLElement>('[data-settings-nav-label]'),
      )
        .filter(isVisible)
        .map((element) => {
          const parent = element.closest('button') ?? element.parentElement;
          const parentRect = parent?.getBoundingClientRect();
          const rect = rectOf(element);
          const style = getComputedStyle(element);
          return {
            ...rect,
            textOverflow: style.textOverflow,
            whiteSpace: style.whiteSpace,
            overflowX: style.overflowX,
            parentLeft: parentRect?.left ?? rect.left,
            parentRight: parentRect?.right ?? rect.right,
          };
        });

      const groupHeaders = Array.from(
        scope.querySelectorAll<HTMLElement>('[data-qa^="settings-group-"]'),
      )
        .filter(
          (element) =>
            !element.getAttribute('data-qa')?.startsWith('settings-group-toggle-')
            && !element.getAttribute('data-qa')?.startsWith('settings-group-count-'),
        )
        .filter(isVisible)
        .map((element) => {
          const toggle = element.querySelector<HTMLElement>(
            '[data-qa^="settings-group-toggle-"]',
          );
          const count = element.querySelector<HTMLElement>(
            '[data-qa^="settings-group-count-"]',
          );
          return {
            group: element.getAttribute('data-qa') ?? '',
            rect: rectOf(element),
            toggle: toggle && isVisible(toggle) ? rectOf(toggle) : null,
            count: count && isVisible(count) ? rectOf(count) : null,
          };
        });

      return {
        scope: rectOf(scope),
        items,
        toggles,
        labels,
        groupHeaders,
      };
    },
    { scopeSelector, itemSelector },
  );
  expect(metrics, `Не найден контейнер ${scopeSelector}`).not.toBeNull();
  return metrics as NavMetrics;
}

function findOverlaps(rects: RectMetric[]): string[] {
  const overlaps: string[] = [];
  for (let index = 0; index < rects.length; index += 1) {
    for (let next = index + 1; next < rects.length; next += 1) {
      const first = rects[index]!;
      const second = rects[next]!;
      const width = Math.min(first.right, second.right) - Math.max(first.left, second.left);
      const height = Math.min(first.bottom, second.bottom) - Math.max(first.top, second.top);
      if (width > 0.5 && height > 0.5) {
        overlaps.push(`${first.qa} × ${second.qa}`);
      }
    }
  }
  return overlaps;
}

function assertLabelStyles(metrics: NavMetrics): void {
  expect(metrics.labels.length).toBeGreaterThan(0);
  for (const label of metrics.labels) {
    expect(label.textOverflow, `${label.qa}: ellipsis`).toBe('ellipsis');
    expect(label.whiteSpace, `${label.qa}: nowrap`).toBe('nowrap');
    expect(label.overflowX, `${label.qa}: overflow`).toBe('hidden');
    expect(label.left, `${label.qa}: левая граница`).toBeGreaterThanOrEqual(label.parentLeft - 1);
    expect(label.right, `${label.qa}: правая граница`).toBeLessThanOrEqual(label.parentRight + 1);
  }
}

function assertGroupHeaders(metrics: NavMetrics): void {
  for (const header of metrics.groupHeaders) {
    if (!header.toggle || !header.count) continue;
    expect(header.toggle.right, `${header.group}: заголовок не наезжает на счётчик`).toBeLessThanOrEqual(
      header.count.left + 1,
    );
    expect(header.toggle.height, `${header.group}: высота заголовка`).toBeGreaterThanOrEqual(24);
    expect(header.count.right, `${header.group}: счётчик внутри группы`).toBeLessThanOrEqual(
      header.rect.right + 1,
    );
  }
}

function assertBasicGeometry(metrics: NavMetrics): void {
  expect(findOverlaps([...metrics.items, ...metrics.toggles])).toEqual([]);
  for (const item of [...metrics.items, ...metrics.toggles]) {
    expect(item.height, `${item.qa}: высота строки`).toBeGreaterThanOrEqual(24);
    expect(item.width, `${item.qa}: ширина строки`).toBeGreaterThan(0);
    expect(item.left, `${item.qa}: выход влево`).toBeGreaterThanOrEqual(metrics.scope.left - 1);
    expect(item.right, `${item.qa}: выход вправо`).toBeLessThanOrEqual(metrics.scope.right + 1);
  }
  assertLabelStyles(metrics);
  assertGroupHeaders(metrics);
}

async function assertContentSeparated(page: Page): Promise<void> {
  const nav = await qa(page, 'settings-nav').boundingBox();
  const content = await qa(page, 'settings-content').boundingBox();
  expect(nav).not.toBeNull();
  expect(content).not.toBeNull();
  expect(content!.x).toBeGreaterThanOrEqual(nav!.x + nav!.width);
}

test('desktop settings navigation 1280: direct numbering link, fixed search, scroll and tooltip', async ({
  page,
}, testInfo) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.addInitScript(() => {
    window.localStorage.setItem(
      'finik.settings.nav.groups',
      JSON.stringify({ documents: false }),
    );
  });
  await login(page, 'admin');
  await page.goto('/#/settings?tab=numbering');

  await expect(qa(page, 'settings-tab-numbering')).toHaveAttribute('aria-current', 'page');
  await expect(qa(page, 'settings-group-toggle-documents')).toHaveAttribute(
    'aria-expanded',
    'true',
  );

  // Активный пункт автоматически раскрытой группы прокручен внутри меню, а не страницы.
  await expect.poll(async () => page.evaluate(() => {
    const item = document.querySelector<HTMLElement>('[data-qa="settings-tab-numbering"]');
    const scroll = document.querySelector<HTMLElement>('[data-qa="settings-nav-scroll"]');
    if (!item || !scroll) return false;
    const itemRect = item.getBoundingClientRect();
    const scrollRect = scroll.getBoundingClientRect();
    return itemRect.top >= scrollRect.top - 1 && itemRect.bottom <= scrollRect.bottom + 1;
  })).toBe(true);

  const scrollState = await page.evaluate(() => {
    const scroll = document.querySelector<HTMLElement>('[data-qa="settings-nav-scroll"]')!;
    return { scrollTop: scroll.scrollTop, scrollHeight: scroll.scrollHeight, clientHeight: scroll.clientHeight };
  });
  expect(scrollState.scrollHeight).toBeGreaterThan(scrollState.clientHeight);
  expect(scrollState.scrollTop).toBeGreaterThan(0);

  // Шапка и поиск остаются на месте при прокрутке списка.
  const searchBox = await qa(page, 'settings-search').boundingBox();
  const navBox = await qa(page, 'settings-nav').boundingBox();
  expect(searchBox).not.toBeNull();
  expect(navBox).not.toBeNull();
  expect(searchBox!.y).toBeGreaterThanOrEqual(navBox!.y);
  expect(searchBox!.y + searchBox!.height).toBeLessThanOrEqual(navBox!.y + navBox!.height);

  const metrics = await collectNavMetrics(page, '[data-qa="settings-nav"]');
  assertBasicGeometry(metrics);
  await assertContentSeparated(page);
  await assertNoPageOverflow(page);

  await page.screenshot({
    path: testInfo.outputPath('settings-nav-1280.png'),
    fullPage: true,
  });

  await qa(page, 'settings-tab-numbering').locator('[data-settings-nav-label]').hover();
  await expect(page.getByRole('tooltip').last()).toContainText('Нумерация документов');

  // Поиск и пустой результат не ломают поток и геометрию.
  const search = qa(page, 'settings-search').locator('input');
  await search.fill('wazzup');
  await expect(qa(page, 'settings-search-results')).toBeVisible();
  const searchMetrics = await collectNavMetrics(
    page,
    '[data-qa="settings-nav"]',
    '[data-qa^="settings-search-item-"]',
  );
  assertBasicGeometry(searchMetrics);
  await assertNoPageOverflow(page);

  await search.fill('zzzz-not-found');
  await expect(qa(page, 'settings-search-empty')).toBeVisible();
  await assertNoPageOverflow(page);
  await qa(page, 'settings-search-reset').click();
  await expect(qa(page, 'settings-group-general')).toBeVisible();
});

test('desktop settings navigation has no overlaps at 1440, 1280 and 1024', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await login(page, 'admin');

  for (const width of [1440, 1280, 1024]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/#/settings?tab=numbering');
    await page.reload();
    await expect(qa(page, 'settings-tab-numbering')).toHaveAttribute('aria-current', 'page');
    await assertNoPageOverflow(page);
    const metrics = await collectNavMetrics(page, '[data-qa="settings-nav"]');
    assertBasicGeometry(metrics);
    await assertContentSeparated(page);
  }
});

test('tablet 768: collapsed icons and group popover stay inside viewport', async ({ page }) => {
  await page.setViewportSize({ width: 768, height: 900 });
  await login(page, 'admin');
  await page.goto('/#/settings?tab=numbering');

  await expect(qa(page, 'settings-nav-collapse')).toHaveAttribute('aria-expanded', 'false');
  await assertNoPageOverflow(page);

  const iconRects = await page.locator('[data-qa^="settings-group-icon-"]').evaluateAll((elements) =>
    elements.map((element) => {
      const rect = element.getBoundingClientRect();
      return {
        qa: element.getAttribute('data-qa') ?? '',
        left: rect.left,
        top: rect.top,
        right: rect.right,
        bottom: rect.bottom,
        width: rect.width,
        height: rect.height,
      };
    }),
  );
  expect(iconRects).toHaveLength(5);
  expect(findOverlaps(iconRects)).toEqual([]);

  await qa(page, 'settings-group-icon-integrations').click();
  await expect(qa(page, 'settings-collapsed-group-integrations')).toBeVisible();

  const popoverBox = await qa(page, 'settings-collapsed-group-integrations').boundingBox();
  expect(popoverBox).not.toBeNull();
  expect(popoverBox!.x).toBeGreaterThanOrEqual(0);
  expect(popoverBox!.y).toBeGreaterThanOrEqual(0);
  expect(popoverBox!.x + popoverBox!.width).toBeLessThanOrEqual(768);
  expect(popoverBox!.y + popoverBox!.height).toBeLessThanOrEqual(900);

  const popoverMetrics = await collectNavMetrics(
    page,
    '[data-qa="settings-collapsed-group-integrations"]',
  );
  assertBasicGeometry(popoverMetrics);
  await assertNoPageOverflow(page);

  await qa(page, 'settings-collapsed-group-integrations').locator('[data-qa="settings-tab-wazzup"]').click();
  await expect(qa(page, 'wazzup-settings')).toBeVisible();
  await expect(qa(page, 'settings-group-icon-integrations')).toHaveAttribute('data-active', 'true');
  await expect(qa(page, 'settings-collapsed-group-integrations')).toHaveCount(0);

  await qa(page, 'settings-group-icon-integrations').hover();
  await expect(page.getByRole('tooltip').last()).toContainText('Интеграции');
});

test('mobile 375: drawer scrolls, closes and has no overlapping tabs', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await login(page, 'admin');
  await page.goto('/#/settings?tab=numbering');
  await assertNoPageOverflow(page);

  await qa(page, 'settings-mobile-open').click();
  await expect(qa(page, 'settings-mobile-overlay')).toBeVisible();
  await expect(qa(page, 'settings-mobile-body')).toBeVisible();

  const panel = page.getByRole('dialog', { name: 'Разделы настроек' });
  const panelBox = await panel.boundingBox();
  expect(panelBox).not.toBeNull();
  expect(panelBox!.x).toBeGreaterThanOrEqual(0);
  expect(panelBox!.y).toBeGreaterThanOrEqual(0);
  expect(panelBox!.x + panelBox!.width).toBeLessThanOrEqual(375);
  expect(panelBox!.y + panelBox!.height).toBeLessThanOrEqual(812);

  const bodyBox = await qa(page, 'settings-mobile-body').boundingBox();
  expect(bodyBox).not.toBeNull();

  const documentsMetrics = await collectNavMetrics(page, '[data-qa="settings-mobile-nav"]');
  expect(findOverlaps(documentsMetrics.items)).toEqual([]);
  for (const item of documentsMetrics.items) {
    expect(item.left).toBeGreaterThanOrEqual(bodyBox!.x - 1);
    expect(item.right).toBeLessThanOrEqual(bodyBox!.x + bodyBox!.width + 1);
  }

  await qa(page, 'settings-mobile-group-integrations').click();
  await expect(qa(page, 'settings-mobile-group-integrations')).toHaveAttribute('aria-pressed', 'true');
  await expect(page.locator('[data-qa^="settings-tab-"]')).toHaveCount(9);

  const integrationMetrics = await collectNavMetrics(page, '[data-qa="settings-mobile-nav"]');
  expect(findOverlaps(integrationMetrics.items)).toEqual([]);
  for (const item of integrationMetrics.items) {
    expect(item.left).toBeGreaterThanOrEqual(bodyBox!.x - 1);
    expect(item.right).toBeLessThanOrEqual(bodyBox!.x + bodyBox!.width + 1);
  }
  await assertNoPageOverflow(page);

  await page.screenshot({ path: testInfo.outputPath('settings-nav-375.png') });

  await qa(page, 'settings-tab-wazzup').scrollIntoViewIfNeeded();
  await expect(qa(page, 'settings-tab-wazzup')).toBeVisible();
  await qa(page, 'settings-tab-wazzup').click();
  await expect(qa(page, 'settings-mobile-overlay')).toHaveCount(0);
  await expect(qa(page, 'wazzup-settings')).toBeVisible();
  await assertNoPageOverflow(page);
});
