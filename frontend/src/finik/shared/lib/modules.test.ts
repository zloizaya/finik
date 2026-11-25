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

import { describe, expect, it } from 'vitest';
import { isModuleEnabled } from '../../entities/module';
import { visibleNavItems } from '../../app/nav-config';
import type { SectionKey } from '../../features/auth/model/auth-store';

const grants = (sections: SectionKey[]) =>
  Object.fromEntries(sections.map((section) => [section, true])) as Record<
    SectionKey,
    boolean | undefined
  >;

describe('module visibility helpers', () => {
  it('treats a missing module key as enabled', () => {
    expect(isModuleEnabled(undefined, 'counterparty')).toBe(true);
    expect(isModuleEnabled({}, 'counterparty')).toBe(true);
    expect(isModuleEnabled({ counterparty: false }, 'counterparty')).toBe(false);
    expect(isModuleEnabled({ counterparty: true }, 'counterparty')).toBe(true);
  });

  it('hides nav items of disabled modules', () => {
    const allowed = grants(['counterparties', 'deals']);

    const enabled = visibleNavItems(allowed, {});
    expect(enabled.some((item) => item.route === 'counterparties')).toBe(true);
    expect(enabled.some((item) => item.route === 'deals')).toBe(true);

    const disabled = visibleNavItems(allowed, { counterparty: false });
    expect(disabled.some((item) => item.route === 'counterparties')).toBe(false);
    expect(disabled.some((item) => item.route === 'deals')).toBe(true);
  });
});
