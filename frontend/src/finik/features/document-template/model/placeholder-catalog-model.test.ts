/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest';
import type { PlaceholderDefinition, PlaceholdersCatalog } from '../../../entities/document-template';
import {
  buildPlaceholderGroups,
  collectPlaceholderDefinitions,
  copyTextToClipboard,
  filterPlaceholderDefinitions,
  groupPlaceholderDefinitions,
  placeholderCategoryForKey,
  placeholderExampleText,
  placeholderToken,
} from './placeholder-catalog-model';

function def(key: string, overrides: Partial<PlaceholderDefinition> = {}): PlaceholderDefinition {
  return {
    key,
    label: key,
    description: 'Описание',
    example: 'Пример',
    ...overrides,
  };
}

const CATALOG: PlaceholdersCatalog = {
  invoice: [
    def('document.number', { label: 'Номер документа', description: 'Номер счёта.' }),
    def('legal_entity.name', { label: 'Наименование юрлица' }),
    def('counterparty.name', { label: 'Контрагент' }),
    def('invoice.qr_code', { label: 'QR-код счёта' }),
    def('amount.total', { label: 'Сумма' }),
    def('tax.vat_title', { label: 'Название налога' }),
    def('payment.link', { label: 'Ссылка на оплату' }),
    def('generated_at', { label: 'Дата формирования' }),
  ],
  act: [
    def('document.number', { label: 'Номер акта' }),
    def('document.issued_at', { label: 'Дата акта' }),
    def('amount.total', { label: 'Сумма акта' }),
  ],
};

describe('placeholder-catalog-model', () => {
  it('maps namespaces to human categories with fallback to «Прочее»', () => {
    expect(placeholderCategoryForKey('document.number')).toEqual({ id: 'document', label: 'Документ' });
    expect(placeholderCategoryForKey('legal_entity.inn')).toEqual({ id: 'legal_entity', label: 'Юрлицо' });
    expect(placeholderCategoryForKey('counterparty.name')).toEqual({ id: 'counterparty', label: 'Контрагент' });
    expect(placeholderCategoryForKey('invoice.qr_code')).toEqual({ id: 'invoice', label: 'Счёт' });
    expect(placeholderCategoryForKey('amount.total')).toEqual({ id: 'amount', label: 'Суммы' });
    expect(placeholderCategoryForKey('tax.vat_title')).toEqual({ id: 'tax', label: 'Налоги' });
    expect(placeholderCategoryForKey('payment.link')).toEqual({ id: 'payments', label: 'Платежи' });
    expect(placeholderCategoryForKey('payments.status')).toEqual({ id: 'payments', label: 'Платежи' });
    expect(placeholderCategoryForKey('generated_at')).toEqual({ id: 'other', label: 'Прочее' });
    expect(placeholderCategoryForKey('unknown.field')).toEqual({ id: 'other', label: 'Прочее' });
  });

  it('collects selected type or deduplicates all types in document-type order', () => {
    expect(collectPlaceholderDefinitions(CATALOG, 'invoice').map((item) => item.key)).toContain(
      'invoice.qr_code',
    );
    expect(collectPlaceholderDefinitions(CATALOG, 'invoice').map((item) => item.key)).not.toContain(
      'document.issued_at',
    );

    const all = collectPlaceholderDefinitions(CATALOG, 'all');
    expect(all.map((item) => item.key)).toContain('document.issued_at');
    // document.number встречается в invoice и act — остаётся одно определение (invoice идёт первым).
    expect(all.filter((item) => item.key === 'document.number')).toHaveLength(1);
    expect(all.find((item) => item.key === 'document.number')?.label).toBe('Номер документа');
  });

  it('filters by key, label and description case-insensitively', () => {
    const definitions = collectPlaceholderDefinitions(CATALOG, 'invoice');
    expect(filterPlaceholderDefinitions(definitions, 'QR').map((item) => item.key)).toEqual([
      'invoice.qr_code',
    ]);
    expect(filterPlaceholderDefinitions(definitions, 'контрагент').map((item) => item.key)).toEqual([
      'counterparty.name',
    ]);
    expect(filterPlaceholderDefinitions(definitions, 'номер счёта').map((item) => item.key)).toEqual([
      'document.number',
    ]);
    expect(filterPlaceholderDefinitions(definitions, '')).toHaveLength(definitions.length);
  });

  it('groups definitions with counts and keeps category order', () => {
    const groups = groupPlaceholderDefinitions(collectPlaceholderDefinitions(CATALOG, 'invoice'));
    expect(groups.map((group) => group.id)).toEqual([
      'document',
      'legal_entity',
      'counterparty',
      'invoice',
      'amount',
      'tax',
      'payments',
      'other',
    ]);
    expect(groups.find((group) => group.id === 'document')?.items).toHaveLength(1);
    expect(groups.find((group) => group.id === 'other')?.items.map((item) => item.key)).toEqual([
      'generated_at',
    ]);

    const built = buildPlaceholderGroups(CATALOG, 'all', 'сумма');
    expect(built.total).toBe(9);
    expect(built.matched).toBe(1);
    expect(built.groups).toHaveLength(1);
    expect(built.groups[0]).toMatchObject({ id: 'amount', label: 'Суммы' });
    expect(built.groups[0].items[0].label).toBe('Сумма');
  });

  it('builds tokens and example text', () => {
    expect(placeholderToken('document.number')).toBe('{{document.number}}');
    expect(placeholderExampleText('ООО «Ромашка»')).toBe('Пример: ООО «Ромашка»');
    expect(placeholderExampleText('  ')).toBe('Пример не указан');
  });

  it('copies via clipboard API and falls back to legacy copy', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined);
    await expect(copyTextToClipboard('{{tax.vat_title}}', { writeText })).resolves.toBe('clipboard');
    expect(writeText).toHaveBeenCalledWith('{{tax.vat_title}}');

    const failingWrite = vi.fn().mockRejectedValue(new Error('denied'));
    const fallback = vi.fn().mockReturnValue(true);
    await expect(
      copyTextToClipboard('{{document.number}}', {
        writeText: failingWrite,
        fallbackCopy: fallback,
      }),
    ).resolves.toBe('fallback');
    expect(fallback).toHaveBeenCalledWith('{{document.number}}');

    await expect(
      copyTextToClipboard('{{document.number}}', {
        fallbackCopy: () => false,
      }),
    ).rejects.toThrow('Не удалось скопировать');
  });
});
