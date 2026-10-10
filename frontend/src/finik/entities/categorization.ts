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

/** Ссылка на сработавшее правило в предложении dry-run (N5.1). */
export interface MatchedRuleRef {
  ruleId: number;
  /** Метки совпавших условий правила (условные описания с бэкенда). */
  matchedConditions: string[];
}

export interface CategorizationSuggestion {
  transactionId: number;
  categoryId: number | null;
  projectId: number | null;
  /** Доля совпавших условий правила, 0..1. */
  confidence: number;
  matchedRules: MatchedRuleRef[];
}

export interface CategorizationDryRunResult {
  suggestions: CategorizationSuggestion[];
  summary: { total: number; matched: number; unmatched: number };
}

export interface CategorizationApplyResult {
  applied: number;
  skipped: number;
  errors: { transactionId: number; message: string }[];
}

/** Предложение применимо, если сработало хотя бы одно правило. */
export function isApplicableSuggestion(suggestion: CategorizationSuggestion): boolean {
  return suggestion.matchedRules.length > 0;
}
