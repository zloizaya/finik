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
import { formatDateRu } from '../lib/date';

/** Domain error of the Finik API with HTTP status and field validation data. */
export class ApiError extends Error {
  readonly status: number;
  /** error_data from 422: field -> messages. */
  readonly errorData: Record<string, string[]>;
  /** Структурированные детали бизнес-ошибки (объект с полем `code`), напр. отсутствующий курс. */
  readonly details: Record<string, unknown>;

  constructor(
    status: number,
    message: string,
    errorData: Record<string, string[]> = {},
    details: Record<string, unknown> = {},
  ) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errorData = errorData;
    this.details = details;
  }

  get isValidationError(): boolean {
    return this.status === 422;
  }
}

/** Код бизнес-ошибки «нет курса валюты» (см. CurrencyRateNotAvailableException::CODE). */
export const MISSING_CURRENCY_RATE_CODE = 'currency_rate_unavailable';

/** Пара и дата, для которых не нашлось курса конвертации. */
export interface MissingCurrencyRate {
  from: string;
  to: string;
  date: string;
}

function isDetailsPayload(payload: Record<string, unknown> | undefined): boolean {
  return payload !== undefined && typeof payload['code'] === 'string';
}

function readRate(payload: Record<string, unknown>): MissingCurrencyRate | null {
  const { from, to, date } = payload;
  if (typeof from !== 'string' || typeof to !== 'string' || typeof date !== 'string') return null;
  return { from, to, date };
}

/** Курс, которого не хватило, если ошибка именно об этом. */
export function missingCurrencyRate(error: unknown): MissingCurrencyRate | null {
  if (!(error instanceof ApiError) || error.details['code'] !== MISSING_CURRENCY_RATE_CODE) return null;
  return readRate(error.details);
}

/** Понятное пользователю объяснение вместо технического текста бэкенда. */
function humanMessage(details: Record<string, unknown>, fallback: string): string {
  if (details['code'] === MISSING_CURRENCY_RATE_CODE) {
    const rate = readRate(details);
    if (rate) {
      return `Нет курса ${rate.from} → ${rate.to} на ${formatDateRu(rate.date)}. Добавьте курс в разделе «Настройки → Валюты» — без него отчёты в базовой валюте не рассчитываются.`;
    }
  }
  return fallback;
}

/**
 * Разбирает конверт ошибки в ApiError: `error_data` с полем `code` считается
 * структурированными деталями бизнес-ошибки, иначе — ошибками валидации формы.
 */
function toApiError(status: number, failed: Extract<ApiEnvelope<unknown>, { status: 'failed' }>, fallback: string): ApiError {
  const payload = failed.error_data ?? {};
  if (isDetailsPayload(payload)) {
    return new ApiError(status, humanMessage(payload, fallback), {}, payload);
  }
  return new ApiError(status, humanMessage({}, fallback), payload as Record<string, string[]>);
}

/**
 * Некоторые доменные ошибки (409 отсутствий) имеют собственный конверт
 * `{error: {code, message, …}}` вместо стандартного `{status: failed}`.
 * Разбираем его в ApiError.details, чтобы UI мог показать конфликт.
 */
function structuredError(status: number, payload: unknown): ApiError | null {
  if (payload === null || typeof payload !== 'object') return null;
  const error = (payload as { error?: unknown }).error;
  if (error === null || typeof error !== 'object' || Array.isArray(error)) return null;

  const details = error as Record<string, unknown>;
  if (typeof details.code !== 'string') return null;
  const message = typeof details.message === 'string'
    ? details.message
    : `Ошибка запроса (${details.code}).`;

  return new ApiError(status, message, {}, details);
}

/** Fired when the API answers 401: session is cleared, user must re-login. */
export const UNAUTHORIZED_EVENT = 'finik:unauthorized';
/** Fired when the API answers 403 on a data request mid-session. */
export const FORBIDDEN_EVENT = 'finik:forbidden';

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

/**
 * Warns about integers beyond the JS-safe range (2^53-1) anywhere in an
 * API response. Money sums are `Kopecks` numbers — above the safe range
 * JSON.parse has already lost precision, so we only signal to the console
 * (never throw: breaking UX on a large balance would be worse). Caught in
 * tests/e2e as a canary for the future bigint migration.
 */
function warnUnsafeIntegers(value: unknown, path = '$'): void {
  if (typeof value === 'number') {
    if (Number.isInteger(value) && !Number.isSafeInteger(value)) {
      console.warn('[money] unsafe integer from API:', value, 'at', path);
    }
    return;
  }
  if (Array.isArray(value)) {
    for (let i = 0; i < value.length; i++) warnUnsafeIntegers(value[i], `${path}[${i}]`);
    return;
  }
  if (value !== null && typeof value === 'object') {
    for (const [key, child] of Object.entries(value)) {
      warnUnsafeIntegers(child, `${path}.${key}`);
    }
  }
}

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
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
  body?: unknown;
  params?: Record<string, QueryValue>;
  signal?: AbortSignal;
  /** Additional request headers (Idempotency-Key, If-Match, …). */
  headers?: Record<string, string>;
  /** Keep the request alive after the page unloads (draft autosave on leave). */
  keepalive?: boolean;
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
  const {
    method = 'GET',
    body,
    params,
    signal,
    headers: extraHeaders,
    keepalive = false,
    silentForbidden = false,
  } = options;

  const headers: Record<string, string> = { Accept: 'application/json', ...extraHeaders };
  if (body !== undefined) headers['Content-Type'] = 'application/json';

  let response: Response;
  try {
    response = await fetch(`${API_BASE}${path}${params ? buildQuery(params) : ''}`, {
      method,
      headers,
      body: body !== undefined ? JSON.stringify(body) : undefined,
      signal,
      keepalive,
      credentials: 'same-origin',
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

  let payload: unknown;
  try {
    payload = await response.json();
  } catch {
    throw new ApiError(response.status, `Некорректный ответ сервера (HTTP ${response.status}).`);
  }

  if (!response.ok) {
    const structured = structuredError(response.status, payload);
    if (structured !== null) throw structured;
  }

  const envelope = payload as ApiEnvelope<T>;

  if (!response.ok || envelope.status === 'failed') {
    const failed = envelope as Extract<ApiEnvelope<T>, { status: 'failed' }>;
    throw toApiError(
      response.status,
      failed,
      failed.error_message ?? `Ошибка запроса (HTTP ${response.status}).`,
    );
  }

  warnUnsafeIntegers(envelope.data);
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

  let response: Response;
  try {
    response = await fetch(`${API_BASE}${path}${params ? buildQuery(params) : ''}`, {
      method: 'POST',
      headers,
      body: formData,
      signal,
      credentials: 'same-origin',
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
    throw toApiError(
      response.status,
      failed,
      failed.error_message ?? `Ошибка загрузки файла (HTTP ${response.status}).`,
    );
  }

  warnUnsafeIntegers(envelope.data);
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

  let response: Response;
  try {
    response = await fetch(`${API_BASE}${path}${buildQuery(params)}`, {
      method: 'GET',
      headers,
      signal,
      credentials: 'same-origin',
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

  const contentType = response.headers.get('Content-Type') ?? '';
  if (!response.ok || contentType.includes('application/json')) {
    // errors (incl. 422) come back as the standard JSON envelope
    try {
      const envelope = (await response.json()) as ApiEnvelope<unknown>;
      if (envelope.status === 'failed') {
        throw toApiError(response.status, envelope, envelope.error_message);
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
