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

/** Role entity (GET /rbac/roles). Permission names equal API route names. */
export interface Role {
  name: string;
  description: string;
  permissions: string[];
  /** Number of users the role is assigned to. Roles with userCount > 0 cannot be deleted. */
  userCount: number;
  /** Built-in role (admin/manager/accountant): cannot be deleted. */
  system: boolean;
  /** Wallet IDs the role is restricted to. Empty = full access. */
  walletIds: number[];
  /** Budget IDs the role is restricted to. Empty = full access. */
  budgetIds: number[];
}

/** Payload for POST /rbac/roles. */
export interface CreateRolePayload {
  name: string;
  description: string;
  permissions: string[];
  walletIds?: number[];
  budgetIds?: number[];
}

/** Payload for PATCH /rbac/roles/{name}. */
export interface UpdateRolePayload {
  description?: string;
  permissions?: string[];
  walletIds?: number[];
  budgetIds?: number[];
}

/** Result of assign/revoke (POST /rbac/roles/{name}/assign|revoke). */
export interface RoleAssignment {
  userId: string;
  roles: string[];
}

/** Result of POST /rbac/sync. */
export interface RbacSyncResult {
  created: number;
}

/** Метаданные модуля для группировки прав. */
export interface RbacModuleMetadata {
  key: string;
  title: string;
  group: string;
  core: boolean;
}

/** Result of GET /rbac/permissions. */
export interface RbacPermissions {
  permissions: string[];
  modules?: RbacModuleMetadata[];
  permissionModules?: Record<string, string>;
}
