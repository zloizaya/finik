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
import {
  freeCashFromTotals,
  fundAllocationFromApi,
  fundBalancesFromApi,
  fundFreeCashFromApi,
  fundFromApi,
  previewFundBalance,
} from './fund';

const FUND_RAW = {
  id: 7,
  name: 'Резервный фонд',
  description: 'Подушка безопасности',
  targetAmount: 200000,
  walletId: 2,
  walletName: 'Резервный счёт',
  walletCurrency: 'RUB',
  legalEntityId: 1,
  legalEntityName: 'ООО Финик',
  isActive: true,
  sortOrder: 10,
  currency: 'RUB',
  balance: 150000,
  progressPercent: 75,
  createdAt: '2026-01-01T00:00:00+00:00',
  updatedAt: null,
} as const;

describe('fundFromApi', () => {
  it('keeps goal progress and kopecks', () => {
    const fund = fundFromApi(FUND_RAW);

    expect(fund.balance).toBe(150000);
    expect(fund.targetAmount).toBe(200000);
    expect(fund.progressPercent).toBe(75);
    expect(fund.walletCurrency).toBe('RUB');
  });

  it('keeps missing target as null', () => {
    const fund = fundFromApi({ ...FUND_RAW, targetAmount: null, progressPercent: null });

    expect(fund.targetAmount).toBeNull();
    expect(fund.progressPercent).toBeNull();
  });
});

describe('fundAllocationFromApi', () => {
  it('preserves a negative withdrawal amount', () => {
    const allocation = fundAllocationFromApi({
      id: 11,
      fundId: 7,
      date: '2026-02-01',
      amount: -25000,
      description: 'Выплата отпускных',
      createdBy: 1,
      createdByName: 'admin@finik.local',
      createdAt: '2026-02-01T10:00:00+00:00',
    });

    expect(allocation.amount).toBe(-25000);
    expect(allocation.fundId).toBe(7);
  });

  it('previews a withdrawal as a decrease', () => {
    expect(previewFundBalance(150000, -25000)).toBe(125000);
    expect(previewFundBalance(150000, 25000)).toBe(175000);
  });
});

describe('fundBalancesFromApi', () => {
  it('converts balances and target amounts to kopecks', () => {
    const balances = fundBalancesFromApi({
      asOf: '2026-10-01',
      baseCurrency: 'RUB',
      funds: [
        {
          id: 7,
          name: 'Резервный фонд',
          currency: 'RUB',
          balance: 150000,
          balanceBase: 150000,
          targetAmount: 200000,
          progressPercent: 75,
          walletId: 2,
          legalEntityId: 1,
          isActive: true,
          sortOrder: 10,
        },
      ],
      totalAllocated: 150000,
      warnings: [],
    });

    expect(balances.funds[0]?.balance).toBe(150000);
    expect(balances.funds[0]?.targetAmount).toBe(200000);
    expect(balances.totalAllocated).toBe(150000);
  });
});

describe('fundFreeCashFromApi', () => {
  it('keeps total/allocated/free and the safety ratio', () => {
    const freeCash = fundFreeCashFromApi({
      asOf: '2026-10-01',
      baseCurrency: 'RUB',
      total: 500000,
      allocated: 150000,
      free: 350000,
      safetyRatioPermille: 300,
      warnings: [],
    });

    expect(freeCash.total).toBe(500000);
    expect(freeCash.allocated).toBe(150000);
    expect(freeCash.free).toBe(350000);
    expect(freeCash.safetyRatioPermille).toBe(300);
  });

  it('free cash equals wallets minus funds', () => {
    expect(freeCashFromTotals(500000, 150000)).toBe(350000);
    expect(freeCashFromTotals(100000, 150000)).toBe(-50000);
  });
});
