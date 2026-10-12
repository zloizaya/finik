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
import { apiRequest, apiUpload } from '../../../shared/api/http-client';
import { withPagination } from '../../../shared/api/pagination';
import type { PaginatedResponse } from '../../../shared/api/pagination';
import { qk } from '../../../shared/api/query-keys';
import type { PageParams } from '../../../shared/api/query-keys';
import type {
  ImportCommitPayload,
  ImportPreview,
  ImportResult,
  ImportSession,
} from '../../../entities/import';
import { importSessionFromApi } from '../../../entities/import';

/** GET /imports — журнал загрузок (постраничный). */
export function useImportSessionsQuery(page?: PageParams, options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.imports(page ?? { page: 1, perPage: 50 }),
    queryFn: async () => {
      const result = await apiRequest<PaginatedResponse<ImportSession>>('/imports', {
        params: withPagination({}, page?.page, page?.perPage),
      });
      return { ...result, items: result.items.map(importSessionFromApi) };
    },
    enabled: options.enabled ?? true,
  });
}

/** GET /imports/{id}. */
export function useImportSessionQuery(id: number | null) {
  return useQuery({
    queryKey: qk.importSession(id ?? 0),
    queryFn: async () =>
      importSessionFromApi(await apiRequest<ImportSession>(`/imports/${id}`)),
    enabled: id !== null,
  });
}

/** POST /imports/preview — multipart-загрузка файла (CSV/XLSX до 10 МБ). */
export function useImportPreviewMutation() {
  return useMutation({
    mutationFn: (file: File) => {
      const form = new FormData();
      form.append('file', file);
      return apiUpload<ImportPreview>('/imports/preview', form);
    },
  });
}

/** POST /imports/commit — применение маппинга; импортированные операции попадают в транзакции. */
export function useImportCommitMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: ImportCommitPayload) =>
      apiRequest<ImportResult>('/imports/commit', {
        method: 'POST',
        body: {
          sessionId: payload.sessionId,
          mapping: payload.mapping,
          defaults: payload.defaults,
        },
      }),
    onSuccess: () => {
      // Импортированные операции видны в списке транзакций и журнале импорта.
      void queryClient.invalidateQueries({ queryKey: qk.importsAll });
      void queryClient.invalidateQueries({ queryKey: qk.transactionsAll });
    },
  });
}
