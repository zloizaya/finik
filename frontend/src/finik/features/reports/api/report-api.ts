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
import { useLegalEntityScopeStore } from '../../legal-entity/model/legal-entity-scope-store';
import { useReportMethodStore } from '../model/report-method-store';
import { useReportDepartmentStore } from '../model/report-department-store';
import {
  anomalyReportFromApi,
  arApFromApi,
  balanceSheetFromApi,
  cashFlowFromApi,
  forecastFromApi,
  incomeStatementFromApi,
  payrollReportFromApi,
  type AnomalyReport,
  type ArApKind,
  type ArApReport,
  type BalanceSheet,
  type CashFlow,
  type CashFlowForecast,
  type IncomeStatement,
  type PayrollReport,
} from '../../../entities/report';

/** Глобальная настройка «одно окно»: выбранное юрлицо (null = все). */
function useLegalEntityScopeId(): number | null {
  return useLegalEntityScopeStore((s) => s.legalEntityId);
}

/** Выбранный на странице отчётов метод учёта (этап N6, сохраняется в localStorage). */
function useReportMethod() {
  return useReportMethodStore((s) => s.method);
}

/** Выбранное подразделение для отчётов (null = все). */
function useReportDepartmentId(): number | null {
  return useReportDepartmentStore((s) => s.departmentId);
}

/** GET /reports/income-statement?from=&to= */
export function useIncomeStatementQuery(
  from: string,
  to: string,
  enabled = true,
  projectId: number | null = null,
) {
  const legalEntityId = useLegalEntityScopeId();
  const departmentId = useReportDepartmentId();
  const method = useReportMethod();
  return useQuery({
    queryKey: [qk.incomeStatement(from, to, legalEntityId, projectId, method), departmentId],
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof incomeStatementFromApi>[0]>(
        '/reports/income-statement',
        {
          params: {
            from,
            to,
            method,
            ...(legalEntityId !== null ? { legalEntityId } : {}),
            ...(departmentId !== null ? { departmentId } : {}),
            ...(projectId !== null ? { projectId } : {}),
          },
        },
      );
      return incomeStatementFromApi(raw) as IncomeStatement;
    },
    enabled,
    placeholderData: (previousData) => previousData,
  });
}

/** GET /reports/cash-flow?from=&to= */
export function useCashFlowQuery(
  from: string,
  to: string,
  enabled = true,
  projectId: number | null = null,
) {
  const legalEntityId = useLegalEntityScopeId();
  const departmentId = useReportDepartmentId();
  const method = useReportMethod();
  return useQuery({
    queryKey: [qk.cashFlow(from, to, legalEntityId, projectId, method), departmentId],
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof cashFlowFromApi>[0]>('/reports/cash-flow', {
        params: {
          from,
          to,
          method,
          ...(legalEntityId !== null ? { legalEntityId } : {}),
            ...(departmentId !== null ? { departmentId } : {}),
          ...(projectId !== null ? { projectId } : {}),
        },
      });
      return cashFlowFromApi(raw) as CashFlow;
    },
    enabled,
  });
}

/** GET /reports/balance-sheet?asOf= */
export function useBalanceSheetQuery(asOf: string, enabled = true, projectId: number | null = null) {
  const legalEntityId = useLegalEntityScopeId();
  const departmentId = useReportDepartmentId();
  const method = useReportMethod();
  return useQuery({
    queryKey: [qk.balanceSheet(asOf, legalEntityId, projectId, method), departmentId],
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof balanceSheetFromApi>[0]>('/reports/balance-sheet', {
        params: {
          asOf,
          method,
          ...(legalEntityId !== null ? { legalEntityId } : {}),
            ...(departmentId !== null ? { departmentId } : {}),
          ...(projectId !== null ? { projectId } : {}),
        },
      });
      return balanceSheetFromApi(raw) as BalanceSheet;
    },
    enabled,
  });
}

/** GET /reports/receivables?asOf= */
export function useReceivablesQuery(asOf: string, enabled = true, projectId: number | null = null) {
  const legalEntityId = useLegalEntityScopeId();
  const departmentId = useReportDepartmentId();
  const method = useReportMethod();
  return useQuery({
    queryKey: [qk.receivables(asOf, legalEntityId, projectId, method), departmentId],
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof arApFromApi>[0]>('/reports/receivables', {
        params: {
          asOf,
          method,
          ...(legalEntityId !== null ? { legalEntityId } : {}),
            ...(departmentId !== null ? { departmentId } : {}),
          ...(projectId !== null ? { projectId } : {}),
        },
      });
      return arApFromApi(raw) as ArApReport;
    },
    enabled,
  });
}

/** GET /reports/payables?asOf= */
export function usePayablesQuery(asOf: string, enabled = true, projectId: number | null = null) {
  const legalEntityId = useLegalEntityScopeId();
  const departmentId = useReportDepartmentId();
  const method = useReportMethod();
  return useQuery({
    queryKey: [qk.payables(asOf, legalEntityId, projectId, method), departmentId],
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof arApFromApi>[0]>('/reports/payables', {
        params: {
          asOf,
          method,
          ...(legalEntityId !== null ? { legalEntityId } : {}),
            ...(departmentId !== null ? { departmentId } : {}),
          ...(projectId !== null ? { projectId } : {}),
        },
      });
      return arApFromApi(raw) as ArApReport;
    },
    enabled,
  });
}

/** Selects the right AR/AP query by kind (shared by reports page and dashboard). */
export function useArApQuery(kind: ArApKind, asOf: string, enabled = true, projectId: number | null = null) {
  const legalEntityId = useLegalEntityScopeId();
  const departmentId = useReportDepartmentId();
  const method = useReportMethod();
  return useQuery({
    queryKey: [
      kind === 'receivable'
        ? qk.receivables(asOf, legalEntityId, projectId, method)
        : qk.payables(asOf, legalEntityId, projectId, method),
      departmentId,
    ],
    queryFn: async () => {
      const path = kind === 'receivable' ? '/reports/receivables' : '/reports/payables';
      const raw = await apiRequest<Parameters<typeof arApFromApi>[0]>(path, {
        params: {
          asOf,
          method,
          ...(legalEntityId !== null ? { legalEntityId } : {}),
            ...(departmentId !== null ? { departmentId } : {}),
          ...(projectId !== null ? { projectId } : {}),
        },
      });
      return arApFromApi(raw) as ArApReport;
    },
    enabled,
  });
}

export interface PayrollReportQueryOptions {
  /** undefined — глобальный фильтр «одно окно»; null — все юрлица. */
  legalEntityId?: number | null;
  /** undefined — глобальный фильтр отчётов; null — все подразделения. */
  departmentId?: number | null;
  /** null/undefined — базовая валюта по умолчанию. */
  baseCurrency?: string | null;
}

/** GET /reports/payroll?from=&to=&legalEntityId=&departmentId=&baseCurrency= */
export function usePayrollReportQuery(
  from: string,
  to: string,
  enabled = true,
  options: PayrollReportQueryOptions = {},
) {
  const scopeLegalEntityId = useLegalEntityScopeId();
  const scopeDepartmentId = useReportDepartmentId();
  const legalEntityId = options.legalEntityId !== undefined ? options.legalEntityId : scopeLegalEntityId;
  const departmentId = options.departmentId !== undefined ? options.departmentId : scopeDepartmentId;
  const baseCurrency = options.baseCurrency ?? null;
  return useQuery({
    queryKey: [
      qk.payrollReport(from, to, legalEntityId),
      departmentId,
      baseCurrency ?? '',
    ],
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof payrollReportFromApi>[0]>(
        '/reports/payroll',
        {
          params: {
            from,
            to,
            ...(legalEntityId !== null ? { legalEntityId } : {}),
            ...(departmentId !== null ? { departmentId } : {}),
            ...(baseCurrency !== null && baseCurrency !== '' ? { baseCurrency } : {}),
          },
        },
      );
      return payrollReportFromApi(raw) as PayrollReport;
    },
    enabled,
  });
}

/** GET /reports/cash-flow-forecast?from=&horizon= (этап N5.2). */
export function useCashFlowForecastQuery(from: string, horizon: number, enabled = true) {
  const legalEntityId = useLegalEntityScopeId();
  return useQuery({
    queryKey: qk.cashFlowForecast(from, from, horizon, legalEntityId),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof forecastFromApi>[0]>(
        '/reports/cash-flow-forecast',
        {
          params: {
            from,
            horizon,
            ...(legalEntityId !== null ? { legalEntityId } : {}),
          },
        },
      );
      return forecastFromApi(raw) as CashFlowForecast;
    },
    enabled,
  });
}

/** GET /reports/anomalies?from=&to= (этап N5.3). */
export function useAnomaliesQuery(from: string, to: string, enabled = true) {
  const legalEntityId = useLegalEntityScopeId();
  return useQuery({
    queryKey: qk.anomalies(from, to, null, legalEntityId),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof anomalyReportFromApi>[0]>('/reports/anomalies', {
        params: {
          from,
          to,
          ...(legalEntityId !== null ? { legalEntityId } : {}),
        },
      });
      return anomalyReportFromApi(raw) as AnomalyReport;
    },
    enabled,
  });
}
