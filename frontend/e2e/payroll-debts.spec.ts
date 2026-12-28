/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test';
import { login } from './support/ui';

type CellGeometry = {
  text: string;
  width: number;
  sw: number;
  cw: number;
  left: number;
  right: number;
  textAlign: string;
  alignEnd: boolean;
};

type RowGeometry = {
  cells: CellGeometry[];
  statusText: string;
  statusTitle: string | null;
  statusInsideCell: boolean;
  statusLabelClipped: boolean;
  actionsInsideCell: boolean;
  actionsWidth: number;
  actionsHeight: number;
  statusActionsOverlap: boolean;
  employeeTitle: string | null;
  positionTitle: string | null;
  employeeEllipsis: boolean;
  positionEllipsis: boolean;
};

const DESKTOP_WIDTHS = [1440, 1280];
const NARROW_WIDTHS = [1024, 768];

async function tableGeometry(page: import('@playwright/test').Page) {
  return page.evaluate(() => {
    const normalize = (value: string | null | undefined) =>
      (value ?? '').replace(/[\u00a0\u202f]/g, ' ').replace(/\s+/g, ' ').trim();
    const scroll = document.querySelector<HTMLElement>('[data-qa="payroll-debts-table"]');
    const table = scroll?.querySelector('table');
    if (!scroll || !table) return null;
    const scrollRect = scroll.getBoundingClientRect();
    const tableRect = table.getBoundingClientRect();
    const headers = Array.from(table.querySelectorAll('thead th')).map((th) => {
      const rect = th.getBoundingClientRect();
      return {
        text: normalize(th.textContent),
        width: rect.width,
        sw: th.scrollWidth,
        cw: th.clientWidth,
        left: rect.left,
        right: rect.right,
      };
    });
    const rows: RowGeometry[] = Array.from(table.querySelectorAll('tbody tr')).map((tr) => {
      const tds = Array.from(tr.querySelectorAll('td'));
      const cells: CellGeometry[] = tds.map((td) => {
        const rect = td.getBoundingClientRect();
        const style = getComputedStyle(td);
        return {
          text: normalize(td.textContent),
          width: rect.width,
          sw: td.scrollWidth,
          cw: td.clientWidth,
          left: rect.left,
          right: rect.right,
          textAlign: style.textAlign,
          alignEnd: td.classList.contains('g-table__cell_align_end'),
        };
      });
      const statusTd = tds[6];
      const actionsTd = tds[7];
      const statusTdRect = statusTd.getBoundingClientRect();
      const actionsTdRect = actionsTd.getBoundingClientRect();
      const statusEl = statusTd.querySelector<HTMLElement>('[data-qa^="payroll-debt-status-desktop"]');
      const statusRect = statusEl?.getBoundingClientRect();
      const labelContent = statusEl?.querySelector<HTMLElement>('.g-label__content');
      const actionBtn = actionsTd.querySelector<HTMLElement>('[data-qa^="payroll-debt-actions"]');
      const actionRect = actionBtn?.getBoundingClientRect();
      const employeeBtn = tds[0].querySelector<HTMLElement>('button');
      const employeeName = tds[0].querySelector<HTMLElement>('[class*="employeeName"]');
      const position = tds[0].querySelector<HTMLElement>('[class*="positionText"]');
      const ellipse = (el: HTMLElement | null) => {
        if (!el) return false;
        const style = getComputedStyle(el);
        return style.overflow === 'hidden' && style.textOverflow === 'ellipsis' && style.whiteSpace === 'nowrap';
      };
      return {
        cells,
        statusText: normalize(statusEl?.textContent),
        statusTitle: statusEl?.getAttribute('title') ?? null,
        statusInsideCell:
          statusRect !== undefined &&
          statusRect.left >= statusTdRect.left - 1 &&
          statusRect.right <= statusTdRect.right + 1 &&
          statusRect.width > 0,
        statusLabelClipped:
          labelContent !== null && labelContent !== undefined
            ? labelContent.scrollWidth > labelContent.clientWidth + 1
            : true,
        actionsInsideCell:
          actionRect !== undefined &&
          actionRect.left >= actionsTdRect.left - 1 &&
          actionRect.right <= actionsTdRect.right + 1 &&
          actionRect.width > 0,
        actionsWidth: actionRect?.width ?? 0,
        actionsHeight: actionRect?.height ?? 0,
        statusActionsOverlap:
          statusRect !== undefined && actionRect !== undefined
            ? actionRect.left < statusTdRect.right - 1 || statusRect.right > actionsTdRect.left + 1
            : true,
        employeeTitle: employeeBtn?.getAttribute('title') ?? null,
        positionTitle: position?.getAttribute('title') ?? null,
        employeeEllipsis: ellipse(employeeName),
        positionEllipsis: ellipse(position),
      };
    });
    return {
      viewport: window.innerWidth,
      docScrollWidth: document.documentElement.scrollWidth,
      docClientWidth: document.documentElement.clientWidth,
      scrollWidth: scroll.scrollWidth,
      clientWidth: scroll.clientWidth,
      scrollLeft: scroll.scrollLeft,
      scrollLeftEdge: scrollRect.left,
      scrollRightEdge: scrollRect.right,
      tableWidth: tableRect.width,
      tableLeft: tableRect.left,
      tableRight: tableRect.right,
      headers,
      rows,
    };
  });
}

async function openDebts(page: import('@playwright/test').Page, width: number, height: number) {
  await page.setViewportSize({ width, height });
  await login(page, 'admin');
  await page.goto('/#/payroll?tab=debts');
  await expect(page.locator('[data-qa="payroll-debts-table"]')).toBeVisible();
  await expect(page.locator('[data-qa="payroll-debts-table"] tbody tr')).toHaveCount(3);
}

test.describe('Задолженности: читаемая таблица без обрезания колонок', () => {
  test('desktop 1440 и 1280: все колонки, заголовки, суммы и статусы видны полностью', async ({ page }, testInfo) => {
    await openDebts(page, 1440, 900);

    for (const width of DESKTOP_WIDTHS) {
      await page.setViewportSize({ width, height: 900 });
      await expect
        .poll(async () => {
          const geometry = await tableGeometry(page);
          return geometry !== null && geometry.scrollWidth <= geometry.clientWidth + 1;
        })
        .toBe(true);

      const geometry = await tableGeometry(page);
      expect(geometry).not.toBeNull();
      if (geometry === null) throw new Error('table geometry is unavailable');

      expect(geometry.scrollWidth).toBeLessThanOrEqual(geometry.clientWidth + 1);
      expect(geometry.tableLeft).toBeGreaterThanOrEqual(geometry.scrollLeftEdge - 1);
      expect(geometry.tableRight).toBeLessThanOrEqual(geometry.scrollRightEdge + 1);
      expect(geometry.docScrollWidth).toBeLessThanOrEqual(geometry.docClientWidth + 1);

      expect(geometry.headers.map((header) => header.text)).toEqual([
        'Сотрудник',
        'Документов',
        'К выплате (gross)',
        'Выплачено',
        'Остаток',
        'Последняя выплата',
        'Статус',
        '',
      ]);
      for (const header of geometry.headers) {
        expect(header.width).toBeGreaterThan(0);
        expect(header.sw).toBeLessThanOrEqual(header.cw + 1);
      }

      expect(geometry.rows).toHaveLength(3);
      expect(geometry.rows[0].cells[0].width / geometry.tableWidth).toBeLessThanOrEqual(0.33);

      const expected: Array<{ texts: Array<string | RegExp>; status: string; name: string; position: string }> = [
        {
          texts: [
            'Смирнова Анна Сергеевна',
            'Главный бухгалтер',
            '2',
            '1 150 000,00 ₽',
            '150 000,00 ₽',
            '1 000 000,00 ₽',
            '130 500,00 ₽',
            'Просрочено',
          ],
          status: 'Просрочено',
          name: 'Смирнова Анна Сергеевна',
          position: 'Главный бухгалтер',
        },
        {
          texts: [
            'Кузнецов Дмитрий Игоревич',
            'Руководитель отдела продаж',
            '1',
            '575 000,00 ₽',
            '0,00 ₽',
            '575 000,00 ₽',
            '—',
            'Есть задолженность',
          ],
          status: 'Есть задолженность',
          name: 'Кузнецов Дмитрий Игоревич — очень длинное имя для проверки переноса',
          position: 'Руководитель отдела продаж и развития партнёрской сети',
        },
        {
          texts: [
            'Петров Иван Алексеевич',
            'Менеджер',
            '1',
            '142 000,00 ₽',
            '71 000,00 ₽',
            '71 000,00 ₽',
            '61 728,39 ₽',
            'Частично выплачено',
          ],
          status: 'Частично выплачено',
          name: 'Петров Иван Алексеевич',
          position: 'Менеджер',
        },
      ];

      geometry.rows.forEach((row, index) => {
        const rowExpected = expected[index];
        expect(row.cells).toHaveLength(8);
        for (const cell of row.cells) {
          expect(cell.sw).toBeLessThanOrEqual(cell.cw + 1);
          expect(cell.text.length).toBeGreaterThan(0);
        }
        expected[index].texts.forEach((text) => {
          const escape = (value: string) => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
          const pattern = text instanceof RegExp ? text : new RegExp(escape(text).replace(/ /g, '\\s+'));
          expect(pattern.test(row.cells.map((cell) => cell.text).join(' | '))).toBe(true);
        });
        for (const cellIndex of [2, 3, 4]) {
          const cell = row.cells[cellIndex];
          expect(cell.alignEnd || cell.textAlign === 'right' || cell.textAlign === 'end').toBe(true);
        }
        expect(row.cells[4].text).toContain('₽');
        if (index === 1) {
          expect(row.cells[5].text).toBe('—');
        } else {
          expect(row.cells[5].text).toContain('₽');
        }
        expect(row.statusText).toBe(rowExpected.status);
        expect(row.statusTitle).toBe(rowExpected.status);
        expect(row.statusInsideCell).toBe(true);
        expect(row.statusLabelClipped).toBe(false);
        expect(row.actionsInsideCell).toBe(true);
        expect(row.actionsWidth).toBeGreaterThanOrEqual(32);
        expect(row.actionsHeight).toBeGreaterThanOrEqual(32);
        expect(row.statusActionsOverlap).toBe(false);
        expect(row.employeeTitle).toBe(rowExpected.name);
        expect(row.positionTitle).toBe(rowExpected.position);
        expect(row.employeeEllipsis).toBe(true);
        expect(row.positionEllipsis).toBe(true);
      });
    }

    await testInfo.attach('payroll-debts-1280.png', {
      body: await page.screenshot({ fullPage: true }),
      contentType: 'image/png',
    });

    const actions = page.locator('[data-qa="payroll-debt-actions-1"]');
    await actions.click();
    await expect(page.getByRole('menuitem', { name: 'Подробнее' })).toBeVisible();
    await page.getByRole('menuitem', { name: 'Подробнее' }).click();
    await expect(page).toHaveURL(/#\/payroll\/debts\/1$/);
    await expect(page.locator('[data-qa="payroll-employee-debt-page"]')).toBeVisible();
  });

  test('1024 и 768: горизонтальный скролл с закреплённой первой колонкой и заголовком', async ({ page }) => {
    await openDebts(page, 1280, 900);

    for (const width of DESKTOP_WIDTHS) {
      await page.setViewportSize({ width, height: 900 });
      await expect
        .poll(async () => {
          const geometry = await tableGeometry(page);
          return geometry !== null && geometry.scrollWidth <= geometry.clientWidth + 1;
        })
        .toBe(true);
    }

    for (const width of NARROW_WIDTHS) {
      await page.setViewportSize({ width, height: 900 });
      await expect
        .poll(async () => {
          const geometry = await tableGeometry(page);
          return geometry !== null && geometry.scrollWidth > geometry.clientWidth + 1;
        })
        .toBe(true);

      const before = await tableGeometry(page);
      expect(before).not.toBeNull();
      if (before === null) throw new Error('narrow table geometry is unavailable');
      expect(before.rows).toHaveLength(3);
      expect(before.rows[0].cells[0].width / before.tableWidth).toBeLessThanOrEqual(0.28);
      for (const header of before.headers) {
        expect(header.sw).toBeLessThanOrEqual(header.cw + 1);
      }
      for (const row of before.rows) {
        expect(row.statusLabelClipped).toBe(false);
        expect(row.actionsWidth).toBeGreaterThanOrEqual(32);
        expect(row.actionsHeight).toBeGreaterThanOrEqual(32);
      }

      await page.locator('[data-qa="payroll-debts-table"]').evaluate((node) => {
        const el = node as HTMLElement;
        el.scrollLeft = el.scrollWidth;
      });
      await expect
        .poll(async () => {
          const geometry = await tableGeometry(page);
          return geometry !== null && geometry.scrollLeft > 0;
        })
        .toBe(true);

      const after = await tableGeometry(page);
      expect(after).not.toBeNull();
      if (after === null) throw new Error('scrolled table geometry is unavailable');
      expect(after.rows[0].cells[0].left).toBeGreaterThanOrEqual(after.scrollLeftEdge - 1);
      expect(after.rows[0].cells[0].left).toBeLessThanOrEqual(after.scrollLeftEdge + 1);
      expect(after.rows[0].cells[7].right).toBeLessThanOrEqual(after.scrollRightEdge + 1);
      expect(after.rows[0].cells[6].right).toBeLessThanOrEqual(after.scrollRightEdge + 1);
      expect(after.rows[0].statusInsideCell).toBe(true);
      expect(after.rows[0].actionsInsideCell).toBe(true);
      expect(after.docScrollWidth).toBeLessThanOrEqual(after.docClientWidth + 1);

      await page.locator('[data-qa="payroll-debts-table"]').evaluate((node) => {
        const el = node as HTMLElement;
        el.scrollLeft = 0;
      });
    }
  });

  test('mobile 375px: карточки содержат все данные, статусы и меню действий без обрезания', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await login(page, 'admin');
    await page.goto('/#/payroll?tab=debts');

    await expect(page.locator('[data-qa="payroll-debts-table-scroll"]')).toBeHidden();
    const cards = page.locator('[data-qa="payroll-debts-mobile-cards"]');
    await expect(cards).toBeVisible();
    await expect(page.locator('[data-qa^="payroll-debts-mobile-card-"]')).toHaveCount(3);

    const firstCard = page.locator('[data-qa="payroll-debts-mobile-card-1"]');
    await expect(firstCard).toBeVisible();
    const firstCardInfo = await firstCard.evaluate((node) => {
      const normalize = (value: string | null | undefined) =>
        (value ?? '').replace(/[\u00a0\u202f]/g, ' ').replace(/\s+/g, ' ').trim();
      const text = normalize(node.textContent);
      const status = node.querySelector<HTMLElement>('[data-qa="payroll-debt-status-mobile-1"]');
      const cardRect = node.getBoundingClientRect();
      const statusRect = status?.getBoundingClientRect();
      const action = node.querySelector<HTMLElement>('[data-qa="payroll-debt-mobile-actions-1"]');
      const actionRect = action?.getBoundingClientRect();
      return {
        text,
        statusText: normalize(status?.textContent),
        statusInsideCard:
          statusRect !== undefined &&
          statusRect.left >= cardRect.left - 1 &&
          statusRect.right <= cardRect.right + 1,
        actionHeight: actionRect?.height ?? 0,
        actionWidth: actionRect?.width ?? 0,
        actionAtRight:
          actionRect !== undefined &&
          actionRect.right <= cardRect.right + 1 &&
          actionRect.left >= cardRect.left - 1,
      };
    });
    expect(firstCardInfo.text).toContain('Смирнова Анна Сергеевна');
    expect(firstCardInfo.text).toContain('Главный бухгалтер');
    expect(firstCardInfo.text).toContain('Документов');
    expect(firstCardInfo.text).toMatch(/1\s+150\s+000,00\s+₽/);
    expect(firstCardInfo.text).toMatch(/150\s+000,00\s+₽/);
    expect(firstCardInfo.text).toMatch(/1\s+000\s+000,00\s+₽/);
    expect(firstCardInfo.text).toContain('Последняя выплата');
    expect(firstCardInfo.statusText).toBe('Просрочено');
    expect(firstCardInfo.statusInsideCard).toBe(true);
    expect(firstCardInfo.actionWidth).toBeGreaterThanOrEqual(32);
    expect(firstCardInfo.actionHeight).toBeGreaterThanOrEqual(32);
    expect(firstCardInfo.actionAtRight).toBe(true);

    const secondCard = page.locator('[data-qa="payroll-debts-mobile-card-2"]');
    const secondCardInfo = await secondCard.evaluate((node) => {
      const normalize = (value: string | null | undefined) =>
        (value ?? '').replace(/[\u00a0\u202f]/g, ' ').replace(/\s+/g, ' ').trim();
      const name = node.querySelector<HTMLElement>('[class*="mobileName"]');
      const status = node.querySelector<HTMLElement>('[data-qa="payroll-debt-status-mobile-2"]');
      return {
        text: normalize(node.textContent),
        statusText: normalize(status?.textContent),
        nameClipped: name ? name.scrollWidth > name.clientWidth + 1 : true,
      };
    });
    expect(secondCardInfo.text).toContain('Кузнецов Дмитрий Игоревич');
    expect(secondCardInfo.text).toContain('Руководитель отдела продаж и развития партнёрской сети');
    expect(secondCardInfo.text).toContain('Есть задолженность');
    expect(secondCardInfo.statusText).toBe('Есть задолженность');
    expect(secondCardInfo.nameClipped).toBe(false);

    const thirdCard = page.locator('[data-qa="payroll-debts-mobile-card-3"]');
    await expect(thirdCard).toContainText('Частично выплачено');

    const overflow = await page.evaluate(() => ({
      docScroll: document.documentElement.scrollWidth,
      docClient: document.documentElement.clientWidth,
    }));
    expect(overflow.docScroll).toBeLessThanOrEqual(overflow.docClient + 1);

    await testInfo.attach('payroll-debts-375.png', {
      body: await page.screenshot({ fullPage: true }),
      contentType: 'image/png',
    });

    const mobileActions = page.locator('[data-qa="payroll-debt-mobile-actions-1"]');
    await mobileActions.click();
    await expect(page.getByRole('menuitem', { name: 'Подробнее' })).toBeVisible();
    await page.getByRole('menuitem', { name: 'Подробнее' }).click();
    await expect(page).toHaveURL(/#\/payroll\/debts\/1$/);
    await expect(page.locator('[data-qa="payroll-employee-debt-page"]')).toBeVisible();
  });

  test('сортировка, направление, сброс фильтров и экспорт продолжают работать', async ({ page }) => {
    await openDebts(page, 1280, 900);

    await expect(page.locator('[data-qa="payroll-debts-export"]')).toBeEnabled();
    await expect(page.locator('[data-qa="payroll-debts-sort"]')).toBeVisible();
    await page.locator('[data-qa="payroll-debts-sort"]').click();
    await page.getByRole('option', { name: 'Остаток', exact: true }).click({ force: true });
    await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('sort=remaining');

    await page.getByRole('button', { name: 'Изменить направление сортировки' }).click();
    await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('order=desc');

    await expect(page.locator('[data-qa="payroll-debt-total-RUB"]')).toBeVisible();
    await page.locator('[data-qa="payroll-debts-search"] input').fill('Кузнецов');
    await expect.poll(() => page.evaluate(() => window.location.hash)).toContain('search=');
    const reset = page.locator('[data-qa="payroll-debts-reset"]');
    await expect(reset).toBeEnabled();
    await reset.click();
    await expect.poll(() => page.evaluate(() => window.location.hash)).not.toContain('sort=remaining');
    await expect.poll(() => page.evaluate(() => window.location.hash)).not.toContain('order=desc');
    await expect.poll(() => page.evaluate(() => window.location.hash)).not.toContain('search=');
    await expect(page.locator('[data-qa="payroll-debts-table"] tbody tr')).toHaveCount(3);
  });
});
