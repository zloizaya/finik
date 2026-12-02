/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  customFieldFromApi,
  customFieldValuesFromApi,
  type CustomField,
} from './custom-field';
import { contactFromApi } from './contact';
import { counterpartyFromApi } from './counterparty';

function field(overrides: Partial<CustomField> = {}): CustomField {
  return {
    id: 1,
    entityType: 'contact',
    code: 'segment',
    name: 'Сегмент',
    type: 'text',
    description: null,
    options: null,
    referenceTarget: null,
    defaultValue: null,
    isRequired: false,
    isActive: true,
    showInCard: true,
    showInForm: true,
    sortOrder: 0,
    archivedAt: null,
    createdByUserId: null,
    usageCount: 0,
    createdAt: '2026-12-01T10:00:00+00:00',
    updatedAt: null,
    ...overrides,
  };
}

describe('generic custom field entity', () => {
  it('keeps entityType from the API and falls back for legacy payloads', () => {
    expect(
      customFieldFromApi({
        id: 7,
        entityType: 'counterparty',
        code: 'segment',
        name: 'Сегмент',
        type: 'text',
        showInForm: false,
      }).entityType,
    ).toBe('counterparty');

    expect(
      customFieldFromApi(
        {
          id: 8,
          code: 'owner',
          name: 'Владелец',
          type: 'reference',
          options: { target: 'user' },
        },
        'contact',
      ),
    ).toMatchObject({
      entityType: 'contact',
      referenceTarget: 'user',
      options: null,
    });
  });

  it('validates shape of customFields values from cards', () => {
    expect(customFieldValuesFromApi({ segment: 'VIP' })).toEqual({ segment: 'VIP' });
    expect(customFieldValuesFromApi(null)).toEqual({});
    expect(customFieldValuesFromApi(['x'])).toEqual({});
  });

  it('maps customFields on contact and counterparty API cards', () => {
    expect(
      contactFromApi({
        id: 3,
        fullName: 'Иван Петров',
        customFields: { segment: 'VIP' },
      }),
    ).toMatchObject({ id: 3, customFields: { segment: 'VIP' } });
    expect(
      counterpartyFromApi({
        id: 4,
        name: 'ООО Ромашка',
        customFields: { limit: 50000 },
      }),
    ).toMatchObject({ id: 4, customFields: { limit: 50000 } });
    expect(contactFromApi({ id: 5, fullName: 'Без полей' }).customFields).toEqual({});
    expect(field().entityType).toBe('contact');
  });
});
