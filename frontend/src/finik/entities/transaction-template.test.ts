/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { transactionTemplateFromApi, type TransactionTemplateRaw } from './transaction-template';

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
