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
import { useAuthStore } from '../../auth/model/auth-store';
import type { ModuleDefinition, ModuleKey } from '../../../entities/module';

/** GET /modules — registry with runtime state (available to every authenticated user). */
export function useModulesQuery() {
  return useQuery({
    queryKey: qk.modules,
    queryFn: () => apiRequest<ModuleDefinition[]>('/modules'),
  });
}

/** PATCH /modules/{key} — admin-only runtime toggle. */
export function useUpdateModuleMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ key, enabled }: { key: ModuleKey; enabled: boolean }) =>
      apiRequest<ModuleDefinition>(`/modules/${encodeURIComponent(key)}`, {
        method: 'PATCH',
        body: { enabled },
      }),
    onSuccess: (module) => {
      useAuthStore.getState().setModules({
        ...useAuthStore.getState().modules,
        [module.key]: module.enabled,
      });
      void queryClient.invalidateQueries({ queryKey: qk.modules });
    },
  });
}
