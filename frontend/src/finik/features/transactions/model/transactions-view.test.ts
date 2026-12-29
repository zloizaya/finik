/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { Transaction } from '../../../entities/transaction';
import { asKopecks } from '../../../shared/lib/money';
import {
  buildTransactionFilterChips,
  formatPaginationRange,
  isLongTransactionText,
  transactionCategoryLabel,
  transactionSecondaryFields,
} from './transactions-view';

function tx(overrides: Partial<Transaction> = {}): Transaction {
  return {
    id: 1,
    type: 'expense',
    amount: asKopecks(100000),
    date: '2026-03-15',
    walletId: 1,
    walletName: 'Касса',
    categoryId: 2,
    categoryName: 'Аренда',
    categoryType: 'expense',
    description: null,
    counterpartyId: null,
    counterpartyName: null,
    vatRate: null,
    transferGroupId: null,
    projectId: null,
    departmentId: null,
    departmentName: null,
    productId: null,
    productName: null,
    employeeId: null,
    employeeName: null,
    createdByType: null,
    createdByUserId: null,
    createdByName: null,
    bankConnectionId: null,
    ...overrides,
  };
}

describe('transactions-view', () => {
  it('builds active filter chips with reset patches', () => {
    expect(
      buildTransactionFilterChips({
        walletId: null,
        kind: 'all',
        from: null,
        to: null,
        search: '  ',
      }),
    ).toEqual([]);

    const chips = buildTransactionFilterChips(
      {
        walletId: 3,
        kind: 'income',
        from: '2026-03-01',
        to: '2026-03-31',
        search: 'аренда',
      },
      'Касса',
    );
    expect(chips.map((chip) => chip.key)).toEqual(['wallet', 'type', 'period', 'search']);
    expect(chips[0]).toMatchObject({ label: 'Кошелёк: Касса', patch: { walletId: null } });
    expect(chips[1]).toMatchObject({ label: 'Тип: Доходы', patch: { kind: 'all' } });
    expect(chips[2].label).toContain('01.03.2026');
    expect(chips[2].patch).toEqual({ from: null, to: null });
    expect(chips[3]).toMatchObject({ patch: { search: '' } });
  });

  it('marks uncategorized transactions and formats range labels', () => {
    expect(transactionCategoryLabel(null)).toEqual({
      text: 'Без категории',
      isUncategorized: true,
    });
    expect(transactionCategoryLabel('Аренда')).toEqual({
      text: 'Аренда',
      isUncategorized: false,
    });
    expect(formatPaginationRange(1, 50, 818, 50)).toBe('Показано 1–50 из 818');
    expect(formatPaginationRange(2, 50, 818, 50)).toBe('Показано 51–100 из 818');
    expect(formatPaginationRange(17, 50, 818, 18)).toBe('Показано 801–818 из 818');
    expect(formatPaginationRange(1, 50, 0, 0)).toBe('Показано 0 из 0');
    expect(isLongTransactionText('a'.repeat(49))).toBe(true);
    expect(isLongTransactionText('коротко')).toBe(false);
  });

  it('derives secondary fields for tablet and mobile cards', () => {
    const fields = transactionSecondaryFields(
      tx({
        projectId: 7,
        productName: 'Стол',
        employeeName: 'Иванов Иван',
        departmentName: 'Продажи',
        vatRate: 20,
        transferGroupId: 42,
      }),
      'Сайт',
      { projectEnabled: true },
    );
    expect(fields).toEqual([
      { key: 'project', label: 'Проект', value: 'Сайт' },
      { key: 'product', label: 'Товар', value: 'Стол' },
      { key: 'employee', label: 'Сотрудник', value: 'Иванов Иван' },
      { key: 'department', label: 'Подразделение', value: 'Продажи' },
      { key: 'vat', label: 'НДС', value: '20%' },
      { key: 'transferGroup', label: 'Группа перевода', value: '#42' },
    ]);
    expect(
      transactionSecondaryFields(tx({ projectId: 7 }), 'Сайт', {
        projectEnabled: false,
      }),
    ).toEqual([]);
  });
});
