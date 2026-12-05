'use client';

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

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { withPagination } from '../../../shared/api/pagination';
import type { PaginatedResponse } from '../../../shared/api/pagination';
import { qk } from '../../../shared/api/query-keys';
import type {
  UisCallLog,
  UisCallbackPayload,
  UisConnectionTestResult,
  UisMe,
  UisSettings,
  UpdateUisSettingsPayload,
} from '../../../entities/uis';

/** GET /uis/settings */
export function useUisSettingsQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.uisSettings,
    queryFn: () => apiRequest<UisSettings>('/uis/settings'),
    enabled: options.enabled ?? true,
  });
}

/** PATCH /uis/settings */
export function useUpdateUisSettingsMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: UpdateUisSettingsPayload) =>
      apiRequest<UisSettings>('/uis/settings', { method: 'PATCH', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.uisSettings });
    },
  });
}

/** POST /uis/settings/test — безопасная проверка токена без звонка. */
export function useTestUisConnectionMutation() {
  return useMutation({
    mutationFn: () =>
      apiRequest<UisConnectionTestResult>('/uis/settings/test', { method: 'POST', body: {} }),
  });
}

/** GET /uis/call-logs */
export function useUisCallLogsQuery(
  filters: {
    counterpartyId?: number | null;
    dealId?: number | null;
    direction?: string | null;
    status?: string | null;
    from?: string | null;
    to?: string | null;
    page?: number;
    perPage?: number;
  } = {},
  options: { enabled?: boolean } = {},
) {
  return useQuery({
    queryKey: qk.uisCalls(filters),
    queryFn: () =>
      apiRequest<PaginatedResponse<UisCallLog>>('/uis/call-logs', {
        params: withPagination(
          {
            counterpartyId: filters.counterpartyId ?? undefined,
            dealId: filters.dealId ?? undefined,
            direction: filters.direction ?? undefined,
            status: filters.status ?? undefined,
            from: filters.from ?? undefined,
            to: filters.to ?? undefined,
          },
          filters.page,
          filters.perPage,
        ),
      }),
    enabled: options.enabled ?? true,
  });
}

/** GET /uis/me — внутренний номер текущего сотрудника. */
export function useUisMeQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.uisMe,
    queryFn: () => apiRequest<UisMe>('/uis/me'),
    enabled: options.enabled ?? true,
  });
}

/** POST /uis/callback — исходящий звонок с внутреннего номера. */
export function useUisCallbackMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: UisCallbackPayload) =>
      apiRequest<UisCallLog>('/uis/callback', { method: 'POST', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['uis'] });
      void queryClient.invalidateQueries({ queryKey: ['deal'] });
      void queryClient.invalidateQueries({ queryKey: ['counterparty'] });
    },
  });
}
