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

import { describe, expect, it } from 'vitest';
import { render } from '@testing-library/react';
import { ThemeProvider } from '@gravity-ui/uikit';
import {
  MAX_TEMPLATE_SIZE,
  TEMPLATE_ACCEPT,
  TemplateFileField,
  validateTemplateFile,
} from './template-file-field';

function file(name: string, size = 10): File {
  return new File([new Uint8Array(size)], name);
}

describe('TemplateFileField', () => {
  it('accepts DOCX, XLSX, HTML and HTM extensions case-insensitively', () => {
    expect(validateTemplateFile(file('invoice.docx'))).toBeNull();
    expect(validateTemplateFile(file('report.xlsx'))).toBeNull();
    expect(validateTemplateFile(file('invoice.html'))).toBeNull();
    expect(validateTemplateFile(file('invoice.htm'))).toBeNull();
    expect(validateTemplateFile(file('INVOICE.HTML'))).toBeNull();
  });

  it('rejects unsupported extensions and oversized files', () => {
    expect(validateTemplateFile(file('invoice.pdf'))).toBe(
      'Поддерживаются только файлы DOCX, XLSX, HTML и HTM',
    );
    expect(validateTemplateFile(file('invoice.doc'))).toBe(
      'Поддерживаются только файлы DOCX, XLSX, HTML и HTM',
    );
    expect(validateTemplateFile(file('invoice.txt'))).toBe(
      'Поддерживаются только файлы DOCX, XLSX, HTML и HTM',
    );

    const oversized = { name: 'invoice.html', size: MAX_TEMPLATE_SIZE + 1 } as File;
    expect(validateTemplateFile(oversized)).toContain('Файл больше');
  });

  it('exposes .html and .htm in the file input accept attribute', () => {
    expect(TEMPLATE_ACCEPT).toBe('.docx,.xlsx,.html,.htm');

    render(
      <ThemeProvider theme="light">
        <TemplateFileField file={null} error={null} onChange={() => undefined} qa="template" />
      </ThemeProvider>,
    );

    const fileInput = document.querySelector('input[type="file"]') as HTMLInputElement | null;
    expect(fileInput).not.toBeNull();
    expect(fileInput?.getAttribute('accept')).toBe('.docx,.xlsx,.html,.htm');
  });
});
