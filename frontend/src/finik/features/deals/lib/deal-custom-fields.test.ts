/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { dealCustomFieldFromApi, type DealCustomField } from '../../../entities/deal-custom-field';
import {
  buildDealCustomFieldPayload,
  customFieldServerErrors,
  dealCustomFieldCodeFromName,
  dealCustomFieldFormValue,
  dealCustomFieldFormValueToApi,
  formatDealCustomFieldValue,
  initialDealCustomFieldFormValues,
  isDealCustomFieldCodeValid,
  withoutCustomFieldErrors,
} from './deal-custom-fields';

function field(overrides: Partial<DealCustomField> = {}): DealCustomField {
  return {
    id: 1,
    entityType: 'deal',
    code: 'client_budget',
    name: 'Бюджет клиента',
    type: 'money',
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

describe('deal custom field code', () => {
  it('builds a stable latin slug from a Russian name', () => {
    expect(dealCustomFieldCodeFromName('Бюджет клиента')).toBe('byudzhet_klienta');
    expect(dealCustomFieldCodeFromName('  VIP-клиент 2026 ')).toBe('vip_klient_2026');
    expect(dealCustomFieldCodeFromName('123')).toBe('');
  });

  it('validates slug format and length', () => {
    expect(isDealCustomFieldCodeValid('client_budget')).toBe(true);
    expect(isDealCustomFieldCodeValid('ClientBudget')).toBe(false);
    expect(isDealCustomFieldCodeValid('1field')).toBe(false);
    expect(isDealCustomFieldCodeValid(`a${'b'.repeat(64)}`)).toBe(false);
  });
});

describe('deal custom field form values', () => {
  it('converts money kopecks and multiselect arrays', () => {
    expect(dealCustomFieldFormValue(field(), 150050)).toBe('1500,50');
    expect(
      dealCustomFieldFormValue(
        field({ type: 'multiselect', options: [{ value: 'a', label: 'A' }] }),
        ['a'],
      ),
    ).toEqual(['a']);
    expect(dealCustomFieldFormValue(field({ type: 'boolean' }), false)).toBe(false);
    expect(dealCustomFieldFormValue(field({ type: 'reference' }), 42)).toBe(42);
  });

  it('applies defaults only when requested (create, not edit)', () => {
    const fields = [field({ defaultValue: 100000 })];
    expect(initialDealCustomFieldFormValues(fields, undefined, true)).toEqual({
      client_budget: '1000,00',
    });
    expect(initialDealCustomFieldFormValues(fields, undefined, false)).toEqual({
      client_budget: '',
    });
  });

  it('serializes every type and rejects invalid numeric input', () => {
    expect(dealCustomFieldFormValueToApi(field(), '1500,50')).toEqual({
      ok: true,
      value: 150050,
    });
    expect(dealCustomFieldFormValueToApi(field(), '')).toEqual({ ok: true, value: undefined });
    expect(dealCustomFieldFormValueToApi(field(), '12,345')).toEqual({
      ok: false,
      error: 'Введите сумму в рублях, например 1500,50',
    });
    expect(
      dealCustomFieldFormValueToApi(field({ type: 'integer' }), '42'),
    ).toEqual({ ok: true, value: 42 });
    expect(
      dealCustomFieldFormValueToApi(
        field({ type: 'select', options: [{ value: 'high', label: 'Высокий' }] }),
        'high',
      ),
    ).toEqual({ ok: true, value: 'high' });
    expect(
      dealCustomFieldFormValueToApi(
        field({ type: 'reference', referenceTarget: 'counterparty' }),
        '7',
      ),
    ).toEqual({ ok: true, value: 7 });
  });
});

describe('deal custom field payload', () => {
  const required = field({ isRequired: true });
  const optional = field({ code: 'comment', name: 'Комментарий', type: 'text' });

  it('blocks missing required fields on create', () => {
    const result = buildDealCustomFieldPayload([required], { client_budget: '' }, null, 'create');
    expect(result.errors).toEqual({ client_budget: 'Заполните обязательное поле' });
    expect(result.payload).toEqual({});
  });

  it('sends filled values on create', () => {
    const result = buildDealCustomFieldPayload(
      [required, optional],
      { client_budget: '1000', comment: '  важно  ' },
      null,
      'create',
    );
    expect(result.errors).toEqual({});
    expect(result.payload).toEqual({ client_budget: 100000, comment: 'важно' });
  });

  it('explicitly clears a default when the field is emptied on create', () => {
    const withDefault = field({
      code: 'source',
      name: 'Источник',
      type: 'select',
      options: [{ value: 'web', label: 'Web' }],
      defaultValue: 'web',
    });
    const result = buildDealCustomFieldPayload(
      [withDefault],
      { source: '' },
      null,
      'create',
    );
    expect(result.errors).toEqual({});
    expect(result.payload).toEqual({ source: null });
  });

  it('does not block an unrelated edit for a newly required empty field', () => {
    const result = buildDealCustomFieldPayload(
      [required, optional],
      { client_budget: '', comment: 'новый текст' },
      { comment: 'старый' },
      'edit',
    );
    expect(result.errors).toEqual({});
    expect(result.payload).toEqual({ comment: 'новый текст' });
  });

  it('sends null when an existing optional value is cleared', () => {
    const result = buildDealCustomFieldPayload(
      [optional],
      { comment: '' },
      { comment: 'старый' },
      'edit',
    );
    expect(result.payload).toEqual({ comment: null });
  });

  it('does not allow clearing an existing required value', () => {
    const result = buildDealCustomFieldPayload(
      [required],
      { client_budget: '' },
      { client_budget: 1000 },
      'edit',
    );
    expect(result.errors).toEqual({ client_budget: 'Заполните обязательное поле' });
  });

  it('maps customFields.<code> server errors and leaves other paths', () => {
    const mapped = customFieldServerErrors({
      'customFields.client_budget': ['This custom field is required.'],
      'customFields.tags.0': ['Value "x" is not a valid option.'],
      customFields: ['Custom field error.'],
      title: ['Title is required.'],
    });

    expect(mapped.fields).toEqual({
      client_budget: 'This custom field is required.',
      tags: 'Value "x" is not a valid option.',
    });
    expect(mapped.root).toBe('Custom field error.');
    expect(
      withoutCustomFieldErrors({
        'customFields.client_budget': ['error'],
        title: ['Title is required.'],
      }),
    ).toEqual({ title: ['Title is required.'] });
  });
});

describe('deal custom field display', () => {
  it('formats money, dates, booleans, options and references', () => {
    expect(formatDealCustomFieldValue(field(), 150050, { currency: 'RUB' })).toMatch(
      /1\s500,50/,
    );
    expect(
      formatDealCustomFieldValue(
        field({ type: 'date' }),
        '2026-12-05',
      ),
    ).toBe('05.12.2026');
    expect(formatDealCustomFieldValue(field({ type: 'boolean' }), false)).toBe('Нет');
    expect(
      formatDealCustomFieldValue(
        field({
          type: 'select',
          options: [{ value: 'high', label: 'Высокий' }],
        }),
        'high',
      ),
    ).toBe('Высокий');
    expect(
      formatDealCustomFieldValue(
        field({ type: 'reference', referenceTarget: 'counterparty' }),
        42,
        { resolveReference: (target, id) => (target === 'counterparty' && id === 42 ? 'ООО Ромашка' : null) },
      ),
    ).toBe('ООО Ромашка');
    expect(
      formatDealCustomFieldValue(
        field({ type: 'reference', referenceTarget: 'project' }),
        99,
      ),
    ).toBe('#99');
  });

  it('returns null for empty optional values but keeps false/zero', () => {
    expect(formatDealCustomFieldValue(field({ type: 'text' }), '')).toBeNull();
    expect(formatDealCustomFieldValue(field({ type: 'multiselect' }), [])).toBeNull();
    expect(formatDealCustomFieldValue(field({ type: 'boolean' }), false)).toBe('Нет');
    expect(formatDealCustomFieldValue(field({ type: 'integer' }), 0)).toBe('0');
  });
});

describe('deal custom field API mapper', () => {
  it('reads reference target from options for older payloads', () => {
    const parsed = dealCustomFieldFromApi({
      id: 3,
      code: 'owner',
      name: 'Владелец',
      type: 'reference',
      options: { target: 'user' },
      usageCount: 2,
    });

    expect(parsed.referenceTarget).toBe('user');
    expect(parsed.options).toBeNull();
    expect(parsed.usageCount).toBe(2);
  });
});
