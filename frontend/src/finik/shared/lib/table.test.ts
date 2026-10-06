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
import { isInteractiveRowClick } from './table';

function clickOn(markup: string): boolean {
  const root = document.createElement('div');
  root.innerHTML = markup;
  const target = root.querySelector('[data-target]') ?? root.firstElementChild;
  return isInteractiveRowClick({ target });
}

describe('isInteractiveRowClick', () => {
  it('detects clicks on interactive elements inside a table row', () => {
    expect(clickOn('<button data-target>…</button>')).toBe(true);
    expect(clickOn('<a data-target href="#">link</a>')).toBe(true);
    expect(clickOn('<input data-target />')).toBe(true);
    expect(clickOn('<select data-target></select>')).toBe(true);
    expect(clickOn('<textarea data-target></textarea>')).toBe(true);
    expect(clickOn('<label data-target></label>')).toBe(true);
    expect(clickOn('<div role="button" data-target></div>')).toBe(true);
    expect(clickOn('<div role="menuitem" data-target></div>')).toBe(true);
    expect(clickOn('<div role="option" data-target></div>')).toBe(true);
    expect(clickOn('<div contenteditable="true" data-target></div>')).toBe(true);
  });

  it('detects clicks on a child of an interactive element (icon inside a button)', () => {
    expect(clickOn('<button><svg data-target></svg></button>')).toBe(true);
    expect(clickOn('<button><span data-target>×</span></button>')).toBe(true);
  });

  it('ignores clicks on plain cell content — the row handler must react', () => {
    expect(clickOn('<td data-target>ООО Ромашка</td>')).toBe(false);
    expect(clickOn('<td><span data-target>1 000,00 ₽</span></td>')).toBe(false);
    expect(clickOn('<div data-target>текст</div>')).toBe(false);
  });

  it('handles null targets (event after node removal)', () => {
    expect(isInteractiveRowClick({ target: null })).toBe(false);
  });
});
