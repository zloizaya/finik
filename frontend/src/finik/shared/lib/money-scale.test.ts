/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it } from 'vitest';
import { formatMinorUnits, minorUnitsToInput, parseMinorUnitsInput } from './money';

describe('parseMinorUnitsInput', () => {
  it('parses scale-aware amounts without float drift', () => {
    expect(parseMinorUnitsInput('1500', 2)).toBe(150000);
    expect(parseMinorUnitsInput('1500,50', 2)).toBe(150050);
    expect(parseMinorUnitsInput('1500', 0)).toBe(1500);
    expect(parseMinorUnitsInput('1500,5', 3)).toBe(1500500);
    expect(parseMinorUnitsInput('1500,123', 3)).toBe(1500123);
  });

  it('rejects amounts with too many decimals and malformed input', () => {
    expect(parseMinorUnitsInput('1500,123', 2)).toBeNull();
    expect(parseMinorUnitsInput('1500,5', 0)).toBeNull();
    expect(parseMinorUnitsInput('', 2)).toBeNull();
    expect(parseMinorUnitsInput('-1', 2)).toBeNull();
    expect(parseMinorUnitsInput('01', 2)).toBeNull();
  });
});

describe('minorUnitsToInput', () => {
  it('keeps the currency scale when serialising for edit forms', () => {
    expect(minorUnitsToInput(150050 as never, 2)).toBe('1500,50');
    expect(minorUnitsToInput(1500 as never, 0)).toBe('1500');
    expect(minorUnitsToInput(1500123 as never, 3)).toBe('1500,123');
  });
});

describe('formatMinorUnits', () => {
  const NBSP = '\u00A0';

  it('formats JPY with 0 decimals and KWD with 3', () => {
    expect(formatMinorUnits(1500 as never, 'JPY', 0)).toBe(`1${NBSP}500${NBSP}¥`);
    expect(formatMinorUnits(1500500 as never, 'KWD', 3)).toBe(`1${NBSP}500,500${NBSP}KWD`);
  });

  it('keeps the legacy 2-decimal formatting for RUB', () => {
    expect(formatMinorUnits(150000 as never, 'RUB', 2)).toBe(`1${NBSP}500,00${NBSP}₽`);
  });
});
