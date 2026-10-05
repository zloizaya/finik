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

/**
 * Клик по интерактивному элементу внутри строки таблицы.
 *
 * `Table` из @gravity-ui/uikit вешает `onRowClick` на `<tr>`, поэтому клик по
 * кнопке действий (`DropdownMenu`), ссылке или полю ввода всплывает до строки и
 * открывает карточку/модалку поверх выпадающего меню. Меню оказывается под
 * veil оверлея и не нажимается.
 */
const INTERACTIVE_SELECTOR = [
  'a',
  'button',
  'input',
  'select',
  'textarea',
  'label',
  '[role="button"]',
  '[role="menuitem"]',
  '[role="option"]',
  '[contenteditable="true"]',
].join(', ');

/** True, если событие пришло из интерактивного элемента — обработчик строки его игнорирует. */
export function isInteractiveRowClick(event: { target: EventTarget | null }): boolean {
  return event.target instanceof Element && Boolean(event.target.closest(INTERACTIVE_SELECTOR));
}