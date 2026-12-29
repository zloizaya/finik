/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type {
  DocumentNumberingResetPeriod,
  DocumentNumberingSavePayload,
  DocumentNumberingSetting,
} from '../../../entities/document-numbering';

export const NUMBERING_PLACEHOLDERS = [
  { token: '{prefix}', label: 'префикс' },
  { token: '{separator}', label: 'разделитель' },
  { token: '{year}', label: 'год (4 цифры)' },
  { token: '{yy}', label: 'год (2 цифры)' },
  { token: '{month}', label: 'месяц (01–12)' },
  { token: '{number}', label: 'порядковый номер' },
] as const;

export const RESET_PERIOD_OPTIONS: { value: DocumentNumberingResetPeriod; content: string }[] = [
  { value: 'never', content: 'Никогда' },
  { value: 'yearly', content: 'Ежегодно' },
  { value: 'quarterly', content: 'Ежеквартально' },
  { value: 'monthly', content: 'Ежемесячно' },
];

export const SEPARATOR_OPTIONS: { value: string; content: string }[] = [
  { value: '-', content: 'Дефис — -' },
  { value: '/', content: 'Слэш — /' },
  { value: '_', content: 'Подчёркивание — _' },
  { value: '', content: 'Без разделителя' },
];

export const RESET_PERIOD_LABELS: Record<DocumentNumberingResetPeriod, string> = {
  never: 'Никогда',
  yearly: 'Ежегодно',
  quarterly: 'Ежеквартально',
  monthly: 'Ежемесячно',
};

const PLACEHOLDER_RX = /\{(prefix|year|yy|month|number|separator)\}/g;
const ANY_TOKEN_RX = /\{([^}]*)\}/g;

export function previewDocumentNumber(
  payload: Pick<DocumentNumberingSavePayload, 'template' | 'prefix' | 'padding' | 'startNumber' | 'separator'>,
  date = new Date(),
): string {
  const year = String(date.getFullYear());
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const padded = String(Math.max(1, payload.startNumber || 1)).padStart(
    Math.min(10, Math.max(1, payload.padding || 1)),
    '0',
  );
  const replacements: Record<string, string> = {
    '{prefix}': payload.prefix,
    '{separator}': payload.separator,
    '{year}': year,
    '{yy}': year.slice(-2),
    '{month}': month,
    '{number}': padded,
  };
  return payload.template.replace(PLACEHOLDER_RX, (token) => replacements[token] ?? token);
}

export interface NumberingValidation {
  template?: string;
  prefix?: string;
  padding?: string;
  startNumber?: string;
  resetPeriod?: string;
  separator?: string;
}

export function validateNumberingPayload(payload: DocumentNumberingSavePayload): NumberingValidation {
  const errors: NumberingValidation = {};
  const template = payload.template.trim();
  if (template === '') errors.template = 'Шаблон номера обязателен.';
  else if (template.length > 128) errors.template = 'Не более 128 символов.';
  else if (!template.includes('{number}')) errors.template = 'Шаблон должен содержать {number}.';
  else {
    const unknown: string[] = [];
    for (const match of template.matchAll(ANY_TOKEN_RX)) {
      if (!['prefix', 'year', 'yy', 'month', 'number', 'separator'].includes(match[1])) unknown.push(match[1]);
    }
    if (unknown.length > 0) errors.template = `Неизвестный плейсхолдер: {${unknown[0]}}.`;
    else {
      const stripped = template.replace(PLACEHOLDER_RX, '');
      if (stripped.includes('{') || stripped.includes('}')) errors.template = 'Некорректные фигурные скобки.';
    }
  }
  if (payload.prefix.length > 32) errors.prefix = 'Не более 32 символов.';
  else if (/[{}]/.test(payload.prefix)) errors.prefix = 'Фигурные скобки запрещены.';
  if (!Number.isInteger(payload.padding) || payload.padding < 1 || payload.padding > 10) {
    errors.padding = 'Ширина номера: от 1 до 10.';
  }
  if (!Number.isInteger(payload.startNumber) || payload.startNumber < 1) {
    errors.startNumber = 'Начальный номер не меньше 1.';
  }
  if (!RESET_PERIOD_OPTIONS.some((option) => option.value === payload.resetPeriod)) {
    errors.resetPeriod = 'Недопустимый период сброса.';
  }
  if (!SEPARATOR_OPTIONS.some((option) => option.value === payload.separator)) {
    errors.separator = 'Недопустимый разделитель.';
  }
  return errors;
}

export function payloadFromSetting(setting: DocumentNumberingSetting): DocumentNumberingSavePayload {
  return {
    enabled: setting.enabled,
    template: setting.template,
    prefix: setting.prefix,
    padding: setting.padding,
    startNumber: setting.startNumber,
    resetPeriod: setting.resetPeriod,
    separator: setting.separator,
  };
}

export function isPayloadDirty(setting: DocumentNumberingSetting, payload: DocumentNumberingSavePayload): boolean {
  const initial = payloadFromSetting(setting);
  return (
    initial.enabled !== payload.enabled ||
    initial.template !== payload.template ||
    initial.prefix !== payload.prefix ||
    initial.padding !== payload.padding ||
    initial.startNumber !== payload.startNumber ||
    initial.resetPeriod !== payload.resetPeriod ||
    initial.separator !== payload.separator
  );
}
