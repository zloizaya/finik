/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useMemo, useState } from 'react';
import {
  useMutation,
  useQueries,
  useQuery,
  useQueryClient,
  type UseQueryOptions,
} from '@tanstack/react-query';
import { apiDownload, apiRequest, apiUpload } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import {
  DEFAULT_PER_PAGE,
  withPagination,
  type PaginatedResponse,
} from '../../../shared/api/pagination';
import { auditLogFromApi } from '../../../entities/audit';
import { dealPaymentsFromApi } from '../../../entities/deal-payment';
import type { DealExportFilters } from '../../../entities/deal';
import {
  dealAutomationPreviewFromApi,
  dealCommentFromApi,
  dealFeedFromApi,
  dealItemFromApi,
  dealFromApi,
  dealKanbanFromApi,
  dealPipelineFromApi,
  dealPostingFromApi,
  dealTagFromApi,
  dealTypeFromApi,
  type Deal,
  type DealBulkPayload,
  type DealBulkResult,
  type DealCreatePayload,
  type DealImportResult,
  type DealItemPayload,
  type DealListFilters,
  type DealOneCImportResult,
  type DealPipeline,
  type DealStage,
  type DealStageGroup,
  type DealTag,
  type DealType,
  type DealUpdatePayload,
} from '../../../entities/deal';
import type { DealStagePage, DealStagePageState } from '../model/kanban-pages';

interface DealApiRaw extends Record<string, unknown> {
  id: number;
}

/** Backend sometimes answers a collection; tolerate `{items: [...]}` for mocks/legacy. */
function asArray<T>(raw: unknown): T[] {
  if (Array.isArray(raw)) return raw as T[];
  if (raw && typeof raw === 'object' && Array.isArray((raw as { items?: unknown }).items)) {
    return (raw as { items: T[] }).items;
  }
  return [];
}

function dealQuery(filters: DealListFilters) {
  return {
    pipelineId: filters.pipelineId ?? undefined,
    stageId: filters.stageId ?? undefined,
    typeId: filters.typeId ?? undefined,
    tagId: filters.tagId ?? undefined,
    responsibleId: filters.responsibleId ?? undefined,
    responsibleUserId: filters.responsibleUserId ?? undefined,
    counterpartyId: filters.counterpartyId ?? undefined,
    contactId: filters.contactId ?? undefined,
    legalEntityId: filters.legalEntityId ?? undefined,
    status: filters.status ?? undefined,
    search: filters.search?.trim() ? filters.search.trim() : undefined,
    fresh: filters.fresh ? '1' : undefined,
    mine: filters.mine ? '1' : undefined,
    updatedFrom: filters.updatedFrom ?? undefined,
    includeDeleted: filters.includeDeleted ? 'true' : undefined,
    sort: filters.sort ?? undefined,
  };
}

function invalidateDeals(client: ReturnType<typeof useQueryClient>, id?: number): void {
  void client.invalidateQueries({ queryKey: qk.deals });
  void client.invalidateQueries({ queryKey: qk.dealPipelines });
  if (id !== undefined) {
    void client.invalidateQueries({ queryKey: qk.deal(id) });
    void client.invalidateQueries({ queryKey: qk.dealFeed(id) });
    void client.invalidateQueries({ queryKey: qk.dealPostings(id) });
    void client.invalidateQueries({ queryKey: qk.dealPayments(id) });
    void client.invalidateQueries({ queryKey: qk.dealHistory(id) });
  }
}

/** GET /deals?pipelineId=&stageId=&...&page=&perPage= */
export function useDealsQuery(filters: DealListFilters, options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.dealList({ ...filters, page: filters.page ?? 1, perPage: filters.perPage ?? 50 }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<DealApiRaw>>('/deals', {
        params: withPagination(dealQuery(filters), filters.page, filters.perPage ?? 50),
      });
      return { ...raw, items: raw.items.map((deal) => dealFromApi(deal)) };
    },
    placeholderData: (previous) => previous,
    enabled: options.enabled ?? true,
  });
}

/** GET /deals/{id} */
export function useDealQuery(id: number | null) {
  return useQuery({
    queryKey: qk.deal(id ?? 0),
    queryFn: async () => dealFromApi(await apiRequest<DealApiRaw>(`/deals/${id}`)),
    enabled: id !== null,
  });
}


/** GET /deals/{id}/items */
export function useDealItemsQuery(id: number | null, options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.dealItems(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Record<string, unknown>[]>(`/deals/${id}/items`);
      return raw.map(dealItemFromApi);
    },
    enabled: (options.enabled ?? true) && id !== null,
  });
}

/** POST /deals/{id}/items */
export function useCreateDealItemMutation(id: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async (payload: Partial<DealItemPayload>) =>
      dealItemFromApi(
        await apiRequest<Record<string, unknown>>(`/deals/${id}/items`, { method: 'POST', body: payload }),
      ),
    onSuccess: () => invalidateDealItems(client, id),
  });
}

/** PATCH /deals/{id}/items/{itemId} */
export function useUpdateDealItemMutation(id: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async ({ itemId, payload }: { itemId: number; payload: Partial<DealItemPayload> }) =>
      dealItemFromApi(
        await apiRequest<Record<string, unknown>>(`/deals/${id}/items/${itemId}`, {
          method: 'PATCH',
          body: payload,
        }),
      ),
    onSuccess: () => invalidateDealItems(client, id),
  });
}

/** DELETE /deals/{id}/items/{itemId} */
export function useDeleteDealItemMutation(id: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (itemId: number) => apiRequest<unknown>(`/deals/${id}/items/${itemId}`, { method: 'DELETE' }),
    onSuccess: () => invalidateDealItems(client, id),
  });
}

/**
 * PUT /deals/{id}/items — атомарная замена всех позиций сделки
 * (включая скидки позиций). Возвращает сохранённые строки с расчётами сервера.
 */
export function useReplaceDealItemsMutation(id: number) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async ({ items }: { items: DealItemPayload[] }) => {
      const raw = await apiRequest<Record<string, unknown>[]>(`/deals/${id}/items`, {
        method: 'PUT',
        body: { items },
      });
      return Array.isArray(raw) ? raw.map(dealItemFromApi) : null;
    },
    onSuccess: () => invalidateDealItems(client, id),
  });
}

function invalidateDealItems(client: ReturnType<typeof useQueryClient>, id: number): void {
  void client.invalidateQueries({ queryKey: qk.dealItems(id) });
  void client.invalidateQueries({ queryKey: qk.deal(id) });
  void client.invalidateQueries({ queryKey: qk.dealFeed(id) });
  void client.invalidateQueries({ queryKey: qk.dealHistory(id) });
  void client.invalidateQueries({ queryKey: qk.deals });
}

/** GET /deals/kanban?pipelineId=&includeDeals= */
export function useDealKanbanQuery(
  pipelineId: number | null,
  options: {
    enabled?: boolean;
    legalEntityId?: number | null;
    includeDeals?: boolean;
    fresh?: boolean;
    mine?: boolean;
  } = {},
) {
  const legalEntityId = options.legalEntityId ?? null;
  const includeDeals = options.includeDeals ?? true;
  const fresh = options.fresh ?? false;
  const mine = options.mine ?? false;
  return useQuery({
    queryKey: qk.dealKanban(pipelineId, legalEntityId, includeDeals, fresh, mine),
    queryFn: async () =>
      dealKanbanFromApi(
        await apiRequest<Record<string, unknown>>('/deals/kanban', {
          params: {
            pipelineId: pipelineId ?? undefined,
            legalEntityId: legalEntityId ?? undefined,
            includeDeals: includeDeals ? undefined : 'false',
            fresh: fresh ? '1' : undefined,
            mine: mine ? '1' : undefined,
          },
        }),
      ),
    enabled: options.enabled ?? true,
    placeholderData: (previous) => previous,
  });
}

async function fetchDealStagePage(
  pipelineId: number,
  stageId: number,
  legalEntityId: number | null,
  page: number,
  perPage: number,
  fresh = false,
  mine = false,
): Promise<DealStagePage> {
  const raw = await apiRequest<PaginatedResponse<DealApiRaw>>('/deals', {
    params: {
      pipelineId,
      stageId,
      legalEntityId: legalEntityId ?? undefined,
      page,
      perPage,
      fresh: fresh ? '1' : undefined,
      mine: mine ? '1' : undefined,
    },
  });

  return { ...raw, items: raw.items.map((deal) => dealFromApi(deal)) };
}

export interface UseKanbanStagePagesOptions {
  pipelineId: number | null;
  stages: readonly DealStage[];
  legalEntityId?: number | null;
  enabled?: boolean;
  perPage?: number;
  initialPages?: number;
  fresh?: boolean;
  mine?: boolean;
}

export interface UseKanbanStagePagesResult {
  states: Record<number, DealStagePageState>;
  loadMore: (stageId: number) => void;
  retry: (stageId: number) => void;
}

/**
 * Постадийные страницы kanban: первая страница по каждой видимой колонке,
 * следующие — по требованию (скролл у конца списка).
 *
 * Метаданные колонок (totals/total) приходят из `/deals/kanban?includeDeals=false`,
 * поэтому здесь грузятся только сами карточки. Ключи страниц входят в `qk.deals`,
 * поэтому существующая инвалидация после drag&drop/mutation их подхватывает.
 */
export function useKanbanStagePages({
  pipelineId,
  stages,
  legalEntityId = null,
  enabled = true,
  perPage = DEFAULT_PER_PAGE,
  initialPages = 1,
  fresh = false,
  mine = false,
}: UseKanbanStagePagesOptions): UseKanbanStagePagesResult {
  const scope = `${pipelineId ?? 0}:${legalEntityId ?? 'all'}:${fresh ? 1 : 0}:${mine ? 1 : 0}`;
  const [loaded, setLoaded] = useState<{ scope: string; pages: Record<number, number> }>({
    scope,
    pages: {},
  });
  const pages = useMemo(
    () => (loaded.scope === scope ? loaded.pages : {}),
    [loaded, scope],
  );

  const ranges = useMemo(() => {
    const map = new Map<number, { start: number; count: number }>();
    let offset = 0;
    for (const stage of stages) {
      const count = Math.max(1, pages[stage.id] ?? initialPages);
      map.set(stage.id, { start: offset, count });
      offset += count;
    }
    return map;
  }, [initialPages, pages, stages]);

  const queries = useMemo(() => {
    if (!enabled || pipelineId === null) return [];

    const definitions: UseQueryOptions<DealStagePage>[] = [];
    for (const stage of stages) {
      const count = Math.max(1, pages[stage.id] ?? initialPages);
      for (let page = 1; page <= count; page += 1) {
        definitions.push({
          queryKey: qk.dealKanbanStagePage(pipelineId, legalEntityId, stage.id, page, fresh, mine),
          queryFn: () =>
            fetchDealStagePage(pipelineId, stage.id, legalEntityId, page, perPage, fresh, mine),
          staleTime: 30_000,
        });
      }
    }

    return definitions;
  }, [enabled, fresh, initialPages, legalEntityId, mine, pages, perPage, pipelineId, stages]);

  const results = useQueries({ queries });

  const states = useMemo(() => {
    const next: Record<number, DealStagePageState> = {};

    for (const stage of stages) {
      const range = ranges.get(stage.id);
      const stageResults = range ? results.slice(range.start, range.start + range.count) : [];
      const first = stageResults[0];
      const seen = new Set<number>();
      const deals: Deal[] = [];

      for (const result of stageResults) {
        for (const deal of result.data?.items ?? []) {
          if (seen.has(deal.id)) continue;
          seen.add(deal.id);
          deals.push(deal);
        }
      }

      const total = first?.data?.total ?? deals.length;
      next[stage.id] = {
        deals,
        total,
        hasMore: total > deals.length,
        isLoading: first?.isLoading ?? false,
        isLoadingMore: stageResults
          .slice(1)
          .some((result) => result.isFetching && result.data === undefined),
        isError: stageResults.some((result) => result.isError),
      };
    }

    return next;
  }, [ranges, results, stages]);

  const loadMore = useCallback(
    (stageId: number) => {
      setLoaded((previous) => {
        const base = previous.scope === scope ? previous.pages : {};
        return {
          scope,
          pages: { ...base, [stageId]: Math.max(1, base[stageId] ?? initialPages) + 1 },
        };
      });
    },
    [initialPages, scope],
  );

  const retry = useCallback(
    (stageId: number) => {
      const range = ranges.get(stageId);
      if (!range) return;
      for (let index = range.start; index < range.start + range.count; index += 1) {
        void results[index]?.refetch();
      }
    },
    [ranges, results],
  );

  return { states, loadMore, retry };
}

/** GET /deals/{id}/feed */
export function useDealFeedQuery(id: number | null) {
  return useQuery({
    queryKey: qk.dealFeed(id ?? 0),
    queryFn: async () =>
      dealFeedFromApi(await apiRequest<Record<string, unknown>>(`/deals/${id}/feed`)),
    enabled: id !== null,
  });
}

/**
 * GET /deals/{id}/history — аудит-события сделки, новые сверху.
 *
 * Эндпоинт отдаёт тот же набор полей, что `/audit`, плюс `userName`,
 * `userRoles` и `labels`; парсим его общим `auditLogFromApi`, чтобы не
 * дублировать контракт аудита.
 */
export function useDealHistoryQuery(id: number | null) {
  return useQuery({
    queryKey: qk.dealHistory(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof auditLogFromApi>[0][]>(`/deals/${id}/history`);
      return raw.map(auditLogFromApi);
    },
    enabled: id !== null,
  });
}

/** GET /deals/{id}/postings */
export function useDealPostingsQuery(id: number | null) {
  return useQuery({
    queryKey: qk.dealPostings(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<unknown>(`/deals/${id}/postings`);
      return asArray<Record<string, unknown>>(raw).map((posting) => dealPostingFromApi(posting));
    },
    enabled: id !== null,
  });
}

/** GET /deals/{id}/payments — платежи по счетам сделки и итоги оплаты. */
export function useDealPaymentsQuery(id: number | null, options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.dealPayments(id ?? 0),
    queryFn: async () =>
      dealPaymentsFromApi(
        await apiRequest<Record<string, unknown>>(`/deals/${id}/payments`),
      ),
    enabled: id !== null && (options.enabled ?? true),
  });
}

/** GET /deals/automation/preview?pipelineId=&days=&asOf= — read-only. */
export function useDealAutomationPreviewQuery(
  pipelineId: number | null,
  days: number | null,
  asOf: string | null,
  options: { enabled?: boolean } = {},
) {
  return useQuery({
    queryKey: qk.dealAutomationPreview(pipelineId, days, asOf),
    queryFn: async () =>
      dealAutomationPreviewFromApi(
        await apiRequest<Record<string, unknown>>('/deals/automation/preview', {
          params: {
            pipelineId: pipelineId ?? undefined,
            days: days ?? undefined,
            asOf: asOf ?? undefined,
          },
        }),
      ),
    enabled: options.enabled ?? true,
  });
}

/** GET /deal-pipelines — воронки со стадиями. */
export function useDealPipelinesQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.dealPipelines,
    queryFn: async () => {
      const raw = await apiRequest<unknown>('/deal-pipelines');
      return asArray<Record<string, unknown>>(raw).map((pipeline) => dealPipelineFromApi(pipeline));
    },
    enabled: options.enabled ?? true,
  });
}

/** GET /deal-types */
export function useDealTypesQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.dealTypes,
    queryFn: async () => {
      const raw = await apiRequest<unknown>('/deal-types');
      return asArray<Record<string, unknown>>(raw).map((type) => dealTypeFromApi(type));
    },
    enabled: options.enabled ?? true,
  });
}

/** GET /deal-tags */
export function useDealTagsQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: qk.dealTags,
    queryFn: async () => {
      const raw = await apiRequest<unknown>('/deal-tags');
      return asArray<Record<string, unknown>>(raw).map((tag) => dealTagFromApi(tag));
    },
    enabled: options.enabled ?? true,
  });
}

/**
 * Количество незавершённых задач по сделкам для бейджа на карточке.
 * GET /tasks принимает entityType=deal и отдаёт плоский список; N+1 не нужен.
 */
export function useDealTaskCountsQuery(options: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: ['deals', 'task-counts'],
    queryFn: async () => {
      const raw = await apiRequest<unknown>('/tasks', {
        params: { entityType: 'deal' },
      });
      const counts: Record<number, number> = {};
      for (const task of asArray<Record<string, unknown>>(raw)) {
        const entityId = typeof task.entityId === 'number' ? task.entityId : Number(task.entityId);
        const status = String(task.status ?? '');
        if (!Number.isInteger(entityId) || entityId <= 0) continue;
        if (status === 'done' || status === 'cancelled') continue;
        counts[entityId] = (counts[entityId] ?? 0) + 1;
      }
      return counts;
    },
    staleTime: 60_000,
    enabled: options.enabled ?? true,
  });
}

/** POST /deals */
export function useCreateDealMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async (payload: DealCreatePayload) =>
      dealFromApi(await apiRequest<DealApiRaw>('/deals', { method: 'POST', body: payload })),
    onSuccess: (deal) => invalidateDeals(client, deal.id),
  });
}

/** PATCH /deals/{id} */
export function useUpdateDealMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: DealUpdatePayload }) =>
      dealFromApi(await apiRequest<DealApiRaw>(`/deals/${id}`, { method: 'PATCH', body: payload })),
    onSuccess: (deal) => invalidateDeals(client, deal.id),
  });
}

/** POST /deals/bulk */
export function useDealBulkMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async (payload: DealBulkPayload) =>
      apiRequest<DealBulkResult>('/deals/bulk', { method: 'POST', body: payload }),
    onSuccess: () => invalidateDeals(client),
  });
}

/** DELETE /deals/{id} */
export function useDeleteDealMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<unknown>(`/deals/${id}`, { method: 'DELETE' }),
    onSuccess: (_result, id) => invalidateDeals(client, id),
  });
}

/** POST /deals/{id}/comments */
export function useCreateDealCommentMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, content }: { id: number; content: string }) =>
      dealCommentFromApi(
        await apiRequest<Record<string, unknown>>(`/deals/${id}/comments`, {
          method: 'POST',
          body: { content },
        }),
      ),
    onSuccess: (_comment, variables) => invalidateDeals(client, variables.id),
  });
}

export interface GenerateDealDocumentPayload {
  id: number;
  documentType: 'invoice' | 'act' | 'contract' | 'upd' | 'torg12' | 'ttn' | 'other';
  templateId: number;
}

/** POST /deals/{id}/documents */
export function useGenerateDealDocumentMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, documentType, templateId }: GenerateDealDocumentPayload) =>
      apiRequest<Record<string, unknown>>(`/deals/${id}/documents`, {
        method: 'POST',
        body: { documentType, templateId },
      }),
    onSuccess: (_document, variables) => invalidateDeals(client, variables.id),
  });
}

/** GET /deals/{id}/documents/{documentId}/docx — скачивание с cookie-сессией. */
export function useDownloadDealDocxMutation() {
  return useMutation({
    mutationFn: ({ dealId, documentId }: { dealId: number; documentId: number }) =>
      apiDownload(
        `/deals/${dealId}/documents/${documentId}/docx`,
        {},
        { fallbackFilename: `deal-${dealId}-document-${documentId}.docx` },
      ),
  });
}

/** GET /deals/export?format=csv|xlsx&... — файл. */
export function useExportDealsMutation() {
  return useMutation({
    mutationFn: ({ format, filters }: { format: 'csv' | 'xlsx'; filters: DealExportFilters }) =>
      apiDownload(
        '/deals/export',
        { ...dealQuery(filters as DealListFilters), format },
        { fallbackFilename: `deals.${format}` },
      ),
  });
}

export interface ImportDealsPayload {
  file: File;
  dryRun: boolean;
}

/** POST /deals/import — multipart CSV с dryRun. */
export function useImportDealsMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async ({ file, dryRun }: ImportDealsPayload) => {
      const form = new FormData();
      form.append('file', file);
      form.append('dryRun', dryRun ? '1' : '0');
      return apiUpload<DealImportResult>('/deals/import', form);
    },
    onSuccess: (result) => {
      if (result.imported > 0) void invalidateDeals(client);
    },
  });
}

/** GET /1c/export/deals — CommerceML XML. */
export function useExportDealsToOneCMutation() {
  return useMutation({
    mutationFn: ({
      from,
      to,
      pipelineId,
      status,
    }: {
      from: string;
      to: string;
      pipelineId?: number | null;
      status?: string | null;
    }) =>
      apiDownload(
        '/1c/export/deals',
        { from, to, pipelineId: pipelineId ?? undefined, status: status ?? undefined },
        { fallbackFilename: `deals-${from}-${to}.xml` },
      ),
  });
}

export interface ImportDealsFromOneCPayload {
  file: File;
  dryRun: boolean;
  createMissingDictionaries: boolean;
}

/** POST /1c/import/deals — multipart XML. */
export function useImportDealsFromOneCMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async ({ file, dryRun, createMissingDictionaries }: ImportDealsFromOneCPayload) => {
      const form = new FormData();
      form.append('file', file);
      form.append('dryRun', dryRun ? '1' : '0');
      form.append('createMissingDictionaries', createMissingDictionaries ? '1' : '0');
      return apiUpload<DealOneCImportResult>('/1c/import/deals', form);
    },
    onSuccess: (result) => {
      if (result.imported > 0 || result.updated > 0) void invalidateDeals(client);
    },
  });
}

/** GET /1c/export/accounting — CommerceML XML проводок. */
export function useExportAccountingToOneCMutation() {
  return useMutation({
    mutationFn: ({ from, to }: { from: string; to: string }) =>
      apiDownload(
        '/1c/export/accounting',
        { from, to },
        { fallbackFilename: `accounting-${from}-${to}.xml` },
      ),
  });
}

// ---------------------------------------------------------------------------
// Справочники CRM (admin CRUD)
// ---------------------------------------------------------------------------

function invalidateDictionaries(client: ReturnType<typeof useQueryClient>): void {
  void client.invalidateQueries({ queryKey: qk.dealPipelines });
  void client.invalidateQueries({ queryKey: qk.dealTypes });
  void client.invalidateQueries({ queryKey: qk.dealTags });
  void client.invalidateQueries({ queryKey: qk.deals });
}

export interface DealPipelinePayload {
  name?: string;
  isDefault?: boolean;
  sortOrder?: number;
  autoWonStageId?: number | null;
  autoLostStageId?: number | null;
}

export function useCreateDealPipelineMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (payload: DealPipelinePayload & { name: string }) =>
      apiRequest<DealPipeline>('/deal-pipelines', { method: 'POST', body: payload }),
    onSuccess: () => invalidateDictionaries(client),
  });
}

export function useUpdateDealPipelineMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: DealPipelinePayload }) =>
      apiRequest<DealPipeline>(`/deal-pipelines/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateDictionaries(client),
  });
}

export function useDeleteDealPipelineMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<unknown>(`/deal-pipelines/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateDictionaries(client),
  });
}

export interface DealStagePayload {
  name?: string;
  sortOrder?: number;
  color?: string | null;
  group?: DealStageGroup;
}

export function useCreateDealStageMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (payload: DealStagePayload & { pipelineId: number; name: string }) =>
      apiRequest<DealStage>('/deal-stages', { method: 'POST', body: payload }),
    onSuccess: () => invalidateDictionaries(client),
  });
}

export function useUpdateDealStageMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: DealStagePayload }) =>
      apiRequest<DealStage>(`/deal-stages/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateDictionaries(client),
  });
}

export function useDeleteDealStageMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<unknown>(`/deal-stages/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateDictionaries(client),
  });
}

export function useReorderDealStagesMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ pipelineId, stageIds }: { pipelineId: number; stageIds: number[] }) =>
      apiRequest<DealStage[]>('/deal-stages/reorder', {
        method: 'POST',
        body: { pipelineId, stageIds },
      }),
    onSuccess: () => invalidateDictionaries(client),
  });
}

export interface DealTypePayload {
  name?: string;
  color?: string | null;
  sortOrder?: number;
  isActive?: boolean;
}

export function useCreateDealTypeMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (payload: DealTypePayload & { name: string }) =>
      apiRequest<DealType>('/deal-types', { method: 'POST', body: payload }),
    onSuccess: () => invalidateDictionaries(client),
  });
}

export function useUpdateDealTypeMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: DealTypePayload }) =>
      apiRequest<DealType>(`/deal-types/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateDictionaries(client),
  });
}

export function useDeleteDealTypeMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<unknown>(`/deal-types/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateDictionaries(client),
  });
}

export interface DealTagPayload {
  name?: string;
  color?: string | null;
  sortOrder?: number;
  isActive?: boolean;
}

export function useCreateDealTagMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (payload: DealTagPayload & { name: string }) =>
      apiRequest<DealTag>('/deal-tags', { method: 'POST', body: payload }),
    onSuccess: () => invalidateDictionaries(client),
  });
}

export function useUpdateDealTagMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: DealTagPayload }) =>
      apiRequest<DealTag>(`/deal-tags/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateDictionaries(client),
  });
}

export function useDeleteDealTagMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<unknown>(`/deal-tags/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateDictionaries(client),
  });
}

export function useReorderDealTagsMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (tagIds: number[]) =>
      apiRequest<DealTag[]>('/deal-tags/reorder', { method: 'POST', body: { tagIds } }),
    onSuccess: () => invalidateDictionaries(client),
  });
}

/** Плоский список стадий воронки (для форм и фильтров). */
export function dealStagesOf(pipeline: DealPipeline | undefined): DealStage[] {
  return pipeline?.stages ?? [];
}

/** Дополнительно перечитывает проводки после проведения/сторно в деталке. */
export function useInvalidateDealAccounting() {
  const client = useQueryClient();
  return (dealId: number) => {
    void client.invalidateQueries({ queryKey: qk.dealPostings(dealId) });
    void client.invalidateQueries({ queryKey: qk.dealFeed(dealId) });
  };
}
