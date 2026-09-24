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
import { apiRequest, buildQuery } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import { auditLogFromApi, type AuditFilters, type AuditLog } from '../../../entities/audit';

/** GET /audit?entityType=&entityId=&userId=&from=&to=&action= */
export function useAuditLogsQuery(filters: AuditFilters) {
  return useQuery({
    queryKey: qk.auditLogs(filters),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof auditLogFromApi>[0][]>(
        `/audit${buildQuery({
          entityType: filters.entityType ?? null,
          entityId: filters.entityId ?? null,
          userId: filters.userId ?? null,
          action: filters.action ?? null,
          from: filters.from ?? null,
          to: filters.to ?? null,
        })}`,
      );
      return raw.map(auditLogFromApi);
    },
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
      );
      return raw.map(auditLogFromApi);
    },
    enabled: entityId.length > 0,
  });
}

export function auditEntityId(value: number): string {
  return String(value);
}