/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { Ndfl2Report, Ndfl6Report } from '../../../entities/payroll';
import {
  buildNdflIssuesSummary,
  filterProblemGroups,
  mapNdflIssues,
} from './ndfl-issues';

describe('NDFL issue mapper', () => {
  it('maps required data codes to concrete Russian titles without raw codes', () => {
    const issues = mapNdflIssues([
      'employee_5:employee_required_data_missing:inn,birthDate,address',
    ]);

    expect(issues.map((issue) => issue.title)).toEqual([
      'Не заполнен ИНН',
      'Не указана дата рождения',
      'Не заполнен адрес',
    ]);
    expect(issues.every((issue) => issue.employeeId === 5)).toBe(true);
    expect(JSON.stringify(issues)).not.toContain('employee_required_data_missing');
    expect(JSON.stringify(issues)).not.toContain('birthDate');
  });

  it('maps legacy warnings and marks them for recalculation', () => {
    const issues = mapNdflIssues(['legacy_payroll_payment_derived:payroll:42']);
    expect(issues).toHaveLength(1);
    expect(issues[0].title).toBe('Устаревшие данные начисления — требуется перерасчёт');
    expect(issues[0].kind).toBe('legacy');
    expect(issues[0].sourceType).toBe('payroll');
    expect(issues[0].sourceId).toBe(42);
    expect(issues[0].action).toBe('accrual');
  });

  it('falls back to a neutral human message for unknown codes', () => {
    const issues = mapNdflIssues(['some_internal_code_v2']);
    expect(issues).toHaveLength(1);
    expect(issues[0].title).toBe('Требуется проверить данные отчёта');
    expect(JSON.stringify(issues)).not.toContain('some_internal_code_v2');
  });
});

describe('NDFL grouping', () => {
  const report2: Ndfl2Report = {
    year: 2026,
    employeeId: null,
    generatedAt: '2026-12-20T00:00:00+00:00',
    warnings: [],
    items: [
      {
        employeeId: 7,
        employeeName: 'Иванов Иван Иванович',
        inn: null,
        birthDate: '1990-01-01',
        address: 'Москва',
        status: 'active',
        ready: false,
        missingFields: ['inn', 'inn'],
        incomeCodes: [],
        totalIncomeKopecks: 1000000 as never,
        totalDeductionKopecks: 0 as never,
        totalTaxableBaseKopecks: 1000000 as never,
        totalTaxAssessedKopecks: 130000 as never,
        totalTaxWithheldKopecks: 130000 as never,
        entriesCount: 1,
        warnings: ['employee_required_data_missing:inn', 'legacy_payroll_payment_derived:payroll:11'],
      },
      {
        employeeId: 8,
        employeeName: 'Петрова Анна Сергеевна',
        inn: '770123456789',
        birthDate: '1992-02-02',
        address: 'Москва',
        status: 'active',
        ready: true,
        missingFields: [],
        incomeCodes: [],
        totalIncomeKopecks: 500000 as never,
        totalDeductionKopecks: 0 as never,
        totalTaxableBaseKopecks: 500000 as never,
        totalTaxAssessedKopecks: 65000 as never,
        totalTaxWithheldKopecks: 65000 as never,
        entriesCount: 1,
        warnings: [],
      },
    ],
  };
  const report6: Ndfl6Report = {
    year: 2026,
    quarter: 4,
    periodStart: '2026-10-01',
    periodEnd: '2026-12-31',
    generatedAt: '2026-12-20T00:00:00+00:00',
    section1: [],
    section2: [],
    totals: {
      incomeKopecks: 0,
      deductionKopecks: 0,
      taxableBaseKopecks: 0,
      taxAssessedKopecks: 0,
      taxWithheldKopecks: 0,
    },
    entries: [
      {
        sourceType: 'payroll',
        sourceId: 11,
        employeeId: 7,
        employeeName: 'Иванов Иван Иванович',
        incomeDate: '2026-11-30',
        paymentDate: null,
        incomeCode: '2000',
        amountKopecks: 1000000 as never,
        deductionKopecks: 0 as never,
        taxableBaseKopecks: 1000000 as never,
        taxAssessedKopecks: 130000 as never,
        taxWithheldKopecks: 0 as never,
        rateBps: 1300,
        legacy: true,
        sourceStatus: 'calculated',
      },
    ],
    warnings: [],
  };

  it('groups issues per employee, deduplicates and computes summary counts', () => {
    const summary = buildNdflIssuesSummary(report2, report6);
    expect(summary.readyCount).toBe(1);
    expect(summary.attentionCount).toBe(1);
    const ivanov = summary.groups.find((group) => group.employeeId === 7);
    expect(ivanov).toBeDefined();
    expect(ivanov?.issues.map((issue) => issue.title)).toEqual([
      'Не заполнен ИНН',
      'Устаревшие данные начисления — требуется перерасчёт',
    ]);
    expect(ivanov?.issues).toHaveLength(2);
    expect(ivanov?.ready).toBe(false);

    const problems = filterProblemGroups(summary, true);
    expect(problems).toHaveLength(1);
    expect(problems[0].employeeId).toBe(7);
  });
});
