/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { apiRequest } from '@/finik/shared/api/http-client';
import { qk } from '@/finik/shared/api/query-keys';
import { withPagination, type PaginatedResponse } from '@/finik/shared/api/pagination';
import {
  automationActionsFromApi,
  automationConditionsFromApi,
  automationDraftFromApi,
  automationDryRunFromApi,
  automationLogDetailFromApi,
  automationLogFromApi,
  automationMetaFromApi,
  automationRuleFromApi,
  automationTemplateFromApi,
  type AutomationActionType,
  type AutomationDraft,
  type AutomationJsonSchema,
  type AutomationLogFilters,
  type AutomationReorderItem,
  type AutomationRule,
  type AutomationRuleFilters,
  type AutomationRulePayload,
  type AutomationRunResult,
} from '@/finik/entities/crm-automation';

type RulesPage = PaginatedResponse<AutomationRule>;

function asArray<T>(raw: unknown): T[] {
  if (Array.isArray(raw)) return raw as T[];
  if (raw !== null && typeof raw === 'object' && Array.isArray((raw as { items?: unknown }).items)) {
    return (raw as { items: T[] }).items;
  }
  return [];
}

function newIdempotencyKey(): string {
  if (typeof globalThis.crypto?.randomUUID === 'function') {
    return globalThis.crypto.randomUUID();
  }
  return `automation-${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

function rulesQuery(filters: AutomationRuleFilters): Record<string, string | number | boolean | undefined> {
  return {
    entity: filters.entity ?? undefined,
    event: filters.event ?? undefined,
    isActive:
      filters.isActive === true ? '1' : filters.isActive === false ? '0' : undefined,
    search: filters.search?.trim() ? filters.search.trim() : undefined,
    legalEntityId: filters.legalEntityId ?? undefined,
  };
}

function invalidateRules(client: QueryClient): void {
  void client.invalidateQueries({ queryKey: qk.crmAutomationRulesRoot });
  void client.invalidateQueries({ queryKey: qk.crmAutomationDraft });
}

/** GET /crm/automation/meta — сущности, события, поля, операторы, действия. */
export function useAutomationMetaQuery() {
  return useQuery({
    queryKey: qk.crmAutomationMeta,
    queryFn: async () => automationMetaFromApi(await apiRequest<Record<string, unknown>>('/crm/automation/meta')),
    staleTime: 5 * 60_000,
  });
}

/** GET /crm/automation/action-types — справочник действий с paramsSchema. */
export function useAutomationActionTypesQuery() {
  return useQuery({
    queryKey: qk.crmAutomationActionTypes,
    queryFn: async () => {
      const raw = await apiRequest<unknown>('/crm/automation/action-types', {
        params: { isEnabled: '1' },
      });
      return asArray<Record<string, unknown>>(raw).map((item) => ({
        code: String(item.code ?? ''),
        label: String(item.label ?? item.code ?? ''),
        paramsSchema: (item.paramsSchema ?? {}) as AutomationJsonSchema,
        isEnabled: item.isEnabled !== false,
      })) satisfies AutomationActionType[];
    },
    staleTime: 5 * 60_000,
  });
}

/** GET /crm/automation/templates — шаблоны-заготовки для онбординга. */
export function useAutomationTemplatesQuery(enabled = true) {
  return useQuery({
    queryKey: qk.crmAutomationTemplates,
    queryFn: async () => {
      const raw = await apiRequest<unknown>('/crm/automation/templates');
      return asArray<Record<string, unknown>>(raw).map(automationTemplateFromApi);
    },
    enabled,
    staleTime: 5 * 60_000,
  });
}

/** GET /crm/automation/rules */
export function useAutomationRulesQuery(filters: AutomationRuleFilters) {
  return useQuery({
    queryKey: qk.crmAutomationRules({ ...filters, page: filters.page ?? 1, perPage: filters.perPage ?? 50 }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Record<string, unknown>>>('/crm/automation/rules', {
        params: withPagination(rulesQuery(filters), filters.page, filters.perPage ?? 50),
      });
      return { ...raw, items: raw.items.map(automationRuleFromApi) };
    },
    placeholderData: (previous) => previous,
  });
}

/** GET /crm/automation/rules/{id} */
export function useAutomationRuleQuery(id: number | null) {
  return useQuery({
    queryKey: qk.crmAutomationRule(id ?? 0),
    queryFn: async () => automationRuleFromApi(await apiRequest<Record<string, unknown>>(`/crm/automation/rules/${id}`)),
    enabled: id !== null && id > 0,
  });
}

/** POST /crm/automation/rules (Idempotency-Key) */
export function useCreateAutomationRuleMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (payload: AutomationRulePayload) =>
      apiRequest<Record<string, unknown>>('/crm/automation/rules', {
        method: 'POST',
        body: payload,
        headers: { 'Idempotency-Key': newIdempotencyKey() },
      }).then(automationRuleFromApi),
    onSuccess: () => invalidateRules(client),
  });
}

/** PATCH /crm/automation/rules/{id} (optimistic version) */
export function useUpdateAutomationRuleMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: AutomationRulePayload }) =>
      apiRequest<Record<string, unknown>>(`/crm/automation/rules/${id}`, {
        method: 'PATCH',
        body: payload,
      }).then(automationRuleFromApi),
    onSuccess: (rule) => {
      invalidateRules(client);
      void client.invalidateQueries({ queryKey: qk.crmAutomationRule(rule.id) });
    },
  });
}

/** DELETE /crm/automation/rules/{id} — soft delete. */
export function useDeleteAutomationRuleMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<{ deleted: boolean }>(`/crm/automation/rules/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateRules(client),
  });
}

/** POST /crm/automation/rules/{id}/activate|deactivate */
export function useSetAutomationRuleActiveMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, active }: { id: number; active: boolean }) =>
      apiRequest<Record<string, unknown>>(
        `/crm/automation/rules/${id}/${active ? 'activate' : 'deactivate'}`,
        { method: 'POST' },
      ).then(automationRuleFromApi),
    onSuccess: (rule) => {
      invalidateRules(client);
      void client.invalidateQueries({ queryKey: qk.crmAutomationRule(rule.id) });
    },
  });
}

/** POST /crm/automation/rules/{id}/duplicate — копия выключена. */
export function useDuplicateAutomationRuleMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<Record<string, unknown>>(`/crm/automation/rules/${id}/duplicate`, {
        method: 'POST',
        headers: { 'Idempotency-Key': newIdempotencyKey() },
      }).then(automationRuleFromApi),
    onSuccess: () => invalidateRules(client),
  });
}

/** POST /crm/automation/rules/reorder — [{id, priority}] */
export function useReorderAutomationRulesMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (items: AutomationReorderItem[]) =>
      apiRequest<{ reordered: number }>('/crm/automation/rules/reorder', {
        method: 'POST',
        body: items,
      }),
    onMutate: async (items) => {
      const priorityById = new Map(items.map((item) => [item.id, item.priority]));
      const orderById = new Map(items.map((item, index) => [item.id, index]));
      await client.cancelQueries({ queryKey: qk.crmAutomationRulesRoot });
      const snapshots = client.getQueriesData<RulesPage>({
        queryKey: qk.crmAutomationRulesRoot,
      });
      for (const [key, page] of snapshots) {
        if (!page) continue;
        const nextItems = page.items
          .map((rule) => ({
            ...rule,
            priority: priorityById.get(rule.id) ?? rule.priority,
          }))
          .sort((left, right) => {
            if (left.priority !== right.priority) return left.priority - right.priority;
            const leftOrder = orderById.get(left.id);
            const rightOrder = orderById.get(right.id);
            if (leftOrder !== undefined && rightOrder !== undefined) return leftOrder - rightOrder;
            return left.id - right.id;
          });
        client.setQueryData(key, { ...page, items: nextItems });
      }
      return { snapshots };
    },
    onError: (_error, _items, context) => {
      for (const [key, page] of context?.snapshots ?? []) {
        client.setQueryData(key, page);
      }
    },
    onSettled: () => {
      void client.invalidateQueries({ queryKey: qk.crmAutomationRulesRoot });
    },
  });
}

/** POST /crm/automation/rules/{id}/test — dry-run без записи. */
export function useTestAutomationRuleMutation() {
  return useMutation({
    mutationFn: ({ id, entityId }: { id: number; entityId: number }) =>
      apiRequest<Record<string, unknown>>(`/crm/automation/rules/${id}/test`, {
        method: 'POST',
        body: { entityId },
      }).then(automationDryRunFromApi),
  });
}

/** POST /crm/automation/rules/{id}/run — ручной запуск (202). */
export function useRunAutomationRuleMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, entityId }: { id: number; entityId: number }) =>
      apiRequest<AutomationRunResult>(`/crm/automation/rules/${id}/run`, {
        method: 'POST',
        body: { entityId },
        headers: { 'Idempotency-Key': newIdempotencyKey() },
      }),
    onSuccess: () => {
      invalidateRules(client);
      void client.invalidateQueries({ queryKey: ['crm-automation', 'logs'] });
    },
  });
}

/** GET /crm/automation/logs */
export function useAutomationLogsQuery(filters: AutomationLogFilters) {
  return useQuery({
    queryKey: qk.crmAutomationLogs({ ...filters, page: filters.page ?? 1, perPage: filters.perPage ?? 50 }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Record<string, unknown>>>('/crm/automation/logs', {
        params: withPagination(
          {
            ruleId: filters.ruleId ?? undefined,
            entity: filters.entity ?? undefined,
            entityId: filters.entityId ?? undefined,
            status: filters.status ?? undefined,
            from: filters.from ?? undefined,
            to: filters.to ?? undefined,
          },
          filters.page,
          filters.perPage ?? 50,
        ),
      });
      return { ...raw, items: raw.items.map(automationLogFromApi) };
    },
    placeholderData: (previous) => previous,
  });
}

/** GET /crm/automation/logs/{id} */
export function useAutomationLogQuery(id: number | null) {
  return useQuery({
    queryKey: qk.crmAutomationLog(id ?? 0),
    queryFn: async () =>
      automationLogDetailFromApi(
        await apiRequest<Record<string, unknown>>(`/crm/automation/logs/${id}`),
      ),
    enabled: id !== null && id > 0,
  });
}

/** GET /crm/automation/draft */
export function useAutomationDraftQuery(enabled = true) {
  return useQuery({
    queryKey: qk.crmAutomationDraft,
    queryFn: async () =>
      automationDraftFromApi(
        await apiRequest<Record<string, unknown> | null>('/crm/automation/draft'),
      ),
    enabled,
    staleTime: 0,
  });
}

/** PUT /crm/automation/draft */
export function saveAutomationDraft(
  payload: Record<string, unknown>,
  options: { legalEntityId?: number | null; keepalive?: boolean } = {},
): Promise<AutomationDraft> {
  return apiRequest<Record<string, unknown>>('/crm/automation/draft', {
    method: 'PUT',
    body: {
      payload,
      ...(options.legalEntityId ? { legalEntityId: options.legalEntityId } : {}),
    },
    keepalive: options.keepalive,
  }).then(automationDraftFromApi);
}

/** DELETE /crm/automation/draft */
export function deleteAutomationDraft(): Promise<{ deleted: boolean }> {
  return apiRequest<{ deleted: boolean }>('/crm/automation/draft', { method: 'DELETE' });
}

export function useDeleteAutomationDraftMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: () => deleteAutomationDraft(),
    onSuccess: () => void client.invalidateQueries({ queryKey: qk.crmAutomationDraft }),
  });
}

export function useSaveAutomationDraftMutation() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ payload, legalEntityId }: { payload: Record<string, unknown>; legalEntityId?: number | null }) =>
      saveAutomationDraft(payload, { legalEntityId }),
    onSuccess: (draft) => {
      client.setQueryData(qk.crmAutomationDraft, draft);
    },
  });
}

/** Утилита для тестов/мапперов: условия из API без потери структуры. */
export function conditionsFromApi(raw: unknown) {
  return automationConditionsFromApi(raw);
}

/** Утилита для тестов/мапперов: действия из API. */
export function actionsFromApi(raw: unknown) {
  return automationActionsFromApi(raw);
}
