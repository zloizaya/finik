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

import { payrollDebtReportFromApi, type PayrollDebtReport } from '../../../entities/payroll-debt';
import {
  payrollEmployeeHistoryFromApi,
  type PayrollEmployeeHistory,
} from '../../../entities/payroll-history';
import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { apiDownload, apiRequest } from '../../../shared/api/http-client';
import { withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import { payrollDebtEmployeeReportFromApi, payrollDebtEmployeeDetailFromApi } from '../../../entities/payroll-debt';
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
import {
  employeeBenefitFromApi,
  enforcementDocumentFromApi,
  enforcementWithholdingFromApi,
  ndfl2ReportFromApi,
  ndfl6ReportFromApi,
  payrollAdjustmentFromApi,
  payrollCalendarFromApi,
  payrollCalendarMutationFromApi,
  payrollCalendarPreviewFromApi,
  payrollCalendarSyncFromApi,
  payrollPolicyFromApi,
  payrollProfileFromApi,
  payrollReportExportFromApi,
  severanceCalculationFromApi,
  sickLeaveFromApi,
  sickLeavePreviewFromApi,
  vacationCalculationFromApi,
  type BenefitPayload,
  type EmployeeBenefit,
  type EnforcementDocument,
  type EnforcementDocumentPayload,
  type EnforcementWithholding,
  type PayrollAdjustmentKind,
  type PayrollAdjustmentPayload,
  type PayrollCalendar,
  type PayrollCalendarMutationResult,
  type PayrollCalendarPreview,
  type PayrollCalendarSyncResult,
  type PayrollPolicyPayload,
  type ProductionCalendarBulkAction,
  type ProductionCalendarDayType,
  type UpdatePayrollCalendarPayload,
  type PayrollProfile,
  type PayrollProfilePayload,
  type PayrollReportExport,
  type SeveranceCalculation,
  type SeverancePayload,
  type SickLeave,
  type SickLeaveFilters,
  type SickLeavePayload,
  type SickLeavePreview,
  type VacationCalculation,
  type VacationPayload,
} from '../../../entities/payroll';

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
    onSuccess: () => {
      invalidatePayroll(queryClient);
      void queryClient.invalidateQueries({ queryKey: ['employee-contracts'] });
    },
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
    mutationFn: ({ id, payload }: { id: number; payload: { walletId: number; date?: string; categoryId?: number; amount?: number } }) =>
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
    mutationFn: async (payload: {
      periodStart: string;
      periodEnd: string;
      considerAbsences?: boolean;
    }) => {
      const raw = await apiRequest<Parameters<typeof payrollRunFromApi>[0]>('/payroll/calculate', {
        method: 'POST',
        body: payload,
      });
      return payrollRunFromApi(raw) as PayrollRunResult;
    },
    onSuccess: () => invalidatePayroll(queryClient),
  });
}

/** POST /payroll/{id}/recalculate — ручной пересчёт calculated-начисления. */
export function useRecalculatePayrollMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (input: number | { id: number; considerAbsences?: boolean }) => {
      if (typeof input === 'number') {
        return apiRequest<PayrollPayment>(`/payroll/${input}/recalculate`, { method: 'POST' });
      }
      return apiRequest<PayrollPayment>(`/payroll/${input.id}/recalculate`, {
        method: 'POST',
        body: input.considerAbsences === undefined ? undefined : { considerAbsences: input.considerAbsences },
      });
    },
    onSuccess: () => invalidatePayroll(queryClient),
  });
}

/** GET /payroll/policies */
export function usePayrollPoliciesQuery(enabled = true) {
  return useQuery({
    queryKey: qk.payrollPolicies,
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof payrollPolicyFromApi>[0][]>('/payroll/policies');
      return raw.map(payrollPolicyFromApi);
    },
    enabled,
  });
}

/** GET /payroll/policies/current?date= */
export function useCurrentPayrollPolicyQuery(date?: string, enabled = true) {
  return useQuery({
    queryKey: qk.payrollPolicyCurrent(date),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof payrollPolicyFromApi>[0]>('/payroll/policies/current', {
        params: { date },
      });
      return payrollPolicyFromApi(raw);
    },
    enabled,
  });
}

/** POST /payroll/policies */
export function useCreatePayrollPolicyMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: PayrollPolicyPayload) =>
      apiRequest<Parameters<typeof payrollPolicyFromApi>[0]>('/payroll/policies', {
        method: 'POST',
        body: payload,
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.payrollPolicies });
    },
  });
}

/** PATCH /payroll/policies/{id} */
export function useUpdatePayrollPolicyMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Partial<PayrollPolicyPayload> }) =>
      apiRequest<Parameters<typeof payrollPolicyFromApi>[0]>(`/payroll/policies/${id}`, {
        method: 'PATCH',
        body: payload,
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.payrollPolicies });
    },
  });
}

/** GET /payroll/calendars/{year} */
export function usePayrollCalendarQuery(year: number, enabled = true) {
  return useQuery({
    queryKey: qk.payrollCalendar(year),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof payrollCalendarFromApi>[0]>(`/payroll/calendars/${year}`);
      return payrollCalendarFromApi(raw) as PayrollCalendar;
    },
    enabled,
  });
}

/** PUT /payroll/calendars/{year} */
export function useUpdatePayrollCalendarMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      year,
      days,
    }: {
      year: number;
      days: UpdatePayrollCalendarPayload[];
    }): Promise<PayrollCalendar | undefined> => {
      const raw = await apiRequest<Parameters<typeof payrollCalendarFromApi>[0]>(
        `/payroll/calendars/${year}`,
        {
          method: 'PUT',
          body: { days },
        },
      );
      return raw && typeof raw === 'object' ? payrollCalendarFromApi(raw) : undefined;
    },
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({ queryKey: qk.payrollCalendar(variables.year) });
    },
  });
}

/** POST /payroll/calendars/{year}/bulk — массовая смена типа дней. */
export function useBulkUpdatePayrollCalendarMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      year,
      dates,
      action,
      note,
    }: {
      year: number;
      dates: string[];
      action: ProductionCalendarBulkAction;
      note?: string | null;
    }): Promise<PayrollCalendarMutationResult> => {
      const raw = await apiRequest<Parameters<typeof payrollCalendarMutationFromApi>[0]>(
        `/payroll/calendars/${year}/bulk`,
        {
          method: 'POST',
          body: {
            dates,
            action,
            ...(note !== undefined ? { note } : {}),
          },
        },
      );
      return payrollCalendarMutationFromApi(raw);
    },
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({ queryKey: qk.payrollCalendar(variables.year) });
    },
  });
}

/** POST /payroll/calendars/{year}/reset — сброс выбранных дней или года к эталону. */
export function useResetPayrollCalendarMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      year,
      dates,
    }: {
      year: number;
      dates?: string[] | null;
    }): Promise<PayrollCalendarMutationResult> => {
      const raw = await apiRequest<Parameters<typeof payrollCalendarMutationFromApi>[0]>(
        `/payroll/calendars/${year}/reset`,
        {
          method: 'POST',
          body: dates && dates.length > 0 ? { dates } : {},
        },
      );
      return payrollCalendarMutationFromApi(raw);
    },
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({ queryKey: qk.payrollCalendar(variables.year) });
    },
  });
}

/** GET /payroll/calendars/{year}/source-preview — предпросмотр внешнего источника. */
export function usePreviewPayrollCalendarSourceMutation() {
  return useMutation({
    mutationFn: async (input: { year: number; force?: boolean }): Promise<PayrollCalendarPreview> => {
      const raw = await apiRequest<Parameters<typeof payrollCalendarPreviewFromApi>[0]>(
        `/payroll/calendars/${input.year}/source-preview`,
        { params: { force: input.force ? 1 : 0 } },
      );
      return payrollCalendarPreviewFromApi(raw);
    },
  });
}

/** POST /payroll/calendars/{year}/sync — загрузить внешний календарь в год. */
export function useSyncPayrollCalendarSourceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (input: {
      year: number;
      force?: boolean;
      overwriteOverrides?: boolean;
    }): Promise<PayrollCalendarSyncResult> => {
      const raw = await apiRequest<Parameters<typeof payrollCalendarSyncFromApi>[0]>(
        `/payroll/calendars/${input.year}/sync`,
        {
          method: 'POST',
          body: {
            force: input.force ?? false,
            overwriteOverrides: input.overwriteOverrides ?? false,
          },
        },
      );
      return payrollCalendarSyncFromApi(raw);
    },
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({ queryKey: qk.payrollCalendar(variables.year) });
    },
  });
}

/** Синонимы для внешних вызовов/тестов. */
export const usePayrollCalendarSourcePreviewMutation = usePreviewPayrollCalendarSourceMutation;
export const useSyncPayrollCalendarMutation = useSyncPayrollCalendarSourceMutation;

/** Сохранить календарь с явными типами/часами (используется редактором). */
export function useSavePayrollCalendarMutation() {
  return useUpdatePayrollCalendarMutation();
}

export type { ProductionCalendarDayType };

/** GET /payroll/profiles/{employeeId} */
export function usePayrollProfileQuery(employeeId: number | null, enabled = true) {
  return useQuery({
    queryKey: qk.payrollProfile(employeeId ?? 0),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof payrollProfileFromApi>[0]>(`/payroll/profiles/${employeeId}`);
      return payrollProfileFromApi(raw) as PayrollProfile;
    },
    enabled: enabled && employeeId !== null,
  });
}

/** PUT /payroll/profiles/{employeeId} */
export function useUpdatePayrollProfileMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      employeeId,
      payload,
    }: {
      employeeId: number;
      payload: PayrollProfilePayload;
    }): Promise<PayrollProfile> => {
      const raw = await apiRequest<Parameters<typeof payrollProfileFromApi>[0]>(
        `/payroll/profiles/${employeeId}`,
        {
          method: 'PUT',
          body: payload,
        },
      );
      return payrollProfileFromApi(raw);
    },
    onSuccess: (data, variables) => {
      queryClient.setQueryData(qk.payrollProfile(variables.employeeId), data);
      void queryClient.invalidateQueries({ queryKey: qk.payrollProfile(variables.employeeId) });
    },
  });
}

/** GET /payroll/adjustments?employeeId=&kind=&from=&to= */
export function usePayrollAdjustmentsQuery(
  filters: {
    employeeId?: number | null;
    kind?: PayrollAdjustmentKind | null;
    from?: string | null;
    to?: string | null;
  } = {},
  page?: number,
  perPage?: number,
) {
  return useQuery({
    queryKey: qk.payrollAdjustmentList({ ...filters, page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof payrollAdjustmentFromApi>[0]>>(
        '/payroll/adjustments',
        { params: withPagination(cleanFilters(filters), page, perPage) },
      );
      return {
        ...raw,
        items: raw.items.map(payrollAdjustmentFromApi),
      };
    },
  });
}

/** POST /payroll/adjustments */
export function useCreatePayrollAdjustmentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: PayrollAdjustmentPayload) =>
      apiRequest<Parameters<typeof payrollAdjustmentFromApi>[0]>('/payroll/adjustments', {
        method: 'POST',
        body: payload,
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.payrollAdjustments });
    },
  });
}

/** PATCH /payroll/adjustments/{id} */
export function useUpdatePayrollAdjustmentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: PayrollAdjustmentPayload }) =>
      apiRequest<Parameters<typeof payrollAdjustmentFromApi>[0]>(`/payroll/adjustments/${id}`, {
        method: 'PATCH',
        body: payload,
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.payrollAdjustments });
    },
  });
}

/** DELETE /payroll/adjustments/{id} */
export function useDeletePayrollAdjustmentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/payroll/adjustments/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.payrollAdjustments });
    },
  });
}

/** GET /payroll/sick-leaves?employeeId=&status=&cause=&from=&to= */
export function usePayrollSickLeavesQuery(
  filters: SickLeaveFilters = {},
  page?: number,
  perPage?: number,
  enabled = true,
) {
  return useQuery({
    queryKey: qk.payrollSickLeaveList({ ...filters, page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof sickLeaveFromApi>[0]>>(
        '/payroll/sick-leaves',
        { params: withPagination(cleanFilters(filters), page, perPage) },
      );
      return {
        ...raw,
        items: raw.items.map(sickLeaveFromApi),
      };
    },
    enabled,
  });
}

/** GET /payroll/sick-leaves/{id} — карточка больничного с расчётом. */
export function usePayrollSickLeaveQuery(id: number | null, enabled = true) {
  return useQuery({
    queryKey: qk.payrollSickLeave(id ?? 0),
    queryFn: async (): Promise<SickLeave> => {
      const raw = await apiRequest<Parameters<typeof sickLeaveFromApi>[0]>(`/payroll/sick-leaves/${id}`);
      return sickLeaveFromApi(raw);
    },
    enabled: enabled && id !== null,
  });
}

/** POST /payroll/sick-leaves/calculate — предварительный расчёт без сохранения. */
export function usePreviewSickLeaveMutation() {
  return useMutation({
    mutationFn: async (payload: SickLeavePayload): Promise<SickLeavePreview> => {
      const raw = await apiRequest<Parameters<typeof sickLeavePreviewFromApi>[0]>(
        '/payroll/sick-leaves/calculate',
        { method: 'POST', body: payload },
      );
      return sickLeavePreviewFromApi(raw);
    },
  });
}

/** POST /payroll/sick-leaves — черновик больничного (расчёт сохраняется сразу). */
export function useCreateSickLeaveMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: SickLeavePayload): Promise<SickLeave> => {
      const raw = await apiRequest<Parameters<typeof sickLeaveFromApi>[0]>('/payroll/sick-leaves', {
        method: 'POST',
        body: payload,
      });
      return sickLeaveFromApi(raw);
    },
    onSuccess: () => invalidateSickLeaves(queryClient),
  });
}

/** PATCH /payroll/sick-leaves/{id} — изменить черновик и пересчитать. */
export function useUpdateSickLeaveMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: SickLeavePayload }): Promise<SickLeave> => {
      const raw = await apiRequest<Parameters<typeof sickLeaveFromApi>[0]>(
        `/payroll/sick-leaves/${id}`,
        { method: 'PATCH', body: payload },
      );
      return sickLeaveFromApi(raw);
    },
    onSuccess: () => invalidateSickLeaves(queryClient),
  });
}

/** POST /payroll/sick-leaves/{id}/approve — утвердить черновик. */
export function useApproveSickLeaveMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: number): Promise<SickLeave> => {
      const raw = await apiRequest<Parameters<typeof sickLeaveFromApi>[0]>(
        `/payroll/sick-leaves/${id}/approve`,
        { method: 'POST' },
      );
      return sickLeaveFromApi(raw);
    },
    onSuccess: () => invalidateSickLeaves(queryClient),
  });
}

/** POST /payroll/sick-leaves/{id}/cancel — отменить больничный. */
export function useCancelSickLeaveMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: number): Promise<SickLeave> => {
      const raw = await apiRequest<Parameters<typeof sickLeaveFromApi>[0]>(
        `/payroll/sick-leaves/${id}/cancel`,
        { method: 'POST' },
      );
      return sickLeaveFromApi(raw);
    },
    onSuccess: () => invalidateSickLeaves(queryClient),
  });
}

/** DELETE /payroll/sick-leaves/{id} — удалить черновик. */
export function useDeleteSickLeaveMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/payroll/sick-leaves/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateSickLeaves(queryClient),
  });
}

function invalidateSickLeaves(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: qk.payrollSickLeaves });
  void queryClient.invalidateQueries({ queryKey: qk.payroll });
  void queryClient.invalidateQueries({ queryKey: qk.auditRoot });
  void queryClient.invalidateQueries({ queryKey: qk.reports });
}

/* ===== Stage 8: отпускные ===== */

export function useVacationsQuery(filters: Record<string, unknown> = {}, page?: number, perPage?: number, enabled = true) {
  return useQuery({
    queryKey: qk.payrollVacationList({ ...filters, page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof vacationCalculationFromApi>[0]>>(
        '/payroll/vacations',
        { params: withPagination(cleanFilters(filters), page, perPage) },
      );
      return { ...raw, items: raw.items.map(vacationCalculationFromApi) };
    },
    enabled,
  });
}

export function usePreviewVacationMutation() {
  return useMutation({
    mutationFn: (payload: VacationPayload) =>
      apiRequest<Record<string, unknown>>('/payroll/vacations/calculate', { method: 'POST', body: payload }),
  });
}

export function useCreateVacationMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: VacationPayload): Promise<VacationCalculation> => {
      const raw = await apiRequest<Parameters<typeof vacationCalculationFromApi>[0]>('/payroll/vacations', { method: 'POST', body: payload });
      return vacationCalculationFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useUpdateVacationMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: VacationPayload }): Promise<VacationCalculation> => {
      const raw = await apiRequest<Parameters<typeof vacationCalculationFromApi>[0]>(`/payroll/vacations/${id}`, { method: 'PATCH', body: payload });
      return vacationCalculationFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useDeleteVacationMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/payroll/vacations/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useApproveVacationMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: number): Promise<VacationCalculation> => {
      const raw = await apiRequest<Parameters<typeof vacationCalculationFromApi>[0]>(`/payroll/vacations/${id}/approve`, { method: 'POST' });
      return vacationCalculationFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function usePayVacationMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: { walletId: number; date?: string; categoryId?: number; amount?: number } }): Promise<VacationCalculation> => {
      const raw = await apiRequest<Parameters<typeof vacationCalculationFromApi>[0]>(`/payroll/vacations/${id}/pay`, { method: 'POST', body: payload });
      return vacationCalculationFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useCancelVacationMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: number): Promise<VacationCalculation> => {
      const raw = await apiRequest<Parameters<typeof vacationCalculationFromApi>[0]>(`/payroll/vacations/${id}/cancel`, { method: 'POST' });
      return vacationCalculationFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

/* ===== Stage 8: пособия ===== */

export function useBenefitsQuery(filters: Record<string, unknown> = {}, page?: number, perPage?: number, enabled = true) {
  return useQuery({
    queryKey: qk.payrollBenefitList({ ...filters, page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof employeeBenefitFromApi>[0]>>(
        '/payroll/benefits',
        { params: withPagination(cleanFilters(filters), page, perPage) },
      );
      return { ...raw, items: raw.items.map(employeeBenefitFromApi) };
    },
    enabled,
  });
}

export function usePreviewBenefitMutation() {
  return useMutation({
    mutationFn: (payload: BenefitPayload) =>
      apiRequest<Record<string, unknown>>('/payroll/benefits/calculate', { method: 'POST', body: payload }),
  });
}

export function useCreateBenefitMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: BenefitPayload): Promise<EmployeeBenefit> => {
      const raw = await apiRequest<Parameters<typeof employeeBenefitFromApi>[0]>('/payroll/benefits', { method: 'POST', body: payload });
      return employeeBenefitFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useUpdateBenefitMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: BenefitPayload }): Promise<EmployeeBenefit> => {
      const raw = await apiRequest<Parameters<typeof employeeBenefitFromApi>[0]>(`/payroll/benefits/${id}`, { method: 'PATCH', body: payload });
      return employeeBenefitFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useDeleteBenefitMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/payroll/benefits/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useApproveBenefitMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: number): Promise<EmployeeBenefit> => {
      const raw = await apiRequest<Parameters<typeof employeeBenefitFromApi>[0]>(`/payroll/benefits/${id}/approve`, { method: 'POST' });
      return employeeBenefitFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function usePayBenefitMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: { walletId: number; date?: string; categoryId?: number; amount?: number } }): Promise<EmployeeBenefit> => {
      const raw = await apiRequest<Parameters<typeof employeeBenefitFromApi>[0]>(`/payroll/benefits/${id}/pay`, { method: 'POST', body: payload });
      return employeeBenefitFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useCancelBenefitMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: number): Promise<EmployeeBenefit> => {
      const raw = await apiRequest<Parameters<typeof employeeBenefitFromApi>[0]>(`/payroll/benefits/${id}/cancel`, { method: 'POST' });
      return employeeBenefitFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

/* ===== Stage 8: расчёт при увольнении ===== */

export function useSeverancesQuery(filters: Record<string, unknown> = {}, page?: number, perPage?: number, enabled = true) {
  return useQuery({
    queryKey: qk.payrollSeveranceList({ ...filters, page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof severanceCalculationFromApi>[0]>>(
        '/payroll/severance',
        { params: withPagination(cleanFilters(filters), page, perPage) },
      );
      return { ...raw, items: raw.items.map(severanceCalculationFromApi) };
    },
    enabled,
  });
}

export function usePreviewSeveranceMutation() {
  return useMutation({
    mutationFn: (payload: SeverancePayload) =>
      apiRequest<Record<string, unknown>>('/payroll/severance/calculate', { method: 'POST', body: payload }),
  });
}

export function useCreateSeveranceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: SeverancePayload): Promise<SeveranceCalculation> => {
      const raw = await apiRequest<Parameters<typeof severanceCalculationFromApi>[0]>('/payroll/severance', { method: 'POST', body: payload });
      return severanceCalculationFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useUpdateSeveranceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: SeverancePayload }): Promise<SeveranceCalculation> => {
      const raw = await apiRequest<Parameters<typeof severanceCalculationFromApi>[0]>(`/payroll/severance/${id}`, { method: 'PATCH', body: payload });
      return severanceCalculationFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useDeleteSeveranceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/payroll/severance/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useApproveSeveranceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: number): Promise<SeveranceCalculation> => {
      const raw = await apiRequest<Parameters<typeof severanceCalculationFromApi>[0]>(`/payroll/severance/${id}/approve`, { method: 'POST' });
      return severanceCalculationFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function usePaySeveranceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: { walletId: number; date?: string; categoryId?: number; amount?: number } }): Promise<SeveranceCalculation> => {
      const raw = await apiRequest<Parameters<typeof severanceCalculationFromApi>[0]>(`/payroll/severance/${id}/pay`, { method: 'POST', body: payload });
      return severanceCalculationFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useCancelSeveranceMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: number): Promise<SeveranceCalculation> => {
      const raw = await apiRequest<Parameters<typeof severanceCalculationFromApi>[0]>(`/payroll/severance/${id}/cancel`, { method: 'POST' });
      return severanceCalculationFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

/* ===== Stage 8: исполнительные документы и удержания ===== */

export function useEnforcementDocumentsQuery(filters: Record<string, unknown> = {}, page?: number, perPage?: number, enabled = true) {
  return useQuery({
    queryKey: qk.payrollEnforcementDocumentList({ ...filters, page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof enforcementDocumentFromApi>[0]>>(
        '/payroll/enforcement-documents',
        { params: withPagination(cleanFilters(filters), page, perPage) },
      );
      return { ...raw, items: raw.items.map(enforcementDocumentFromApi) };
    },
    enabled,
  });
}

export function useCreateEnforcementDocumentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: EnforcementDocumentPayload): Promise<EnforcementDocument> => {
      const raw = await apiRequest<Parameters<typeof enforcementDocumentFromApi>[0]>('/payroll/enforcement-documents', { method: 'POST', body: payload });
      return enforcementDocumentFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useUpdateEnforcementDocumentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: EnforcementDocumentPayload }): Promise<EnforcementDocument> => {
      const raw = await apiRequest<Parameters<typeof enforcementDocumentFromApi>[0]>(`/payroll/enforcement-documents/${id}`, { method: 'PATCH', body: payload });
      return enforcementDocumentFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useDeleteEnforcementDocumentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/payroll/enforcement-documents/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function useEnforcementWithholdingsQuery(filters: Record<string, unknown> = {}, page?: number, perPage?: number, enabled = true) {
  return useQuery({
    queryKey: qk.payrollEnforcementWithholdingList({ ...filters, page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof enforcementWithholdingFromApi>[0]>>(
        '/payroll/enforcement/withholdings',
        { params: withPagination(cleanFilters(filters), page, perPage) },
      );
      return { ...raw, items: raw.items.map(enforcementWithholdingFromApi) };
    },
    enabled,
  });
}

export function useTransferWithholdingMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: number): Promise<EnforcementWithholding> => {
      const raw = await apiRequest<Parameters<typeof enforcementWithholdingFromApi>[0]>(`/payroll/enforcement/withholdings/${id}/transfer`, { method: 'POST' });
      return enforcementWithholdingFromApi(raw);
    },
    onSuccess: () => invalidateStage8(queryClient),
  });
}

export function downloadEnforcementRegister(from: string, to: string, format: 'csv' | 'json') {
  return apiDownload('/payroll/enforcement/register', { from, to, format }, { fallbackFilename: `enforcement_register_${from}_${to}.${format}` });
}

/* ===== Stage 8: отчётность НДФЛ ===== */

export function useNdfl6ReportQuery(year: number, quarter: number, enabled = true) {
  return useQuery({
    queryKey: qk.payrollNdfl6(year, quarter),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof ndfl6ReportFromApi>[0]>('/payroll/tax-reports/6-ndfl', { params: { year, quarter } });
      return ndfl6ReportFromApi(raw);
    },
    enabled,
  });
}

export function useNdfl2ReportQuery(year: number, employeeId: number | null, enabled = true) {
  return useQuery({
    queryKey: qk.payrollNdfl2(year, employeeId),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof ndfl2ReportFromApi>[0]>('/payroll/tax-reports/2-ndfl', {
        params: { year, employeeId: employeeId ?? undefined },
      });
      return ndfl2ReportFromApi(raw);
    },
    enabled,
  });
}

export function usePayrollReportExportsQuery(filters: Record<string, unknown> = {}, page?: number, perPage?: number, enabled = true) {
  return useQuery({
    queryKey: qk.payrollReportExportList({ ...filters, page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<PayrollReportExport>>('/payroll/tax-reports/exports', {
        params: withPagination(cleanFilters(filters), page, perPage),
      });
      return { ...raw, items: raw.items.map(payrollReportExportFromApi) };
    },
    enabled,
  });
}

export function useExport6NdflMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: { year: number; quarter: number }): Promise<PayrollReportExport> => {
      const raw = await apiRequest<PayrollReportExport>('/payroll/tax-reports/6-ndfl/exports', { method: 'POST', body: payload });
      return payrollReportExportFromApi(raw);
    },
    onSuccess: () => { void queryClient.invalidateQueries({ queryKey: qk.payrollReportExports }); },
  });
}

export function useExport2NdflMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: { year: number; employeeId?: number | null }): Promise<PayrollReportExport> => {
      const raw = await apiRequest<PayrollReportExport>('/payroll/tax-reports/2-ndfl/exports', { method: 'POST', body: payload });
      return payrollReportExportFromApi(raw);
    },
    onSuccess: () => { void queryClient.invalidateQueries({ queryKey: qk.payrollReportExports }); },
  });
}

export function downloadPayrollReportExport(exportItem: PayrollReportExport) {
  return apiDownload(exportItem.downloadUrl, {}, { fallbackFilename: exportItem.fileName });
}

function invalidateStage8(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: qk.payrollVacations });
  void queryClient.invalidateQueries({ queryKey: qk.payrollBenefits });
  void queryClient.invalidateQueries({ queryKey: qk.payrollSeverances });
  void queryClient.invalidateQueries({ queryKey: qk.payrollEnforcementDocuments });
  void queryClient.invalidateQueries({ queryKey: qk.payrollEnforcementWithholdings });
  void queryClient.invalidateQueries({ queryKey: qk.payroll });
  void queryClient.invalidateQueries({ queryKey: qk.transactionsAll });
  void queryClient.invalidateQueries({ queryKey: qk.reports });
  void queryClient.invalidateQueries({ queryKey: qk.auditRoot });
  void queryClient.invalidateQueries({ queryKey: ['payroll-debts'] });
  void queryClient.invalidateQueries({ queryKey: ['payroll-debt-employees'] });
  void queryClient.invalidateQueries({ queryKey: ['payroll-debt-employee'] });
  void queryClient.invalidateQueries({ queryKey: ['payroll-employee-history'] });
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
  void queryClient.invalidateQueries({ queryKey: ['payroll-debts'] });
  void queryClient.invalidateQueries({ queryKey: ['payroll-debt-employees'] });
  void queryClient.invalidateQueries({ queryKey: ['payroll-debt-employee'] });
  void queryClient.invalidateQueries({ queryKey: ['payroll-employee-history'] });
}

export interface PayrollDebtFilters {
  from?: string;
  to?: string;
  employeeId?: number;
  departmentId?: number;
  currency?: string;
  display?: 'gross' | 'net';
}

export function usePayrollDebtsQuery(filters: PayrollDebtFilters = {}, enabled = true) {
  return useQuery<PayrollDebtReport>({
    queryKey: ['payroll-debts', filters],
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof payrollDebtReportFromApi>[0]>('/payroll/debts', {
        params: cleanFilters(filters),
      });
      return payrollDebtReportFromApi(raw);
    },
    enabled,
  });
}


export interface PayrollDebtEmployeeFilters {
  from?: string;
  to?: string;
  employeeId?: number;
  departmentId?: number;
  currency?: string;
  status?: string;
  search?: string;
  sort?: string;
  order?: 'asc' | 'desc';
  page?: number;
  perPage?: number;
  display?: 'gross' | 'net';
}

export function usePayrollDebtEmployeesQuery(filters: PayrollDebtEmployeeFilters = {}, enabled = true) {
  return useQuery({
    queryKey: ['payroll-debt-employees', filters],
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof payrollDebtEmployeeReportFromApi>[0]>('/payroll/debts/employees', {
        params: cleanFilters(filters),
      });
      return payrollDebtEmployeeReportFromApi(raw);
    },
    enabled,
  });
}

export function usePayrollDebtEmployeeQuery(
  employeeId: number | null,
  filters: { from?: string; to?: string; currency?: string; status?: string; display?: 'gross' | 'net' } = {},
  enabled = true,
) {
  return useQuery({
    queryKey: ['payroll-debt-employee', employeeId, filters],
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof payrollDebtEmployeeDetailFromApi>[0]>(
        `/payroll/debts/employees/${employeeId}`,
        { params: cleanFilters(filters) },
      );
      return payrollDebtEmployeeDetailFromApi(raw);
    },
    enabled: enabled && employeeId !== null && employeeId > 0,
  });
}

export function useEmployeePayrollHistoryQuery(
  employeeId: number | null,
  page = 1,
  perPage = 50,
  enabled = true,
) {
  return useQuery<PayrollEmployeeHistory>({
    queryKey: ['payroll-employee-history', employeeId, page, perPage],
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof payrollEmployeeHistoryFromApi>[0]>(
        `/payroll/employees/${employeeId}/history`,
        { params: { page, perPage } },
      );
      return payrollEmployeeHistoryFromApi(raw);
    },
    enabled: enabled && employeeId !== null,
  });
}
