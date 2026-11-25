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
import type { Setting } from '../../../entities/setting';

/** GET /settings */
export function useSettingsQuery() {
  return useQuery({
    queryKey: qk.settings,
    queryFn: () => apiRequest<Setting[]>('/settings'),
  });
}

/** GET /settings/{key} */
export function useSettingQuery(key: string | null) {
  return useQuery({
    queryKey: qk.setting(key ?? ''),
    queryFn: () => apiRequest<Setting>(`/settings/${key}`),
    enabled: key !== null && key.length > 0,
  });
}

/** PATCH /settings/{key} */
export function useUpdateSettingMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ key, value }: { key: string; value: unknown }) =>
      apiRequest<Setting>(`/settings/${key}`, { method: 'PATCH', body: { value } }),
    onSuccess: (setting) => {
      void queryClient.invalidateQueries({ queryKey: qk.settings });
      if (setting) void queryClient.invalidateQueries({ queryKey: qk.setting(setting.key) });
    },
  });
}

/** DELETE /settings/{key} — reset to default. */
export function useResetSettingMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (key: string) => apiRequest<Setting>(`/settings/${key}`, { method: 'DELETE' }),
    onSuccess: (setting) => {
      void queryClient.invalidateQueries({ queryKey: qk.settings });
      if (setting) void queryClient.invalidateQueries({ queryKey: qk.setting(setting.key) });
    },
  });
}

/** Результат полной очистки базы данных. */
export interface DatabasePurgeResult {
  admin: { id: number; email: string; name: string | null };
  deletedRows: number;
  deletedUsers: number;
  clearedTables: number;
}

/** POST /settings/security/purge — удалить все данные, кроме первого администратора. */
export function usePurgeDatabaseMutation() {
  return useMutation({
    mutationFn: (confirmation: string) =>
      apiRequest<DatabasePurgeResult>('/settings/security/purge', {
        method: 'POST',
        body: { confirmation },
      }),
  });
}
