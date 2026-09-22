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

import { useCallback, useEffect, useState } from 'react';

/**
 * Tiny hash-based router. The sandbox serves a single Next.js route (`/`),
 * so SPA navigation happens through `location.hash` (e.g. `#/wallets`).
 */

export type RouteName =
  | 'dashboard'
  | 'wallets'
  | 'categories'
  | 'transactions'
  | 'budgets'
  | 'reports'
  | 'export'
  | 'settings'
  | 'rbac'
  | 'users'
  | 'counterparties'
  | 'counterparty'
  | 'profile'
  | 'forbidden'
  | 'not-found'
  | 'login';

const PATH_TO_ROUTE: Record<string, RouteName> = {
  '': 'dashboard',
  dashboard: 'dashboard',
  wallets: 'wallets',
  categories: 'categories',
  transactions: 'transactions',
  budgets: 'budgets',
  reports: 'reports',
  export: 'export',
  settings: 'settings',
  rbac: 'rbac',
  users: 'users',
  counterparties: 'counterparties',
  profile: 'profile',
  forbidden: 'forbidden',
  'not-found': 'not-found',
  login: 'login',
};

/** Parses the numeric id of a detail page (`#/counterparties/123`). */
function counterpartyIdFromPath(path: string): number | null {
  const match = /^counterparties\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

function parseHash(hash: string): RouteName {
  const raw = hash.replace(/^#\/?/, '').replace(/\/+$/, '');
  if (counterpartyIdFromPath(raw) !== null) return 'counterparty';
  return PATH_TO_ROUTE[raw] ?? 'not-found';
}

export function useHashRoute(): RouteName {
  const [route, setRoute] = useState<RouteName>(() =>
    typeof window === 'undefined' ? 'dashboard' : parseHash(window.location.hash),
  );

  useEffect(() => {
    const onHashChange = () => setRoute(parseHash(window.location.hash));
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  return route;
}

export function navigate(route: RouteName): void {
  if (typeof window === 'undefined') return;
  const nextHash = route === 'dashboard' ? '#/' : `#/${route}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Replaces current history entry without adding a new one. */
export function replaceRoute(route: RouteName): void {
  if (typeof window === 'undefined') return;
  const nextHash = route === 'dashboard' ? '#/' : `#/${route}`;
  window.history.replaceState(null, '', nextHash);
  window.dispatchEvent(new HashChangeEvent('hashchange'));
}

/** Navigates to the detail page of a counterparty (`#/counterparties/{id}`). */
export function navigateToCounterparty(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/counterparties/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/**
 * Reads the id of the currently open counterparty detail page
 * (`#/counterparties/{id}`) from the address bar.
 */
export function currentCounterpartyId(): number | null {
  if (typeof window === 'undefined') return null;
  const raw = window.location.hash.replace(/^#\/?/, '').replace(/\/+$/, '');
  return counterpartyIdFromPath(raw);
}

export function useNavigateTo(): (route: RouteName) => void {
  return useCallback((route: RouteName) => navigate(route), []);
}
