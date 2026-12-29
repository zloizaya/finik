/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  PRODUCTS_DEFAULT_FILTERS,
  buildProductFilterChips,
  countActiveProductFilters,
  parseProductAdvancedDraft,
  parseProductsFilters,
  productAdvancedDraftFromFilters,
  toProductFilters,
  type ProductsFilterState,
} from './product-filters';
import { matchesSearchTokens, splitBySearchTokens, tokenizeSearchQuery } from './product-search';

describe('product-filters', () => {
  it('parses all URL params and falls back on invalid ones', () => {
    const state = parseProductsFilters(
      new URLSearchParams(
        'q=%20бумага%20A4%20&status=archived&sku=SKU-1&article=ART-1&code=42&barcode=4600' +
          '&warehouseId=5&inStock=true&quantityFrom=1&quantityTo=10' +
          '&costFrom=10050&costTo=20000&saleFrom=30000&saleTo=40000' +
          '&vatEnabled=false&vatRate=20&unit=шт&trackingType=GROCERY&folderId=7' +
          '&isWeighted=true&isSerialTrackable=false&writeOffStock=true' +
          '&minStockState=below&sort=quantity&order=desc&page=2&perPage=50',
      ),
    );

    expect(state).toEqual({
      q: 'бумага A4',
      status: 'archived',
      sku: 'SKU-1',
      article: 'ART-1',
      code: '42',
      barcode: '4600',
      warehouseId: 5,
      inStock: true,
      quantityFrom: 1,
      quantityTo: 10,
      costFrom: 10050,
      costTo: 20000,
      saleFrom: 30000,
      saleTo: 40000,
      vatEnabled: false,
      vatRate: 20,
      unit: 'шт',
      trackingType: 'GROCERY',
      folderId: 7,
      isWeighted: true,
      isSerialTrackable: false,
      writeOffStock: true,
      minStockState: 'below',
      sort: 'quantity',
      order: 'desc',
      page: 2,
      perPage: 50,
    });

    const fallback = parseProductsFilters(
      new URLSearchParams(
        'status=inactive&warehouseId=0&inStock=maybe&quantityFrom=-1&quantityTo=2.5&costFrom=10.5' +
          '&vatEnabled=yes&vatRate=150&folderId=-3&minStockState=sideways' +
          '&sort=createdAt&page=-1&perPage=33',
      ),
    );
    expect(fallback).toMatchObject({
      status: 'archived',
      warehouseId: null,
      inStock: null,
      quantityFrom: null,
      quantityTo: null,
      costFrom: null,
      vatEnabled: null,
      vatRate: null,
      folderId: null,
      minStockState: '',
      sort: 'name',
      order: 'asc',
      page: 1,
      perPage: 20,
    });
    expect(fallback).toEqual({
      ...PRODUCTS_DEFAULT_FILTERS,
      status: 'archived',
    });

    expect(parseProductsFilters(new URLSearchParams('sort=salePrice')).order).toBe('desc');
    expect(parseProductsFilters(new URLSearchParams('sort=sku')).order).toBe('asc');
    expect(
      parseProductsFilters(
        new URLSearchParams('costFrom=500&costTo=100&saleFrom=100&saleTo=500'),
      ),
    ).toMatchObject({ costFrom: null, costTo: null, saleFrom: 100, saleTo: 500 });
  });

  it('maps URL state to GET /products filters without dropping false and zero', () => {
    const query = toProductFilters({
      ...PRODUCTS_DEFAULT_FILTERS,
      q: 'бумага',
      status: 'active',
      inStock: false,
      vatEnabled: false,
      isWeighted: true,
      costFrom: 0,
      sort: 'salePrice',
      order: 'desc',
    });

    expect(query).toMatchObject({
      q: 'бумага',
      status: 'active',
      inStock: false,
      vatEnabled: false,
      isWeighted: true,
      costFrom: 0,
      sort: 'salePrice',
      order: 'desc',
    });
    expect(query.sku).toBeUndefined();
    expect(query.warehouseId).toBeUndefined();
    expect(query.minStockState).toBeUndefined();
  });

  it('counts active filters and builds removable chips', () => {
    const state: ProductsFilterState = {
      ...PRODUCTS_DEFAULT_FILTERS,
      q: 'бумага',
      status: 'archived' as const,
      warehouseId: 3,
      inStock: true,
      quantityFrom: 2,
      quantityTo: 8,
      costFrom: 10050,
      costTo: 20000,
      saleFrom: 30000,
      saleTo: 40000,
      vatEnabled: false,
      vatRate: 20,
      unit: 'шт',
      trackingType: 'GROCERY',
      folderId: 9,
      isWeighted: true,
      writeOffStock: true,
      minStockState: 'below' as const,
    };

    expect(countActiveProductFilters(state)).toBe(15);

    const chips = buildProductFilterChips(state, {
      warehouseName: 'Основной',
      folderName: 'Бакалея',
      trackingTypeName: 'Бакалея',
    });
    expect(chips.map((chip) => chip.key)).toEqual([
      'q',
      'status',
      'warehouseId',
      'inStock',
      'quantity',
      'minStockState',
      'cost',
      'sale',
      'vatEnabled',
      'vatRate',
      'unit',
      'trackingType',
      'folderId',
      'isWeighted',
      'writeOffStock',
    ]);
    expect(chips.find((chip) => chip.key === 'warehouseId')).toMatchObject({
      label: 'Склад: Основной',
      patch: { warehouseId: null, page: 1 },
    });
    expect(chips.find((chip) => chip.key === 'quantity')?.label).toBe('Количество: 2 — 8');
    expect(chips.find((chip) => chip.key === 'cost')?.label).toContain('Себестоимость:');
    expect(chips.find((chip) => chip.key === 'cost')?.patch).toEqual({
      costFrom: null,
      costTo: null,
      page: 1,
    });
    expect(chips.find((chip) => chip.key === 'sale')?.patch).toEqual({
      saleFrom: null,
      saleTo: null,
      page: 1,
    });
  });

  it('converts ruble drafts to kopecks and validates ranges', () => {
    const draft = productAdvancedDraftFromFilters({
      ...PRODUCTS_DEFAULT_FILTERS,
      costFrom: 10050,
      saleTo: 250000,
      warehouseId: 4,
      folderId: 8,
    });
    expect(draft.costFrom).toBe('100,50');
    expect(draft.saleTo).toBe('2500,00');
    expect(draft.warehouseId).toBe('4');
    expect(draft.folderId).toBe('8');

    const parsed = parseProductAdvancedDraft({
      ...draft,
      sku: ' SKU-1 ',
      quantityFrom: '2',
      quantityTo: '10',
      costTo: '2000',
      saleFrom: '1000',
      vatRate: '20',
      inStock: 'true',
      vatEnabled: 'false',
      trackingType: 'GROCERY',
      isWeighted: true,
    });
    expect(parsed.ok).toBe(true);
    if (parsed.ok) {
      expect(parsed.patch).toMatchObject({
        sku: 'SKU-1',
        quantityFrom: 2,
        quantityTo: 10,
        costFrom: 10050,
        costTo: 200000,
        saleFrom: 100000,
        saleTo: 250000,
        warehouseId: 4,
        folderId: 8,
        inStock: true,
        vatEnabled: false,
        vatRate: 20,
        trackingType: 'GROCERY',
        isWeighted: true,
        isSerialTrackable: null,
        writeOffStock: null,
        page: 1,
      });
    }

    const invalid = parseProductAdvancedDraft({
      ...draft,
      quantityFrom: '10',
      quantityTo: '5',
      costFrom: '2000',
      costTo: '1000',
      saleFrom: 'abc',
      vatRate: '101',
    });
    expect(invalid.ok).toBe(false);
    if (!invalid.ok) {
      expect(invalid.errors.quantity).toBe('Значение «от» не может быть больше «до»');
      expect(invalid.errors.cost).toBe('Сумма «от» не может быть больше суммы «до»');
      expect(invalid.errors.sale).toContain('Введите сумму в рублях');
      expect(invalid.errors.vatRate).toContain('от 0 до 100');
    }

    const fractional = parseProductAdvancedDraft({
      ...draft,
      quantityFrom: '2,5',
    });
    expect(fractional.ok).toBe(false);
    if (!fractional.ok) {
      expect(fractional.errors.quantity).toContain('целое неотрицательное');
    }
  });
});

describe('product-search', () => {
  it('tokenizes queries and ignores duplicates/case', () => {
    expect(tokenizeSearchQuery('  Бумага   a4 бумага ')).toEqual(['Бумага', 'a4']);
    expect(tokenizeSearchQuery('   ')).toEqual([]);
  });

  it('splits text into safe highlight parts for all tokens', () => {
    const parts = splitBySearchTokens('Бумага A4 80 г/м², бумага', 'бумага a4');
    expect(parts.filter((part) => part.match).map((part) => part.text)).toEqual([
      'Бумага',
      'A4',
      'бумага',
    ]);
    expect(parts.map((part) => part.text).join('')).toBe('Бумага A4 80 г/м², бумага');
    expect(splitBySearchTokens('<script>', 'script')).toEqual([
      { text: '<', match: false },
      { text: 'script', match: true },
      { text: '>', match: false },
    ]);
    expect(splitBySearchTokens('A+B', 'a+b')).toEqual([{ text: 'A+B', match: true }]);
  });

  it('matches all tokens across multiple product fields', () => {
    expect(matchesSearchTokens(['Бумага А4', 'SKU-1', 'ART-2'], 'бумага sku-1')).toBe(true);
    expect(matchesSearchTokens(['Бумага А4', 'SKU-1', 'ART-2'], 'бумага missing')).toBe(false);
    expect(matchesSearchTokens([], '')).toBe(true);
  });
});
