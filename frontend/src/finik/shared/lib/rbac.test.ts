/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest';

const mocks = vi.hoisted(() => ({
  apiRequest: vi.fn(),
}));

vi.mock('../api/http-client', () => {
  class ApiError extends Error {
    status: number;
    errorData = {};
    details = {};
    constructor(status: number, message = 'error') {
      super(message);
      this.status = status;
    }
    get isValidationError(): boolean {
      return this.status === 422;
    }
  }
  return { ApiError, apiRequest: mocks.apiRequest };
});

import { ApiError } from '../api/http-client';
import { SECTIONS } from './rbac';

describe('payroll section probe', () => {
  it('falls back to the production calendar route for calendar-only managers', async () => {
    mocks.apiRequest.mockReset();
    mocks.apiRequest.mockRejectedValueOnce(new ApiError(403, 'Forbidden', {}, {}));
    mocks.apiRequest.mockResolvedValueOnce({ year: 2026, days: [] });

    await expect(SECTIONS.payroll.probe()).resolves.toBe(true);
    expect(mocks.apiRequest).toHaveBeenNthCalledWith(1, '/payroll?perPage=1', { silentForbidden: true });
    expect(mocks.apiRequest).toHaveBeenNthCalledWith(
      2,
      `/payroll/calendars/${new Date().getFullYear()}`,
      { silentForbidden: true },
    );
  });

  it('fails when both payroll and calendar probes are forbidden', async () => {
    mocks.apiRequest.mockReset();
    mocks.apiRequest.mockRejectedValueOnce(new ApiError(403, 'Forbidden', {}, {}));
    mocks.apiRequest.mockRejectedValueOnce(new ApiError(403, 'Forbidden', {}, {}));

    await expect(SECTIONS.payroll.probe()).rejects.toMatchObject({ status: 403 });
  });
});
