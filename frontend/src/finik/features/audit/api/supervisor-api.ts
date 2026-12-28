/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useQuery } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import type {
  SupervisorLogSlice,
  SupervisorProcess,
  SupervisorStream,
} from '../../../entities/supervisor';

async function fetchProcesses(): Promise<SupervisorProcess[]> {
  const response = await apiRequest<{ items: SupervisorProcess[] }>('/audit/supervisor/processes', {
    silentForbidden: true,
  });
  return response.items ?? [];
}

async function fetchActivityLog(tail: number): Promise<SupervisorLogSlice> {
  return apiRequest<SupervisorLogSlice>('/audit/supervisor/log', {
    params: { tail },
    silentForbidden: true,
  });
}

async function fetchProcessLog(
  name: string,
  stream: SupervisorStream,
  tail: number,
): Promise<SupervisorLogSlice> {
  return apiRequest<SupervisorLogSlice>(
    `/audit/supervisor/process/${encodeURIComponent(name)}/log`,
    {
      params: { stream, tail },
      silentForbidden: true,
    },
  );
}

export function useSupervisorProcessesQuery() {
  return useQuery({
    queryKey: qk.auditSupervisorProcesses(),
    queryFn: fetchProcesses,
  });
}

export function useSupervisorActivityLogQuery(tail: number) {
  return useQuery({
    queryKey: qk.auditSupervisorLog(tail),
    queryFn: () => fetchActivityLog(tail),
    placeholderData: (previous) => previous,
  });
}

export function useSupervisorProcessLogQuery(
  name: string | null,
  stream: SupervisorStream,
  tail: number,
) {
  return useQuery({
    queryKey: qk.auditSupervisorProcessLog(name ?? '', stream, tail),
    queryFn: () => fetchProcessLog(name ?? '', stream, tail),
    enabled: name !== null,
    placeholderData: (previous) => previous,
  });
}
