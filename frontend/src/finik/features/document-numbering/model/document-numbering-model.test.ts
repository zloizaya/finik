/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { DocumentNumberingSavePayload } from '../../../entities/document-numbering';
import {
  isPayloadDirty,
  previewDocumentNumber,
  validateNumberingPayload,
} from './document-numbering-model';

const BASE: DocumentNumberingSavePayload = {
  enabled: true,
  template: '{prefix}{separator}{yy}{month}{separator}{number}',
  prefix: 'INV',
  padding: 4,
  startNumber: 1,
  resetPeriod: 'monthly',
  separator: '-',
};

describe('document-numbering-model', () => {
  it('renders live preview for all placeholders', () => {
    expect(previewDocumentNumber(BASE, new Date(2026, 2, 15))).toBe('INV-2603-0001');
    expect(
      previewDocumentNumber({ ...BASE, template: '№{number}/{year}', prefix: '', padding: 3 }, new Date(2026, 2, 15)),
    ).toBe('№001/2026');
  });

  it('validates template, padding and start number', () => {
    expect(validateNumberingPayload(BASE)).toEqual({});
    expect(validateNumberingPayload({ ...BASE, template: 'INV-{year}' }).template).toContain('{number}');
    expect(validateNumberingPayload({ ...BASE, template: '{bogus}-{number}' }).template).toContain('Неизвестный');
    expect(validateNumberingPayload({ ...BASE, padding: 11 }).padding).toBeTruthy();
    expect(validateNumberingPayload({ ...BASE, startNumber: 0 }).startNumber).toBeTruthy();
  });

  it('detects dirty payload', () => {
    const setting = {
      documentType: 'invoice',
      label: 'Счёт',
      ...BASE,
      customized: true,
      defaults: { ...BASE },
      example: 'INV-2603-0001',
    };
    expect(isPayloadDirty(setting, BASE)).toBe(false);
    expect(isPayloadDirty(setting, { ...BASE, startNumber: 5 })).toBe(true);
  });
});
