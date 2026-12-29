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

import { ApiError, apiRequest } from '../api/http-client';
import { useAuthStore, type SectionKey } from '@/finik/features/auth/model/auth-store';
import { isModuleEnabled, type ModuleKey } from '@/finik/entities/module';

/**
 * RBAC-aware UI.
 *
 * The API contract does not expose the roles of the current user:
 * `GET /auth/me` returns only `userId`, and `GET /rbac/roles` is admin-only.
 * Therefore the SPA resolves section visibility with a universal fallback —
 * a light "probe" request per section right after login:
 *   - 200          -> section allowed
 *   - 422          -> allowed (rejected by validation, i.e. past RBAC)
 *   - 403          -> not allowed (menu item is not rendered, direct visits
 *                     are redirected to the 403 page)
 *   - 401          -> handled globally (logout)
 *   - network/5xx  -> treated as allowed so that normal error UI is shown
 *
 * See README for the full mapping table (route name <-> section).
 */

interface SectionDefinition {
  key: SectionKey;
  /** Primary API route permission guarding the section (route naming). */
  routeName: string;
  probe: () => Promise<unknown>;
}

const REPORT_PROBE_RANGE = 'from=2000-01-01&to=2000-01-01';

// probes must not fire the global 403 redirect — a denied section is an expected outcome
const probeOptions = { silentForbidden: true } as const;

export const SECTIONS: Record<SectionKey, SectionDefinition> = {
  dashboard: {
    key: 'dashboard',
    routeName: 'app/index',
    // the dashboard aggregates data the user already has access to
    probe: async () => true,
  },
  wallets: {
    key: 'wallets',
    routeName: 'wallet/index',
    probe: () => apiRequest('/wallets?perPage=1', probeOptions),
  },
  categories: {
    key: 'categories',
    routeName: 'category/index',
    probe: () => apiRequest('/categories?perPage=1', probeOptions),
  },

  departments: {
    key: 'departments',
    routeName: 'department/index',
    probe: () => apiRequest('/departments?perPage=1', probeOptions),
  },
  transactions: {
    key: 'transactions',
    routeName: 'transaction/index',
    probe: () => apiRequest('/transactions?perPage=1', probeOptions),
  },
  'transaction-templates': {
    key: 'transaction-templates',
    routeName: 'transaction-template/index',
    probe: () => apiRequest('/transaction-templates?perPage=1', probeOptions),
  },
  budgets: {
    key: 'budgets',
    routeName: 'budget/index',
    probe: () => apiRequest('/budgets?perPage=1', probeOptions),
  },
  funds: {
    key: 'funds',
    routeName: 'fund/index',
    probe: () => apiRequest('/funds?perPage=1', probeOptions),
  },
  projects: {
    key: 'projects',
    routeName: 'project/index',
    probe: () => apiRequest('/projects?perPage=1', probeOptions),
  },
  recurring: {
    key: 'recurring',
    routeName: 'recurring-rule/index',
    probe: () => apiRequest('/recurring-rules', probeOptions),
  },
  notifications: {
    key: 'notifications',
    routeName: 'notification/index',
    // the inbox is available to every authenticated user
    probe: () => apiRequest('/notifications?perPage=1', probeOptions),
  },
  'notification-rules': {
    key: 'notification-rules',
    routeName: 'notification-rule/index',
    // rules are admin-only: 403 for the other roles
    probe: () => apiRequest('/notification-rules?perPage=1', probeOptions),
  },
  'payment-calendar': {
    key: 'payment-calendar',
    routeName: 'payment-calendar/index',
    // the calendar is available to roles without report/* (manager);
    // invalid range returns 422 when RBAC allows the route, 403 otherwise
    probe: () => apiRequest(`/reports/payment-calendar?${REPORT_PROBE_RANGE}`, probeOptions),
  },
  imports: {
    key: 'imports',
    routeName: 'import/index',
    probe: () => apiRequest('/imports?perPage=1', probeOptions),
  },
  reports: {
    key: 'reports',
    routeName: 'report/income-statement',
    probe: () => apiRequest(`/reports/income-statement?${REPORT_PROBE_RANGE}`, probeOptions),
  },
  'owner-dashboard': {
    key: 'owner-dashboard',
    routeName: 'report/owner-dashboard',
    // asOf defaults to today; 403 means the role has no report/owner-dashboard grant
    probe: () => apiRequest('/reports/owner-dashboard', probeOptions),
  },
  export: {
    key: 'export',
    routeName: 'export/index',
    // an invalid format returns 422 when RBAC allows the route, 403 otherwise
    probe: () => apiRequest(`/export?${REPORT_PROBE_RANGE}&format=__probe`, probeOptions),
  },
  settings: {
    key: 'settings',
    routeName: 'settings/index',
    // Full settings are admin-only; manager/accountant may enter the narrow
    // read-only «Настройки → Задачи» section. Probe the task-type directory as
    // the fallback so the gear item appears without granting other settings.
    probe: async () => {
      try {
        await apiRequest('/settings', probeOptions);
        return true;
      } catch (error) {
        if (!(error instanceof ApiError) || error.status !== 403) throw error;
        await apiRequest('/task-types', probeOptions);
        return true;
      }
    },
  },
  audit: {
    key: 'audit',
    routeName: 'audit/index',
    probe: () => apiRequest('/audit?perPage=1', probeOptions),
  },
  rbac: {
    key: 'rbac',
    routeName: 'rbac/roles',
    probe: () => apiRequest('/rbac/permissions', probeOptions),
  },
  users: {
    key: 'users',
    routeName: 'user/index',
    probe: () => apiRequest('/users', probeOptions),
  },
  'fixed-assets': {
    key: 'fixed-assets',
    routeName: 'fixed-asset/index',
    probe: () => apiRequest('/fixed-assets?perPage=1', probeOptions),
  },
  employees: {
    key: 'employees',
    routeName: 'employee/index',
    probe: () => apiRequest('/employees?perPage=1', probeOptions),
  },
  'employee-calendar': {
    key: 'employee-calendar',
    routeName: 'employee/calendar/index',
    probe: () => apiRequest('/employees/calendar?from=2000-01-01&to=2000-01-01', probeOptions),
  },
  payroll: {
    key: 'payroll',
    routeName: 'payroll/index',
    // manager has only production-calendar rights in payroll; fall back to
    // the calendar read route when the full payroll list is forbidden.
    probe: async () => {
      try {
        await apiRequest('/payroll?perPage=1', probeOptions);
        return true;
      } catch (error) {
        if (!(error instanceof ApiError) || error.status !== 403) throw error;
        await apiRequest(`/payroll/calendars/${new Date().getFullYear()}`, probeOptions);
        return true;
      }
    },
  },
  absences: {
    key: 'absences',
    routeName: 'absence/index',
    probe: () => apiRequest('/absences?from=2000-01-01&to=2000-01-01', probeOptions),
  },
  staffing: {
    key: 'staffing',
    routeName: 'staffing/coverage',
    probe: () => apiRequest('/staffing/coverage', probeOptions),
  },
  products: {
    key: 'products',
    routeName: 'product/index',
    probe: () => apiRequest('/products?perPage=1', probeOptions),
  },
  warehouses: {
    key: 'warehouses',
    routeName: 'warehouse/index',
    probe: () => apiRequest('/warehouses?perPage=1', probeOptions),
  },
  stock: {
    key: 'stock',
    // the section is guarded by the movements list permission
    routeName: 'stock/movement-index',
    probe: () => apiRequest('/stock-movements?perPage=1', probeOptions),
  },
  'stock-receipts': {
    key: 'stock-receipts',
    // Приёмки доступны и бухгалтеру (только чтение/экспорт), даже если
    // старые складские движения ему запрещены.
    routeName: 'stock/receipt-index',
    probe: () => apiRequest('/stock/receipts?perPage=1', probeOptions),
  },
  'purchase-requests': {
    key: 'purchase-requests',
    routeName: 'purchase-request/index',
    probe: () => apiRequest('/purchase-requests?perPage=1', probeOptions),
  },
  procurement: {
    key: 'procurement',
    routeName: 'purchase-batch/index',
    probe: () => apiRequest('/purchase-batches?perPage=1', probeOptions),
  },
  tasks: {
    key: 'tasks',
    routeName: 'task/index',
    probe: () => apiRequest('/tasks', probeOptions),
  },
  tax: {
    key: 'tax',
    routeName: 'tax/calendar',
    probe: () => apiRequest('/tax/calendar', probeOptions),
  },
  documents: {
    key: 'documents',
    routeName: 'document/index',
    probe: () => apiRequest('/documents?perPage=1', probeOptions),
  },
  counterparties: {
    key: 'counterparties',
    routeName: 'counterparty/index',
    probe: () => apiRequest('/counterparties?perPage=1', probeOptions),
  },
  contracts: {
    key: 'contracts',
    routeName: 'contract/index',
    probe: () => apiRequest('/contracts?perPage=1', probeOptions),
  },
  invoices: {
    key: 'invoices',
    routeName: 'invoice/index',
    probe: () => apiRequest('/invoices?perPage=1', probeOptions),
  },
  'crm-automation': {
    key: 'crm-automation',
    routeName: 'crm-automation/rule-index',
    probe: () => apiRequest('/crm/automation/rules?perPage=1', probeOptions),
  },
  salebot: {
    key: 'salebot',
    routeName: 'salebot/client/index',
    probe: () => apiRequest('/salebot/clients?perPage=1', probeOptions),
  },
  bizon365: {
    key: 'bizon365',
    routeName: 'bizon365/webinar/index',
    probe: () => apiRequest('/bizon365/webinars?perPage=1', probeOptions),
  },
  uis: {
    key: 'uis',
    routeName: 'uis/call-log/index',
    probe: () => apiRequest('/uis/call-logs?perPage=1', probeOptions),
  },
  imbox: {
    key: 'imbox',
    routeName: 'imbox/conversation/index',
    probe: () => apiRequest('/imbox/conversations?perPage=1', probeOptions),
  },
  deals: {
    key: 'deals',
    routeName: 'deal/index',
    // deal/kanban is available to accountant; index requires deal/index
    probe: () => apiRequest('/deals?perPage=1', probeOptions),
  },
  contacts: {
    key: 'contacts',
    routeName: 'contact/index',
    probe: () => apiRequest('/contacts?perPage=1', probeOptions),
  },
  accounting: {
    key: 'accounting',
    routeName: 'accounting-account/index',
    // the ledger is admin/accountant only: 403 for manager
    probe: () => apiRequest('/accounting/accounts', probeOptions),
  },
  'payment-requests': {
    key: 'payment-requests',
    routeName: 'payment-request/index',
    probe: () => apiRequest('/payment-requests?perPage=1', probeOptions),
  },
  'approval-routes': {
    key: 'approval-routes',
    routeName: 'approval-route/index',
    // routes are admin-only: 403 for the other roles
    probe: () => apiRequest('/approval-routes?perPage=1', probeOptions),
  },
  'legal-entities': {
    key: 'legal-entities',
    routeName: 'legal-entity/index',
    // resource is admin-only by default: 403 for the other roles
    probe: () => apiRequest('/legal-entities?perPage=1', probeOptions),
  },
  forecast: {
    key: 'forecast',
    routeName: 'report/cash-flow-forecast',
    // a range starting before today returns 422 when RBAC allows the route,
    // 403 otherwise (manager has the route explicitly, accountant via report/*)
    probe: () => apiRequest(`/reports/cash-flow-forecast?${REPORT_PROBE_RANGE}`, probeOptions),
  },
  anomalies: {
    key: 'anomalies',
    routeName: 'report/anomalies',
    // a baseline window longer than 365 days returns 422 past RBAC
    probe: () => apiRequest(`/reports/anomalies?${REPORT_PROBE_RANGE}`, probeOptions),
  },
  assistant: {
    key: 'assistant',
    routeName: 'assistant/ask',
    // there is no GET route: a too-short question returns 422 past RBAC
    probe: () =>
      apiRequest(
        '/assistant/ask',
        { method: 'POST', body: { question: 'x' }, ...probeOptions },
      ),
  },
};

/** True when a probe result means "allowed". */
function probePassed(error: unknown): boolean {
  if (!(error instanceof ApiError)) return true;
  if (error.status === 403) return false;
  // 422 = past RBAC, rejected by validation -> allowed
  return true;
}

async function probeSection(section: SectionDefinition): Promise<boolean> {
  try {
    await section.probe();
    return true;
  } catch (error) {
    return probePassed(error);
  }
}

/** Runs probes for every section in parallel and stores the grants. */
const SECTION_MODULE: Partial<Record<SectionKey, ModuleKey>> = {
  wallets: 'wallet',
  categories: 'category',
  departments: 'department',
  transactions: 'transaction',
  'transaction-templates': 'transaction-template',
  budgets: 'budget',
  funds: 'fund',
  projects: 'project',
  recurring: 'recurring',
  notifications: 'notification',
  'notification-rules': 'notification',
  'payment-calendar': 'payment-schedule',
  reports: 'report',
  'owner-dashboard': 'owner-dashboard',
  imports: 'import',
  export: 'export',
  audit: 'audit',
  rbac: 'rbac',
  users: 'user',
  counterparties: 'counterparty',
  documents: 'document',
  tax: 'tax',
  tasks: 'task',
  contracts: 'contract',
  invoices: 'invoice',
  deals: 'deal',
  'crm-automation': 'crm-automation',
  salebot: 'salebot',
  bizon365: 'bizon365',
  uis: 'uis',
  imbox: 'imbox',
  contacts: 'contact',
  accounting: 'accounting',
  'fixed-assets': 'fixed-asset',
  employees: 'employee',
  'employee-calendar': 'employee',
  staffing: 'employee',
  payroll: 'payroll',
  absences: 'absence',
  products: 'inventory',
  warehouses: 'inventory',
  stock: 'inventory',
  'stock-receipts': 'inventory',
  'purchase-requests': 'inventory',
  procurement: 'inventory',
  'payment-requests': 'payment-request',
  'approval-routes': 'approval',
};

export async function probeAllSections(): Promise<void> {
  const modules = useAuthStore.getState().modules;
  await Promise.all(
    Object.values(SECTIONS).map(async (section) => {
      const moduleKey = SECTION_MODULE[section.key];
      if (moduleKey !== undefined && !isModuleEnabled(modules, moduleKey)) {
        useAuthStore.getState().setGrant(section.key, false);
        return;
      }
      const allowed = await probeSection(section);
      useAuthStore.getState().setGrant(section.key, allowed);
    }),
  );
}
