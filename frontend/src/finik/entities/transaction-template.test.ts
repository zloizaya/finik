/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  templateCategoryIdForType,
  templateTypeHasCategory,
  transactionTemplateFromApi,
  transactionTemplateToFormPatch,
  type TransactionTemplateRaw,
} from './transaction-template';

const base: TransactionTemplateRaw = {
  id: 1,
  name: 'Аренда',
  type: 'expense',
  walletId: 2,
  walletName: 'Основной',
  toWalletId: null,
  toWalletName: null,
  categoryId: 3,
  categoryName: 'Аренда',
  counterpartyId: null,
  counterpartyName: null,
  projectId: null,
  projectName: null,
  amount: 5_000_000,
  description: null,
  vatRate: null,
  vatIncluded: true,
  createdBy: 1,
  legalEntityId: null,
  isShared: false,
  createdAt: '2026-11-07T10:00:00+00:00',
  updatedAt: null,
};

describe('transactionTemplateFromApi', () => {
  it('maps expense and keeps kopecks', () => {
    const template = transactionTemplateFromApi(base);
    expect(template.type).toBe('expense');
    expect(template.amount).toBe(5_000_000);
    expect(template.walletName).toBe('Основной');
  });

  it('maps transfer with nullable amount and shared flag', () => {
    const template = transactionTemplateFromApi({ ...base, type: 'transfer', amount: null, isShared: true });
    expect(template.type).toBe('transfer');
    expect(template.amount).toBeNull();
    expect(template.isShared).toBe(true);
  });
});

describe('transactionTemplateToFormPatch', () => {
  it('fills form fields from a template and keeps today as the date', () => {
    const template = transactionTemplateFromApi({
      ...base,
      walletId: 2,
      amount: 123450,
      categoryId: 3,
      description: 'Аренда офиса',
      counterpartyId: 8,
      projectId: 9,
      vatRate: 20,
    });

    const patch = transactionTemplateToFormPatch(template, '2026-11-07');

    expect(patch.walletId).toBe('2');
    expect(patch.amount).toBe('1234,50');
    expect(patch.categoryId).toBe('3');
    expect(patch.description).toBe('Аренда офиса');
    expect(patch.counterpartyId).toBe('8');
    expect(patch.projectId).toBe('9');
    expect(patch.vatRate).toBe(20);
    expect(patch.date).toBe('2026-11-07');
  });

  it('leaves optional fields empty when the template has nulls', () => {
    const template = transactionTemplateFromApi({
      ...base,
      walletId: null,
      amount: null,
      categoryId: null,
      description: null,
      counterpartyId: null,
      projectId: null,
      vatRate: null,
    });

    expect(transactionTemplateToFormPatch(template, '2026-11-07')).toEqual({
      walletId: '',
      amount: '',
      categoryId: '',
      description: '',
      counterpartyId: '',
      projectId: '',
      vatRate: null,
      date: '2026-11-07',
    });
  });
});

describe('transfer template category', () => {
  it('hides category for transfer and keeps it for income/expense', () => {
    expect(templateTypeHasCategory('transfer')).toBe(false);
    expect(templateTypeHasCategory('income')).toBe(true);
    expect(templateTypeHasCategory('expense')).toBe(true);
  });

  it('drops category value for transfer and keeps it otherwise', () => {
    expect(templateCategoryIdForType('transfer', 42)).toBeNull();
    expect(templateCategoryIdForType('expense', 42)).toBe(42);
  });
});
