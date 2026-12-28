/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { Counterparty } from '../../../entities/counterparty';
import {
  buildCounterpartiesCsv,
  buildCounterpartyDuplicateMeta,
  classifyCounterparty,
  filterCounterparties,
  parseCounterpartyFilters,
  sortCounterparties,
  syncDateOf,
  DEFAULT_COUNTERPARTY_FILTERS,
} from './counterparty-directory';

function cp(overrides: Partial<Counterparty> & Pick<Counterparty, 'id' | 'name'>): Counterparty {
  return {
    inn: null,
    kpp: null,
    ogrn: null,
    accountNumber: null,
    bankName: null,
    bik: null,
    correspondentAccount: null,
    externalId: null,
    syncedAt: null,
    legalEntityId: null,
    responsibleUserId: null,
    responsibleUserName: null,
    isAvailableForAll: true,
    dadataSyncedAt: null,
    status: 'active',
    okved: null,
    legalAddress: null,
    actualAddress: null,
    directorName: null,
    mergedIntoId: null,
    phone: null,
    email: null,
    isCustomer: false,
    isSupplier: false,
    ...overrides,
  };
}

const ITEMS: Counterparty[] = [
  cp({ id: 1, name: 'ООО «Ромашка»', inn: '7701234567', isCustomer: true, syncedAt: '2026-12-01T10:00:00+00:00', responsibleUserId: 10, responsibleUserName: 'Иванов Иван', isAvailableForAll: false }),
  cp({ id: 2, name: 'ИП Петров Пётр', inn: '500100732259', isSupplier: true }),
  cp({ id: 3, name: 'Иванов Сергей Александрович', inn: '500100732260', isCustomer: true, isSupplier: true, dadataSyncedAt: '2026-12-10T10:00:00+00:00', responsibleUserName: 'Петров Пётр', responsibleUserId: 11, isAvailableForAll: false }),
  cp({ id: 4, name: 'Администрация города', inn: '5000000000' }),
  cp({ id: 5, name: 'ООО «Ромашка»', inn: '7701234567' }),
];

describe('counterparty-directory', () => {
  it('classifies organization kinds', () => {
    expect(classifyCounterparty(ITEMS[0])).toBe('legal');
    expect(classifyCounterparty(ITEMS[1])).toBe('entrepreneur');
    expect(classifyCounterparty(ITEMS[2])).toBe('individual');
    expect(classifyCounterparty(ITEMS[3])).toBe('government');
  });

  it('finds duplicate groups by inn/name and exposes ids', () => {
    const meta = buildCounterpartyDuplicateMeta(ITEMS);
    expect(meta.duplicateIds.has(1)).toBe(true);
    expect(meta.duplicateIds.has(5)).toBe(true);
    expect(meta.duplicateIds.has(2)).toBe(false);
    expect(meta.groups.length).toBeGreaterThan(0);
    expect(meta.groupByCounterpartyId.get(1)?.counterparties.map((item) => item.id).sort()).toEqual([1, 5]);
  });

  it('parses URL filters with defaults and validates values', () => {
    const parsed = parseCounterpartyFilters(
      new URLSearchParams('search=ромашка&kind=legal&sync=synced&page=2&perPage=50&sort=inn&order=desc&responsible=unassigned'),
    );
    expect(parsed).toMatchObject({
      search: 'ромашка',
      kind: 'legal',
      sync: 'synced',
      page: 2,
      perPage: 50,
      sort: 'inn',
      order: 'desc',
      responsible: 'unassigned',
    });
    const invalid = parseCounterpartyFilters(new URLSearchParams('kind=unknown&page=-2&perPage=13&order=bad'));
    expect(invalid).toMatchObject(DEFAULT_COUNTERPARTY_FILTERS);
  });

  it('filters by search, kind, role, responsible, sync and availability', () => {
    expect(filterCounterparties(ITEMS, { ...DEFAULT_COUNTERPARTY_FILTERS, search: 'ромашка' }, new Set()).map((i) => i.id)).toEqual([1, 5]);
    expect(filterCounterparties(ITEMS, { ...DEFAULT_COUNTERPARTY_FILTERS, kind: 'government' }, new Set()).map((i) => i.id)).toEqual([4]);
    expect(filterCounterparties(ITEMS, { ...DEFAULT_COUNTERPARTY_FILTERS, role: 'supplier' }, new Set()).map((i) => i.id)).toEqual([2, 3]);
    expect(filterCounterparties(ITEMS, { ...DEFAULT_COUNTERPARTY_FILTERS, responsible: 'unassigned' }, new Set()).map((i) => i.id)).toEqual([2, 4, 5]);
    expect(filterCounterparties(ITEMS, { ...DEFAULT_COUNTERPARTY_FILTERS, sync: 'synced' }, new Set()).map((i) => i.id)).toEqual([1, 3]);
    expect(filterCounterparties(ITEMS, { ...DEFAULT_COUNTERPARTY_FILTERS, sync: 'error' }, new Set([2])).map((i) => i.id)).toEqual([2]);
    expect(filterCounterparties(ITEMS, { ...DEFAULT_COUNTERPARTY_FILTERS, availability: 'specific' }, new Set()).map((i) => i.id)).toEqual([1, 3]);
  });

  it('sorts by name/inn/date/responsible with stable id tie-break', () => {
    expect(sortCounterparties(ITEMS, 'name', 'asc')[0].name).toBe('Администрация города');
    expect(sortCounterparties(ITEMS, 'inn', 'desc')[0].id).toBe(1);
    expect(sortCounterparties(ITEMS, 'syncedAt', 'asc').slice(-3).map((i) => i.id)).toEqual([2, 4, 5]);
    expect(syncDateOf(ITEMS[2])).toBe('2026-12-10T10:00:00+00:00');
  });

  it('exports escaped CSV with headers', () => {
    const csv = buildCounterpartiesCsv([ITEMS[0]]);
    expect(csv.split('\n')[0]).toContain('Наименование;Тип;Роль;ИНН');
    expect(csv).toContain('ООО «Ромашка»;Юрлицо;Покупатель;7701234567');
    const quoted = buildCounterpartiesCsv([cp({ id: 9, name: 'ООО "Тест"; филиал' })]);
    expect(quoted).toContain('"ООО ""Тест""; филиал"');
  });
});
