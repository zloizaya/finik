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
import { qk } from '../../../shared/api/query-keys';
import type {
  BotLinkCode,
  BotLinkDeleteResult,
  BotSettings,
  BotUserLink,
  UpdateBotSettingsPayload,
} from '../../../entities/bot';

/** GET /bot/settings */
export function useBotSettingsQuery() {
  return useQuery({
    queryKey: qk.botSettings,
    queryFn: () => apiRequest<BotSettings>('/bot/settings'),
  });
}

/** PATCH /bot/settings */
export function useUpdateBotSettingsMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: UpdateBotSettingsPayload) =>
      apiRequest<BotSettings>('/bot/settings', { method: 'PATCH', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.botSettings });
    },
  });
}

/** GET /bot/links — список привязанных аккаунтов (admin). */
export function useBotLinksQuery(enabled = true) {
  return useQuery({
    queryKey: qk.botLinks,
    queryFn: () => apiRequest<{ items: BotUserLink[]; total: number }>('/bot/links'),
    enabled,
  });
}

/** POST /bot/link-code — выдать одноразовый код привязки. */
export function useCreateBotLinkCodeMutation() {
  return useMutation({
    mutationFn: () => apiRequest<BotLinkCode>('/bot/link-code', { method: 'POST' }),
  });
}

/** DELETE /bot/link — отвязать аккаунт текущего пользователя. */
export function useDeleteBotLinksMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () => apiRequest<BotLinkDeleteResult>('/bot/link', { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.botLinks });
    },
  });
}
