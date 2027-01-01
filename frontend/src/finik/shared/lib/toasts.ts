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

import { createElement } from 'react';
import { toaster } from '@gravity-ui/uikit/toaster-singleton';

/**
 * Toast helpers over the Gravity UI toaster singleton.
 * `<ToasterComponent />` must be mounted once (see app providers).
 */

const AUTO_HIDING_MS = 5000;

export function notifySuccess(title: string, content?: string): void {
  toaster.add({
    name: `success-${Date.now()}-${Math.random()}`,
    title,
    content,
    theme: 'success',
    autoHiding: AUTO_HIDING_MS,
  });
}

/** Успешный тост со ссылкой на сформированный файл/документ. */
export function notifySuccessLink(
  title: string,
  content: string | undefined,
  link: { label: string; href: string },
): void {
  const children = [];
  if (content) {
    children.push(createElement('div', { key: 'text' }, content));
  }
  children.push(
    createElement(
      'a',
      {
        key: 'link',
        href: link.href,
        style: { color: 'inherit', textDecoration: 'underline' },
      },
      link.label,
    ),
  );
  toaster.add({
    name: `success-link-${Date.now()}-${Math.random()}`,
    title,
    content: createElement('div', null, ...children),
    theme: 'success',
    autoHiding: AUTO_HIDING_MS + 4000,
    isClosable: true,
  });
}

export function notifyError(title: string, content?: string): void {
  toaster.add({
    name: `error-${Date.now()}-${Math.random()}`,
    title,
    content,
    theme: 'danger',
    autoHiding: AUTO_HIDING_MS + 2000,
    isClosable: true,
  });
}

export function notifyWarning(title: string, content?: string): void {
  toaster.add({
    name: `warning-${Date.now()}-${Math.random()}`,
    title,
    content,
    theme: 'warning',
    autoHiding: AUTO_HIDING_MS + 2000,
    isClosable: true,
  });
}

/** Error with a link-action to the existing document templates settings tab. */
export function notifyTemplateRequired(title: string, content: string, onOpen: () => void): void {
  toaster.add({
    name: `template-required-${Date.now()}-${Math.random()}`,
    title,
    content,
    theme: 'warning',
    autoHiding: false,
    isClosable: true,
    actions: [{ label: 'Открыть шаблоны', onClick: onOpen, removeAfterClick: true }],
  });
}

/** HTTP 409 — conflicting operation (deletion with dependencies, transfer edits). */
export function notifyConflict(message: string): void {
  toaster.add({
    name: `conflict-${Date.now()}-${Math.random()}`,
    title: 'Операция невозможна',
    content: message,
    theme: 'warning',
    autoHiding: AUTO_HIDING_MS + 2000,
    isClosable: true,
  });
}
