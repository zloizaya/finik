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

import { useMutation } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { assistantAnswerFromApi, type AssistantAnswer } from '../../../entities/assistant';

/** POST /assistant/ask — вопрос в свободной форме, ответ + источник (этап N5.5). */
export async function askAssistant(question: string): Promise<AssistantAnswer> {
  // silentForbidden: виджет уже гейтится пробой assistant/ask, а нераспознанный
  // вопрос — это 422, который показывается локально, не уводя со страницы.
  const raw = await apiRequest<Parameters<typeof assistantAnswerFromApi>[0]>('/assistant/ask', {
    method: 'POST',
    body: { question },
    silentForbidden: true,
  });
  return assistantAnswerFromApi(raw);
}

export function useAskAssistantMutation() {
  return useMutation({
    mutationFn: (question: string) => askAssistant(question),
  });
}
