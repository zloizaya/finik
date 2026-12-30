/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { notifyError, notifySuccess } from '../../../shared/lib/toasts';

function legacyCopyText(text: string): boolean {
  if (typeof document === 'undefined' || typeof document.execCommand !== 'function') {
    return false;
  }
  const textarea = document.createElement('textarea');
  textarea.value = text;
  textarea.setAttribute('readonly', '');
  textarea.style.position = 'fixed';
  textarea.style.opacity = '0';
  textarea.style.pointerEvents = 'none';
  document.body.appendChild(textarea);
  textarea.select();
  let copied = false;
  try {
    copied = document.execCommand('copy');
  } catch {
    copied = false;
  }
  document.body.removeChild(textarea);
  return copied;
}

async function writeToClipboard(text: string): Promise<boolean> {
  if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
    try {
      await navigator.clipboard.writeText(text);
      return true;
    } catch {
      // Ниже — legacy-фолбэк для небезопасного контекста/запрета clipboard.
    }
  }
  return legacyCopyText(text);
}

/** Копирует текст в буфер обмена и показывает тост результата. */
export async function copyAuditText(text: string, successTitle: string): Promise<void> {
  if (await writeToClipboard(text)) {
    const preview = text.length > 60 ? `${text.slice(0, 60)}…` : text;
    notifySuccess(successTitle, preview);
    return;
  }
  notifyError('Не удалось скопировать', 'Выделите значение и скопируйте вручную');
}
