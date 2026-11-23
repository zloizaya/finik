'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { TextInput } from '@gravity-ui/uikit';
import type { TextInputProps } from '@gravity-ui/uikit';
import { parseRublesInput } from '../lib/money';

export interface MoneyInputProps extends Omit<TextInputProps, 'value' | 'onUpdate' | 'type'> {
  value: string;
  onUpdate: (value: string) => void;
  /** Показывать разряды через пробел, сохраняя в форме «сырое» значение. */
  formatThousands?: boolean;
  /** Выравнивание суммы: для финансовых полей — по правому краю. */
  align?: 'start' | 'end';
  /** Код валюты для символа в конце поля (по умолчанию RUB). */
  currency?: string;
}

function formatRublesDisplay(value: string): string {
  const normalized = value.replace(/\s/g, '').replace('.', ',');

  if (normalized === '') {
    return '';
  }

  const [integerPart, fractionPart] = normalized.split(',');
  const grouped = integerPart.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');

  return fractionPart === undefined ? grouped : `${grouped},${fractionPart}`;
}

function currencySymbol(currency: string): string {
  try {
    return (
      new Intl.NumberFormat('ru-RU', { style: 'currency', currency })
        .formatToParts(0)
        .find((part) => part.type === 'currency')?.value ?? currency
    );
  } catch {
    return currency;
  }
}

export function MoneyInput({
  value,
  onUpdate,
  formatThousands = false,
  align = 'start',
  currency = 'RUB',
  ...rest
}: MoneyInputProps) {
  const displayValue = formatThousands ? formatRublesDisplay(value) : value;

  const handleUpdate = (next: string) => {
    onUpdate(formatThousands ? next.replace(/\s/g, '') : next);
  };

  return (
    <TextInput
      {...rest}
      value={displayValue}
      onUpdate={handleUpdate}
      autoComplete="off"
      placeholder={rest.placeholder ?? '0,00'}
      endContent={<span aria-hidden>{currencySymbol(currency)}</span>}
      controlProps={{
        ...rest.controlProps,
        inputMode: 'decimal',
        style: {
          ...rest.controlProps?.style,
          ...(align === 'end' ? { textAlign: 'right' as const } : {}),
        },
      }}
      qa={rest.qa ?? 'money-input'}
    />
  );
}

/** Текст ошибки для поля суммы или null, если сумма валидна. */
export function moneyErrorOrNull(value: string): string | null {
  return parseRublesInput(value) === null
    ? 'Введите сумму в рублях, например 1500 или 1500,50'
    : null;
}
