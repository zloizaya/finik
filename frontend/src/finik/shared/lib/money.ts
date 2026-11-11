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

/** Builds a strict "major units" input regex for the given currency scale (0..4). */
function minorUnitsInputRegex(minorUnits: number): RegExp {
  if (minorUnits <= 0) return /^(?:0|[1-9]\d{0,11})$/;
  return new RegExp(`^(?:0|[1-9]\\d{0,11})(?:[.,]\\d{1,${minorUnits}})?$`);
}

/**
 * Parses a user-entered amount in major units into minor units using string math.
 *
 * `minorUnits` follows the currency directory: 2 for RUB/USD, 0 for JPY,
 * 3 for KWD. Returns null when the input is not a valid non-negative amount.
 */
export function parseMinorUnitsInput(input: string, minorUnits: number): Kopecks | null {
  const scale = Number.isInteger(minorUnits) && minorUnits >= 0 && minorUnits <= 4 ? minorUnits : 2;
  const trimmed = input.trim().replace(/\s/g, '');
  if (!minorUnitsInputRegex(scale).test(trimmed)) return null;

  const normalized = trimmed.replace(',', '.');
  const [intPart, decimalPart = ''] = normalized.split('.');
  const paddedDecimals = (decimalPart + '0'.repeat(scale)).slice(0, scale);
  const fraction = scale === 0 ? 0 : Number(paddedDecimals);
  const amount = Number(intPart) * 10 ** scale + fraction;
  return Number.isSafeInteger(amount) ? (amount as Kopecks) : null;
}

/**
 * Parses a user-entered ruble amount (e.g. "1250", "1250,50", "1250.5")
 * into integer kopecks using string math (no float precision loss).
 * Returns null when the input is not a valid positive amount.
 */
export function parseRublesInput(input: string): Kopecks | null {
  return parseMinorUnitsInput(input, 2);
}

/** Minor units -> editable major-unit string without grouping ("150050" -> "1500,50"). */
export function minorUnitsToInput(amount: Kopecks, minorUnits: number): string {
  const scale = Number.isInteger(minorUnits) && minorUnits >= 0 && minorUnits <= 4 ? minorUnits : 2;
  const negative = amount < 0;
  const absolute = Math.abs(amount);
  const factor = 10 ** scale;
  const whole = Math.floor(absolute / factor);
  if (scale === 0) return `${negative ? '-' : ''}${whole}`;
  const fraction = String(absolute % factor).padStart(scale, '0');
  return `${negative ? '-' : ''}${whole},${fraction}`;
}

/**
 * Formats an integer minor-unit amount for a currency with an explicit scale.
 * Unlike the legacy `formatKopecks`, this does not assume 2 decimals.
 */
export function formatMinorUnits(amount: Kopecks, currency: string, minorUnits: number): string {
  const scale = Number.isInteger(minorUnits) && minorUnits >= 0 && minorUnits <= 4 ? minorUnits : 2;
  return new Intl.NumberFormat('ru-RU', {
    style: 'currency',
    currency,
    minimumFractionDigits: scale,
    maximumFractionDigits: scale,
  }).format(amount / 10 ** scale);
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
