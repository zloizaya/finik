/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VatRetroSuggestion } from '../../../entities/vat-retro';

/** Повторяет App\Shared\Domain\Money\Rounding::halfUp (half-up, знак сохраняется). */
function halfUp(value: number, divisor: number): number {
  if (divisor <= 0) return 0;
  const sign = value < 0 ? -1 : 1;
  return sign * Math.trunc((Math.abs(value) * 2 + divisor) / (divisor * 2));
}

function vatForAmount(amount: number, rate: number | null, included: boolean): number {
  if (rate === null) return 0;
  const safeAmount = Math.trunc(amount);
  const safeRate = Math.trunc(rate);
  if (safeRate === 0) return 0;
  if (included) {
    const net = halfUp(safeAmount * 100, 100 + safeRate);
    return safeAmount - net;
  }
  return halfUp(safeAmount * safeRate, 100);
}

export interface VatRetroTotals {
  before: number;
  after: number;
  delta: number;
}

/** Итоги НДС «до/после» по выбранным предложениям (в копейках). */
export function computeVatRetroTotals(
  suggestions: readonly VatRetroSuggestion[],
  selected: ReadonlySet<number>,
): VatRetroTotals {
  let before = 0;
  let after = 0;
  for (const suggestion of suggestions) {
    if (!selected.has(suggestion.transactionId)) continue;
    before += vatForAmount(suggestion.amount, suggestion.currentRate, suggestion.currentIncluded);
    after += vatForAmount(
      suggestion.amount,
      suggestion.suggestedRate,
      suggestion.suggestedIncluded,
    );
  }
  return { before, after, delta: after - before };
}
