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

/**
 * Runtime configuration of the Finik SPA.
 *
 * The ready backend implements the contract from API.md.
 * - `NEXT_PUBLIC_API_URL` — call the backend directly (e.g. `http://localhost:8080`).
 * - By default the app uses the same-origin proxy `/finik-api` (next.config.ts rewrites)
 *   which forwards to `FINIK_API_URL` (default `http://localhost:8080`).
 * This keeps the frontend free of hardcoded hosts and avoids CORS issues.
 */
export const API_BASE: string = process.env.NEXT_PUBLIC_API_URL ?? '/finik-api';

/** Swagger UI of the ready backend (public per API.md). */
export const SWAGGER_URL: string = `${API_BASE}/swagger`;
export const SWAGGER_JSON_URL: string = `${API_BASE}/swagger/json-url`;
