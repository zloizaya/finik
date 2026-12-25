/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { payrollDebtReportFromApi } from './payroll-debt';

describe('payrollDebtReportFromApi', () => {
  it('maps debt rows, payout history and currency totals', () => {
    const report = payrollDebtReportFromApi({
      items: [
        {
          employeeId: 5,
          employeeName: 'Иван Петров',
          position: 'Инженер',
          departmentId: 2,
          currency: 'RUB',
          sourceType: 'payroll',
          sourceLabel: 'Начисление',
          sourceId: 10,
          documentDate: '2026-01-01',
          periodStart: '2026-01-01',
          periodEnd: '2026-01-31',
          accruedAmount: 100000,
          paidAmount: 40000,
          remainingAmount: 60000,
          lastPaidAt: '2026-01-15',
          payouts: [
            { id: 1, amount: 40000, paidAt: '2026-01-15', walletId: 3, transactionId: 7 },
          ],
        },
      ],
      totalsByCurrency: [{ currency: 'RUB', accrued: 100000, paid: 40000, remaining: 60000 }],
      total: 1,
    });

    expect(report.items[0].remainingAmount).toBe(60000);
    expect(report.items[0].paidAmount).toBe(40000);
    expect(report.items[0].payouts[0]).toEqual({
      id: 1,
      amount: 40000,
      paidAt: '2026-01-15',
      walletId: 3,
      transactionId: 7,
    });
    expect(report.totalsByCurrency[0].remaining).toBe(60000);
    expect(report.total).toBe(1);
  });
});
