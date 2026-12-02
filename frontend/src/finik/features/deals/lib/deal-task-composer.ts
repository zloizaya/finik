/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Время в композере задачи сделки — единственная мета-подпись, которой пока
 * нет отдельного поля в API. Тип теперь хранится в `typeId`, поэтому новые
 * задачи больше не пишут `Тип: …` в описание.
 */
export function buildDealTaskDescription(time: string, description: string): string | null {
  const text = description.trim();
  const normalizedTime = time.trim();
  const meta = normalizedTime === '' ? '' : `Время: ${normalizedTime}`;

  if (text !== '' && meta !== '') return `${text}\n\n${meta}`;
  if (text !== '') return text;
  if (meta !== '') return meta;

  return null;
}

/**
 * Разбирает legacy-метку `Тип: Звонок · Время: 10:00` из старых описаний.
 * Используется только для отображения: текст описания не изменяется.
 */
export function legacyDealTaskTypeLabel(description: string | null): string | null {
  if (!description) return null;
  const match = /Тип:\s*([^\n·]+)/.exec(description);
  const label = match?.[1]?.trim();

  return label !== undefined && label !== '' ? label : null;
}
