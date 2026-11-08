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
import { accountCardFromApi, trialBalanceFromApi } from './trial-balance';

describe('trialBalanceFromApi', () => {
  it('maps rows and methodology with kopecks', () => {
    const report = trialBalanceFromApi({
      asOf: '2031-07-31',
      from: '2031-07-01',
      to: '2031-07-31',
      baseCurrency: 'RUB',
      rows: [
        {
          categoryId: 7,
          categoryName: 'Доходы',
          type: 'income',
          openingBalance: -50_000,
          debit: 0,
          credit: 20_000,
          closingBalance: -70_000,
        },
      ],
      warnings: [],
      methodology: {
        transfersExcluded: true,
        dividendsAsExpense: true,
        openingBeforeFrom: true,
        openingRateDate: 'from-1',
        turnoverRateDate: 'to',
        closingComputedAs: 'opening+debit-credit',
      },
    });

    expect(report.rows).toHaveLength(1);
    expect(report.rows[0].closingBalance).toBe(-70_000);
    expect(report.methodology.openingRateDate).toBe('from-1');
  });

  it('defaults empty rows and a missing methodology', () => {
    const report = trialBalanceFromApi({
      asOf: '2031-07-31',
      from: '2031-07-01',
      to: '2031-07-31',
      baseCurrency: 'RUB',
      rows: [],
    });

    expect(report.rows).toEqual([]);
    expect(report.warnings).toEqual([]);
    expect(report.methodology.closingComputedAs).toBe('opening+debit-credit');
  });
});

describe('accountCardFromApi', () => {
  it('maps a negative running balance and expense entries', () => {
    const card = accountCardFromApi({
      categoryId: 9,
      categoryName: 'Расходы',
      type: 'expense',
      openingBalance: -30_000,
      entries: [
        {
          transactionId: 42,
          date: '2031-07-05',
          type: 'expense',
          amount: 10_000,
          currency: 'RUB',
          originalAmount: 10_000,
          description: 'Тест',
          counterpartyName: null,
          runningBalance: -40_000,
        },
      ],
      closingBalance: -40_000,
      warnings: [],
    });

    expect(card.type).toBe('expense');
    expect(card.entries[0].runningBalance).toBe(-40_000);
    expect(card.closingBalance).toBe(-40_000);
    expect(card.entries[0].counterpartyName).toBeNull();
  });
});
