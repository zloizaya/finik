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
import {
  arApFromApi,
  balanceSheetFromApi,
  cashFlowFromApi,
  incomeStatementFromApi,
  payrollReportFromApi,
  type ArApKind,
  type ArApReport,
  type BalanceSheet,
  type CashFlow,
  type IncomeStatement,
  type PayrollReport,
} from '../../../entities/report';

/** Глобальная настройка «одно окно»: выбранное юрлицо (null = все). */
function useLegalEntityScopeId(): number | null {
  return useLegalEntityScopeStore((s) => s.legalEntityId);
}

/** GET /reports/income-statement?from=&to= */
export function useIncomeStatementQuery(from: string, to: string, enabled = true) {
  const legalEntityId = useLegalEntityScopeId();
  return useQuery({
    queryKey: qk.incomeStatement(from, to, legalEntityId),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof incomeStatementFromApi>[0]>(
        '/reports/income-statement',
        { params: { from, to, ...(legalEntityId !== null ? { legalEntityId } : {}) } },
      );
      return incomeStatementFromApi(raw) as IncomeStatement;
    },
    enabled,
  });
}

/** GET /reports/cash-flow?from=&to= */
export function useCashFlowQuery(from: string, to: string, enabled = true) {
  const legalEntityId = useLegalEntityScopeId();
  return useQuery({
    queryKey: qk.cashFlow(from, to, legalEntityId),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof cashFlowFromApi>[0]>('/reports/cash-flow', {
        params: { from, to, ...(legalEntityId !== null ? { legalEntityId } : {}) },
      });
      return cashFlowFromApi(raw) as CashFlow;
    },
    enabled,
  });
}

/** GET /reports/balance-sheet?asOf= */
export function useBalanceSheetQuery(asOf: string, enabled = true) {
  const legalEntityId = useLegalEntityScopeId();
  return useQuery({
    queryKey: qk.balanceSheet(asOf, legalEntityId),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof balanceSheetFromApi>[0]>('/reports/balance-sheet', {
        params: { asOf, ...(legalEntityId !== null ? { legalEntityId } : {}) },
      });
      return balanceSheetFromApi(raw) as BalanceSheet;
    },
    enabled,
  });
}

/** GET /reports/receivables?asOf= */
export function useReceivablesQuery(asOf: string, enabled = true) {
  const legalEntityId = useLegalEntityScopeId();
  return useQuery({
    queryKey: qk.receivables(asOf, legalEntityId),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof arApFromApi>[0]>('/reports/receivables', {
        params: { asOf, ...(legalEntityId !== null ? { legalEntityId } : {}) },
      });
      return arApFromApi(raw) as ArApReport;
    },
    enabled,
  });
}

/** GET /reports/payables?asOf= */
export function usePayablesQuery(asOf: string, enabled = true) {
  const legalEntityId = useLegalEntityScopeId();
  return useQuery({
    queryKey: qk.payables(asOf, legalEntityId),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof arApFromApi>[0]>('/reports/payables', {
        params: { asOf, ...(legalEntityId !== null ? { legalEntityId } : {}) },
      });
      return arApFromApi(raw) as ArApReport;
    },
    enabled,
  });
}

/** Selects the right AR/AP query by kind (shared by reports page and dashboard). */
export function useArApQuery(kind: ArApKind, asOf: string, enabled = true) {
  const legalEntityId = useLegalEntityScopeId();
  return useQuery({
    queryKey: kind === 'receivable' ? qk.receivables(asOf, legalEntityId) : qk.payables(asOf, legalEntityId),
    queryFn: async () => {
      const path = kind === 'receivable' ? '/reports/receivables' : '/reports/payables';
      const raw = await apiRequest<Parameters<typeof arApFromApi>[0]>(path, {
        params: { asOf, ...(legalEntityId !== null ? { legalEntityId } : {}) },
      });
      return arApFromApi(raw) as ArApReport;
    },
    enabled,
  });
}

/** GET /reports/payroll?from=&to= */
export function usePayrollReportQuery(from: string, to: string, enabled = true) {
  const legalEntityId = useLegalEntityScopeId();
  return useQuery({
    queryKey: qk.payrollReport(from, to, legalEntityId),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof payrollReportFromApi>[0]>(
        '/reports/payroll',
        { params: { from, to, ...(legalEntityId !== null ? { legalEntityId } : {}) } },
      );
      return payrollReportFromApi(raw) as PayrollReport;
    },
    enabled,
  });
}
