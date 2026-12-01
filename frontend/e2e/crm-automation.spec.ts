/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test, type Page } from '@playwright/test';
import { login, qa, selectGravityOption } from './support/ui';
import { waitForApiCall } from './support/api-mock';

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

  await qa(page, 'automation-rule-actions-1').click();
  await expect(page.getByText('Тест', { exact: true })).toBeVisible();
  await expect(page.getByText('Запустить', { exact: true })).toBeVisible();
  await expect(page.getByText('Удалить', { exact: true })).toHaveCount(0);
  await page.keyboard.press('Escape');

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

  await qa(page, 'automation-rule-actions-1').locator('button').first().click();
  await page.getByText('Дублировать', { exact: true }).click();
  await page.waitForFunction(() => /#\/crm\/automation\/rules\/\d+/.test(window.location.hash));
  await expect(qa(page, 'automation-name').locator('input')).toHaveValue('Правило-получатель (копия)');

  await gotoHash(page, '#/crm/automation');
  await expect(qa(page, 'automation-rule-status-1')).toContainText('Активно');
  await qa(page, 'automation-rule-actions-1').locator('button').first().click();
  await page.getByText('Выключить', { exact: true }).click();
  await expect(qa(page, 'automation-rule-status-1')).toContainText('Выключено');
});
