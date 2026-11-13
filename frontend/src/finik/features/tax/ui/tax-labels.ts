/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TaxObligationStatus } from '../../../entities/tax-obligation';

/** Human-readable labels for TaxObligationKind values. */
export const TAX_KIND_LABELS: Record<string, string> = {
  usn_advance: 'УСН аванс',
  usn_year: 'УСН за год',
  patent: 'Патент',
  osno_vat: 'НДС',
  osno_profit: 'Налог на прибыль',
  ndfl: 'НДФЛ',
  insurance: 'Страховые взносы',
  other: 'Прочее',
};

/** Human-readable labels for TaxRegime values. */
export const TAX_REGIME_LABELS: Record<string, string> = {
  usn_income: 'УСН «Доходы»',
  usn_income_expense: 'УСН «Доходы минус расходы»',
  patent: 'Патент',
  osno: 'ОСНО',
};

/** Human-readable labels for TaxPeriodicity values. */
export const TAX_PERIODICITY_LABELS: Record<string, string> = {
  monthly: 'Ежемесячно',
  quarterly: 'Ежеквартально',
  yearly: 'Ежегодно',
};

/** Status colours: red for overdue, blue for planned, green for paid. */
export const TAX_STATUS_THEMES: Record<TaxObligationStatus, 'danger' | 'info' | 'success' | 'normal'> = {
  overdue: 'danger',
  planned: 'info',
  paid: 'success',
  cancelled: 'normal',
};

export function taxKindLabel(kind: string): string {
  return TAX_KIND_LABELS[kind] ?? kind;
}

export function taxRegimeLabel(regime: string): string {
  return TAX_REGIME_LABELS[regime] ?? regime;
}

export function taxPeriodicityLabel(periodicity: string): string {
  return TAX_PERIODICITY_LABELS[periodicity] ?? periodicity;
}
