/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  defaultPolicyConfig,
  inputToRateBps,
  RATE_RANGE_ERROR,
  rateBpsToInput,
  validatePayrollPolicyForm,
  type PayrollPolicyFormInput,
} from './payroll-policy-form';

function validForm(): PayrollPolicyFormInput {
  return {
    name: 'Политика ФОТ 2026',
    effectiveFrom: '2026-01-01',
    limit: '0,00',
    mrot: '0,00',
    coefficient: '1.0',
    nonResidentRate: '30,00',
    brackets: [
      { upTo: '2400000,00', rate: '13,00' },
      { upTo: '', rate: '13,00' },
    ],
    tariffs: [{ code: 'default', within: '30,00', above: '15,10' }],
  };
}

describe('payroll policy form', () => {
  it('parses and formats percent rates as integer basis points', () => {
    expect(rateBpsToInput(1300)).toBe('13,00');
    expect(rateBpsToInput(1510)).toBe('15,10');
    expect(inputToRateBps('13,00')).toBe(1300);
    expect(inputToRateBps('15,1')).toBe(1510);
  });

  it('builds a valid default policy config with integer rates', () => {
    const result = validatePayrollPolicyForm(defaultPolicyConfig(), validForm());

    expect(result.errors).toEqual({});
    expect(result.config).not.toBeNull();
    expect(result.config?.ndflBrackets).toEqual([
      { upToKopecks: 240_000_000, rateBps: 1300 },
      { upToKopecks: null, rateBps: 1300 },
    ]);
    expect(result.config?.contributionTariffs).toEqual([
      { code: 'default', withinLimitBps: 3000, aboveLimitBps: 1510 },
    ]);
    expect(Number.isInteger(result.config?.ndflBrackets[1]?.rateBps)).toBe(true);
  });

  it('accepts fractional percent values and converts them to integer bps', () => {
    const form = validForm();
    form.brackets[1] = { upTo: '', rate: '15,1' };
    const result = validatePayrollPolicyForm(defaultPolicyConfig(), form);

    expect(result.errors).toEqual({});
    expect(result.config?.ndflBrackets[1]).toEqual({ upToKopecks: null, rateBps: 1510 });
  });

  it('rejects a rate above 100 percent before sending the request', () => {
    const form = validForm();
    form.brackets[1] = { upTo: '', rate: '1513,00' };
    const result = validatePayrollPolicyForm(defaultPolicyConfig(), form);

    expect(result.config).toBeNull();
    expect(result.errors['bracket-1']).toBe(RATE_RANGE_ERROR);
  });

  it('rejects non-resident and contribution tariff rates above 100 percent', () => {
    const form = validForm();
    form.nonResidentRate = '130,00';
    form.tariffs[0] = { code: 'default', within: '30,00', above: '101,00' };
    const result = validatePayrollPolicyForm(defaultPolicyConfig(), form);

    expect(result.config).toBeNull();
    expect(result.errors.nonResident).toBe(RATE_RANGE_ERROR);
    expect(result.errors['tariff-0']).toBe(RATE_RANGE_ERROR);
  });

  it('requires only the last NDFL bracket to be unlimited', () => {
    const form = validForm();
    form.brackets = [
      { upTo: '2400000,00', rate: '13,00' },
      { upTo: '', rate: '15,00' },
      { upTo: '', rate: '18,00' },
    ];
    const result = validatePayrollPolicyForm(defaultPolicyConfig(), form);

    expect(result.config).toBeNull();
    expect(result.errors['bracket-1']).toContain('свыше');
  });

  it('rejects a non-empty last NDFL threshold', () => {
    const form = validForm();
    form.brackets = [
      { upTo: '2400000,00', rate: '13,00' },
      { upTo: '5000000,00', rate: '15,00' },
    ];
    const result = validatePayrollPolicyForm(defaultPolicyConfig(), form);

    expect(result.config).toBeNull();
    expect(result.errors.brackets).toContain('Последний диапазон');
  });

  it('requires NDFL thresholds to increase', () => {
    const form = validForm();
    form.brackets = [
      { upTo: '5000000,00', rate: '13,00' },
      { upTo: '2000000,00', rate: '15,00' },
      { upTo: '', rate: '15,00' },
    ];
    const result = validatePayrollPolicyForm(defaultPolicyConfig(), form);

    expect(result.config).toBeNull();
    expect(result.errors['bracket-1']).toContain('больше предыдущего');
  });

  it('accepts a valid multi-bracket progressive scale', () => {
    const form = validForm();
    form.brackets = [
      { upTo: '2400000,00', rate: '13,00' },
      { upTo: '5000000,00', rate: '15,00' },
      { upTo: '20000000,00', rate: '18,00' },
      { upTo: '', rate: '20,0' },
    ];
    const result = validatePayrollPolicyForm(defaultPolicyConfig(), form);

    expect(result.errors).toEqual({});
    expect(result.config?.ndflBrackets).toEqual([
      { upToKopecks: 240_000_000, rateBps: 1300 },
      { upToKopecks: 500_000_000, rateBps: 1500 },
      { upToKopecks: 2_000_000_000, rateBps: 1800 },
      { upToKopecks: null, rateBps: 2000 },
    ]);
  });
});
