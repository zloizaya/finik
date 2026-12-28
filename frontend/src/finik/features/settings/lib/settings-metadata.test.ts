/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { Setting } from '../../../entities/setting';
import {
  formatSettingValue,
  makeInitialDraft,
  resolveSettingMetadata,
  serializeSettingDraft,
  validateSettingDraft,
} from './settings-metadata';

function setting(
  key: string,
  value: unknown,
  type: Setting['type'] = 'string',
  defaultValue: unknown = value,
): Setting {
  return { key, label: key, type, value, default: defaultValue };
}

describe('settings metadata', () => {
  it('formats values in human-readable form', () => {
    expect(
      formatSettingValue(setting('payroll.default_ndfl_payer', 'employee')),
    ).toBe('Сотрудник платит НДФЛ самостоятельно');
    expect(formatSettingValue(setting('export.format', 'json'))).toBe(
      'JSON (для интеграций)',
    );
    expect(formatSettingValue(setting('crm.managers_see_only_own_deals', '1'))).toBe(
      'Включено',
    );
    expect(formatSettingValue(setting('dividend.safe_ratio', '0.5'))).toBe('50%');
    expect(formatSettingValue(setting('vat.rate', 22, 'int'))).toBe('22%');
    expect(formatSettingValue(setting('vat.rate', 0, 'int'))).toBe('0%');
    expect(
      formatSettingValue(setting('purchase.approval_threshold', 100000000, 'int')).replace(
        /\u00a0/g,
        ' ',
      ),
    ).toContain('1 000 000');
    expect(formatSettingValue(setting('1c.webhook_url', ''))).toBe('Не настроен');
    expect(
      formatSettingValue(setting('currency.default', 'RUB'), [
        {
          code: 'RUB',
          name: 'Российский рубль',
          symbol: '₽',
          minorUnits: 2,
          isDefault: true,
        },
      ]),
    ).toBe('RUB — Российский рубль');
  });


  it('allows zero VAT rate and rejects negative/empty values', () => {
    const meta = resolveSettingMetadata(setting('vat.rate', 22, 'int'));
    expect(meta.min).toBe(0);
    expect(makeInitialDraft(setting('vat.rate', 0, 'int'))).toEqual({ control: 'percent', value: 0 });
    expect(validateSettingDraft(meta, { control: 'percent', value: 0 })).toBeNull();
    expect(serializeSettingDraft(meta, { control: 'percent', value: 0 })).toBe(0);
    expect(validateSettingDraft(meta, { control: 'percent', value: -1 })).not.toBeNull();
    expect(validateSettingDraft(meta, { control: 'percent', value: null })).not.toBeNull();
  });

  it('prepares drafts, validates them and serializes payloads', () => {
    const moneyMeta = resolveSettingMetadata(
      setting('purchase.approval_threshold', 100000000, 'int'),
    );
    const moneyDraft = makeInitialDraft(
      setting('purchase.approval_threshold', 100000000, 'int'),
    );
    expect(validateSettingDraft(moneyMeta, moneyDraft)).toBeNull();
    expect(
      serializeSettingDraft(moneyMeta, { control: 'money', value: '35 000,50' }),
    ).toBe(3500050);

    const ratioMeta = resolveSettingMetadata(setting('dividend.safe_ratio', '0.5'));
    const ratioDraft = makeInitialDraft(setting('dividend.safe_ratio', '0.5'));
    expect(ratioDraft).toEqual({ control: 'ratioPercent', value: 50 });
    expect(validateSettingDraft(ratioMeta, ratioDraft)).toBeNull();
    expect(serializeSettingDraft(ratioMeta, ratioDraft)).toBe('0.5');

    const jsonMeta = resolveSettingMetadata(
      setting('vat.retro_rules', '{"priority":["amount"]}', 'json'),
    );
    expect(
      validateSettingDraft(jsonMeta, { control: 'json', value: '{"priority":["amount"]}' }),
    ).toBeNull();
    expect(validateSettingDraft(jsonMeta, { control: 'json', value: '[]' })).not.toBeNull();

    const urlMeta = resolveSettingMetadata(setting('1c.webhook_url', ''));
    expect(validateSettingDraft(urlMeta, { control: 'url', value: 'ftp://bad' })).not.toBeNull();
    expect(validateSettingDraft(urlMeta, { control: 'url', value: '' })).toBeNull();
  });
});
