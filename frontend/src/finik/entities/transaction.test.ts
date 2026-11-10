/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { describe, expect, it } from 'vitest';
import { transactionFromApi } from './transaction';

describe('transactionFromApi', () => {
  it('keeps fields, casts the type and converts amount to kopecks', () => {
    const tx = transactionFromApi({
      id: 42,
      type: 'income',
      amount: 150000,
      date: '2026-10-06',
      walletId: 7,
      walletName: 'Касса',
      categoryId: 3,
      categoryName: 'Продажи',
      categoryType: 'income',
      description: 'Оплата счёта',
      counterpartyId: 11,
      counterpartyName: 'ООО Ромашка',
      vatRate: 20,
      transferGroupId: null,
      projectId: 5,
      articleId: null,
      articleName: null,
      productId: null,
      productName: null,
      employeeId: null,
      employeeName: null,
      departmentId: null,
      departmentName: null,
      createdByType: 'user',
      createdByUserId: 1,
      createdByName: 'Иванов Иван',
      bankConnectionId: null,
    });

    expect(tx).toEqual({
      id: 42,
      type: 'income',
      amount: 150000,
      date: '2026-10-06',
      walletId: 7,
      walletName: 'Касса',
      categoryId: 3,
      categoryName: 'Продажи',
      categoryType: 'income',
      description: 'Оплата счёта',
      counterpartyId: 11,
      counterpartyName: 'ООО Ромашка',
      vatRate: 20,
      transferGroupId: null,
      projectId: 5,
      articleId: null,
      articleName: null,
      productId: null,
      productName: null,
      employeeId: null,
      employeeName: null,
      departmentId: null,
      departmentName: null,
      createdByType: 'user',
      createdByUserId: 1,
      createdByName: 'Иванов Иван',
      bankConnectionId: null,
    });
    // копейки — целые (бренд Kopecks)
    expect(Number.isInteger(tx.amount)).toBe(true);
  });

  it('maps nullable fields to null (без категории и контрагента)', () => {
    const tx = transactionFromApi({
      id: 1,
      type: 'expense',
      amount: 999,
      date: '2026-01-15',
      walletId: 1,
      walletName: 'RUB',
      categoryId: null,
      categoryName: null,
      categoryType: null,
      description: null,
      counterpartyId: null,
      counterpartyName: null,
      vatRate: null,
      transferGroupId: 900,
      projectId: null,
    });

    expect(tx.categoryId).toBeNull();
    expect(tx.description).toBeNull();
    expect(tx.counterpartyName).toBeNull();
    expect(tx.transferGroupId).toBe(900);
    expect(tx.amount).toBe(999);
  });

  it('rejects non-integer amounts from a broken API payload', () => {
    expect(() =>
      transactionFromApi({
        id: 1,
        type: 'expense',
        amount: 10.5,
        date: '2026-01-15',
        walletId: 1,
        walletName: 'RUB',
        categoryId: null,
        categoryName: null,
        categoryType: null,
        description: null,
        counterpartyId: null,
        counterpartyName: null,
        vatRate: null,
        transferGroupId: null,
        projectId: null,
      }),
    ).toThrow(/integer/);
  });
});
