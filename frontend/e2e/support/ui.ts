/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { expect, type Locator, type Page } from '@playwright/test';
import { DEMO_ACCOUNTS, installApiMock, type ApiMockOptions, type DemoRole } from './api-mock';

/** Имя пользователя в навбаре по роли (first + last из моков). */
const ROLE_DISPLAY: Record<DemoRole, string> = {
  admin: 'Абрамов Алексей',
  manager: 'Борисов Борис',
  accountant: 'Волков Виктор',
};

/** Входит в систему за указанную роль и ждёт дашборд. */
export async function login(page: Page, role: DemoRole, options: ApiMockOptions = {}): Promise<void> {
  await installApiMock(page, role, options);
  const account = DEMO_ACCOUNTS[role];
  await page.goto('/#/login');
  await page.locator('[data-qa="login-input"] input').fill(account.email);
  await page.locator('[data-qa="login-password"] input').fill(account.password);
  await page.locator('[data-qa="login-submit"]').click();
  await page.waitForURL((url) => url.hash === '#/' || url.hash === '#');
  await expect(page.locator('[data-qa="navbar-profile"]')).toContainText(ROLE_DISPLAY[role]);
}

/** Триггер Gravity Select/TreeSelect: data-qa на кнопке или на корневой обёртке. */
function gravityTrigger(root: Page | Locator, qa: string): Locator {
  return root
    .locator(
      `[data-qa="${qa}"][role="combobox"], [data-qa="${qa}"] [role="combobox"]`,
    )
    .first();
}

/** Выбрать значение в Gravity Select по data-qa триггера и подписи пункта. */
export async function selectGravityOption(page: Page, qa: string, label: string, scope?: Locator): Promise<void> {
  const root = scope ?? page;
  const trigger = gravityTrigger(root, qa);
  await expect(trigger).toBeVisible();
  const listbox = page.locator('[role="listbox"]').filter({ visible: true });
  for (let attempt = 0; attempt < 3; attempt++) {
    await trigger.click();
    await expect(listbox).toBeVisible();
    const option = listbox.locator('[role="option"]', { hasText: label }).first();
    try {
      // Force: у Gravity-списков hover перерисовывает пункты, из-за чего обычный
      // click может вечно ловить «element was detached from the DOM».
      await option.click({ force: true, timeout: 5000 });
      // Gravity иногда оставляет listbox открытым после программного клика:
      // ждём закрытия, иначе следующий контрол может быть перекрыт оверлеем.
      await expect(listbox).toBeHidden({ timeout: 3000 }).catch(() => {});
      return;
    } catch {
      await page.keyboard.press('Escape');
      await expect(listbox).toBeHidden({ timeout: 2000 }).catch(() => {});
    }
  }
  throw new Error(`Не удалось выбрать пункт "${label}" в Gravity Select [data-qa="${qa}"]`);
}

/** Открыть Gravity Select и проверить наличие/отсутствие пункта. */
export async function expectGravityOptions(
  page: Page,
  qa: string,
  expected: string[],
  missing: string[],
  scope?: Locator,
): Promise<void> {
  const root = scope ?? page;
  const trigger = gravityTrigger(root, qa);
  await trigger.click();
  const listbox = page.locator('[role="listbox"]').filter({ visible: true });
  await expect(listbox).toBeVisible();
  for (const label of expected) {
    await expect(listbox.locator('[role="option"]', { hasText: label }).first()).toBeVisible();
  }
  for (const label of missing) {
    await expect(listbox.getByRole('option', { name: new RegExp(`^${label}$`, 'i') })).toHaveCount(0);
  }
  await page.keyboard.press('Escape');
}

/** Обвязка страницы для дашбордных спеко (после login). */
export function qa(page: Page, name: string): Locator {
  return page.locator(`[data-qa="${name}"]`);
}