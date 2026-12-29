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

import { create } from 'zustand';
import type { ModuleMap } from '../../../entities/module';

/**
 * localStorage key with the session flag (the API token itself
 * lives only in an httpOnly cookie and is invisible to JS). The flag means
 * «a cookie session probably exists» — it is confirmed on boot via /auth/me;
 * the server is the source of truth and can invalidate the cookie anytime.
 */
export const AUTH_SESSION_STORAGE_KEY = 'finik.auth.session';

/** Pre-cookie-auth key holding the raw token — removed on load (migration). */
const LEGACY_TOKEN_STORAGE_KEY = 'finik.auth.token';

/** Application sections gated by RBAC (route names come from the RBAC route list). */
export type SectionKey =
  | 'dashboard'
  | 'wallets'
  | 'categories'
  | 'departments'
  | 'transactions'
  | 'transaction-templates'
  | 'budgets'
  | 'funds'
  | 'projects'
  | 'recurring'
  | 'notifications'
  | 'notification-rules'
  | 'payment-calendar'
  | 'reports'
  | 'owner-dashboard'
  | 'imports'
  | 'export'
  | 'settings'
  | 'audit'
  | 'rbac'
  | 'users'
  | 'counterparties'
  | 'documents'
  | 'tax'
  | 'tasks'
  | 'contracts'
  | 'invoices'
  | 'deals'
  | 'crm-automation'
  | 'salebot'
  | 'bizon365'
  | 'imbox'
  | 'uis'
  | 'contacts'
  | 'accounting'
  | 'fixed-assets'
  | 'employees'
  | 'employee-calendar'
  | 'staffing'
  | 'payroll'
  | 'absences'
  | 'products'
  | 'warehouses'
  | 'stock'
  | 'stock-receipts'
  | 'purchase-requests'
  | 'procurement'
  | 'payment-requests'
  | 'approval-routes'
  | 'legal-entities'
  | 'forecast'
  | 'anomalies'
  | 'assistant';

export type Grants = Record<SectionKey, boolean | undefined>;

interface AuthState {
  /** true when a cookie session is believed to exist (confirmed via /auth/me on boot). */
  sessionActive: boolean;
  userId: string | null;
  /** Assigned roles from /auth/me (admin/manager/accountant/buyer/custom). */
  roles: string[];
  /** Additive permission names from /auth/me (route names + service permissions). */
  permissions: string[];
  grants: Grants;
  /** Runtime module state from /auth/me; a missing key means enabled. */
  modules: ModuleMap;
  /** true right after session restore starts, until /auth/me confirms it. */
  checking: boolean;
  /** Ошибка восстановления сессии (backend/proxy недоступен после повторов). */
  sessionError: string | null;
  setChecking: (checking: boolean) => void;
  setSessionError: (error: string | null) => void;
  setSession: (userId: string | null, roles?: string[], permissions?: string[]) => void;
  setGrant: (section: SectionKey, allowed: boolean) => void;
  setModules: (modules: ModuleMap) => void;
  clear: () => void;
}

const emptyGrants: Grants = {
  dashboard: undefined,
  wallets: undefined,
  categories: undefined,
  departments: undefined,
  transactions: undefined,
  'transaction-templates': undefined,
  budgets: undefined,
  funds: undefined,
  projects: undefined,
  recurring: undefined,
  notifications: undefined,
  'notification-rules': undefined,
  'payment-calendar': undefined,
  reports: undefined,
  'owner-dashboard': undefined,
  imports: undefined,
  export: undefined,
  settings: undefined,
  audit: undefined,
  rbac: undefined,
  users: undefined,
  counterparties: undefined,
  documents: undefined,
  tax: undefined,
  tasks: undefined,
  contracts: undefined,
  invoices: undefined,
  deals: undefined,
  'crm-automation': undefined,
  salebot: undefined,
  bizon365: undefined,
  imbox: undefined,
  uis: undefined,
  contacts: undefined,
  accounting: undefined,
  'fixed-assets': undefined,
  employees: undefined,
  'employee-calendar': undefined,
  staffing: undefined,
  payroll: undefined,
  absences: undefined,
  products: undefined,
  warehouses: undefined,
  stock: undefined,
  'stock-receipts': undefined,
  'purchase-requests': undefined,
  procurement: undefined,
  'payment-requests': undefined,
  'approval-routes': undefined,
  'legal-entities': undefined,
  forecast: undefined,
  anomalies: undefined,
  assistant: undefined,
};

function readSessionFlag(): boolean {
  if (typeof window === 'undefined') return false;
  try {
    // Migration: the pre-cookie-auth token lived in localStorage. Drop it —
    // it is dead weight and a (revoked) secret we no longer want to keep.
    window.localStorage.removeItem(LEGACY_TOKEN_STORAGE_KEY);
    return window.localStorage.getItem(AUTH_SESSION_STORAGE_KEY) === '1';
  } catch {
    return false;
  }
}

function persistSessionFlag(active: boolean): void {
  if (typeof window === 'undefined') return;
  try {
    if (active) window.localStorage.setItem(AUTH_SESSION_STORAGE_KEY, '1');
    else window.localStorage.removeItem(AUTH_SESSION_STORAGE_KEY);
  } catch {
    // storage unavailable (private mode) — session simply won't survive reload
  }
}

export const useAuthStore = create<AuthState>((set) => ({
  sessionActive: readSessionFlag(),
  userId: null,
  roles: [],
  permissions: [],
  grants: { ...emptyGrants },
  modules: {},
  checking: readSessionFlag(),
  sessionError: null,
  setChecking: (checking) => set({ checking }),
  setSessionError: (sessionError) => set({ sessionError }),
  setSession: (userId, roles = [], permissions = []) => {
    persistSessionFlag(true);
    set({
      sessionActive: true,
      userId,
      roles,
      permissions,
      grants: { ...emptyGrants },
      modules: {},
      sessionError: null,
    });
  },
  setGrant: (section, allowed) =>
    set((state) => ({ grants: { ...state.grants, [section]: allowed } })),
  setModules: (modules) => set({ modules }),
  clear: () => {
    persistSessionFlag(false);
    set({
      sessionActive: false,
      userId: null,
      roles: [],
      permissions: [],
      grants: { ...emptyGrants },
      modules: {},
      checking: false,
      sessionError: null,
    });
  },
}));

/** Imperative access for non-reactive code (http client, dialogs). */
export function clearAuthSession(): void {
  useAuthStore.getState().clear();
}
