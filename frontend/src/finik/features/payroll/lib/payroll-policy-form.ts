/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PayrollPolicyConfig } from '../../../entities/payroll';
import {
  asKopecks,
  minorUnitsToInput,
  parseRublesInput,
} from '../../../shared/lib/money';

export const MAX_RATE_BPS = 10000;
export const RATE_RANGE_ERROR = 'Ставка должна быть от 0 до 100 %';

export interface PolicyBracketInput {
  upTo: string;
  rate: string;
}

export interface PolicyTariffInput {
  code: string;
  within: string;
  above: string;
}

export interface PayrollPolicyFormInput {
  name: string;
  effectiveFrom: string;
  limit: string;
  mrot: string;
  coefficient: string;
  nonResidentRate: string;
  brackets: PolicyBracketInput[];
  tariffs: PolicyTariffInput[];
}

export interface PayrollPolicyFormValidation {
  errors: Record<string, string>;
  config: PayrollPolicyConfig | null;
}

export function rateBpsToInput(bps: number): string {
  return minorUnitsToInput(asKopecks(bps), 2);
}

export function inputToRateBps(value: string): number | null {
  const parsed = parseRublesInput(value);
  return parsed === null ? null : Number(parsed);
}

export function coefficientFromBps(bps: number | undefined): string {
  if (bps === undefined) return '1.0';
  const whole = Math.floor(bps / 10000);
  const fraction = bps % 10000;
  if (fraction === 0) return `${whole}.0`;
  return `${whole}.${String(fraction).padStart(4, '0').replace(/0+$/, '')}`;
}

export function coefficientToBps(value: string): number | null {
  const trimmed = value.trim().replace(',', '.');
  if (trimmed === '') return 10000;
  if (!/^\d+(?:\.\d{1,4})?$/.test(trimmed)) return null;
  const [whole, fraction = ''] = trimmed.split('.');
  const bps = Number(whole) * 10000 + Number((fraction + '0000').slice(0, 4));
  return bps >= 1 && bps <= 100000 ? bps : null;
}

export function defaultPolicyConfig(): PayrollPolicyConfig {
  return {
    ndflBrackets: [
      { upToKopecks: 240_000_000, rateBps: 1300 },
      { upToKopecks: null, rateBps: 1300 },
    ],
    contributionBaseLimitKopecks: 0,
    contributionTariffs: [{ code: 'default', withinLimitBps: 3000, aboveLimitBps: 1510 }],
    mrotKopecks: 0,
    districtCoefficientBps: 10000,
    nonResidentNdflBps: 3000,
  };
}

export function validatePayrollPolicyForm(
  baseConfig: PayrollPolicyConfig,
  input: PayrollPolicyFormInput,
): PayrollPolicyFormValidation {
  const errors: Record<string, string> = {};

  if (input.name.trim() === '') errors.name = 'Укажите название политики';
  if (input.effectiveFrom === '') errors.effectiveFrom = 'Укажите дату начала действия';
  if (input.brackets.length === 0) errors.brackets = 'Добавьте хотя бы один диапазон НДФЛ';

  const normalizedBrackets: PayrollPolicyConfig['ndflBrackets'] = [];
  let previousLimit = 0;
  for (const [index, bracket] of input.brackets.entries()) {
    const isLast = index === input.brackets.length - 1;
    if (isLast && bracket.upTo.trim() !== '') {
      errors.brackets = 'Последний диапазон НДФЛ должен быть «свыше» (пустой порог)';
    }

    const rate = inputToRateBps(bracket.rate);
    if (rate === null) {
      errors[`bracket-${index}`] = 'Введите ставку в процентах, например 13 или 15,1';
      continue;
    }
    if (rate > MAX_RATE_BPS) {
      errors[`bracket-${index}`] = RATE_RANGE_ERROR;
      continue;
    }

    let upTo: number | null = null;
    if (bracket.upTo.trim() === '') {
      if (!isLast) {
        errors[`bracket-${index}`] = 'Заполните порог: «свыше» может быть только последним диапазоном';
        continue;
      }
    } else {
      const parsed = parseRublesInput(bracket.upTo);
      if (parsed === null) {
        errors[`bracket-${index}`] = 'Введите порог дохода в рублях или оставьте пустым для «свыше»';
        continue;
      }
      upTo = Number(parsed);
      if (upTo <= previousLimit) {
        errors[`bracket-${index}`] = 'Порог дохода должен быть больше предыдущего диапазона';
        continue;
      }
      previousLimit = upTo;
    }

    normalizedBrackets.push({ upToKopecks: upTo, rateBps: rate });
  }

  const limitKopecks = parseRublesInput(input.limit);
  if (limitKopecks === null) errors.limit = 'Введите сумму в рублях, например 2 225 000';
  const mrotKopecks = input.mrot.trim() === '' ? 0 : parseRublesInput(input.mrot);
  if (mrotKopecks === null) errors.mrot = 'Введите сумму МРОТ в рублях';
  const coefficientBps = coefficientToBps(input.coefficient);
  if (coefficientBps === null) {
    errors.coefficient = 'Введите коэффициент, например 1.0 или 1.15';
  }
  const nonResidentBps = inputToRateBps(input.nonResidentRate);
  if (nonResidentBps === null) {
    errors.nonResident = 'Введите ставку нерезидента в процентах, например 30';
  } else if (nonResidentBps > MAX_RATE_BPS) {
    errors.nonResident = RATE_RANGE_ERROR;
  }

  if (input.tariffs.length === 0) errors.tariffs = 'Добавьте хотя бы один тариф взносов';
  const normalizedTariffs: PayrollPolicyConfig['contributionTariffs'] = [];
  for (const [index, tariff] of input.tariffs.entries()) {
    if (tariff.code.trim() === '') {
      errors[`tariff-${index}`] = 'Укажите код тарифа';
      continue;
    }
    const within = inputToRateBps(tariff.within);
    const above = inputToRateBps(tariff.above);
    if (within === null || above === null) {
      errors[`tariff-${index}`] = 'Введите ставки в процентах, например 30 и 15,1';
      continue;
    }
    if (within > MAX_RATE_BPS || above > MAX_RATE_BPS) {
      errors[`tariff-${index}`] = RATE_RANGE_ERROR;
      continue;
    }
    normalizedTariffs.push({
      code: tariff.code.trim(),
      withinLimitBps: within,
      aboveLimitBps: above,
    });
  }

  if (Object.keys(errors).length > 0) {
    return { errors, config: null };
  }

  return {
    errors,
    config: {
      ...baseConfig,
      ndflBrackets: normalizedBrackets,
      contributionBaseLimitKopecks: Number(limitKopecks ?? 0),
      contributionTariffs: normalizedTariffs,
      mrotKopecks: Number(mrotKopecks ?? 0),
      districtCoefficientBps: coefficientBps ?? 10000,
      nonResidentNdflBps: nonResidentBps ?? 3000,
    },
  };
}
