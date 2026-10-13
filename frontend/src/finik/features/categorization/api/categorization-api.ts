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

import { useMutation, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { invalidateTransactionData } from '../../transactions/api/transaction-api';
import type {
  CategorizationApplyResult,
  CategorizationDryRunResult,
} from '../../../entities/categorization';

/** POST /categorization/dry-run — предпросмотр автокатегорий без изменения данных (N5.1). */
export function useCategorizationDryRunMutation() {
  return useMutation({
    mutationFn: (transactionIds: number[]) =>
      apiRequest<CategorizationDryRunResult>('/categorization/dry-run', {
        method: 'POST',
        body: { transactionIds },
      }),
  });
}

/** POST /categorization/apply — применение выбранных предложений. */
export function useCategorizationApplyMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (transactionIds: number[]) =>
      apiRequest<CategorizationApplyResult>('/categorization/apply', {
        method: 'POST',
        body: { transactionIds },
      }),
    onSuccess: () => invalidateTransactionData(queryClient),
  });
}

