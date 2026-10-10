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

/** localStorage key mirrored by the http client (avoids import cycles). */
export const AUTH_TOKEN_STORAGE_KEY = 'finik.auth.token';

/** Application sections gated by RBAC (route names come from API.md «Rbac»). */
export type SectionKey =
  | 'dashboard'
  | 'wallets'
  | 'categories'
  | 'transactions'
  | 'budgets'
  | 'projects'
  | 'recurring'
  | 'notifications'
  | 'notification-rules'
  | 'payment-calendar'
  | 'reports'
  | 'export'
  | 'settings'
  | 'audit'
  | 'rbac'
  | 'users'
  | 'counterparties'
  | 'contracts'
  | 'invoices'
  | 'fixed-assets'
  | 'employees'
  | 'payroll'
  | 'products'
  | 'warehouses'
  | 'stock'
  | 'payment-requests'
  | 'approval-routes'
  | 'legal-entities'
  | 'forecast'
  | 'anomalies'
  | 'assistant';

export type Grants = Record<SectionKey, boolean | undefined>;

interface AuthState {
  token: string | null;
  userId: string | null;
  grants: Grants;
  /** true right after token restore, until /auth/me confirms it. */
  checking: boolean;
  setChecking: (checking: boolean) => void;
  setSession: (token: string, userId: string | null) => void;
  setGrant: (section: SectionKey, allowed: boolean) => void;
  clear: () => void;
}

const emptyGrants: Grants = {
  dashboard: undefined,
  wallets: undefined,
  categories: undefined,
  transactions: undefined,
  budgets: undefined,
  projects: undefined,
  recurring: undefined,
  notifications: undefined,
  'notification-rules': undefined,
  'payment-calendar': undefined,
  reports: undefined,
  export: undefined,
  settings: undefined,
  audit: undefined,
  rbac: undefined,
  users: undefined,
  counterparties: undefined,
  contracts: undefined,
  invoices: undefined,
  'fixed-assets': undefined,
  employees: undefined,
  payroll: undefined,
  products: undefined,
  warehouses: undefined,
  stock: undefined,
  'payment-requests': undefined,
  'approval-routes': undefined,
  'legal-entities': undefined,
  forecast: undefined,
  anomalies: undefined,
  assistant: undefined,
};

export function readStoredToken(): string | null {
  if (typeof window === 'undefined') return null;
  try {
    return window.localStorage.getItem(AUTH_TOKEN_STORAGE_KEY);
  } catch {
    return null;
  }
}

function persistToken(token: string | null): void {
  if (typeof window === 'undefined') return;
  try {
    if (token) window.localStorage.setItem(AUTH_TOKEN_STORAGE_KEY, token);
    else window.localStorage.removeItem(AUTH_TOKEN_STORAGE_KEY);
  } catch {
    // storage unavailable (private mode) — session simply won't survive reload
  }
}

export const useAuthStore = create<AuthState>((set) => ({
  token: typeof window !== 'undefined' ? readStoredToken() : null,
  userId: null,
  grants: { ...emptyGrants },
  checking: typeof window !== 'undefined' && readStoredToken() !== null,
  setChecking: (checking) => set({ checking }),
  setSession: (token, userId) => {
    persistToken(token);
    set({ token, userId, grants: { ...emptyGrants } });
  },
  setGrant: (section, allowed) =>
    set((state) => ({ grants: { ...state.grants, [section]: allowed } })),
  clear: () => {
    persistToken(null);
    set({ token: null, userId: null, grants: { ...emptyGrants }, checking: false });
  },
}));

/** Imperative access for non-reactive code (http client, dialogs). */
export function clearAuthSession(): void {
  useAuthStore.getState().clear();
}
