/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login } from './support/ui';

const LONG_ERROR = JSON.stringify({
  error: 'webhook_registration_failed',
  message:
    'Wazzup API вернул ошибку при регистрации webhook: проверьте публичный URL APP_PUBLIC_BASE_URL, доступность контейнера app и корректность API-ключа. '.repeat(
      4,
    ),
  details: {
    webhookUri: 'http://app/wazzup/webhook/mJr8EJn5pv6ysni76NhxFw_VWWcRv1V3',
    status: 500,
    retryable: true,
  },
});

const VIEWPORTS = [
  { width: 1440, height: 1000 },
  { width: 1280, height: 900 },
  { width: 1024, height: 900 },
  { width: 768, height: 900 },
  { width: 375, height: 900 },
];

for (const viewport of VIEWPORTS) {
  test(`Wazzup settings cards have padding and spacing at ${viewport.width}px`, async ({ page }, testInfo) => {
    await page.setViewportSize(viewport);
    await login(page, 'admin', { wazzupWebhookError: LONG_ERROR });
    await page.goto('/#/settings?tab=wazzup');

    const root = page.locator('[data-qa="wazzup-settings"]');
    await expect(root).toBeVisible();
    await expect(page.locator('[data-qa="wazzup-card-connection"]')).toBeVisible();
    await expect(page.locator('[data-qa="wazzup-card-webhook"]')).toBeVisible();
    await expect(page.locator('[data-qa="wazzup-card-channels"]')).toBeVisible();
    await expect(page.locator('[data-qa="wazzup-error-message"]')).toBeVisible();
    await expect(page.locator('[data-qa="wazzup-webhook-connect"]')).toBeVisible();

    const geometry = await page.evaluate(() => {
      const rect = (el: Element) => {
        const r = el.getBoundingClientRect();
        return { left: r.left, right: r.right, top: r.top, bottom: r.bottom, width: r.width, height: r.height };
      };
      const cards = Array.from(
        document.querySelectorAll<HTMLElement>('[data-qa^="wazzup-card-"]'),
      ).map((section) => {
        const card = section.querySelector<HTMLElement>('[data-qa="content-card"]') ?? section.firstElementChild;
        if (!(card instanceof HTMLElement)) return null;
        const style = getComputedStyle(card);
        const body = card.firstElementChild;
        return {
          section: rect(section),
          card: rect(card),
          body: body ? rect(body) : null,
          padding: {
            top: parseFloat(style.paddingTop),
            right: parseFloat(style.paddingRight),
            bottom: parseFloat(style.paddingBottom),
            left: parseFloat(style.paddingLeft),
          },
          qa: section.getAttribute('data-qa'),
        };
      }).filter((item): item is NonNullable<typeof item> => item !== null);

      const tabs = document.querySelector<HTMLElement>('[data-qa="settings-tabs"]');
      const header = document.querySelector<HTMLElement>('[data-qa="wazzup-settings"] header');
      const errorAlert = document.querySelector<HTMLElement>('[data-qa="wazzup-connection-error"]');
      const errorMessage = document.querySelector<HTMLElement>('[data-qa="wazzup-error-message"]');
      const warningAlert = document.querySelector<HTMLElement>('[data-qa="wazzup-webhook-warning"]');
      const warningButton = document.querySelector<HTMLElement>('[data-qa="wazzup-webhook-connect"]');
      const table = document.querySelector<HTMLElement>('[data-qa="wazzup-channels-table"]');
      const visibleTable = table && getComputedStyle(table).display !== 'none' ? table : null;
      const firstTh = visibleTable?.querySelector<HTMLElement>('thead th');
      const firstTd = visibleTable?.querySelector<HTMLElement>('tbody td');
      const errorStyle = errorMessage ? getComputedStyle(errorMessage) : null;
      const thStyle = firstTh ? getComputedStyle(firstTh) : null;
      const tdStyle = firstTd ? getComputedStyle(firstTd) : null;

      return {
        cards,
        tabs: tabs ? rect(tabs) : null,
        header: header ? rect(header) : null,
        errorAlert: errorAlert ? rect(errorAlert) : null,
        errorMessage: errorMessage ? rect(errorMessage) : null,
        errorStyle: errorStyle
          ? {
              whiteSpace: errorStyle.whiteSpace,
              overflowWrap: errorStyle.overflowWrap,
              maxHeight: errorStyle.maxHeight,
              overflowY: errorStyle.overflowY,
              scrollWidth: errorMessage?.scrollWidth ?? 0,
              clientWidth: errorMessage?.clientWidth ?? 0,
            }
          : null,
        warningAlert: warningAlert ? rect(warningAlert) : null,
        warningButton: warningButton ? rect(warningButton) : null,
        tableCellPadding: {
          th: thStyle
            ? {
                top: parseFloat(thStyle.paddingTop),
                right: parseFloat(thStyle.paddingRight),
                bottom: parseFloat(thStyle.paddingBottom),
                left: parseFloat(thStyle.paddingLeft),
              }
            : null,
          td: tdStyle
            ? {
                top: parseFloat(tdStyle.paddingTop),
                right: parseFloat(tdStyle.paddingRight),
                bottom: parseFloat(tdStyle.paddingBottom),
                left: parseFloat(tdStyle.paddingLeft),
              }
            : null,
        },
        docScrollWidth: document.documentElement.scrollWidth,
        docClientWidth: document.documentElement.clientWidth,
      };
    });

    expect(geometry.cards.length).toBe(3);
    for (const card of geometry.cards) {
      expect(card.padding.top).toBeGreaterThanOrEqual(16);
      expect(card.padding.right).toBeGreaterThanOrEqual(16);
      expect(card.padding.bottom).toBeGreaterThanOrEqual(16);
      expect(card.padding.left).toBeGreaterThanOrEqual(16);
      expect(card.body).not.toBeNull();
      if (!card.body) continue;
      expect(card.body.left).toBeGreaterThanOrEqual(card.card.left + card.padding.left - 1);
      expect(card.body.right).toBeLessThanOrEqual(card.card.right - card.padding.right + 1);
      expect(card.body.top).toBeGreaterThanOrEqual(card.card.top + card.padding.top - 1);
      expect(card.body.bottom).toBeLessThanOrEqual(card.card.bottom - card.padding.bottom + 1);
    }

    for (let i = 1; i < geometry.cards.length; i++) {
      const previous = geometry.cards[i - 1];
      const current = geometry.cards[i];
      expect(current.section.top - previous.section.bottom).toBeGreaterThanOrEqual(16);
    }
    expect(geometry.header).not.toBeNull();
    if (geometry.header) {
      expect(geometry.cards[0].section.top - geometry.header.bottom).toBeGreaterThanOrEqual(16);
    }
    if (viewport.width >= 768) {
      expect(geometry.tabs).not.toBeNull();
    }
    if (geometry.tabs && viewport.width < 768) {
      expect(geometry.cards[0].section.top - geometry.tabs.bottom).toBeGreaterThanOrEqual(16);
    }

    expect(geometry.errorAlert).not.toBeNull();
    expect(geometry.errorMessage).not.toBeNull();
    expect(geometry.errorStyle).not.toBeNull();
    if (geometry.errorAlert && geometry.errorMessage && geometry.errorStyle) {
      expect(geometry.errorMessage.left).toBeGreaterThanOrEqual(geometry.errorAlert.left + 12);
      expect(geometry.errorMessage.right).toBeLessThanOrEqual(geometry.errorAlert.right - 12);
      expect(geometry.errorStyle.overflowWrap === 'anywhere' || geometry.errorStyle.overflowWrap === 'break-word').toBe(true);
      expect(geometry.errorStyle.scrollWidth).toBeLessThanOrEqual(geometry.errorStyle.clientWidth + 1);
    }

    expect(geometry.warningAlert).not.toBeNull();
    expect(geometry.warningButton).not.toBeNull();
    if (geometry.warningAlert && geometry.warningButton) {
      expect(geometry.warningButton.width).toBeLessThan(geometry.warningAlert.width - 32);
      expect(geometry.warningButton.left).toBeGreaterThanOrEqual(geometry.warningAlert.left + 12);
      expect(geometry.warningButton.right).toBeLessThanOrEqual(geometry.warningAlert.right - 12);
    }

    if (viewport.width >= 768) {
      expect(geometry.tableCellPadding.th).not.toBeNull();
      expect(geometry.tableCellPadding.td).not.toBeNull();
      for (const pad of [geometry.tableCellPadding.th, geometry.tableCellPadding.td]) {
        if (!pad) continue;
        expect(pad.top).toBeGreaterThanOrEqual(8);
        expect(pad.right).toBeGreaterThanOrEqual(8);
        expect(pad.bottom).toBeGreaterThanOrEqual(8);
        expect(pad.left).toBeGreaterThanOrEqual(8);
      }
    }

    expect(geometry.docScrollWidth).toBeLessThanOrEqual(geometry.docClientWidth + 1);

    await page.screenshot({
      path: testInfo.outputPath(`wazzup-settings-${viewport.width}.png`),
      fullPage: true,
    });
  });
}
