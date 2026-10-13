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

import { useQuery } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import {
  ownerDashboardFromApi,
  type OwnerDashboard,
  type OwnerDashboardRaw,
} from '../../../entities/owner-dashboard';

/** GET /reports/owner-dashboard?asOf=&baseCurrency= (этап P4). */
export function useOwnerDashboardQuery(asOf: string, enabled = true) {
  return useQuery({
    queryKey: qk.ownerDashboard(asOf),
    queryFn: async () => {
      const raw = await apiRequest<OwnerDashboardRaw>('/reports/owner-dashboard', {
        params: { asOf },
      });
      return ownerDashboardFromApi(raw);
    },
    enabled,
  });
}

export type { OwnerDashboard };
