/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { PayrollPayment } from '../../../entities/employee';
import { asKopecks } from '../../../shared/lib/money';
import { PayrollDetailsModal } from './payroll-details-modal';

function payment(overrides: Partial<PayrollPayment> = {}): PayrollPayment {
  return {
    id: 1,
    employeeId: 2,
    employeeName: 'Иванов Иван Иванович',
    periodStart: '2026-09-01',
    periodEnd: '2026-09-30',
    grossAmount: asKopecks(1000000),
    ndfl: asKopecks(130000),
    contributions: asKopecks(300000),
    netAmount: asKopecks(870000),
    currency: 'RUB',
    status: 'calculated',
    paidAt: null,
    walletId: null,
    walletName: null,
    transactionId: null,
    policyId: null,
    breakdown: null,
    recalculatedAt: null,
    createdAt: '2026-09-30T00:00:00+00:00',
    updatedAt: null,
    ...overrides,
  };
}

describe('PayrollDetailsModal', () => {
  it('explains legacy payments without a breakdown snapshot', () => {
    renderWithProviders(
      <PayrollDetailsModal open payment={payment()} onClose={vi.fn()} />,
    );

    expect(screen.getByText(/Устаревшее начисление/)).toBeInTheDocument();
    expect(screen.getByText('Детали расчёта')).toBeInTheDocument();
  });

  it('renders statutory breakdown days, NDFL brackets and contributions', () => {
    renderWithProviders(
      <PayrollDetailsModal
        open
        payment={payment({
          policyId: 5,
          recalculatedAt: '2026-10-01T10:00:00+00:00',
          breakdown: {
            version: 1,
            legacy: false,
            policy: { id: 5, name: 'Политика 2026', effectiveFrom: '2026-01-01' },
            days: {
              totalWorkingDaysInMonth: 22,
              workedWorkingDays: 20,
              absentWorkingDays: 2,
            },
            salarySource: { type: 'contract', baseMonthlyKopecks: 1000000, contracts: [] },
            districtCoefficient: { bps: 11500, source: 'policy' },
            lines: [{ code: 'salary', title: 'Оклад по производственному календарю', amount: 1000000 }],
            sickLeaves: [{
              sickLeaveId: 7,
              certificateNumber: 'CERT-TEST-1',
              startDate: '2026-09-05',
              endDate: '2026-09-09',
              employerDays: 3,
              sfrDays: 2,
              employerAmount: 30000,
              sfrAmount: 20000,
            }],
            sfrInformational: { amount: 20000, includedInGross: false },
            ndfl: {
              mode: 'progressive',
              monthlyDeductionKopecks: 100000,
              monthlyTaxableIncome: 900000,
              cumulativeTaxableBase: 900000,
              priorWithheld: 0,
              withheld: 130000,
              brackets: [{ upToKopecks: null, rateBps: 1300, taxableInBracket: 900000, tax: 130000 }],
            },
            contributions: {
              tariffCode: 'default',
              withinLimitBps: 3000,
              aboveLimitBps: 1510,
              base: 1000000,
              baseYtd: 1000000,
              withheld: 300000,
            },
            warnings: ['salary_below_mrot'],
          },
        })}
        onClose={vi.fn()}
      />,
    );

    expect(screen.getAllByText('Политика 2026').length).toBeGreaterThan(0);
    expect(screen.getByText('20 / 2')).toBeInTheDocument();
    expect(screen.getByText('Трудовые договоры (0)')).toBeInTheDocument();
    expect(screen.getByText('Прогрессивная ставка (нарастающий итог)')).toBeInTheDocument();
    expect(screen.getByText(/Оклад .*ниже МРОТ/)).toBeInTheDocument();
    expect(screen.getByText('Больничные')).toBeInTheDocument();
    expect(screen.getByText(/CERT-TEST-1/)).toBeInTheDocument();
    expect(screen.getByText(/Справочно: часть пособия/)).toBeInTheDocument();
  });
  it('shows stale salary warning with current and used salary', () => {
    renderWithProviders(
      <PayrollDetailsModal
        open
        payment={payment({
          salaryStale: true,
          usedSalaryBaseMonthlyKopecks: 28000000,
          currentSalaryBaseMonthlyKopecks: 3500000,
          salaryStaleReason: 'salary_changed',
          breakdown: {
            version: 1,
            salarySemantics: 'gross',
            salarySource: { type: 'employee.salary', baseMonthlyKopecks: 28000000 },
            days: { totalWorkingDaysInMonth: 22, workedWorkingDays: 4 },
            calculatedAt: '2026-12-01T10:00:00+00:00',
          },
        })}
        onClose={vi.fn()}
      />,
    );

    const stale = document.querySelector('[data-qa="payroll-details-stale"]');
    expect(stale).not.toBeNull();
    const text = (stale?.textContent ?? '').replace(/\u00a0/g, ' ');
    expect(text).toContain('35 000,00');
    expect(text).toContain('280 000,00');
    expect(text).toContain('Оклад изменён после расчёта');
    expect(text).toContain('Дата расчёта');
  });

  it('explains that absences and sick leave do not reduce salary when ignored', () => {
    renderWithProviders(
      <PayrollDetailsModal
        open
        payment={payment({
          breakdown: {
            version: 2,
            salarySemantics: 'gross',
            absenceAccounting: 'ignore',
            salarySource: { type: 'employee.salary', baseMonthlyKopecks: 15000000 },
            districtCoefficient: { bps: 11500, source: 'policy' },
            salary: {
              baseMonthlyKopecks: 15000000,
              adjustedMonthlyGrossKopecks: 17250000,
              proratedGrossKopecks: 17250000,
              totalWorkingDays: 22,
              workedWorkingDays: 22,
            },
            days: { totalWorkingDaysInMonth: 22, workedWorkingDays: 22, absentWorkingDays: 3 },
          },
        })}
        onClose={vi.fn()}
      />,
    );

    const notice = document.querySelector('[data-qa="payroll-details-absence-accounting"]');
    expect(notice).not.toBeNull();
    expect(notice?.textContent).toContain('Отсутствия и больничные не уменьшают оклад');
    const text = (document.body.textContent ?? '').replace(/\u00a0/g, ' ');
    expect(text).toContain('Базовый оклад (гросс)');
    expect(text).toContain('150 000,00');
    expect(text).toContain('Оклад с районным коэффициентом (гросс)');
    expect(text).toContain('172 500,00');
  });

  it('renders deal KPI section and warnings', () => {
    renderWithProviders(
      <PayrollDetailsModal
        open
        payment={payment({
          breakdown: {
            version: 2,
            salarySemantics: 'gross',
            dealKpi: {
              rateBps: 500,
              userId: 2,
              available: true,
              unavailable: false,
              noUserLink: false,
              deals: [
                {
                  dealId: 3,
                  title: 'Сделка Альфа',
                  amountKopecks: 10000000,
                  currency: 'RUB',
                  convertedAmountKopecks: 10000000,
                  closedAt: '2026-09-10T12:00:00+00:00',
                },
              ],
              dealsCount: 1,
              dealsTotalKopecks: 10000000,
              amountKopecks: 500000,
            },
          },
        })}
        onClose={vi.fn()}
      />,
    );

    const section = document.querySelector('[data-qa="payroll-details-deal-kpi"]');
    expect(section).not.toBeNull();
    const text = (section?.textContent ?? '').replace(/\u00a0/g, ' ');
    expect(text).toContain('KPI от сделок');
    expect(text).toContain('Сделка Альфа');
    expect(text).toContain('5,00 %');
    expect(text).toContain('5 000,00');
  });

});
