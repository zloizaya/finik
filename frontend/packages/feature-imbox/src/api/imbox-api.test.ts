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

import { beforeEach, describe, expect, it, vi } from 'vitest';

const { apiDownload } = vi.hoisted(() => ({ apiDownload: vi.fn() }));

vi.mock('@/finik/shared/api/http-client', () => ({
  apiDownload,
  apiRequest: vi.fn(),
}));

import { downloadImboxAttachment } from './imbox-api';

describe('downloadImboxAttachment', () => {
  beforeEach(() => {
    apiDownload.mockReset();
    apiDownload.mockResolvedValue({ blob: new Blob(['data']), filename: 'file.pdf' });
  });

  it('uses the attachment download URL and filename fallback', async () => {
    const result = await downloadImboxAttachment({
      id: 11,
      fileName: 'счёт.pdf',
      mimeType: 'application/pdf',
      size: 1024,
      status: 'downloaded',
      downloadUrl: '/imbox/attachments/11/download',
    });

    expect(apiDownload).toHaveBeenCalledWith(
      '/imbox/attachments/11/download',
      {},
      { fallbackFilename: 'счёт.pdf' },
    );
    expect(result.filename).toBe('file.pdf');
  });

  it('falls back to the route by attachment id', async () => {
    await downloadImboxAttachment({
      id: 11,
      fileName: null,
      mimeType: null,
      size: null,
      status: 'downloaded',
      downloadUrl: null,
    });

    expect(apiDownload).toHaveBeenCalledWith('/imbox/attachments/11/download', {}, {
      fallbackFilename: undefined,
    });
  });
});
