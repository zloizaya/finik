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

/** GET-ответ `POST /assistant/ask` (этап N5.5): текст + структурированные данные. */
export interface AssistantAnswer {
  intent: string;
  answer: string;
  data: unknown;
  sourceEndpoint: string;
}

export function assistantAnswerFromApi(raw: {
  intent: string;
  answer: string;
  data: unknown;
  sourceEndpoint: string;
}): AssistantAnswer {
  return { ...raw };
}

/** Быстрые вопросы чипсов: гарантированные интенты парсера (API.md §36). */
export const ASSISTANT_QUICK_QUESTIONS = [
  { intent: 'spend_by_category', question: 'Сколько потратили в этом месяце?' },
  { intent: 'receivables', question: 'Кто нам должен?' },
  { intent: 'forecast', question: 'Прогноз кассовых разрывов на 30 дней' },
  { intent: 'top_counterparties', question: 'Топ контрагентов' },
  { intent: 'anomalies', question: 'Есть ли аномалии расходов?' },
  { intent: 'balances', question: 'Сколько денег на кошельках?' },
] as const;
