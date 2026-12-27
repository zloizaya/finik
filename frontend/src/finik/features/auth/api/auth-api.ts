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

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import { probeAllSections } from '../../../shared/lib/rbac';
import { useAuthStore } from '../model/auth-store';
import type { User } from '../../../entities/user';

/** POST /auth/tokens */
export interface LoginPayload {
  email: string;
  password: string;
}

export interface LoginResponse {
  token: string;
}

/** GET /auth/me */
export interface MeResponse {
  userId: string;
  email: string;
  firstName: string | null;
  lastName: string | null;
  middleName: string | null;
  phone: string | null;
  /** Assigned RBAC roles (e.g. ['admin']). Used to gate write actions in the UI. */
  roles: string[];
  /**
   * Permission names from the RBAC storage (route names + service permissions,
   * e.g. `task/view-all`). Additive: older backends may omit the field.
   */
  permissions?: string[];
  /** Runtime module states. Additive: absent means all modules are enabled. */
  modules?: Record<string, boolean>;
}

/** PATCH /auth/me/password — self-service password change. */
export interface ChangePasswordPayload {
  currentPassword: string;
  newPassword: string;
}

export interface ChangePasswordResponse {
  passwordChanged: boolean;
}

/** PATCH /auth/me — profile fields optional; empty string clears the value. Email cannot be cleared. */
export interface UpdateProfilePayload {
  firstName: string;
  lastName: string;
  middleName: string;
  email: string;
  phone: string;
}

/**
 * GET /users — user list (full profile + roles). Used by the RBAC role-assignment
 * dropdown and the Users admin page. Kept under the auth api for backwards
 * compatibility with the RBAC page import.
 */
export type UserSummary = User;

/** POST /auth/tokens/revoke */
export interface RevokeResponse {
  loggedOut: boolean;
}

export const authApi = {
  login: (payload: LoginPayload) =>
    apiRequest<LoginResponse>('/auth/tokens', { method: 'POST', body: payload }),
  me: () => apiRequest<MeResponse>('/auth/me'),
  updateProfile: (payload: UpdateProfilePayload) =>
    apiRequest<MeResponse>('/auth/me', { method: 'PATCH', body: payload }),
  changePassword: (payload: ChangePasswordPayload) =>
    apiRequest<ChangePasswordResponse>('/auth/me/password', { method: 'PATCH', body: payload }),
  revoke: () => apiRequest<RevokeResponse>('/auth/tokens/revoke', { method: 'POST' }),
  users: () => apiRequest<User[]>('/users'),
};

/** POST /auth/tokens: the server sets the httpOnly auth cookie;
 * the JSON `token` field remains for API clients (Postman/tests) and is
 * ignored here — the browser cannot read the cookie. */
export function useLoginMutation() {
  const setSession = useAuthStore((s) => s.setSession);
  const setModules = useAuthStore((s) => s.setModules);
  return useMutation({
    mutationFn: async (payload: LoginPayload) => {
      await authApi.login(payload);
      const me = await authApi.me();
      setSession(me.userId, me.roles, me.permissions ?? []);
      // `setSession` сбрасывает карту модулей. Применяем её до RBAC-проб,
      // иначе probeAllSections успевает запросить API выключенного модуля.
      setModules(me.modules ?? {});
      await probeAllSections();
      return me;
    },
  });
}

/** POST /auth/tokens/revoke: revoke must work even when the token is already dead. */
export function useLogoutMutation() {
  const clear = useAuthStore((s) => s.clear);
  return useMutation({
    mutationFn: async () => {
      try {
        await authApi.revoke();
      } catch {
        // 401/404/network — token is already unusable, logout locally anyway
      }
    },
    onSuccess: () => {
      clear();
    },
  });
}

/** GET /auth/me — session validation on boot. */
export function useMeQuery(enabled: boolean) {
  return useQuery({
    queryKey: ['auth', 'me'],
    queryFn: () => authApi.me(),
    enabled,
    retry: false,
    staleTime: Infinity,
  });
}

/** PATCH /auth/me: invalidates the cached profile and the user list so the SPA reflects the change. */
export function useUpdateProfileMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: UpdateProfilePayload) => authApi.updateProfile(payload),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['auth', 'me'] });
      void queryClient.invalidateQueries({ queryKey: qk.users });
    },
  });
}

/** PATCH /auth/me/password: the server revokes all sessions; clear local auth state. */
export function useChangePasswordMutation() {
  const queryClient = useQueryClient();
  const clear = useAuthStore((s) => s.clear);
  return useMutation({
    mutationFn: (payload: ChangePasswordPayload) => authApi.changePassword(payload),
    onSuccess: () => {
      queryClient.removeQueries({ queryKey: ['auth', 'me'] });
      clear();
    },
  });
}

/** GET /users — full user list (shared cache with the Users admin page). */
export function useUsersQuery(enabled = true) {
  return useQuery({
    queryKey: qk.users,
    queryFn: () => authApi.users(),
    staleTime: 30_000,
    enabled,
  });
}
