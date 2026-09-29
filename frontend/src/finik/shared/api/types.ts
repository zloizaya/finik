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

/** Envelope of every Finik API response (see API.md «Формат ответов»). */
export interface ApiSuccessEnvelope<T> {
  status: 'success';
  data?: T;
}

export interface ApiFailedEnvelope {
  status: 'failed';
  error_message: string;
  /**
   * Либо ошибки валидации (field -> список сообщений, только для 422),
   * либо структурированные детали бизнес-ошибки — объект с полем `code`
   * (например, отсутствующий курс валюты). Различается по наличию `code`.
   */
  error_data?: Record<string, unknown>;
}

export type ApiEnvelope<T> = ApiSuccessEnvelope<T> | ApiFailedEnvelope;
