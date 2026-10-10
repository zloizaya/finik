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

/** Предложение ретро-разбора НДС (N5.4): текущая vs предлагаемая ставка. */
export interface VatRetroSuggestion {
  transactionId: number;
  date: string;
  amount: number;
  description: string | null;
  currentRate: number | null;
  currentIncluded: boolean;
  suggestedRate: number;
  suggestedIncluded: boolean;
  confidence: number;
  matchedRule: string;
  reason: string;
}

export interface VatRetroReport {
  suggestions: VatRetroSuggestion[];
  summary: {
    total: number;
    suggested: number;
    unchanged: number;
    noRule: number;
    truncated: boolean;
  };
}

export interface VatRetroApplyResult {
  applied: number;
  skipped: number;
  errors: { transactionId: number; message: string }[];
}

/** Текущая и предлагаемая ставки различаются — предложение имеет смысл применять. */
export function isVatRateChanged(suggestion: VatRetroSuggestion): boolean {
  return (
    suggestion.currentRate !== suggestion.suggestedRate ||
    suggestion.currentIncluded !== suggestion.suggestedIncluded
  );
}
