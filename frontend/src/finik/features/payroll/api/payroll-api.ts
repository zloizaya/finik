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
import {
  employeeFromApi,
  payrollPaymentFromApi,
  payrollRunFromApi,
  type CreateEmployeePayload,
  type CreatePayrollPayload,
  type Employee,
  type EmployeeFilters,
  type PayrollFilters,
  type PayrollPayment,
  type PayrollRunResult,
} from '../../../entities/employee';

/** GET /employees?search=&status= */
export function useEmployeesQuery(
  filters: EmployeeFilters = {},
  page?: number,
  perPage?: number,
) {
  return useQuery({
    queryKey: qk.employeeList({ ...filters, page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof employeeFromApi>[0]>>(
        '/employees',
        { params: withPagination(cleanFilters(filters), page, perPage) },
      );
      return {
        ...raw,
        items: raw.items.map(employeeFromApi),
      };
    },
  });
}

/** GET /employees/{id} — карточка сотрудника. */
export function useEmployeeQuery(id: number | null) {
  return useQuery({
    queryKey: qk.employee(id ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof employeeFromApi>[0]>(`/employees/${id}`);
      return employeeFromApi(raw);
    },
    enabled: id !== null,
  });
}

/** Справочник сотрудников для выпадающих списков. */
export function useAllEmployeesQuery(enabled = true) {
  return useQuery({
    queryKey: qk.employees,
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof employeeFromApi>[0]>>(
        '/employees',
        { params: { page: 1, perPage: 200 } },
      );
      return raw.items.map(employeeFromApi);
    },
    enabled,
  });
}

/** POST /employees */
export function useCreateEmployeeMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateEmployeePayload) =>
      apiRequest<Employee>('/employees', { method: 'POST', body: payload }),
    onSuccess: () => invalidatePayroll(queryClient),
  });
}

/** PATCH /employees/{id} */
export function useUpdateEmployeeMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Record<string, unknown> }) =>
      apiRequest<Employee>(`/employees/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidatePayroll(queryClient),
  });
}

/** PUT /employees/{id}/user — привязка системного пользователя (admin-only). */
export function useUpdateEmployeeUserMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, userId }: { id: number; userId: number | null }) =>
      apiRequest<Employee>(`/employees/${id}/user`, { method: 'PUT', body: { userId } }),
    onSuccess: () => invalidatePayroll(queryClient),
  });
}

/** DELETE /employees/{id} */
export function useDeleteEmployeeMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/employees/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidatePayroll(queryClient),
  });
}

/** POST /employees/{id}/terminate — увольнение (необратимо). */
export function useTerminateEmployeeMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, terminationDate }: { id: number; terminationDate?: string }) =>
      apiRequest<Employee>(`/employees/${id}/terminate`, {
        method: 'POST',
        body: terminationDate ? { terminationDate } : {},
      }),
    onSuccess: () => invalidatePayroll(queryClient),
  });
}

/** GET /payroll?employeeId=&status=&from=&to= */
export function usePayrollPaymentsQuery(
  filters: PayrollFilters = {},
  page?: number,
  perPage?: number,
) {
  return useQuery({
    queryKey: qk.payrollList({ ...filters, page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof payrollPaymentFromApi>[0]>>(
        '/payroll',
        { params: withPagination(cleanFilters(filters), page, perPage) },
      );
      return {
        ...raw,
        items: raw.items.map(payrollPaymentFromApi),
      };
    },
  });
}

/** POST /payroll */
export function useCreatePayrollMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreatePayrollPayload) =>
      apiRequest<PayrollPayment>('/payroll', { method: 'POST', body: payload }),
    onSuccess: () => invalidatePayroll(queryClient),
  });
}

/** PATCH /payroll/{id} */
export function useUpdatePayrollMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Record<string, unknown> }) =>
      apiRequest<PayrollPayment>(`/payroll/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidatePayroll(queryClient),
  });
}

/** DELETE /payroll/{id} */
export function useDeletePayrollMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/payroll/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidatePayroll(queryClient),
  });
}

/** POST /payroll/{id}/pay — выплата: создаёт расходную операцию на кошельке. */
export function usePayPayrollMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: { walletId: number; date?: string; categoryId?: number } }) =>
      apiRequest<PayrollPayment>(`/payroll/${id}/pay`, { method: 'POST', body: payload }),
    onSuccess: () => {
      invalidatePayroll(queryClient);
      // выплата создаёт операцию — сбрасываем транзакции и отчёты
      void queryClient.invalidateQueries({ queryKey: qk.transactionsAll });
      void queryClient.invalidateQueries({ queryKey: ['payment-calendar'] });
      void queryClient.invalidateQueries({ queryKey: ['report'] });
    },
  });
}

/** POST /payroll/{id}/cancel — аннулирование начисления. */
export function useCancelPayrollMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<PayrollPayment>(`/payroll/${id}/cancel`, { method: 'POST' }),
    onSuccess: () => invalidatePayroll(queryClient),
  });
}

/** POST /payroll/calculate — массовый расчёт за период (идемпотентно). */
export function useCalculatePayrollMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: { periodStart: string; periodEnd: string }) => {
      const raw = await apiRequest<Parameters<typeof payrollRunFromApi>[0]>('/payroll/calculate', {
        method: 'POST',
        body: payload,
      });
      return payrollRunFromApi(raw) as PayrollRunResult;
    },
    onSuccess: () => invalidatePayroll(queryClient),
  });
}

function cleanFilters(filters: object): Record<string, string | number | boolean | undefined> {
  return Object.fromEntries(
    Object.entries(filters).filter(
      ([, value]) => value !== undefined && value !== null && value !== '',
    ),
  );
}

function invalidatePayroll(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: qk.employees });
  void queryClient.invalidateQueries({ queryKey: qk.employeeRoot });
  void queryClient.invalidateQueries({ queryKey: qk.payroll });
  void queryClient.invalidateQueries({ queryKey: qk.auditRoot });
}
