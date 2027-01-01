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
  LEGAL_ENTITY_IMAGE_ACCEPT,
  MAX_LEGAL_ENTITY_IMAGE_SIZE,
  LegalEntityImageField,
  validateLegalEntityImageFile,
} from './legal-entity-image-field';

function file(type: string, size = 10): File {
  return new File([new Uint8Array(size)], 'image', { type });
}

describe('LegalEntityImageField', () => {
  it('accepts PNG and JPEG images', () => {
    expect(validateLegalEntityImageFile(file('image/png'))).toBeNull();
    expect(validateLegalEntityImageFile(file('image/jpeg'))).toBeNull();
  });

  it('rejects unsupported types and oversized files', () => {
    expect(validateLegalEntityImageFile(file('image/gif'))).toBe(
      'Поддерживаются только изображения PNG и JPEG',
    );
    expect(validateLegalEntityImageFile(file('text/plain'))).toBe(
      'Поддерживаются только изображения PNG и JPEG',
    );

    const oversized = { name: 'stamp.png', type: 'image/png', size: MAX_LEGAL_ENTITY_IMAGE_SIZE + 1 } as File;
    expect(validateLegalEntityImageFile(oversized)).toContain('Файл больше');
  });

  it('exposes PNG and JPEG in the file input accept attribute', () => {
    expect(LEGAL_ENTITY_IMAGE_ACCEPT).toBe('image/png,image/jpeg');

    render(
      <ThemeProvider theme="light">
        <LegalEntityImageField
          label="Печать"
          description="PNG или JPEG"
          value={null}
          error={null}
          onChange={() => undefined}
          qa="stamp"
        />
      </ThemeProvider>,
    );

    const fileInput = document.querySelector('input[type="file"]') as HTMLInputElement | null;
    expect(fileInput).not.toBeNull();
    expect(fileInput?.getAttribute('accept')).toBe('image/png,image/jpeg');
  });
});
