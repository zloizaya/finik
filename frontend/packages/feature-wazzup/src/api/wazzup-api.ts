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
import { apiRequest } from '@/finik/shared/api/http-client';
import { qk } from '@/finik/shared/api/query-keys';
import type {
  UpdateWazzupSettingsPayload,
  WazzupChannelsResult,
  WazzupSettings,
} from '../entities';

export function useWazzupSettingsQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.wazzupSettings,
    queryFn: () => apiRequest<WazzupSettings>('/wazzup/settings'),
    enabled: options.enabled ?? true,
  });
}

export function useUpdateWazzupSettingsMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: UpdateWazzupSettingsPayload) =>
      apiRequest<WazzupSettings>('/wazzup/settings', { method: 'PUT', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.wazzupSettings });
      void queryClient.invalidateQueries({ queryKey: qk.wazzupChannels });
      void queryClient.invalidateQueries({ queryKey: ['imbox'] });
    },
  });
}

export function useWazzupChannelsQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.wazzupChannels,
    queryFn: () => apiRequest<WazzupChannelsResult>('/wazzup/channels'),
    enabled: options.enabled ?? true,
  });
}

export function useSyncWazzupChannelsMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () =>
      apiRequest<WazzupChannelsResult>('/wazzup/channels/sync', { method: 'POST', body: {} }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.wazzupChannels });
      void queryClient.invalidateQueries({ queryKey: qk.wazzupSettings });
    },
  });
}
