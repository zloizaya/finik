/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { payrollEmployeeHistoryFromApi } from './payroll-history';

describe('payrollEmployeeHistoryFromApi', () => {
  it('maps employee, totals and accrual/payment items', () => {
    const history = payrollEmployeeHistoryFromApi({
      employee: {
        id: 7,
        fullName: 'Иван Петров',
        position: 'Инженер',
        departmentId: 2,
        currency: 'RUB',
        status: 'active',
      },
      totalsByCurrency: [{
        currency: 'RUB',
        accrued: 1000000,
        paid: 400000,
        remaining: 600000,
        grossAccrued: 1200000,
        grossPaid: 500000,
        grossRemaining: 700000,
      }],
      items: [
        {
          id: 'accrual-payroll-10',
          date: '2026-01-31',
          type: 'accrual',
          amount: 1000000,
          grossAmount: 1200000,
          grossPaidAmount: 500000,
          grossRemainingAmount: 700000,
          currency: 'RUB',
          status: 'partially_paid',
          sourceType: 'payroll',
          sourceLabel: 'Начисление',
          sourceId: 10,
          document: 'Начисление ФОТ за 2026-01',
          periodStart: '2026-01-01',
          periodEnd: '2026-01-31',
          walletId: null,
          transactionId: null,
        },
        {
          id: 'payment-payroll-1',
          date: '2026-01-20',
          type: 'payment',
          amount: 400000,
          currency: 'RUB',
          status: 'paid',
          sourceType: 'payroll',
          sourceLabel: 'Начисление',
          sourceId: 10,
          document: 'Выплата по документу: Начисление ФОТ за 2026-01',
          walletId: 3,
          transactionId: 77,
        },
      ],
      total: 2,
      page: 1,
      perPage: 20,
      pages: 1,
    });

    expect(history.employee.fullName).toBe('Иван Петров');
    expect(history.totalsByCurrency[0]).toEqual({
      currency: 'RUB',
      accrued: 1000000,
      paid: 400000,
      remaining: 600000,
      grossAccrued: 1200000,
      grossPaid: 500000,
      grossRemaining: 700000,
    });
    expect(history.items).toHaveLength(2);
    expect(history.items[0]).toMatchObject({
      id: 'accrual-payroll-10',
      type: 'accrual',
      amount: 1000000,
      grossAmount: 1200000,
      grossPaidAmount: 500000,
      grossRemainingAmount: 700000,
      sourceType: 'payroll',
      periodStart: '2026-01-01',
      periodEnd: '2026-01-31',
    });
    expect(history.items[1]).toMatchObject({
      id: 'payment-payroll-1',
      type: 'payment',
      amount: 400000,
      grossAmount: 400000,
      grossPaidAmount: 400000,
      grossRemainingAmount: 0,
      walletId: 3,
      transactionId: 77,
    });
    expect(history.total).toBe(2);
    expect(history.pages).toBe(1);
  });
});
