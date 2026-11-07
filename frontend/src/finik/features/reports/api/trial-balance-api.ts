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
import { useLegalEntityScopeStore } from '../../legal-entity/model/legal-entity-scope-store';
import { useReportDepartmentStore } from '../model/report-department-store';
import {
  accountCardFromApi,
  trialBalanceFromApi,
  type AccountCard,
  type TrialBalance,
} from '../../../entities/trial-balance';

function useLegalEntityScopeId(): number | null {
  return useLegalEntityScopeStore((s) => s.legalEntityId);
}

/** GET /reports/trial-balance?asOf=&from=&to= */
export function useTrialBalanceQuery(
  asOf: string,
  from: string,
  to: string,
  enabled = true,
  projectId: number | null = null,
) {
  const legalEntityId = useLegalEntityScopeId();
  const departmentId = useReportDepartmentStore((state) => state.departmentId);
  return useQuery({
    queryKey: [...qk.trialBalance(asOf, from, to, legalEntityId, projectId), departmentId],
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof trialBalanceFromApi>[0]>(
        '/reports/trial-balance',
        {
          params: {
            asOf,
            from,
            to,
            ...(legalEntityId !== null ? { legalEntityId } : {}),
            ...(departmentId !== null ? { departmentId } : {}),
            ...(projectId !== null ? { projectId } : {}),
          },
        },
      );
      return trialBalanceFromApi(raw) as TrialBalance;
    },
    enabled,
  });
}

/** GET /reports/account-card?categoryId=&from=&to= */
export function useAccountCardQuery(
  categoryId: number | null,
  from: string,
  to: string,
  enabled = true,
) {
  const legalEntityId = useLegalEntityScopeId();
  return useQuery({
    queryKey: qk.accountCard(categoryId ?? 0, from, to, legalEntityId),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof accountCardFromApi>[0]>(
        '/reports/account-card',
        {
          params: {
            categoryId,
            from,
            to,
            ...(legalEntityId !== null ? { legalEntityId } : {}),
          },
        },
      );
      return accountCardFromApi(raw) as AccountCard;
    },
    enabled: enabled && categoryId !== null,
  });
}
