/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { formatMinorUnits } from '../../../shared/lib/money';
import type { Kopecks } from '../../../shared/lib/money';
import type { CurrencyCode } from '../../../entities/currency';
import { DEFAULT_MINOR_UNITS } from '../../../entities/currency';

/** Форматирует сумму сделки с учётом масштаба валюты (JPY — 0, KWD — 3). */
export function formatDealAmount(
  amount: Kopecks,
  currency: string,
  codes: CurrencyCode[] | undefined,
): string {
  const minorUnits = codes?.find((code) => code.code === currency)?.minorUnits ?? DEFAULT_MINOR_UNITS;
  return formatMinorUnits(amount, currency, minorUnits);
}

/** Масштаб валюты по справочнику; fallback — 2 знака. */
export function dealMinorUnits(currency: string, codes: CurrencyCode[] | undefined): number {
  return codes?.find((code) => code.code === currency)?.minorUnits ?? DEFAULT_MINOR_UNITS;
}
