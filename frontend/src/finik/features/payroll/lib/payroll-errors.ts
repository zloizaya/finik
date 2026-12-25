/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { ApiError } from '../../../shared/api/http-client';

export type PayrollSetupTab = 'policies' | 'calendar';

export interface HumanPayrollError {
  title: string;
  message: string;
  setupTab?: PayrollSetupTab;
}

/**
 * Преобразует ошибки API ФОТ в человеческие сообщения и подсказывает,
 * какую вкладку настроек открыть (политики или производственный календарь).
 */
export function humanizePayrollError(
  error: unknown,
  fallbackTitle = 'Не удалось выполнить операцию',
): HumanPayrollError {
  if (error instanceof ApiError) {
    const code = typeof error.details['code'] === 'string' ? error.details['code'] : undefined;
    if (code === 'payroll_policy_missing') {
      return {
        title: 'Не настроена политика ФОТ',
        message:
          'На выбранную дату не действует политика ФОТ. Откройте вкладку «Политики», создайте или активируйте политику с подходящей датой начала действия — после этого расчёт станет доступен.',
        setupTab: 'policies',
      };
    }
    if (code === 'production_calendar_missing') {
      const year = error.details['year'];
      const yearText = typeof year === 'number' && Number.isFinite(year) ? ` на ${year} год` : '';
      return {
        title: 'Не заполнен производственный календарь',
        message: `Производственный календарь${yearText} не настроен. Откройте вкладку «Календарь», заполните год по эталонной базе или отредактируйте дни — после этого расчёт станет доступен.`,
        setupTab: 'calendar',
      };
    }
    if (code === 'calendar_base_missing') {
      return {
        title: 'Эталонная база календаря не настроена',
        message:
          'Для выбранного года нет эталонной базы календаря. Заполните календарь вручную во вкладке «Календарь» и сохраните.',
        setupTab: 'calendar',
      };
    }
    if (code === 'calendar_source_unavailable') {
      return {
        title: 'Источник календаря недоступен',
        message:
          'Не удалось загрузить производственный календарь из открытых источников. Попробуйте позже — ручное редактирование календаря остаётся доступным.',
        setupTab: 'calendar',
      };
    }
    if (code === 'payroll_payment_already_paid') {
      return {
        title: 'Начисление уже выплачено',
        message: 'Выплаченное начисление нельзя изменить, отменить или пересчитать.',
      };
    }
    if (error.status === 409) {
      return {
        title: fallbackTitle,
        message: error.message || 'Операция конфликтует с текущим состоянием данных. Обновите страницу и повторите попытку.',
      };
    }
    return {
      title: fallbackTitle,
      message: error.message || 'Не удалось выполнить операцию. Повторите попытку.',
    };
  }
  return {
    title: fallbackTitle,
    message:
      error instanceof Error
        ? error.message
        : 'Не удалось выполнить операцию. Повторите попытку.',
  };
}

/** Безопасное человеческое сообщение без технических кодов. */
export function payrollErrorMessage(error: unknown, fallbackTitle?: string): string {
  return humanizePayrollError(error, fallbackTitle).message;
}
