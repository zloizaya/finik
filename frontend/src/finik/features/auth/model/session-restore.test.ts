/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest';
import { ApiError } from '../../../shared/api/http-client';
import type { MeResponse } from '../api/auth-api';
import {
  isRetryableSessionError,
  restoreSessionWithRetry,
} from './session-restore';

const ME: MeResponse = {
  userId: '1',
  email: 'admin@finik.local',
  firstName: null,
  lastName: null,
  middleName: null,
  phone: null,
  roles: ['admin'],
  permissions: ['setting/index'],
  modules: {},
};

describe('restoreSessionWithRetry', () => {
  it('returns the profile on the first attempt', async () => {
    const loadMe = vi.fn().mockResolvedValue(ME);
    const delay = vi.fn().mockResolvedValue(undefined);

    await expect(restoreSessionWithRetry(loadMe, delay)).resolves.toEqual(ME);
    expect(loadMe).toHaveBeenCalledTimes(1);
    expect(delay).not.toHaveBeenCalled();
  });

  it('retries transient backend startup errors with backoff', async () => {
    const loadMe = vi
      .fn()
      .mockRejectedValueOnce(new ApiError(0, 'network'))
      .mockRejectedValueOnce(new ApiError(502, 'Bad Gateway'))
      .mockResolvedValue(ME);
    const delay = vi.fn().mockResolvedValue(undefined);

    await expect(
      restoreSessionWithRetry(loadMe, delay, [100, 200, 300]),
    ).resolves.toEqual(ME);
    expect(loadMe).toHaveBeenCalledTimes(3);
    expect(delay).toHaveBeenNthCalledWith(1, 100);
    expect(delay).toHaveBeenNthCalledWith(2, 200);
  });

  it('does not retry an expired session', async () => {
    const loadMe = vi.fn().mockRejectedValue(new ApiError(401, 'expired'));
    const delay = vi.fn();

    await expect(restoreSessionWithRetry(loadMe, delay)).rejects.toMatchObject({
      status: 401,
    });
    expect(loadMe).toHaveBeenCalledTimes(1);
    expect(delay).not.toHaveBeenCalled();
  });

  it('stops after the configured attempts', async () => {
    const loadMe = vi.fn().mockRejectedValue(new ApiError(503, 'unavailable'));
    const delay = vi.fn().mockResolvedValue(undefined);

    await expect(
      restoreSessionWithRetry(loadMe, delay, [10, 20]),
    ).rejects.toMatchObject({ status: 503 });
    expect(loadMe).toHaveBeenCalledTimes(3);
    expect(delay).toHaveBeenCalledTimes(2);
  });

  it('classifies retryable errors', () => {
    expect(isRetryableSessionError(new ApiError(0, 'network'))).toBe(true);
    expect(isRetryableSessionError(new ApiError(502, 'bad gateway'))).toBe(true);
    expect(isRetryableSessionError(new Error('parse'))).toBe(true);
    expect(isRetryableSessionError(new ApiError(401, 'expired'))).toBe(false);
    expect(isRetryableSessionError(new ApiError(403, 'forbidden'))).toBe(false);
    expect(isRetryableSessionError(new ApiError(422, 'validation'))).toBe(false);
  });
});
