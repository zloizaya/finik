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

import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import { qk } from '../../../shared/api/query-keys';
import { asKopecks } from '../../../shared/lib/money';
import {
  depreciationEntryFromApi,
  fixedAssetFromApi,
  type CreateFixedAssetPayload,
  type FixedAsset,
  type AssetDepreciation,
  type DepreciationRunResult,
  type DepreciationScheduleRow,
  type FixedAssetFilters,
} from '../../../entities/fixed-asset';

/** GET /fixed-assets?status=&method=&walletId= */
export function useFixedAssetsQuery(
  filters: FixedAssetFilters = {},
  page?: number,
  perPage?: number,
) {
  return useQuery({
    queryKey: qk.fixedAssetList({ ...filters, page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof fixedAssetFromApi>[0]>>(
        '/fixed-assets',
        { params: withPagination(cleanFilters(filters), page, perPage) },
      );
      return {
        ...raw,
        items: raw.items.map(fixedAssetFromApi),
      };
    },
  });
}

/** GET /fixed-assets/{id} */
export function useFixedAssetQuery(id: number | null, enabled = true) {
  return useQuery({
    queryKey: qk.fixedAsset(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof fixedAssetFromApi>[0]>(`/fixed-assets/${id}`);
      return fixedAssetFromApi(raw);
    },
    enabled: enabled && id !== null,
  });
}

/** POST /fixed-assets */
export function useCreateFixedAssetMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateFixedAssetPayload) =>
      apiRequest<FixedAsset>('/fixed-assets', { method: 'POST', body: payload }),
    onSuccess: () => invalidateFixedAssets(queryClient),
  });
}

/** PATCH /fixed-assets/{id} */
export function useUpdateFixedAssetMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Record<string, unknown> }) =>
      apiRequest<FixedAsset>(`/fixed-assets/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateFixedAssets(queryClient),
  });
}

/** DELETE /fixed-assets/{id} — soft delete. */
export function useDeleteFixedAssetMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/fixed-assets/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateFixedAssets(queryClient),
  });
}

/** POST /fixed-assets/{id}/restore — восстановление после soft delete. */
export function useRestoreFixedAssetMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/fixed-assets/${id}/restore`, { method: 'POST' }),
    onSuccess: () => invalidateFixedAssets(queryClient),
  });
}

/** POST /fixed-assets/{id}/dispose — списание карточки (необратимо). */
export function useDisposeFixedAssetMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, date }: { id: number; date?: string }) =>
      apiRequest<void>(`/fixed-assets/${id}/dispose`, {
        method: 'POST',
        body: date ? { date } : {},
      }),
    onSuccess: () => invalidateFixedAssets(queryClient),
  });
}

/** POST /fixed-assets/{id}/depreciate — начислить амортизацию до asOf (идемпотентно). */
export function useDepreciateFixedAssetMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, asOf }: { id: number; asOf?: string }) =>
      apiRequest<DepreciationRunResult>(
        `/fixed-assets/${id}/depreciate`,
        { method: 'POST', body: asOf ? { asOf } : {} },
      ),
    onSuccess: (_data, { id }) => {
      invalidateFixedAssets(queryClient);
      void queryClient.invalidateQueries({ queryKey: qk.fixedAssetDepreciation(id) });
    },
  });
}

/** POST /fixed-assets/depreciate — начислить амортизацию по всем активным карточкам. */
export function useDepreciateAllAssetsMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (asOf?: string) =>
      apiRequest<DepreciationRunResult>('/fixed-assets/depreciate', {
        method: 'POST',
        body: asOf ? { asOf } : {},
      }),
    onSuccess: () => invalidateFixedAssets(queryClient),
  });
}

/** GET /fixed-assets/{id}/depreciation — проводки и план амортизации. */
export function useAssetDepreciationQuery(id: number | null, enabled = true) {
  return useQuery({
    queryKey: qk.fixedAssetDepreciation(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<{
        asset: Parameters<typeof fixedAssetFromApi>[0];
        entries: Parameters<typeof depreciationEntryFromApi>[0][];
        totalAccrued: number;
        schedule: DepreciationScheduleRow[];
      }>(`/fixed-assets/${id}/depreciation`);
      return {
        asset: fixedAssetFromApi(raw.asset),
        entries: raw.entries.map(depreciationEntryFromApi),
        totalAccrued: asKopecks(raw.totalAccrued),
        schedule: raw.schedule.map((row) => ({ ...row, amount: asKopecks(row.amount) })),
      } satisfies AssetDepreciation;
    },
    enabled: enabled && id !== null,
  });
}

function cleanFilters(filters: object): Record<string, string | number | boolean | undefined> {
  return Object.fromEntries(
    Object.entries(filters).filter(
      ([, value]) => value !== undefined && value !== null && value !== '',
    ),
  );
}

function invalidateFixedAssets(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: qk.fixedAssets });
  void queryClient.invalidateQueries({ queryKey: ['fixed-asset'] });
  // амортизация меняет остаточную стоимость в балансовом отчёте
  void queryClient.invalidateQueries({ queryKey: ['report'] });
}
