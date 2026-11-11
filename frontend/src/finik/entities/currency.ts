/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** Валюта справочника (GET /currencies). */
export interface Currency {
  code: string;
  name: string;
  symbol: string | null;
  minorUnits: number;
  isActive: boolean;
  sortOrder: number;
  usageCount: number;
  createdAt?: string;
  updatedAt?: string | null;
}

/** Элемент селекта GET /currency/codes. */
export interface CurrencyCode {
  code: string;
  name: string;
  symbol: string | null;
  minorUnits: number;
  isDefault: boolean;
}

export interface CreateCurrencyPayload {
  code: string;
  name: string;
  symbol?: string | null;
  minorUnits?: number;
  isActive?: boolean;
  sortOrder?: number;
}

export interface UpdateCurrencyPayload {
  name?: string;
  symbol?: string | null;
  minorUnits?: number;
  isActive?: boolean;
  sortOrder?: number;
}

/** Настройки масштаба по умолчанию, если справочник ещё не загрузился. */
export const DEFAULT_MINOR_UNITS = 2;

export function minorUnitsFor(code: string | null | undefined, currencies: CurrencyCode[] | undefined): number {
  if (!code) return DEFAULT_MINOR_UNITS;
  return currencies?.find((item) => item.code === code)?.minorUnits ?? DEFAULT_MINOR_UNITS;
}

export function currencySymbolFor(
  code: string | null | undefined,
  currencies: CurrencyCode[] | undefined,
): string | null {
  if (!code) return null;
  return currencies?.find((item) => item.code === code)?.symbol ?? null;
}
