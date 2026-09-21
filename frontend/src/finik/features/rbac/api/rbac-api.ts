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
import type {
  CreateRolePayload,
  RbacPermissions,
  RbacSyncResult,
  Role,
  RoleAssignment,
  UpdateRolePayload,
} from '../../../entities/rbac';

/** GET /rbac/roles */
export function useRolesQuery() {
  return useQuery({
    queryKey: qk.roles,
    queryFn: () => apiRequest<Role[]>('/rbac/roles'),
  });
}

/** GET /rbac/roles/{name} */
export function useRoleQuery(name: string | null) {
  return useQuery({
    queryKey: qk.role(name ?? ''),
    queryFn: () => apiRequest<Role>(`/rbac/roles/${name}`),
    enabled: name !== null && name.length > 0,
  });
}

/** GET /rbac/permissions */
export function usePermissionsQuery() {
  return useQuery({
    queryKey: qk.permissions,
    queryFn: () => apiRequest<RbacPermissions>('/rbac/permissions'),
  });
}

/** POST /rbac/roles */
export function useCreateRoleMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateRolePayload) =>
      apiRequest<Role>('/rbac/roles', { method: 'POST', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.roles });
    },
  });
}

/** PATCH /rbac/roles/{name} */
export function useUpdateRoleMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ roleName, payload }: { roleName: string; payload: UpdateRolePayload }) =>
      apiRequest<Role>(`/rbac/roles/${roleName}`, { method: 'PATCH', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.roles });
      void queryClient.invalidateQueries({ queryKey: qk.role('') });
    },
  });
}

/** DELETE /rbac/roles/{name} */
export function useDeleteRoleMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (roleName: string) => apiRequest<void>(`/rbac/roles/${roleName}`, { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.roles });
      void queryClient.invalidateQueries({ queryKey: qk.users });
    },
  });
}

/** POST /rbac/roles/{name}/assign */
export function useAssignRoleMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ roleName, userId }: { roleName: string; userId: string }) =>
      apiRequest<RoleAssignment>(`/rbac/roles/${roleName}/assign`, {
        method: 'POST',
        body: { userId },
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.roles });
      void queryClient.invalidateQueries({ queryKey: qk.role('') });
      void queryClient.invalidateQueries({ queryKey: qk.users });
    },
  });
}

/** POST /rbac/roles/{name}/revoke */
export function useRevokeRoleMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ roleName, userId }: { roleName: string; userId: string }) =>
      apiRequest<RoleAssignment>(`/rbac/roles/${roleName}/revoke`, {
        method: 'POST',
        body: { userId },
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.roles });
      void queryClient.invalidateQueries({ queryKey: qk.users });
    },
  });
}

/** POST /rbac/sync — idempotent sync of permissions and default role bindings. */
export function useRbacSyncMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () => apiRequest<RbacSyncResult>('/rbac/sync', { method: 'POST' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.roles });
      void queryClient.invalidateQueries({ queryKey: qk.permissions });
    },
  });
}
