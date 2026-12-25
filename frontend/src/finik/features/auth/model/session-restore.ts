/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { ApiError } from '../../../shared/api/http-client';
import type { MeResponse } from '../api/auth-api';

/**
 * Паузы перед повторными попытками восстановить сессию.
 *
 * Во время обновления production backend (FrankenPHP) поднимается ~30 секунд;
 * в это время frontend уже отвечает, а прокси возвращает 500/502 на /auth/me.
 * Без повторов приложение оставалось без ролей и прав до перезагрузки.
 */
export const SESSION_RESTORE_RETRY_DELAYS_MS: readonly number[] = [
  500, 1_000, 2_000, 4_000, 8_000, 15_000,
];

export type SessionRestoreDelay = (ms: number) => Promise<void>;

const defaultDelay: SessionRestoreDelay = (ms) =>
  new Promise((resolve) => {
    setTimeout(resolve, ms);
  });

/** Кратковременная ошибка сети/прокси/сервера — сессию имеет смысл переспросить. */
export function isRetryableSessionError(error: unknown): boolean {
  if (!(error instanceof ApiError)) return true;
  if (error.status === 401 || error.status === 403) return false;
  return (
    error.status === 0 ||
    error.status === 408 ||
    error.status === 429 ||
    error.status >= 500
  );
}

/**
 * Загружает /auth/me, повторяя запрос при временных сбоях (запуск/обновление
 * backend). 401/403 не повторяются: истёкшая сессия должна увести на вход.
 */
export async function restoreSessionWithRetry(
  loadMe: () => Promise<MeResponse>,
  delay: SessionRestoreDelay = defaultDelay,
  delays: readonly number[] = SESSION_RESTORE_RETRY_DELAYS_MS,
): Promise<MeResponse> {
  for (let attempt = 0; ; attempt += 1) {
    try {
      return await loadMe();
    } catch (error) {
      if (!isRetryableSessionError(error) || attempt >= delays.length) {
        throw error;
      }
      await delay(delays[attempt]);
    }
  }
}
