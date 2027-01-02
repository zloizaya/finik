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

import { afterEach, describe, expect, it, vi } from 'vitest';
import { apiDownload, apiRequest, ApiError } from './http-client';

function mockJsonResponse(payload: unknown): void {
  vi.stubGlobal(
    'fetch',
    vi.fn().mockResolvedValue({
      ok: true,
      status: 200,
      json: async () => payload,
    }),
  );
}

describe('apiRequest unsafe-integer guard', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
  });

  it('warns when an API money sum exceeds the JS-safe range', async () => {
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
    // Сумма > 2^53-1: JSON.parse уже потерял точность — guard лишь сигналит.
    mockJsonResponse({ status: 'success', data: { amount: 9007199254740993 } });

    const data = await apiRequest<{ amount: number }>('/anything');
    expect(data.amount).toBeDefined();
    expect(warn).toHaveBeenCalledWith(
      '[money] unsafe integer from API:',
      expect.any(Number),
      'at',
      '$.amount',
    );
  });

  it('does not warn for safe integers and floats', async () => {
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
    mockJsonResponse({
      status: 'success',
      data: { amount: 9007199254740991, percent: 33.3, nested: [1, -9007199254740991] },
    });

    await apiRequest('/anything');
    expect(warn).not.toHaveBeenCalled();
  });

  it('parses a custom 409 error envelope with conflict details', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: false,
        status: 409,
        json: async () => ({
          error: {
            code: 'ABSENCE_OVERLAP',
            message: 'Период пересекается',
            conflict: { id: 7, userId: 2, startDate: '2026-01-10', endDate: '2026-01-12' },
          },
        }),
      }),
    );

    try {
      await apiRequest('/absences');
      expect.unreachable('request must fail');
    } catch (error) {
      expect(error).toBeInstanceOf(ApiError);
      const apiError = error as ApiError;
      expect(apiError.status).toBe(409);
      expect(apiError.message).toBe('Период пересекается');
      expect(apiError.details['code']).toBe('ABSENCE_OVERLAP');
      expect(apiError.details['conflict']).toEqual({
        id: 7,
        userId: 2,
        startDate: '2026-01-10',
        endDate: '2026-01-12',
      });
    }
  });

  it('prefers RFC 5987 filename* when downloading a file', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: true,
        status: 200,
        headers: new Headers({
          'Content-Type': 'application/pdf',
          'Content-Disposition':
            'attachment; filename="invoice_135_2027-01-01.pdf"; ' +
            "filename*=UTF-8''" +
            encodeURIComponent('Счет 135 от 01.01.2027.pdf'),
        }),
        blob: async () => new Blob(['%PDF-1.4']),
      }),
    );

    const result = await apiDownload('/invoices/1/pdf');
    expect(result.filename).toBe('Счет 135 от 01.01.2027.pdf');
  });
});
