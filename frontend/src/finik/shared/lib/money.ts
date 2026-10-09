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
 * Money helpers. The API works in kopecks (integer), the UI works in rubles.
 * Conversions never use bare parseFloat — ruble strings are parsed with
 * strict validation and integer arithmetic only.
 */

declare const kopecksBrand: unique symbol;

/**
 * Integer amount in kopecks as accepted/returned by the API.
 *
 * Хранятся как `number` (JS-safe до 2^53-1 ≈ 90 трлн ₽ / 45 трлн ₸).
 * При приближении к границе — отдельная задача по `bigint`
 * (см. API.md, раздел «Суммы и точность»); не менять тип без
 * согласования — сломает формы, zod-схемы и мутации.
 * Runtime-guard небезопасных целых — в `apiRequest` (http-client).
 */
export type Kopecks = number & { readonly [kopecksBrand]: 'Kopecks' };

export function asKopecks(value: number): Kopecks {
  if (!Number.isInteger(value)) {
    throw new Error(`Kopecks value must be an integer, got ${value}`);
  }
  return value as Kopecks;
}

/** Kopecks -> rubles for display math. */
export function kopecksToRubles(kopecks: Kopecks): number {
  return kopecks / 100;
}

/** Rubles -> kopecks for API payloads. */
export function rublesToKopecks(rubles: number): Kopecks {
  return Math.round(rubles * 100) as Kopecks;
}

const RUBLES_INPUT_REGEX = /^(?:0|[1-9]\d*|[1-9]\d{0,11})(?:[.,]\d{1,2})?$/;

/**
 * Parses a user-entered ruble amount (e.g. "1250", "1250,50", "1250.5")
 * into integer kopecks using string math (no float precision loss).
 * Returns null when the input is not a valid positive amount.
 */
export function parseRublesInput(input: string): Kopecks | null {
  const trimmed = input.trim().replace(/\s/g, '');
  if (!RUBLES_INPUT_REGEX.test(trimmed)) return null;

  const normalized = trimmed.replace(',', '.');
  const [intPart, decimalPart = ''] = normalized.split('.');
  const paddedDecimals = (decimalPart + '00').slice(0, 2);
  const kopecks = Number(intPart) * 100 + Number(paddedDecimals);
  return kopecks as Kopecks;
}

/**
 * Formats kopecks as a localized currency string: 150000 -> "1 500,00 ₽".
 *
 * Внутри — float-деление на 100 (`kopecksToRubles`), корректное для
 * |kopecks| < 2^53 (деление точное; у границы теряется хвост после
 * запятой, не целая часть). Оставлено как есть — см. Kopecks.
 */
export function formatKopecks(kopecks: Kopecks, currency = 'RUB'): string {
  return new Intl.NumberFormat('ru-RU', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(kopecksToRubles(kopecks));
}

/** Signed formatting: income "+", expense "−" ( transfers are rendered separately). */
export function formatSignedKopecks(kopecks: Kopecks, type: 'income' | 'expense' | 'transfer'): string {
  const formatted = formatKopecks(kopecks);
  if (type === 'income') return `+${formatted}`;
  if (type === 'expense') return `−${formatted}`;
  return formatted;
}

/** Compact formatting for chart axes: 150000 -> "1 500 ₽". */
export function formatKopecksShort(kopecks: Kopecks): string {
  return new Intl.NumberFormat('ru-RU', {
    style: 'currency',
    currency: 'RUB',
    maximumFractionDigits: 0,
  }).format(kopecksToRubles(kopecks));
}
