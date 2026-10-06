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

import { describe, expect, it, vi, afterEach } from 'vitest';
import { formatFileSize, triggerBlobDownload } from './download';

describe('triggerBlobDownload', () => {
  afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
  });

  it('creates an object URL, clicks a temporary link and revokes the URL', () => {
    const createObjectURL = vi.fn(() => 'blob:finik-test');
    const revokeObjectURL = vi.fn();
    vi.stubGlobal('URL', { ...URL, createObjectURL, revokeObjectURL });

    const clickSpy = vi
      .spyOn(HTMLAnchorElement.prototype, 'click')
      .mockImplementation(() => undefined);

    triggerBlobDownload(new Blob(['x']), 'export.csv');

    expect(createObjectURL).toHaveBeenCalledTimes(1);
    expect(clickSpy).toHaveBeenCalledTimes(1);
    expect(revokeObjectURL).toHaveBeenCalledWith('blob:finik-test');
    // временная ссылка убрана из документа
    expect(document.querySelectorAll('a[download]')).toHaveLength(0);
  });

  it('sets the download attribute to the requested filename', () => {
    vi.stubGlobal('URL', { ...URL, createObjectURL: () => 'blob:x', revokeObjectURL: () => undefined });
    const clickSpy = vi
      .spyOn(HTMLAnchorElement.prototype, 'click')
      .mockImplementation(() => undefined);

    let href = '';
    let download = '';
    const appendChild = vi.spyOn(document.body, 'appendChild').mockImplementation((node) => {
      if (node instanceof HTMLAnchorElement) {
        href = node.href;
        download = node.download;
      }
      return node;
    });

    triggerBlobDownload(new Blob(['x']), 'invoice.pdf');

    expect(href).toBe('blob:x');
    expect(download).toBe('invoice.pdf');
    appendChild.mockRestore();
    clickSpy.mockRestore();
  });
});

describe('formatFileSize', () => {
  it('formats bytes, kilobytes and megabytes with a Russian decimal comma', () => {
    expect(formatFileSize(0)).toBe('0 Б');
    expect(formatFileSize(1023)).toBe('1023 Б');
    expect(formatFileSize(1024)).toBe('1,0 КБ');
    expect(formatFileSize(1536)).toBe('1,5 КБ');
    expect(formatFileSize(1024 * 1024)).toBe('1,0 МБ');
    expect(formatFileSize(1.5 * 1024 * 1024)).toBe('1,5 МБ');
    expect(formatFileSize(1024 * 1024 * 1024)).toBe('1,0 ГБ');
  });

  it('caps the unit at ГБ for huge values', () => {
    expect(formatFileSize(4 * 1024 * 1024 * 1024)).toBe('4,0 ГБ');
  });
});
