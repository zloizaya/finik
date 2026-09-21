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

/** User entity (GET /users, /users/{id}). */
export interface User {
  userId: string;
  email: string;
  firstName: string | null;
  lastName: string | null;
  middleName: string | null;
  phone: string | null;
  /** Role names from RBAC (e.g. ['admin']). */
  roles: string[];
}

/** Payload for POST /users. Email is the unique identifier; password is required. */
export interface CreateUserPayload {
  email: string;
  password: string;
  firstName?: string;
  lastName?: string;
  middleName?: string;
  phone?: string;
  /** Optional RBAC role assigned on creation. */
  role?: string;
}

/** Payload for PATCH /users/{id}. Email cannot be cleared; empty string clears other profile fields. */
export interface UpdateUserPayload {
  firstName?: string;
  lastName?: string;
  middleName?: string;
  email?: string;
  phone?: string;
  /** New password (optional). */
  password?: string;
  /** Single role after update (optional). */
  role?: string;
}

/** Result of DELETE /users/{id}. */
export interface UserDeleteResult {
  deleted: string;
}