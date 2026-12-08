/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { QueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import {
  absenceFromApi,
  absenceTypeFromApi,
  type Absence,
  type AbsenceCalendar,
  type AbsenceEmployee,
  type AbsenceFilters,
  type AbsencePayload,
  type AbsenceType,
  type AbsenceTypePayload,
} from '../../../entities/absence';

/** Все представления отсутствий, которые нужно обновить после мутации. */
export function invalidateAbsences(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: ['absences'] });
  // usageCount типов меняется вместе с отсутствиями.
  void queryClient.invalidateQueries({ queryKey: ['absence-types'] });
}

/** После изменения справочника обновляем и календарь (цвет/название типа). */
function invalidateAbsenceTypes(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: ['absence-types'] });
  void queryClient.invalidateQueries({ queryKey: ['absences'] });
}

export function useAbsencesQuery(filters: AbsenceFilters, enabled = true) {
  return useQuery({
    queryKey: qk.absences(filters),
    enabled,
    queryFn: async () => {
      const raw = await apiRequest<Absence[]>('/absences', {
        params: {
          from: filters.from,
          to: filters.to,
          employeeId: filters.employeeId,
          typeId: filters.typeId,
        },
      });
      return raw.map(absenceFromApi);
    },
  });
}

export function useAbsenceCalendarQuery(from: string, to: string, enabled = true) {
  return useQuery({
    queryKey: qk.absenceCalendar(from, to),
    enabled,
    queryFn: () => apiRequest<AbsenceCalendar>('/absences/calendar', { params: { from, to } }),
  });
}

export function useAbsenceEmployeesQuery(enabled = true) {
  return useQuery({
    queryKey: qk.absenceEmployees,
    enabled,
    queryFn: () => apiRequest<AbsenceEmployee[]>('/absences/employees'),
  });
}

export function useAbsenceTypesQuery(options: { onlyActive?: boolean; enabled?: boolean } = {}) {
  const onlyActive = options.onlyActive ?? false;
  return useQuery({
    queryKey: qk.absenceTypes(onlyActive),
    enabled: options.enabled ?? true,
    queryFn: async () => {
      const raw = await apiRequest<AbsenceType[] | { items?: AbsenceType[] }>('/absence-types', {
        params: onlyActive ? { active: true } : undefined,
      });
      const items = Array.isArray(raw) ? raw : (raw.items ?? []);
      return items.map(absenceTypeFromApi);
    },
  });
}

export function useCreateAbsenceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: AbsencePayload) =>
      apiRequest<Absence>('/absences', { method: 'POST', body: payload }),
    onSuccess: () => invalidateAbsences(queryClient),
  });
}

export function useUpdateAbsenceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Partial<AbsencePayload> }) =>
      apiRequest<Absence>(`/absences/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateAbsences(queryClient),
  });
}

export function useDeleteAbsenceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<unknown>(`/absences/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateAbsences(queryClient),
  });
}

export function useCreateAbsenceTypeMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: AbsenceTypePayload & { name: string; code: string }) =>
      apiRequest<AbsenceType>('/absence-types', { method: 'POST', body: payload }),
    onSuccess: () => invalidateAbsenceTypes(queryClient),
  });
}

export function useUpdateAbsenceTypeMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: AbsenceTypePayload }) =>
      apiRequest<AbsenceType>(`/absence-types/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateAbsenceTypes(queryClient),
  });
}

export function useDeleteAbsenceTypeMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<unknown>(`/absence-types/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateAbsenceTypes(queryClient),
  });
}

export function useReorderAbsenceTypesMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (items: Array<{ id: number; sortOrder: number }>) =>
      apiRequest<AbsenceType[]>('/absence-types/reorder', { method: 'POST', body: items }),
    onSuccess: () => invalidateAbsenceTypes(queryClient),
  });
}
