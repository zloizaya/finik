/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export interface TaxCalendarGenerateResult {
  year?: number;
  created: number;
  skipped: number;
  reason?: string | null;
}

export interface TaxCalendarGenerateNotification {
  tone: 'success' | 'error';
  title: string;
  content: string;
}

/** Текст уведомления после генерации налогового календаря. */
export function taxCalendarGenerateNotification(
  result: TaxCalendarGenerateResult,
): TaxCalendarGenerateNotification {
  const created = Math.max(0, result.created);
  const skipped = Math.max(0, result.skipped);

  if (created === 0 && skipped === 0) {
    if (result.reason === 'no_active_profiles') {
      return {
        tone: 'error',
        title: 'Календарь не сформирован',
        content: 'Настройте налоговый профиль и сгенерируйте правила налогового календаря',
      };
    }
    return {
      tone: 'error',
      title: 'Календарь не сформирован',
      content: 'Нет активных правил налогового календаря',
    };
  }
  if (created === 0) {
    return {
      tone: 'success',
      title: 'Календарь уже сформирован',
      content: `Все обязательства уже есть (пропущено: ${skipped})`,
    };
  }
  return {
    tone: 'success',
    title: 'Календарь сгенерирован',
    content: skipped > 0 ? `Создано: ${created}, пропущено: ${skipped}` : `Создано: ${created}`,
  };
}
