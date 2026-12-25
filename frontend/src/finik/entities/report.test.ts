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
import { incomeStatementFromApi, payrollReportFromApi, reportWarningMessage } from './report';

const base = {
  period: { from: '2026-09-01', to: '2026-09-30' },
  income: 100_000,
  expense: 20_000,
  profit: 80_000,
  incomeByCategory: [],
  expenseByCategory: [],
};

describe('incomeStatementFromApi', () => {
  it('maps EBITDA fields with a numeric margin', () => {
    const report = incomeStatementFromApi({
      ...base,
      ebitda: 128_000,
      ebitdaMarginPercent: 128,
      amortization: 42_000,
      taxes: 6_000,
      methodology: {
        amortizationIncluded: true,
        taxesIncluded: true,
        taxesBasis: 'cash',
        interestsIncluded: false,
      },
    });

    expect(report.ebitda).toBe(128_000);
    expect(report.ebitdaMarginPercent).toBe(128);
    expect(report.amortization).toBe(42_000);
    expect(report.taxes).toBe(6_000);
    expect(report.methodology?.taxesBasis).toBe('cash');
  });

  it('keeps a null margin and defaults missing EBITDA fields to zero', () => {
    const report = incomeStatementFromApi(base);

    expect(report.ebitda).toBe(0);
    expect(report.ebitdaMarginPercent).toBeNull();
    expect(report.amortization).toBe(0);
    expect(report.taxes).toBe(0);
    expect(Number.isNaN(report.ebitda)).toBe(false);
  });
});

describe('payrollReportFromApi', () => {
  const employee = {
    employeeId: 1,
    employeeName: 'Иванов Иван Иванович',
    gross: 1149425,
    ndfl: 149425,
    contributions: 344828,
    net: 1000000,
    payments: 1,
  };

  it('maps deduction, payable and total including per-employee rows', () => {
    const report = payrollReportFromApi({
      from: '2026-12-01',
      to: '2026-12-31',
      baseCurrency: 'RUB',
      paymentsCount: 1,
      paidCount: 0,
      calculatedCount: 1,
      gross: 1149425,
      ndfl: 149425,
      contributions: 344828,
      net: 1000000,
      deduction: 500000,
      payable: 500000,
      total: 1494253,
      totalCost: 1494253,
      byEmployee: [{ ...employee, deduction: 500000, payable: 500000, total: 1494253 }],
    });

    expect(report.net).toBe(1000000);
    expect(report.deduction).toBe(500000);
    expect(report.payable).toBe(500000);
    expect(report.total).toBe(1494253);
    expect(report.totalCost).toBe(1494253);
    expect(report.byEmployee[0].deduction).toBe(500000);
    expect(report.byEmployee[0].payable).toBe(500000);
    expect(report.byEmployee[0].total).toBe(1494253);
  });

  it('falls back for legacy responses without deduction, payable or total', () => {
    const report = payrollReportFromApi({
      from: '2026-12-01',
      to: '2026-12-31',
      baseCurrency: 'RUB',
      paymentsCount: 1,
      paidCount: 0,
      calculatedCount: 1,
      gross: 1149425,
      ndfl: 149425,
      contributions: 344828,
      net: 1000000,
      totalCost: 1494253,
      byEmployee: [employee],
    });

    expect(report.deduction).toBe(0);
    expect(report.payable).toBe(1000000);
    expect(report.total).toBe(1494253);
    expect(report.byEmployee[0].deduction).toBe(0);
    expect(report.byEmployee[0].payable).toBe(1000000);
    expect(report.byEmployee[0].total).toBe(1494253);
  });
});

describe('reportWarningMessage', () => {
  it('explains the EBITDA cash-basis tax warning', () => {
    expect(reportWarningMessage({ code: 'ebitda.tax_basis_cash' })).toContain('кассовому методу');
  });

  it('explains a missing EBITDA tax amount', () => {
    expect(reportWarningMessage({ code: 'ebitda.tax_amount_missing' })).toContain('не найдена');
  });

  it('leaves currency-rate warnings to the amount/date renderer', () => {
    expect(reportWarningMessage({ code: 'currency_rate_unavailable' })).toBeNull();
  });
});
