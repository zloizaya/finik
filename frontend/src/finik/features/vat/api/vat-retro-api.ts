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
import type { VatRetroApplyResult, VatRetroReport } from '../../../entities/vat-retro';

export interface VatRetroAnalyzeParams {
  from?: string;
  to?: string;
}

/** POST /vat/retro-analyze — обязательный dry-run ретро-разбора НДС (N5.4). */
export function useVatRetroAnalyzeMutation() {
  return useMutation({
    mutationFn: (params: VatRetroAnalyzeParams) =>
      apiRequest<VatRetroReport>('/vat/retro-analyze', {
        method: 'POST',
        body: { ...params },
      }),
  });
}

/** POST /vat/retro-apply — применяет ставки только к выбранным операциям. */
export function useVatRetroApplyMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (transactionIds: number[]) =>
      apiRequest<VatRetroApplyResult>('/vat/retro-apply', {
        method: 'POST',
        body: { transactionIds },
      }),
    onSuccess: () => invalidateTransactionData(queryClient),
  });
}
