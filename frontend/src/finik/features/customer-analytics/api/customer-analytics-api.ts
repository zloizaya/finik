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
  customerCohortsFromApi,
  customerProfitabilityFromApi,
  type CustomerCohortReport,
  type CustomerProfitabilityReport,
} from '../../../entities/customer-analytics';
import { useLegalEntityScopeStore } from '../../legal-entity/model/legal-entity-scope-store';

/** Глобальная настройка «одно окно»: выбранное юрлицо (null = все). */
function useLegalEntityScopeId(): number | null {
  return useLegalEntityScopeStore((s) => s.legalEntityId);
}

export type CustomerProfitabilitySort = 'margin' | 'income' | 'ltv';

export interface CustomerProfitabilityParams {
  projectId?: number | null;
  counterpartyId?: number | null;
  page?: number;
  perPage?: number;
  sort?: CustomerProfitabilitySort;
}

/** GET /reports/customer-profitability?from=&to= (этап P1). */
export function useCustomerProfitabilityQuery(
  from: string,
  to: string,
  enabled = true,
  params: CustomerProfitabilityParams = {},
) {
  const legalEntityId = useLegalEntityScopeId();
  const projectId = params.projectId ?? null;
  const counterpartyId = params.counterpartyId ?? null;
  const page = params.page ?? 1;
  const perPage = params.perPage ?? 50;
  const sort = params.sort ?? 'margin';

  return useQuery({
    queryKey: qk.customerProfitability(from, to, projectId, legalEntityId, page, perPage, sort, counterpartyId),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof customerProfitabilityFromApi>[0]>(
        '/reports/customer-profitability',
        {
          params: {
            from,
            to,
            page,
            perPage,
            sort,
            ...(projectId !== null ? { projectId } : {}),
            ...(counterpartyId !== null ? { counterpartyId } : {}),
            ...(legalEntityId !== null ? { legalEntityId } : {}),
          },
        },
      );
      return customerProfitabilityFromApi(raw) as CustomerProfitabilityReport & {
        page: number;
        perPage: number;
        total: number;
        pages: number;
      };
    },
    enabled,
  });
}

/** Загружает страницу рентабельности по контрагентам (в т.ч. для экспорта CSV). */
export async function fetchCustomerProfitabilityPage(
  from: string,
  to: string,
  params: CustomerProfitabilityParams = {},
) {
  const legalEntityId = useLegalEntityScopeStore.getState().legalEntityId;
  const projectId = params.projectId ?? null;
  const counterpartyId = params.counterpartyId ?? null;
  const page = params.page ?? 1;
  const perPage = params.perPage ?? 50;
  const sort = params.sort ?? 'margin';
  const raw = await apiRequest<Parameters<typeof customerProfitabilityFromApi>[0]>(
    '/reports/customer-profitability',
    {
      params: {
        from,
        to,
        page,
        perPage,
        sort,
        ...(projectId !== null ? { projectId } : {}),
        ...(counterpartyId !== null ? { counterpartyId } : {}),
        ...(legalEntityId !== null ? { legalEntityId } : {}),
      },
    },
  );
  return customerProfitabilityFromApi(raw) as CustomerProfitabilityReport & {
    page: number;
    perPage: number;
    total: number;
    pages: number;
  };
}

/** GET /reports/customer-cohorts?months=12 (этап P1). */
export function useCustomerCohortsQuery(months = 12, enabled = true) {
  const legalEntityId = useLegalEntityScopeId();
  return useQuery({
    queryKey: qk.customerCohorts(months, legalEntityId),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof customerCohortsFromApi>[0]>(
        '/reports/customer-cohorts',
        { params: { months, ...(legalEntityId !== null ? { legalEntityId } : {}) } },
      );
      return customerCohortsFromApi(raw) as CustomerCohortReport;
    },
    enabled,
  });
}
