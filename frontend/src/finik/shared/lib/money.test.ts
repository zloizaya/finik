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

import { describe, expect, it } from 'vitest';
import {
  asKopecks,
  formatKopecks,
  formatKopecksShort,
  formatSignedKopecks,
  kopecksToRubles,
  parseRublesInput,
  rublesToKopecks,
} from './money';

describe('asKopecks / kopecksToRubles / rublesToKopecks', () => {
  it('accepts integers and rejects fractional kopecks', () => {
    expect(asKopecks(12345)).toBe(12345);
    expect(() => asKopecks(123.45)).toThrow(/integer/);
  });

  it('converts between minor and major units without float drift', () => {
    expect(kopecksToRubles(asKopecks(123456))).toBe(1234.56);
    expect(rublesToKopecks(19.99)).toBe(1999);
    expect(rublesToKopecks(0.1 + 0.2)).toBe(30);
  });
});

describe('parseRublesInput', () => {
  it('parses integers, comma and dot decimals (включая разделители пробелов)', () => {
    expect(parseRublesInput('1250')).toBe(125000);
    expect(parseRublesInput('1250,50')).toBe(125050);
    expect(parseRublesInput('1250.5')).toBe(125050);
    expect(parseRublesInput('0,01')).toBe(1);
    expect(parseRublesInput('  100  ')).toBe(10000);
    expect(parseRublesInput('1 000')).toBe(100000);
  });

  it('rejects empty, negative and malformed amounts (zero parses to 0 kopecks)', () => {
    expect(parseRublesInput('')).toBeNull();
    expect(parseRublesInput('   ')).toBeNull();
    expect(parseRublesInput('-5')).toBeNull();
    expect(parseRublesInput('1,234')).toBeNull();
    expect(parseRublesInput('12.345')).toBeNull();
    expect(parseRublesInput('abc')).toBeNull();
    expect(parseRublesInput('1e3')).toBeNull();
    expect(parseRublesInput('01')).toBeNull();
    expect(parseRublesInput('0')).toBe(0);
    expect(parseRublesInput('0,00')).toBe(0);
  });
});

describe('formatKopecks', () => {
  // Intl.NumberFormat('ru-RU') ставит перед тысячами и валютой NBSP (U+00A0).
  const NBSP = ' ';

  it('formats with a Russian decimal comma and non-breaking space', () => {
    expect(formatKopecks(asKopecks(150000))).toBe(`1${NBSP}500,00${NBSP}₽`);
    expect(formatKopecks(asKopecks(150000), 'USD')).toBe(`1${NBSP}500,00${NBSP}$`);
  });

  it('adds income/expense signs and keeps transfers neutral', () => {
    expect(formatSignedKopecks(asKopecks(150000), 'income')).toBe(`+1${NBSP}500,00${NBSP}₽`);
    expect(formatSignedKopecks(asKopecks(150000), 'expense')).toBe(`−1${NBSP}500,00${NBSP}₽`);
    expect(formatSignedKopecks(asKopecks(150000), 'transfer')).toBe(`1${NBSP}500,00${NBSP}₽`);
  });

  it('formats chart axes without kopecks', () => {
    expect(formatKopecksShort(asKopecks(150000))).toBe(`1${NBSP}500${NBSP}₽`);
  });

  it('keeps the integer part exact at the JS-safe boundary (2^53-1)', () => {
    const jsSafeMax = 9007199254740991;
    const out = formatKopecks(asKopecks(jsSafeMax));
    // Целая часть (рубли) точна; float-деление на 100 у самой границы
    // теряет хвост после запятой (documented limitation, см. money.ts).
    expect(out).toContain(`90${NBSP}071${NBSP}992${NBSP}547${NBSP}409`);
    expect(out).toContain('₽');
    expect(Number.isNaN(kopecksToRubles(asKopecks(jsSafeMax)))).toBe(false);
    expect(kopecksToRubles(asKopecks(jsSafeMax))).toBe(90071992547409.91);
  });
});
