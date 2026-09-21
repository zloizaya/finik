'use client';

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

import { TextInput } from '@gravity-ui/uikit';
import type { TextInputProps } from '@gravity-ui/uikit';
import { parseRublesInput } from '../lib/money';

/**
 * Controlled ruble amount input (string state).
 * Value is the raw user string; use `parseRublesInput(value)` to convert to kopecks.
 * Composition over Gravity UI TextInput — no custom base components.
 */
export interface MoneyInputProps extends Omit<TextInputProps, 'value' | 'onUpdate' | 'type'> {
  value: string;
  onUpdate: (value: string) => void;
}

export function MoneyInput({ value, onUpdate, ...rest }: MoneyInputProps) {
  return (
    <TextInput
      {...rest}
      value={value}
      onUpdate={onUpdate}
      autoComplete="off"
      placeholder={rest.placeholder ?? '0,00'}
      endContent={<span aria-hidden>₽</span>}
      qa={rest.qa ?? 'money-input'}
    />
  );
}

/** Convenience helper for form validators. */
export function moneyErrorOrNull(value: string): string | null {
  return parseRublesInput(value) === null ? 'Введите сумму в рублях, например 1500 или 1500,50' : null;
}
