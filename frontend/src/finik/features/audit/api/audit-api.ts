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
import { MAX_PER_PAGE, withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import { auditLogFromApi, type AuditFilters } from '../../../entities/audit';

export type AuditLogPageQuery = AuditFilters & { page?: number; perPage?: number };

/** GET /audit?entityType=&entityId=&userId=&from=&to=&action=&sort=&order=&page=&perPage= */
export function useAuditLogsQuery(filters: AuditLogPageQuery, enabled = true) {
  return useQuery({
    queryKey: qk.auditLogs(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof auditLogFromApi>[0]>>(
        '/audit',
        {
          params: withPagination(
            {
              entityType: filters.entityType ?? null,
              entityId: filters.entityId ?? null,
              userId: filters.userId ?? null,
              action: filters.action ?? null,
              from: filters.from ?? null,
              to: filters.to ?? null,
              sort: filters.sort ?? null,
              order: filters.order ?? null,
            },
            filters.page,
            filters.perPage ?? MAX_PER_PAGE,
          ),
        },
      );
      return { ...raw, items: raw.items.map(auditLogFromApi) };
    },
    enabled,
    placeholderData: (previous) => previous,
  });
}

/** GET /audit/{id} */
export function useAuditLogQuery(id: number | null) {
  return useQuery({
    queryKey: qk.auditLog(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof auditLogFromApi>[0]>(`/audit/${id}`);
      return auditLogFromApi(raw);
    },
    enabled: id !== null,
  });
}

/** GET /audit/entities/{type}/{id}/history — история изменений одной сущности. */
export function useAuditHistoryQuery(entityType: string, entityId: string) {
  return useQuery({
    queryKey: qk.auditHistory(entityType, entityId),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof auditLogFromApi>[0][]>(
        `/audit/entities/${encodeURIComponent(entityType)}/${encodeURIComponent(entityId)}/history`,
        { silentForbidden: true },
      );
      return raw.map(auditLogFromApi);
    },
    enabled: entityId.length > 0,
  });
}

export function auditEntityId(value: number): string {
  return String(value);
}