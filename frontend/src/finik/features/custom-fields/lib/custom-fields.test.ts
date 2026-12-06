/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { CustomField } from '../../../entities/custom-field';
import {
  buildCustomFieldPayload,
  customFieldFallbackLabel,
  customFieldFormValueToApi,
  customFieldServerErrors,
  formatCustomFieldValue,
  formatCustomFieldValueWithoutDefinition,
  initialCustomFieldFormValues,
  isCustomFieldCodeValid,
  withoutCustomFieldErrors,
} from './custom-fields';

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

describe('generic custom fields', () => {
  it('validates code and applies defaults only on create', () => {
    expect(isCustomFieldCodeValid('segment')).toBe(true);
    expect(isCustomFieldCodeValid('Segment')).toBe(false);
    expect(
      initialCustomFieldFormValues(
        [field({ type: 'money', defaultValue: 150050 })],
        null,
        true,
      ),
    ).toEqual({ segment: '1500,50' });
    expect(
      initialCustomFieldFormValues(
        [field({ type: 'money', defaultValue: 150050 })],
        null,
        false,
      ),
    ).toEqual({ segment: '' });
  });

  it('serializes remaining value types', () => {
    expect(
      customFieldFormValueToApi(field({ type: 'textarea' }), '  строка  '),
    ).toEqual({ ok: true, value: 'строка' });
    expect(
      customFieldFormValueToApi(field({ type: 'number' }), '12,5'),
    ).toEqual({ ok: true, value: '12.5' });
    expect(
      customFieldFormValueToApi(field({ type: 'boolean' }), false),
    ).toEqual({ ok: true, value: false });
    expect(
      customFieldFormValueToApi(field({ type: 'date' }), '2026-12-05'),
    ).toEqual({ ok: true, value: '2026-12-05' });
    expect(
      customFieldFormValueToApi(field({ type: 'datetime' }), '2026-12-05T10:30:00Z'),
    ).toEqual({ ok: true, value: '2026-12-05T10:30:00Z' });
    expect(
      customFieldFormValueToApi(
        field({
          type: 'multiselect',
          options: [
            { value: 'a', label: 'A' },
            { value: 'b', label: 'B' },
          ],
        }),
        ['a', 'b'],
      ),
    ).toEqual({ ok: true, value: ['a', 'b'] });
  });

  it('builds a required contact/counterparty payload', () => {
    const required = field({ isRequired: true });
    expect(
      buildCustomFieldPayload([required], { segment: '' }, null, 'create'),
    ).toEqual({
      payload: {},
      errors: { segment: 'Заполните обязательное поле' },
    });
    expect(
      buildCustomFieldPayload(
        [required],
        { segment: 'VIP' },
        null,
        'create',
      ),
    ).toEqual({ payload: { segment: 'VIP' }, errors: {} });
  });

  it('maps customFields paths and formats values for contact cards', () => {
    expect(
      customFieldServerErrors({
        'customFields.segment': ['Unknown field.'],
        'customFields': ['Invalid custom fields.'],
        fullName: ['Required.'],
      }),
    ).toEqual({
      fields: { segment: 'Unknown field.' },
      root: 'Invalid custom fields.',
    });
    expect(
      withoutCustomFieldErrors({
        'customFields.segment': ['Unknown field.'],
        fullName: ['Required.'],
      }),
    ).toEqual({ fullName: ['Required.'] });
    expect(
      formatCustomFieldValue(
        field({ type: 'select', options: [{ value: 'vip', label: 'VIP' }] }),
        'vip',
      ),
    ).toBe('VIP');
    expect(formatCustomFieldValue(field(), '')).toBeNull();
  });

  it('builds readable labels and values when a definition is unavailable', () => {
    expect(customFieldFallbackLabel('client_segment')).toBe('Client segment');
    expect(customFieldFallbackLabel('AMO_FIELD_42')).toBe('Поле amoCRM #42');
    expect(customFieldFallbackLabel('field_7')).toBe('Поле #7');
    expect(customFieldFallbackLabel('')).toBe('Дополнительное поле');

    expect(formatCustomFieldValueWithoutDefinition(' VIP ')).toBe('VIP');
    expect(formatCustomFieldValueWithoutDefinition(0)).toBe('0');
    expect(formatCustomFieldValueWithoutDefinition(false)).toBe('Нет');
    expect(formatCustomFieldValueWithoutDefinition(['a', 1, false])).toBe('a, 1, Нет');
    expect(formatCustomFieldValueWithoutDefinition('')).toBeNull();
    expect(formatCustomFieldValueWithoutDefinition([])).toBeNull();
    expect(formatCustomFieldValueWithoutDefinition(null)).toBeNull();
  });
});
