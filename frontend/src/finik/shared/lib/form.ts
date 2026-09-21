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

import type { FieldValues, Path, UseFormSetError } from 'react-hook-form';
import type { ApiError } from '../api/http-client';

/**
 * Applies server 422 error_data (field -> messages) onto React Hook Form fields.
 * Unknown fields are shown through the form root error.
 */
export function applyServerErrors<T extends FieldValues>(
  error: ApiError,
  setError: UseFormSetError<T>,
): void {
  const entries = Object.entries(error.errorData ?? {});
  if (entries.length === 0) return;

  for (const [field, messages] of entries) {
    setError(field as Path<T>, {
      type: 'server',
      message: messages[0] ?? 'Некорректное значение',
    });
  }
}

/** Human-readable message for any thrown error. */
export function errorToMessage(error: unknown): string {
  if (error instanceof Error) return error.message;
  return 'Неизвестная ошибка';
}
