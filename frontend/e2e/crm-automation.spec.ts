/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test, type Locator, type Page } from '@playwright/test';
import { login, qa, selectGravityOption } from './support/ui';
import { waitForApiCall, type MockAutomationRule } from './support/api-mock';

const RECIPIENT_RULE = {
  id: 1,
  name: 'Правило-получатель',
  entity: 'deal',
  event: 'deal.created',
  conditions: [],
  actions: [{ type: 'create_task', params: { title: 'Получатель' } }],
  isActive: true,
  priority: 10,
  version: 1,
  createdByUserId: 1,
};

const SECOND_RULE = {
  id: 2,
  name: 'Второе правило',
  entity: 'invoice',
  event: 'invoice.overdue',
  conditions: [],
  actions: [{ type: 'create_task', params: { title: 'Напомнить' } }],
  isActive: true,
  priority: 20,
  version: 1,
  createdByUserId: 1,
};

const CONDITIONED_RULE: MockAutomationRule = {
  id: 3,
  name: 'CRM: Демо-правило: Крупная сделка',
  description:
    'Демо-правило: CRM: Длинное описание правила для проверки раскрытия и подсказки в списке.',
  entity: 'deal',
  event: 'deal.created',
  conditions: [{ field: 'amount', operator: 'gt', value: 100000 }],
  actions: [
    { type: 'create_task', params: { title: 'Позвонить клиенту' } },
    { type: 'delay', params: { hours: 2 } },
  ],
  isActive: false,
  priority: 30,
  version: 1,
  createdByUserId: 1,
  updatedAt: '2026-12-01T12:30:00+00:00',
};

async function gotoHash(page: Page, hash: string): Promise<void> {
  await page.evaluate((nextHash) => {
    window.location.hash = nextHash;
  }, hash);
}

async function dragPriority(page: Page, fromId: number, toId: number): Promise<void> {
  const source = page.locator(`[data-qa="automation-priority-${fromId}"] button`).first();
  const target = page.locator(`[data-qa="automation-priority-${toId}"]`);
  await expect(source).toBeVisible();
  await expect(target).toBeVisible();
  const from = await source.boundingBox();
  const to = await target.boundingBox();
  if (!from || !to) throw new Error('Не удалось получить координаты drag-and-drop');
  await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
  await page.mouse.down();
  await page.mouse.move(to.x + to.width / 2, to.y + to.height / 2, { steps: 12 });
  await page.mouse.up();
}

async function paginationSnapshot(nav: Locator) {
  return nav.evaluate((element) => {
    const navEl = element as HTMLElement;
    const footer = navEl.parentElement as HTMLElement;
    const total = navEl.firstElementChild as HTMLElement;
    const controls = navEl.lastElementChild as HTMLElement;
    const next = controls.querySelector<HTMLButtonElement>('[data-qa="pagination-button-next"]');
    const prev = controls.querySelector<HTMLButtonElement>('[data-qa="pagination-button-previous"]');
    const first = controls.querySelector<HTMLButtonElement>('[data-qa="pagination-button-first"]');
    const sizer = controls.querySelector<HTMLElement>('[data-qa="pagination-page-sizer"]');
    if (!next || !prev || !first || !sizer) {
      throw new Error('Pagination controls are not rendered');
    }
    const footerStyle = getComputedStyle(footer);
    const navStyle = getComputedStyle(navEl);
    const totalStyle = getComputedStyle(total);
    const nextStyle = getComputedStyle(next);
    const sizerStyle = getComputedStyle(sizer);
    const footerRect = footer.getBoundingClientRect();
    const totalRect = total.getBoundingClientRect();
    const controlsRect = controls.getBoundingClientRect();
    const buttonRect = next.getBoundingClientRect();
    const sizerRect = sizer.getBoundingClientRect();

    return {
      footer: {
        paddingTop: footerStyle.paddingTop,
        paddingRight: footerStyle.paddingRight,
        paddingBottom: footerStyle.paddingBottom,
        paddingLeft: footerStyle.paddingLeft,
        borderTopWidth: footerStyle.borderTopWidth,
        borderTopStyle: footerStyle.borderTopStyle,
        borderTopColor: footerStyle.borderTopColor,
        fontSize: footerStyle.fontSize,
        lineHeight: footerStyle.lineHeight,
        overflowX: footerStyle.overflowX,
      },
      nav: {
        display: navStyle.display,
        alignItems: navStyle.alignItems,
        justifyContent: navStyle.justifyContent,
        columnGap: navStyle.columnGap,
        rowGap: navStyle.rowGap,
        flexWrap: navStyle.flexWrap,
        marginTop: navStyle.marginTop,
      },
      total: {
        tag: total.tagName,
        role: total.getAttribute('role'),
        text: total.textContent?.trim(),
        fontSize: totalStyle.fontSize,
        lineHeight: totalStyle.lineHeight,
        color: totalStyle.color,
      },
      order: {
        totalIsFirst: navEl.firstElementChild === total,
        controlsIsLast: navEl.lastElementChild === controls,
        totalBeforeControls:
          totalRect.left < controlsRect.left || totalRect.bottom <= controlsRect.top + 1,
      },
      alignment: {
        totalLeftOffset: Math.round(totalRect.left - footerRect.left),
        controlsRightOffset: Math.round(footerRect.right - controlsRect.right),
        totalTopOffset: Math.round(totalRect.top - footerRect.top),
      },
      button: {
        height: Math.round(buttonRect.height),
        borderRadius: nextStyle.borderRadius,
        fontSize: nextStyle.fontSize,
        backgroundColor: nextStyle.backgroundColor,
        color: nextStyle.color,
      },
      sizer: {
        height: Math.round(sizerRect.height),
        borderRadius: sizerStyle.borderRadius,
        fontSize: sizerStyle.fontSize,
      },
      bounds: {
        firstDisabled: first.disabled,
        prevDisabled: prev.disabled,
        nextDisabled: next.disabled,
      },
      noOverflow: navEl.scrollWidth <= navEl.clientWidth + 1 && footer.scrollWidth <= footer.clientWidth + 1,
    };
  });
}

function makePaginationRules(count: number): MockAutomationRule[] {
  return Array.from({ length: count }, (_, index) => ({
    ...RECIPIENT_RULE,
    id: index + 1,
    name: `Правило ${String(index + 1).padStart(2, '0')}`,
    priority: (index + 1) * 10,
    isActive: index % 3 !== 0,
  }));
}

test('admin: rule with condition, branch/delay/run_rule → dry-run → save → run → log', async ({ page }) => {
  await login(page, 'admin', { automationRules: [RECIPIENT_RULE] });
  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-rules-table')).toBeVisible();

  await qa(page, 'automation-create').click();
  await expect(qa(page, 'automation-name')).toBeVisible();
  await qa(page, 'automation-name').locator('input').fill('E2E: крупная сделка');

  // Если: сумма > 1000 ₽ (в API — 100000 копеек).
  await qa(page, 'conditions-add-condition').click();
  await selectGravityOption(page, 'conditions.0-field', 'Сумма');
  await selectGravityOption(page, 'conditions.0-operator', 'больше');
  await qa(page, 'conditions.0-value').locator('input').fill('1000');

  // Тогда: задача, branch с вложенным delay, delay, run_rule.
  await selectGravityOption(page, 'actions-add', 'Создать задачу');
  await qa(page, 'actions.0.params.title').locator('input').fill('Позвонить клиенту');

  await selectGravityOption(page, 'actions-add', 'Условное ветвление');
  await qa(page, 'actions.1.params.if-add-condition').click();
  await selectGravityOption(page, 'actions.1.params.if.0-field', 'Статус');
  await selectGravityOption(page, 'actions.1.params.if.0-value', 'won');
  await selectGravityOption(page, 'actions.1.params.then-add', 'Отложить выполнение');
  await qa(page, 'actions.1.params.then.0.params-duration').locator('input').fill('5');

  await selectGravityOption(page, 'actions-add', 'Отложить выполнение');
  await qa(page, 'actions.2.params-duration').locator('input').fill('10');

  await selectGravityOption(page, 'actions-add', 'Запустить другое правило');
  await selectGravityOption(page, 'actions.3.params-rule', 'Правило-получатель');

  await qa(page, 'automation-save').click();
  await page.waitForFunction(() => /#\/crm\/automation\/rules\/\d+/.test(window.location.hash));
  await expect(qa(page, 'automation-dry-run-entity-id')).toBeVisible();

  await qa(page, 'automation-dry-run-entity-id').locator('input').fill('42');
  await qa(page, 'automation-dry-run-test').click();
  await expect(qa(page, 'automation-dry-run-result')).toBeVisible();
  await expect(qa(page, 'automation-dry-run-actions')).toBeVisible();

  await qa(page, 'automation-dry-run-run').click();
  await expect(qa(page, 'automation-run-queued')).toBeVisible();

  await gotoHash(page, '#/crm/automation?tab=logs');
  await expect(qa(page, 'automation-logs-table')).toBeVisible();
  await qa(page, 'automation-log-open-1').click();
  await expect(qa(page, 'automation-log-actions')).toBeVisible();
});

test('admin: priority drag-and-drop sends reorder payload', async ({ page }) => {
  await login(page, 'admin', {
    automationRules: [RECIPIENT_RULE, SECOND_RULE],
  });
  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-priority-1')).toBeVisible();

  const waited = await waitForApiCall(page, '/crm/automation/rules/reorder');
  await dragPriority(page, 1, 2);
  await waited.fulfilled;
  expect(waited.method()).toBe('POST');
  const payload = JSON.parse(waited.postData() ?? '[]') as Array<{ id: number; priority: number }>;
  expect(payload.map((item) => item.id)).toEqual([2, 1]);
});

test('admin: draft autosaves on leave and restores on reopen', async ({ page }) => {
  await login(page, 'admin', { automationRules: [RECIPIENT_RULE] });
  await gotoHash(page, '#/crm/automation/rules/new');
  await expect(qa(page, 'automation-name')).toBeVisible();
  await qa(page, 'automation-name').locator('input').fill('Черновик E2E');

  const waited = await waitForApiCall(page, '/crm/automation/draft');
  await qa(page, 'automation-back').click();
  await waited.fulfilled;
  expect(waited.method()).toBe('PUT');

  await gotoHash(page, '#/crm/automation/rules/new');
  await expect(qa(page, 'automation-draft-banner')).toBeVisible();
  await qa(page, 'automation-draft-restore').click();
  await expect(qa(page, 'automation-name').locator('input')).toHaveValue('Черновик E2E');
});

test('manager: list/test/run only, no mutations; direct POST is 403', async ({ page }) => {
  await login(page, 'manager', { automationRules: [RECIPIENT_RULE] });
  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-rules-table')).toBeVisible();
  await expect(qa(page, 'automation-create')).toHaveCount(0);

  await expect(qa(page, 'automation-rule-test-1')).toBeEnabled();
  await expect(qa(page, 'automation-rule-run-1')).toBeEnabled();
  await expect(qa(page, 'automation-rule-edit-1')).toBeDisabled();
  await expect(qa(page, 'automation-rule-edit-1').locator('xpath=..')).toHaveAttribute(
    'title',
    'Доступно только администратору',
  );
  await expect(qa(page, 'automation-rule-toggle-1')).toBeDisabled();
  await expect(qa(page, 'automation-rule-actions-1')).toHaveCount(0);
  await expect(page.getByText('Удалить', { exact: true })).toHaveCount(0);

  await gotoHash(page, '#/crm/automation/rules/new');
  await expect(qa(page, 'automation-forbidden')).toBeVisible();

  const status = await page.evaluate(async () => {
    const response = await fetch('/finik-api/crm/automation/rules', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ name: 'x', entity: 'deal', event: 'deal.created' }),
    });
    return response.status;
  });
  expect(status).toBe(403);
});

test('dynamic meta: custom field and new action types render without frontend changes; 422 merges into form', async ({ page }) => {
  await login(page, 'admin', { automationRules: [RECIPIENT_RULE] });
  await gotoHash(page, '#/crm/automation/rules/new');
  await expect(qa(page, 'automation-name')).toBeVisible();

  await qa(page, 'conditions-add-condition').click();
  await selectGravityOption(page, 'conditions.0-field', 'Приоритет');
  await selectGravityOption(page, 'conditions.0-value', 'high');

  await selectGravityOption(page, 'actions-add', 'Пользовательское действие');
  await expect(qa(page, 'actions.0.params.note')).toBeVisible();
  await qa(page, 'actions.0.params.note').locator('input').fill('Значение из meta');

  await selectGravityOption(page, 'actions-add', 'Действие с JSON-схемой');
  await expect(qa(page, 'actions.1.params-json')).toBeVisible();

  await qa(page, 'automation-name').locator('input').fill('Серверная ошибка');
  await qa(page, 'automation-save').click();
  await expect(qa(page, 'automation-validation-summary')).toBeVisible();
  await expect(qa(page, 'automation-validation-summary')).toContainText('conditions.0.field');
});

test('keyboard: create button, name field and condition group are keyboard reachable', async ({ page }) => {
  await login(page, 'admin', { automationRules: [RECIPIENT_RULE] });
  await gotoHash(page, '#/crm/automation');
  const create = qa(page, 'automation-create');
  await create.focus();
  await page.keyboard.press('Enter');
  await expect(qa(page, 'automation-name')).toBeVisible();

  await qa(page, 'automation-name').locator('input').focus();
  await page.keyboard.type('Keyboard rule');
  await expect(qa(page, 'automation-name').locator('input')).toHaveValue('Keyboard rule');

  await qa(page, 'conditions-add-condition').focus();
  await page.keyboard.press('Enter');
  await expect(page.getByRole('group', { name: /Корневая группа условий, логика И/ })).toBeVisible();
  await expect(page.getByRole('group', { name: /Условие:/ })).toBeVisible();
});

test('admin: 409 version conflict offers reload or copy-as-new', async ({ page }) => {
  await login(page, 'admin', { automationRules: [RECIPIENT_RULE] });
  await gotoHash(page, '#/crm/automation/rules/1');
  await expect(qa(page, 'automation-name')).toBeVisible();
  await expect(qa(page, 'automation-name').locator('input')).toHaveValue('Правило-получатель');

  // Внешнее изменение: серверная версия становится 2, форма всё ещё ждёт 1.
  await page.evaluate(async () => {
    await fetch('/finik-api/crm/automation/rules/1', {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ version: 1, description: 'Изменено параллельно' }),
    });
  });

  await qa(page, 'automation-name').locator('input').fill('Правило-получатель (локально)');
  await qa(page, 'automation-save').click();
  await expect(qa(page, 'automation-conflict-dialog')).toBeVisible();
  await qa(page, 'automation-conflict-copy').click();
  await page.waitForFunction(() => /#\/crm\/automation\/rules\/\d+/.test(window.location.hash));
  await expect(qa(page, 'automation-name').locator('input')).toHaveValue('Правило-получатель (локально) (копия)');
});

test('admin: duplicate and deactivate from the list', async ({ page }) => {
  await login(page, 'admin', { automationRules: [RECIPIENT_RULE] });
  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-rules-table')).toBeVisible();

  await qa(page, 'automation-rule-menu-1').click();
  await page.getByText('Копировать', { exact: true }).click();
  await page.waitForFunction(() => /#\/crm\/automation\/rules\/\d+/.test(window.location.hash));
  await expect(qa(page, 'automation-name').locator('input')).toHaveValue('Правило-получатель (копия)');
  await expect(page.getByText('Правило скопировано')).toBeVisible();

  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-rule-status-1')).toContainText('Активно');
  await expect(qa(page, 'automation-rule-toggle-1')).toHaveAttribute('role', 'switch');
  await expect(qa(page, 'automation-rule-toggle-1')).toHaveAttribute('aria-checked', 'true');
  await qa(page, 'automation-rule-toggle-1').click();
  const confirm = qa(page, 'confirm-dialog');
  await expect(confirm).toContainText('Выключить правило?');
  await expect(confirm).toContainText('перестанет срабатывать');
  await confirm.getByText('Выключить', { exact: true }).click();
  await expect(qa(page, 'automation-rule-status-1')).toContainText('Выключено');
  await expect(qa(page, 'automation-rule-toggle-1')).toHaveAttribute('aria-checked', 'false');
});

test('admin: delete rule with confirmation', async ({ page }) => {
  await login(page, 'admin', { automationRules: [RECIPIENT_RULE, SECOND_RULE] });
  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-rules-table')).toBeVisible();

  await qa(page, 'automation-rule-menu-1').click();
  await page.getByText('Удалить', { exact: true }).click();
  const confirm = qa(page, 'confirm-dialog');
  await expect(confirm).toContainText('Удалить правило?');
  await confirm.getByText('Удалить', { exact: true }).click();
  await expect(qa(page, 'automation-rule-row-1')).toHaveCount(0);
  await expect(qa(page, 'automation-rule-row-2')).toBeVisible();
});

test('admin: URL filters, debounced search, active count and summary filter', async ({ page }) => {
  await login(page, 'admin', {
    automationRules: [RECIPIENT_RULE, { ...SECOND_RULE, isActive: false }],
  });
  await gotoHash(page, '#/crm/automation?entity=deal&other=keep');
  await expect(qa(page, 'automation-rules-table')).toBeVisible();
  await expect(qa(page, 'automation-active-filters')).toContainText('Активных фильтров: 1');
  await expect(qa(page, 'automation-rule-row-1')).toBeVisible();
  await expect(qa(page, 'automation-rule-row-2')).toHaveCount(0);
  await expect(qa(page, 'automation-summary')).toContainText('Всего: 2');
  await expect(qa(page, 'automation-summary')).toContainText('Активные: 1');
  await expect(qa(page, 'automation-summary')).toContainText('Выключенные: 1');

  const search = qa(page, 'automation-search').locator('input');
  await search.fill('получатель');
  await expect(qa(page, 'automation-active-filters')).toContainText('Активных фильтров: 2');
  await expect
    .poll(() => new URLSearchParams(new URL(page.url()).hash.split('?')[1]).get('search'))
    .toBe('получатель');
  const params = new URLSearchParams(new URL(page.url()).hash.split('?')[1]);
  expect(params.get('other')).toBe('keep');
  expect(params.get('entity')).toBe('deal');

  await expect(qa(page, 'automation-reset-filters')).toBeEnabled();
  await qa(page, 'automation-reset-filters').click();
  await expect(qa(page, 'automation-active-filters')).toContainText('Активных фильтров: 0');
  await expect(qa(page, 'automation-reset-filters')).toBeDisabled();
  await expect(qa(page, 'automation-rule-row-2')).toBeVisible();
  const afterReset = new URLSearchParams(new URL(page.url()).hash.split('?')[1]);
  expect(afterReset.get('other')).toBe('keep');
  expect(afterReset.get('entity')).toBeNull();
  expect(afterReset.get('search')).toBeNull();

  await qa(page, 'automation-summary-active').click();
  await expect(qa(page, 'automation-summary-active')).toHaveAttribute('aria-pressed', 'true');
  await expect(page).toHaveURL(/status=active/);
  await expect(qa(page, 'automation-status-filter')).toContainText('Активные');
  await expect(qa(page, 'automation-rule-row-1')).toBeVisible();
  await expect(qa(page, 'automation-rule-row-2')).toHaveCount(0);

  // Повторный клик по выбранной сводке сбрасывает фильтр статуса.
  await qa(page, 'automation-summary-active').click();
  await expect(qa(page, 'automation-summary-active')).toHaveAttribute('aria-pressed', 'false');
  await expect(qa(page, 'automation-summary-all')).toHaveAttribute('aria-pressed', 'true');
  await expect(page).not.toHaveURL(/status=active/);
  await expect(qa(page, 'automation-status-filter')).toContainText('Все статусы');
  await expect(qa(page, 'automation-rule-row-2')).toBeVisible();
});

test('admin: summary chips are compact, soft-selected and spaced from filters', async ({ page }) => {
  await login(page, 'admin', {
    automationRules: [RECIPIENT_RULE, { ...SECOND_RULE, isActive: false }],
  });
  await page.setViewportSize({ width: 1440, height: 900 });
  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-summary')).toBeVisible();
  await expect(qa(page, 'automation-reset-filters')).toBeDisabled();

  const filterBar = page.locator('[role="search"]').first();
  const filterBox = await filterBar.boundingBox();
  const summaryBox = await qa(page, 'automation-summary').boundingBox();
  if (!filterBox || !summaryBox) throw new Error('Summary/filter blocks are not visible');
  const groupGap = summaryBox.y - (filterBox.y + filterBox.height);
  expect(groupGap).toBeGreaterThanOrEqual(12);
  expect(groupGap).toBeLessThanOrEqual(16);

  const summaryStyle = await qa(page, 'automation-summary').evaluate((element) => {
    const style = getComputedStyle(element);
    return {
      gap: style.columnGap,
      overflow: element.scrollWidth - element.clientWidth,
    };
  });
  expect(summaryStyle.gap).toBe('8px');
  expect(summaryStyle.overflow).toBeLessThanOrEqual(1);

  const chips = await qa(page, 'automation-summary')
    .locator('button')
    .evaluateAll((buttons) =>
      buttons.map((button) => {
        const style = getComputedStyle(button);
        const rect = button.getBoundingClientRect();
        return {
          text: button.textContent?.trim(),
          height: Math.round(rect.height),
          paddingTop: style.paddingTop,
          paddingRight: style.paddingRight,
          paddingBottom: style.paddingBottom,
          paddingLeft: style.paddingLeft,
          radius: style.borderRadius,
          fontSize: style.fontSize,
          lineHeight: style.lineHeight,
          fontWeight: style.fontWeight,
          whiteSpace: style.whiteSpace,
          clipped: button.scrollWidth > button.clientWidth + 1,
        };
      }),
    );
  expect(chips.map((chip) => chip.text)).toEqual([
    'Всего: 2',
    'Активные: 1',
    'Выключенные: 1',
  ]);
  for (const chip of chips) {
    expect(chip.height).toBe(32);
    expect(chip.paddingTop).toBe('6px');
    expect(chip.paddingRight).toBe('10px');
    expect(chip.paddingBottom).toBe('6px');
    expect(chip.paddingLeft).toBe('10px');
    expect(chip.radius).toBe('8px');
    expect(chip.fontSize).toBe('13px');
    expect(chip.lineHeight).toBe('20px');
    expect(chip.fontWeight).toBe('500');
    expect(chip.whiteSpace).toBe('nowrap');
    expect(chip.clipped).toBe(false);
  }

  // Right-side active filters + reset are aligned in the filter row at desktop width.
  const filterBarBox = await filterBar.boundingBox();
  const resetBox = await qa(page, 'automation-reset-filters').boundingBox();
  const countBox = await qa(page, 'automation-active-filters').boundingBox();
  if (!filterBarBox || !resetBox || !countBox) {
    throw new Error('Filter row controls are not visible');
  }
  expect(
    Math.abs(resetBox.x + resetBox.width - (filterBarBox.x + filterBarBox.width)),
  ).toBeLessThanOrEqual(2);
  expect(
    Math.abs(countBox.y + countBox.height / 2 - (resetBox.y + resetBox.height / 2)),
  ).toBeLessThanOrEqual(2);

  const activeChip = qa(page, 'automation-summary-active');
  await activeChip.click();
  await expect(activeChip).toHaveAttribute('aria-pressed', 'true');
  await expect(qa(page, 'automation-summary-all')).toHaveAttribute('aria-pressed', 'false');
  await expect(qa(page, 'automation-reset-filters')).toBeEnabled();
  const selectedStyle = await activeChip.evaluate((element) => {
    const style = getComputedStyle(element);
    return {
      backgroundColor: style.backgroundColor,
      color: style.color,
      fontWeight: style.fontWeight,
    };
  });
  // Restrained info tint, not the solid primary brand blue of «Создать правило».
  expect(selectedStyle.backgroundColor).not.toBe('rgb(37, 99, 235)');
  expect(selectedStyle.color).not.toBe('rgb(255, 255, 255)');
  expect(selectedStyle.fontWeight).toBe('500');

  await activeChip.click();
  await expect(activeChip).toHaveAttribute('aria-pressed', 'false');
  await expect(qa(page, 'automation-summary-all')).toHaveAttribute('aria-pressed', 'true');

  await activeChip.click();
  await qa(page, 'automation-reset-filters').click();
  await expect(qa(page, 'automation-active-filters')).toContainText('Активных фильтров: 0');
  await expect(qa(page, 'automation-reset-filters')).toBeDisabled();
  await expect(qa(page, 'automation-summary-all')).toHaveAttribute('aria-pressed', 'true');
  await expect(activeChip).toHaveAttribute('aria-pressed', 'false');
});

test('admin: CRM pagination matches contacts and syncs page/perPage with URL', async ({ page }) => {
  const automationRules = makePaginationRules(60);
  const contacts = Array.from({ length: 60 }, (_, index) => ({
    id: index + 1,
    fullName: `Контакт ${String(index + 1).padStart(2, '0')}`,
  }));
  await login(page, 'admin', { automationRules, contacts });
  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-rules-table')).toBeVisible();

  const crmNav = qa(page, 'automation-pagination').locator(
    '[role="navigation"][aria-label="Постраничная навигация"]',
  );
  await expect(crmNav).toBeVisible();
  await expect(crmNav.getByRole('status')).toHaveText('Найдено: 60');
  const crmSnapshot = await paginationSnapshot(crmNav);
  expect(crmSnapshot.order).toEqual({
    totalIsFirst: true,
    controlsIsLast: true,
    totalBeforeControls: true,
  });
  expect(crmSnapshot.total).toMatchObject({
    tag: 'SPAN',
    role: 'status',
    text: 'Найдено: 60',
  });
  expect(crmSnapshot.bounds).toEqual({
    firstDisabled: true,
    prevDisabled: true,
    nextDisabled: false,
  });
  expect(crmSnapshot.noOverflow).toBe(true);
  expect(Math.abs(crmSnapshot.alignment.totalLeftOffset - 16)).toBeLessThanOrEqual(1);
  expect(Math.abs(crmSnapshot.alignment.controlsRightOffset - 16)).toBeLessThanOrEqual(1);

  await gotoHash(page, '#/contacts');
  await expect(qa(page, 'contacts-table')).toBeVisible();
  const contactsNav = page.locator(
    '[role="navigation"][aria-label="Постраничная навигация"]',
  );
  await expect(contactsNav).toBeVisible();
  await expect(contactsNav.getByRole('status')).toHaveText('Найдено: 60');
  const contactsSnapshot = await paginationSnapshot(contactsNav);
  expect(contactsSnapshot.order).toEqual(crmSnapshot.order);
  expect(contactsSnapshot.noOverflow).toBe(true);
  // Exact parity with contacts: footer paddings/border, nav layout, total
  // typography, button/sizer sizes, radii and alignment offsets.
  expect(crmSnapshot).toEqual(contactsSnapshot);

  // Behavior on contacts: next enables previous and loads the next slice.
  await contactsNav.locator('[data-qa="pagination-button-next"]').click();
  await expect(qa(page, 'contacts-table')).toContainText('Контакт 26');
  await expect(contactsNav.locator('[data-qa="pagination-button-previous"]')).toBeEnabled();

  // Back to CRM: page/perPage URL sync and disabled bounds.
  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-rule-row-1')).toBeVisible();
  await qa(page, 'pagination-button-next').click();
  await expect(qa(page, 'automation-rule-row-51')).toBeVisible();
  await expect(page).toHaveURL(/[?&]page=2(?:&|$)/);
  await expect(qa(page, 'pagination-button-next')).toBeDisabled();
  await expect(qa(page, 'pagination-button-previous')).toBeEnabled();
  await qa(page, 'pagination-button-previous').click();
  await expect(qa(page, 'automation-rule-row-1')).toBeVisible();
  await expect
    .poll(() => new URLSearchParams(new URL(page.url()).hash.split('?')[1]).get('page'))
    .toBeNull();

  // Shared perPage options; changing perPage resets to page 1.
  await qa(page, 'pagination-page-sizer').click();
  const listbox = page.locator('[role="listbox"]');
  await expect(listbox).toBeVisible();
  for (const option of ['20', '50', '100', '200']) {
    await expect(
      listbox.getByRole('option', { name: option, exact: true }),
    ).toBeVisible();
  }
  await listbox.getByRole('option', { name: '20', exact: true }).click({ force: true });
  await expect(listbox).toBeHidden({ timeout: 3000 }).catch(() => {});
  await expect
    .poll(() => new URLSearchParams(new URL(page.url()).hash.split('?')[1]).get('perPage'))
    .toBe('20');
  let params = new URLSearchParams(new URL(page.url()).hash.split('?')[1]);
  expect(params.get('page')).toBeNull();
  await expect(qa(page, 'automation-rule-row-1')).toBeVisible();

  // Status filter resets page to 1 while keeping perPage.
  await qa(page, 'pagination-button-next').click();
  await expect(qa(page, 'automation-rule-row-21')).toBeVisible();
  expect(new URLSearchParams(new URL(page.url()).hash.split('?')[1]).get('page')).toBe('2');
  await qa(page, 'automation-summary-active').click();
  await expect(qa(page, 'automation-summary-active')).toHaveAttribute('aria-pressed', 'true');
  await expect
    .poll(() => new URLSearchParams(new URL(page.url()).hash.split('?')[1]).get('status'))
    .toBe('active');
  params = new URLSearchParams(new URL(page.url()).hash.split('?')[1]);
  expect(params.get('page')).toBeNull();
  expect(params.get('perPage')).toBe('20');
  await qa(page, 'automation-reset-filters').click();
  await expect(qa(page, 'automation-reset-filters')).toBeDisabled();

  // Debounced search resets page to 1.
  await qa(page, 'pagination-button-next').click();
  await expect(qa(page, 'automation-rule-row-21')).toBeVisible();
  await qa(page, 'automation-search').locator('input').fill('Правило 5');
  await expect
    .poll(
      () => new URLSearchParams(new URL(page.url()).hash.split('?')[1]).get('search'),
      { timeout: 5000 },
    )
    .toBe('Правило 5');
  params = new URLSearchParams(new URL(page.url()).hash.split('?')[1]);
  expect(params.get('page')).toBeNull();
  expect(params.get('perPage')).toBe('20');

  // Direct URL restore and browser back/forward via hash navigation.
  await gotoHash(page, '#/crm/automation?page=3&perPage=20');
  await expect(qa(page, 'automation-rule-row-41')).toBeVisible();
  await expect(qa(page, 'pagination-button-next')).toBeDisabled();
  await expect(qa(page, 'pagination-button-previous')).toBeEnabled();
  expect(new URLSearchParams(new URL(page.url()).hash.split('?')[1]).get('page')).toBe('3');

  await page.evaluate(() => {
    window.location.hash = '#/crm/automation?page=2&perPage=20';
  });
  await expect(qa(page, 'automation-rule-row-21')).toBeVisible();
  await page.goBack();
  await expect(qa(page, 'automation-rule-row-41')).toBeVisible();
  await expect
    .poll(() => new URLSearchParams(new URL(page.url()).hash.split('?')[1]).get('page'))
    .toBe('3');
});

test('admin: dry-run drawer and manual run quick actions', async ({ page }) => {
  await login(page, 'admin', { automationRules: [RECIPIENT_RULE] });
  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-rules-table')).toBeVisible();

  const testButton = qa(page, 'automation-rule-test-1');
  await testButton.click();
  await expect(qa(page, 'automation-test-drawer')).toBeVisible();
  await expect(qa(page, 'automation-dry-run-empty')).toBeVisible();
  await expect(qa(page, 'automation-dry-run-test')).toBeDisabled();

  await qa(page, 'automation-dry-run-entity-id').locator('input').fill('42');
  await qa(page, 'automation-dry-run-test').click();
  await expect(qa(page, 'automation-dry-run-result')).toBeVisible();
  await expect(qa(page, 'automation-dry-run-actions')).toBeVisible();
  await expect(qa(page, 'automation-dry-run-conditions')).toBeVisible();

  await page.keyboard.press('Escape');
  await expect(qa(page, 'automation-test-drawer')).toBeHidden();
  await expect(testButton).toBeFocused();

  await qa(page, 'automation-rule-run-1').click();
  await expect(qa(page, 'automation-run-dialog')).toBeVisible();
  await qa(page, 'automation-run-entity-id').locator('input').fill('42');
  await qa(page, 'automation-run-submit').click();
  await expect(qa(page, 'automation-run-job-id')).toBeVisible();
});

test('admin: keyboard reorder via overflow menu announces new position', async ({ page }) => {
  await login(page, 'admin', { automationRules: [RECIPIENT_RULE, SECOND_RULE] });
  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-priority-1')).toBeVisible();

  const waited = await waitForApiCall(page, '/crm/automation/rules/reorder');
  await qa(page, 'automation-rule-menu-1').click();
  await page.getByText('Переместить ниже', { exact: true }).click();
  await waited.fulfilled;
  expect(waited.method()).toBe('POST');
  const payload = JSON.parse(waited.postData() ?? '[]') as Array<{ id: number; priority: number }>;
  expect(payload.map((item) => item.id)).toEqual([2, 1]);
  await expect(qa(page, 'automation-reorder-announcement')).toContainText(
    'перемещено на позицию 2',
  );
});

test('admin: first-run empty state offers create and templates', async ({ page }) => {
  await login(page, 'admin', { automationRules: [] });
  await gotoHash(page, '#/crm/automation');
  await expect(page.getByText('Правил пока нет')).toBeVisible();
  await expect(qa(page, 'automation-create-empty')).toBeVisible();
  await expect(qa(page, 'automation-open-templates')).toBeVisible();
  await qa(page, 'automation-create-empty').click();
  await expect(qa(page, 'automation-name')).toBeVisible();
});

test('admin: list error state offers retry', async ({ page }) => {
  await login(page, 'admin', { automationRulesError: true });
  await gotoHash(page, '#/crm/automation');
  await expect(page.getByText('Не удалось загрузить данные')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Повторить' })).toBeVisible();
});

test('admin: conditions expand, demo prefix extraction and labeled metadata', async ({ page }) => {
  await login(page, 'admin', { automationRules: [CONDITIONED_RULE] });
  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-rules-table')).toBeVisible();

  const title = qa(page, 'automation-rule-open-3');
  await expect(title).toHaveText('Крупная сделка');
  await expect(title).toHaveAttribute('title', 'CRM: Демо-правило: Крупная сделка');
  await expect(qa(page, 'automation-rule-demo-3')).toHaveText('Демо');
  const description = qa(page, 'automation-rule-description-3');
  await expect(description).toContainText('Длинное описание правила');
  await expect(description).toHaveAttribute(
    'title',
    'Длинное описание правила для проверки раскрытия и подсказки в списке.',
  );
  await expect(qa(page, 'automation-rule-conditions-3')).toHaveText('Условий: 1');
  await expect(qa(page, 'automation-rule-actions-count-3')).toHaveText('Действий: 2');

  const authorDate = qa(page, 'automation-rule-author-date-3');
  await expect(authorDate).toContainText('Автор: Абрамов Алексей');
  await expect(authorDate).toContainText('Изменено: 01.12.2026');
  await expect(authorDate.locator('a')).toHaveAttribute('href', '#/profile');

  const expand = qa(page, 'automation-rule-expand-3');
  await expect(expand).toHaveAttribute('aria-expanded', 'false');
  await expect(expand).toHaveAttribute('aria-controls', 'automation-rule-detail-3');
  await expand.click();
  await expect(expand).toHaveAttribute('aria-expanded', 'true');
  const detail = qa(page, 'automation-rule-detail-3');
  await expect(detail).toBeVisible();
  await expect(detail).toContainText('Длинное описание правила для проверки раскрытия');
  await expect(detail).toContainText('Сумма (копейки) больше 100000');
  await expect(detail).toContainText('Создать задачу (title: Позвонить клиенту)');
  await expect(detail).toContainText('Отложить выполнение (hours: 2)');
  await expect(detail).not.toContainText('create_task');
});

test('admin: zero-conditions badge has tooltip', async ({ page }) => {
  await login(page, 'admin', { automationRules: [RECIPIENT_RULE] });
  await gotoHash(page, '#/crm/automation');
  const badge = qa(page, 'automation-rule-conditions-1');
  await expect(badge).toHaveText('Без условий');
  await expect(badge).toHaveAttribute('title', 'Правило выполняется для всех событий сущности');
});

test('admin: keyboard reorder via drag handle arrow announces position', async ({ page }) => {
  await login(page, 'admin', { automationRules: [RECIPIENT_RULE, SECOND_RULE] });
  await gotoHash(page, '#/crm/automation');
  const handle = qa(page, 'automation-priority-1').locator('button');
  await expect(handle).toBeVisible();
  await handle.focus();
  const waited = await waitForApiCall(page, '/crm/automation/rules/reorder');
  await page.keyboard.press('ArrowDown');
  await waited.fulfilled;
  expect(waited.method()).toBe('POST');
  const payload = JSON.parse(waited.postData() ?? '[]') as Array<{ id: number; priority: number }>;
  expect(payload.map((item) => item.id)).toEqual([2, 1]);
  await expect(qa(page, 'automation-reorder-announcement')).toContainText(
    'перемещено на позицию 2',
  );
});

test('admin: responsive breakpoints keep table/scroll/cards without page overflow', async ({ page }) => {
  await login(page, 'admin', { automationRules: [RECIPIENT_RULE, SECOND_RULE, CONDITIONED_RULE] });
  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-rules-table')).toBeVisible();

  const pageOverflow = () =>
    page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  const expectSummaryAndPaginationFit = async () => {
    const summary = await qa(page, 'automation-summary').evaluate((element) => {
      const style = getComputedStyle(element);
      return {
        gap: style.columnGap,
        overflow: element.scrollWidth - element.clientWidth,
        clipped: Array.from(element.querySelectorAll('button')).some(
          (button) => button.scrollWidth > button.clientWidth + 1,
        ),
      };
    });
    expect(summary.gap).toBe('8px');
    expect(summary.overflow).toBeLessThanOrEqual(1);
    expect(summary.clipped).toBe(false);

    const pagination = await qa(page, 'automation-pagination').evaluate((element) => {
      const nav = element.querySelector<HTMLElement>('[role="navigation"]');
      return {
        footerOverflow: element.scrollWidth - element.clientWidth,
        navOverflow: nav ? nav.scrollWidth - nav.clientWidth : 0,
        visible: element.getBoundingClientRect().width > 0,
        total: element.querySelector('[role="status"]')?.textContent?.trim(),
      };
    });
    expect(pagination.footerOverflow).toBeLessThanOrEqual(1);
    expect(pagination.navOverflow).toBeLessThanOrEqual(1);
    expect(pagination.visible).toBe(true);
    expect(pagination.total).toBe('Найдено: 3');
  };

  // 1280: таблица, липкая шапка, без горизонтального переполнения страницы.
  await page.setViewportSize({ width: 1280, height: 900 });
  await expect(qa(page, 'automation-rules-table')).toBeVisible();
  await expect(qa(page, 'automation-rules-cards')).toHaveCount(0);
  expect(await pageOverflow()).toBeLessThanOrEqual(1);
  const headerPosition = await qa(page, 'automation-rules-table')
    .locator('thead th')
    .first()
    .evaluate((el) => getComputedStyle(el).position);
  expect(headerPosition).toBe('sticky');
  await expectSummaryAndPaginationFit();
  const chipMetrics = await qa(page, 'automation-summary').locator('button').evaluateAll((buttons) =>
    buttons.map((button) => {
      const style = getComputedStyle(button);
      return {
        height: Math.round(button.getBoundingClientRect().height),
        radius: style.borderRadius,
        padding: `${style.paddingTop} ${style.paddingRight}`,
        fontSize: style.fontSize,
        lineHeight: style.lineHeight,
        fontWeight: style.fontWeight,
        whiteSpace: style.whiteSpace,
        clipped: button.scrollWidth > button.clientWidth + 1,
      };
    }),
  );
  expect(new Set(chipMetrics.map((item) => item.height)).size).toBe(1);
  expect(new Set(chipMetrics.map((item) => item.radius)).size).toBe(1);
  expect(new Set(chipMetrics.map((item) => item.padding)).size).toBe(1);
  expect(chipMetrics.every((item) => item.height === 32)).toBe(true);
  expect(chipMetrics.every((item) => item.radius === '8px')).toBe(true);
  expect(chipMetrics.every((item) => item.padding === '6px 10px')).toBe(true);
  expect(chipMetrics.every((item) => item.fontSize === '13px')).toBe(true);
  expect(chipMetrics.every((item) => item.lineHeight === '20px')).toBe(true);
  expect(chipMetrics.every((item) => item.fontWeight === '500')).toBe(true);
  expect(chipMetrics.every((item) => item.whiteSpace === 'nowrap' && !item.clipped)).toBe(true);

  // 1024 и 768: таблица со скроллом внутри карточки и липкой первой колонкой.
  for (const width of [1024, 768]) {
    await page.setViewportSize({ width, height: 900 });
    await expect(qa(page, 'automation-rules-table')).toBeVisible();
    await expect(qa(page, 'automation-rules-cards')).toHaveCount(0);
    expect(await pageOverflow()).toBeLessThanOrEqual(1);
    await expectSummaryAndPaginationFit();
    const sticky = await qa(page, 'automation-rules-table')
      .locator('thead th')
      .first()
      .evaluate((el) => getComputedStyle(el).position);
    expect(sticky).toBe('sticky');
    const scrollable = await qa(page, 'automation-rule-row-1')
      .evaluate((row) => {
        const wrapper = row.closest('table')?.parentElement;
        return wrapper ? wrapper.scrollWidth > wrapper.clientWidth : false;
      });
    expect(scrollable).toBe(true);
  }

  // 375: карточки, крупные touch-target'ы, сводка и фильтры без обрезки/overflow.
  await page.setViewportSize({ width: 375, height: 812 });
  await expect(qa(page, 'automation-rules-cards')).toBeVisible();
  await expect(qa(page, 'automation-rules-table')).toHaveCount(0);
  expect(await pageOverflow()).toBeLessThanOrEqual(1);
  await expectSummaryAndPaginationFit();
  const touchTargets = await page
    .locator('[data-qa="automation-rules-cards"] button')
    .evaluateAll((buttons) =>
      buttons.map((button) => {
        const rect = button.getBoundingClientRect();
        return { width: Math.round(rect.width), height: Math.round(rect.height) };
      }),
    );
  expect(touchTargets.length).toBeGreaterThan(0);
  expect(touchTargets.every((item) => item.height >= 44 && item.width >= 44)).toBe(true);
  const mobileChips = await qa(page, 'automation-summary').locator('button').evaluateAll((buttons) =>
    buttons.map((button) => ({
      clipped: button.scrollWidth > button.clientWidth + 1,
      visible: button.getBoundingClientRect().width > 0,
    })),
  );
  expect(mobileChips.every((item) => item.visible && !item.clipped)).toBe(true);
});

test.describe('mobile', () => {
  test.use({ viewport: { width: 390, height: 844 } });

  test('admin: rules render as cards with same actions and open drawer', async ({ page }) => {
    await login(page, 'admin', { automationRules: [RECIPIENT_RULE, SECOND_RULE] });
    await gotoHash(page, '#/crm/automation');
    await expect(qa(page, 'automation-rules-cards')).toBeVisible();
    await expect(qa(page, 'automation-rules-table')).toHaveCount(0);
    const card = qa(page, 'automation-rule-card-1');
    await expect(card).toBeVisible();
    await expect(card).toContainText('Без условий');
    await expect(card).toContainText('Действий: 1');
    await expect(card).toContainText('Автор: Абрамов Алексей');
    await expect(qa(page, 'automation-rule-test-1')).toBeVisible();
    await expect(qa(page, 'automation-rule-run-1')).toBeVisible();
    await expect(qa(page, 'automation-rule-edit-1')).toBeVisible();
    await expect(qa(page, 'automation-rule-toggle-1')).toBeVisible();

    await qa(page, 'automation-rule-test-1').click();
    await expect(qa(page, 'automation-test-drawer')).toBeVisible();
    await qa(page, 'automation-test-drawer-close').click();
    await expect(qa(page, 'automation-test-drawer')).toBeHidden();
  });
});
