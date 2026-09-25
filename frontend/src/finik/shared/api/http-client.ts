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

import { API_BASE } from '../config/env';
import type { ApiEnvelope } from './types';
import { AUTH_TOKEN_STORAGE_KEY } from '@/finik/features/auth/model/auth-store';

/** Domain error of the Finik API with HTTP status and field validation data. */
export class ApiError extends Error {
  readonly status: number;
  /** error_data from 422: field -> messages. */
  readonly errorData: Record<string, string[]>;

  constructor(status: number, message: string, errorData: Record<string, string[]> = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errorData = errorData;
  }

  get isValidationError(): boolean {
    return this.status === 422;
  }
}

/** Fired when the API answers 401: session is cleared, user must re-login. */
export const UNAUTHORIZED_EVENT = 'finik:unauthorized';
/** Fired when the API answers 403 on a data request mid-session. */
export const FORBIDDEN_EVENT = 'finik:forbidden';

function readToken(): string | null {
  if (typeof window === 'undefined') return null;
  try {
    return window.localStorage.getItem(AUTH_TOKEN_STORAGE_KEY);
  } catch {
    return null;
  }
}

function notifyUnauthorized(): void {
  if (typeof window !== 'undefined') {
    window.dispatchEvent(new CustomEvent(UNAUTHORIZED_EVENT));
  }
}

function notifyForbidden(): void {
  if (typeof window !== 'undefined') {
    window.dispatchEvent(new CustomEvent(FORBIDDEN_EVENT));
  }
}

export type QueryValue = string | number | boolean | null | undefined;

export function buildQuery(params: Record<string, QueryValue>): string {
  const search = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value === undefined || value === null || value === '') continue;
    search.append(key, String(value));
  }
  const qs = search.toString();
  return qs ? `?${qs}` : '';
}

interface RequestOptions {
  method?: 'GET' | 'POST' | 'PATCH' | 'DELETE';
  body?: unknown;
  params?: Record<string, QueryValue>;
  signal?: AbortSignal;
  /**
   * Do not dispatch the global 403 event. Used by RBAC probes where a 403
   * is an expected result, not a session problem.
   */
  silentForbidden?: boolean;
}

/**
 * Core request of the Finik API.
 * Unwraps the envelope { status, data?, error_message?, error_data? } and throws ApiError on failure.
 */
export async function apiRequest<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const { method = 'GET', body, params, signal, silentForbidden = false } = options;

  const headers: Record<string, string> = { Accept: 'application/json' };
  const token = readToken();
  if (token) headers.Authorization = `Bearer ${token}`;
  if (body !== undefined) headers['Content-Type'] = 'application/json';

  let response: Response;
  try {
    response = await fetch(`${API_BASE}${path}${params ? buildQuery(params) : ''}`, {
      method,
      headers,
      body: body !== undefined ? JSON.stringify(body) : undefined,
      signal,
    });
  } catch (error) {
    if (error instanceof DOMException && error.name === 'AbortError') throw error;
    throw new ApiError(0, 'Не удалось подключиться к серверу API. Проверьте, что бэкенд запущен.');
  }

  if (response.status === 401) {
    notifyUnauthorized();
    throw new ApiError(401, 'Сессия истекла. Войдите заново.');
  }
  if (response.status === 403) {
    if (!silentForbidden) notifyForbidden();
    throw new ApiError(403, 'Доступ запрещён: у вашей роли нет права на эту операцию.');
  }

  // Empty body (DELETE without data)
  if (response.status === 204) {
    return undefined as T;
  }

  let envelope: ApiEnvelope<T>;
  try {
    envelope = (await response.json()) as ApiEnvelope<T>;
  } catch {
    throw new ApiError(response.status, `Некорректный ответ сервера (HTTP ${response.status}).`);
  }

  if (!response.ok || envelope.status === 'failed') {
    const failed = envelope as Extract<ApiEnvelope<T>, { status: 'failed' }>;
    throw new ApiError(
      response.status,
      failed.error_message ?? `Ошибка запроса (HTTP ${response.status}).`,
      failed.error_data ?? {},
    );
  }

  return envelope.data as T;
}

export interface UploadOptions {
  params?: Record<string, QueryValue>;
  signal?: AbortSignal;
}

/**
 * Sends a multipart/form-data request (POST /attachments).
 * Content-Type is intentionally omitted: the browser adds the multipart boundary itself.
 */
export async function apiUpload<T>(path: string, formData: FormData, options: UploadOptions = {}): Promise<T> {
  const { params, signal } = options;

  const headers: Record<string, string> = { Accept: 'application/json' };
  const token = readToken();
  if (token) headers.Authorization = `Bearer ${token}`;

  let response: Response;
  try {
    response = await fetch(`${API_BASE}${path}${params ? buildQuery(params) : ''}`, {
      method: 'POST',
      headers,
      body: formData,
      signal,
    });
  } catch (error) {
    if (error instanceof DOMException && error.name === 'AbortError') throw error;
    throw new ApiError(0, 'Не удалось подключиться к серверу API. Проверьте, что бэкенд запущен.');
  }

  if (response.status === 401) {
    notifyUnauthorized();
    throw new ApiError(401, 'Сессия истекла. Войдите заново.');
  }
  if (response.status === 403) {
    notifyForbidden();
    throw new ApiError(403, 'Доступ запрещён: у вашей роли нет права на эту операцию.');
  }

  let envelope: ApiEnvelope<T>;
  try {
    envelope = (await response.json()) as ApiEnvelope<T>;
  } catch {
    throw new ApiError(response.status, `Некорректный ответ сервера (HTTP ${response.status}).`);
  }

  if (!response.ok || envelope.status === 'failed') {
    const failed = envelope as Extract<ApiEnvelope<T>, { status: 'failed' }>;
    throw new ApiError(
      response.status,
      failed.error_message ?? `Ошибка загрузки файла (HTTP ${response.status}).`,
      failed.error_data ?? {},
    );
  }

  return envelope.data as T;
}

export interface DownloadResult {
  blob: Blob;
  filename: string;
}

function filenameFromDisposition(header: string | null): string | null {
  if (!header) return null;
  const utf8 = /filename\*=UTF-8''([^;]+)/i.exec(header);
  if (utf8) {
    try {
      return decodeURIComponent(utf8[1]);
    } catch {
      return utf8[1];
    }
  }
  const plain = /filename="?([^";]+)"?/i.exec(header);
  return plain ? plain[1] : null;
}

export interface DownloadOptions {
  /** Used when the response has no Content-Disposition filename (e.g. PDF endpoints). */
  fallbackFilename?: string;
  /** Do not dispatch the global 403 event (RBAC probes). */
  silentForbidden?: boolean;
  signal?: AbortSignal;
}

/**
 * Downloads a binary/CSV/PDF response preserving auth.
 * Filename is taken from Content-Disposition, falling back to `fallbackFilename`.
 */
export async function apiDownload(
  path: string,
  params: Record<string, QueryValue> = {},
  options: DownloadOptions = {},
): Promise<DownloadResult> {
  const { fallbackFilename = 'export', silentForbidden = false, signal } = options;
  const headers: Record<string, string> = { Accept: '*/*' };
  const token = readToken();
  if (token) headers.Authorization = `Bearer ${token}`;

  let response: Response;
  try {
    response = await fetch(`${API_BASE}${path}${buildQuery(params)}`, { method: 'GET', headers, signal });
  } catch (error) {
    if (error instanceof DOMException && error.name === 'AbortError') throw error;
    throw new ApiError(0, 'Не удалось подключиться к серверу API. Проверьте, что бэкенд запущен.');
  }

  if (response.status === 401) {
    notifyUnauthorized();
    throw new ApiError(401, 'Сессия истекла. Войдите заново.');
  }
  if (response.status === 403) {
    if (!silentForbidden) notifyForbidden();
    throw new ApiError(403, 'Доступ запрещён: у вашей роли нет права на эту операцию.');
  }

  const contentType = response.headers.get('Content-Type') ?? '';
  if (!response.ok || contentType.includes('application/json')) {
    // errors (incl. 422) come back as the standard JSON envelope
    try {
      const envelope = (await response.json()) as ApiEnvelope<unknown>;
      if (envelope.status === 'failed') {
        throw new ApiError(response.status, envelope.error_message, envelope.error_data ?? {});
      }
    } catch (error) {
      if (error instanceof ApiError) throw error;
    }
    throw new ApiError(response.status, `Некорректный ответ сервера (HTTP ${response.status}).`);
  }

  const blob = await response.blob();
  return {
    blob,
    filename: filenameFromDisposition(response.headers.get('Content-Disposition')) ?? fallbackFilename,
  };
}
