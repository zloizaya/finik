/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { SickLeave } from '../../../entities/payroll';
import { asKopecks } from '../../../shared/lib/money';
import {
  experienceMonthsHint,
  formatExperienceMonths,
  initialSickLeaveForm,
  maskCertificateNumber,
  sickLeaveReferenceYears,
  validateSickLeaveForm,
  type SickLeaveFormState,
} from './sick-leave-form';

function validForm(overrides: Partial<SickLeaveFormState> = {}): SickLeaveFormState {
  return {
    employeeId: '7',
    certificateNumber: 'ЭЛН-000123',
    issueDate: '2026-04-01',
    startDate: '2026-04-01',
    endDate: '2026-04-10',
    cause: 'general_illness',
    manualYear1: '',
    manualYear2: '',
    experienceOverride: '',
    ...overrides,
  };
}

const SICK_LEAVE: SickLeave = {
  id: 4,
  employeeId: 7,
  employeeName: 'Иванов Иван Иванович',
  certificateNumber: 'ЭЛН-000123',
  issueDate: '2026-04-01',
  startDate: '2026-04-01',
  endDate: '2026-04-10',
  cause: 'childcare',
  causeLabel: 'Уход за ребёнком',
  status: 'draft',
  statusLabel: 'Черновик',
  manualEarningsYear1Kopecks: asKopecks(36500000),
  manualEarningsYear2Kopecks: null,
  insuranceExperienceMonthsOverride: 96,
  referenceYear1: 2024,
  referenceYear2: 2025,
  policyId: 1,
  breakdown: null,
  employerAmount: asKopecks(300000),
  sfrAmount: asKopecks(700000),
  grossAmount: asKopecks(1000000),
  ndfl: asKopecks(130000),
  ndflEmployer: asKopecks(39000),
  ndflSfr: asKopecks(91000),
  contributions: asKopecks(90000),
  netAmount: asKopecks(261000),
  netSfrAmount: asKopecks(609000),
  totalNetAmount: asKopecks(870000),
  warnings: [],
  createdByUserId: 1,
  createdAt: '2026-04-01T00:00:00+00:00',
  updatedAt: null,
};

describe('sick leave form helpers', () => {
  it('builds initial form and prefills edit record', () => {
    const created = initialSickLeaveForm(null, 7);
    expect(created.employeeId).toBe('7');
    expect(created.cause).toBe('general_illness');
    expect(created.manualYear1).toBe('');

    const edited = initialSickLeaveForm(SICK_LEAVE);
    expect(edited.employeeId).toBe('7');
    expect(edited.certificateNumber).toBe('ЭЛН-000123');
    expect(edited.startDate).toBe('2026-04-01');
    expect(edited.endDate).toBe('2026-04-10');
    expect(edited.cause).toBe('childcare');
    expect(edited.manualYear1).toBe('365000,00');
    expect(edited.manualYear2).toBe('');
    expect(edited.experienceOverride).toBe('96');
  });

  it('computes reference years dynamically from start date', () => {
    expect(sickLeaveReferenceYears('2026-04-01')).toEqual({ year1: 2024, year2: 2025 });
    expect(sickLeaveReferenceYears('2027-01-15')).toEqual({ year1: 2025, year2: 2026 });
    expect(sickLeaveReferenceYears('bad')).toEqual({
      year1: new Date().getFullYear() - 2,
      year2: new Date().getFullYear() - 1,
    });
  });

  it('masks certificate number and validates format', () => {
    expect(maskCertificateNumber(' элн-000123 abc!')).toBe('ЭЛН-000123ABC');
    expect(validateSickLeaveForm(validForm({ certificateNumber: '!!!' })).errors.certificateNumber).toMatch(
      /Проверьте номер/,
    );
    expect(validateSickLeaveForm(validForm({ certificateNumber: '' })).errors.certificateNumber).toBe(
      'Укажите номер больничного',
    );
  });

  it('builds a valid payload with nullable manual fields', () => {
    const result = validateSickLeaveForm(
      validForm({ manualYear1: '100 000,50', manualYear2: '0', experienceOverride: '96' }),
    );
    expect(result.valid).toBe(true);
    expect(result.summary).toEqual([]);
    expect(result.payload).toEqual({
      employeeId: 7,
      certificateNumber: 'ЭЛН-000123',
      issueDate: '2026-04-01',
      startDate: '2026-04-01',
      endDate: '2026-04-10',
      cause: 'general_illness',
      manualEarningsYear1Kopecks: 10000050,
      manualEarningsYear2Kopecks: 0,
      insuranceExperienceMonthsOverride: 96,
    });
    expect(result.referenceYears).toEqual({ year1: 2024, year2: 2025 });
  });

  it('validates dates: end >= start and issue <= start', () => {
    const endBeforeStart = validateSickLeaveForm(validForm({ endDate: '2026-03-31' }));
    expect(endBeforeStart.errors.endDate).toBe('Дата окончания не может быть раньше даты начала');
    expect(endBeforeStart.payload).toBeNull();

    const issueAfterStart = validateSickLeaveForm(validForm({ issueDate: '2026-04-02' }));
    expect(issueAfterStart.errors.issueDate).toBe(
      'Дата выдачи не может быть позже даты начала больничного',
    );

    const invalidDate = validateSickLeaveForm(validForm({ startDate: '2026-02-30' }));
    expect(invalidDate.errors.startDate).toBe('Укажите корректную дату начала');
  });

  it('validates manual money and experience ranges with readable summary', () => {
    const result = validateSickLeaveForm(
      validForm({ manualYear1: 'abc', manualYear2: '-10', experienceOverride: '12.5' }),
    );
    expect(result.valid).toBe(false);
    expect(result.errors.manualYear1).toBe(
      'Введите сумму в рублях, например 50000 или 50000,50',
    );
    expect(result.errors.manualYear2).toBe('Сумма должна быть неотрицательной');
    expect(result.errors.experienceOverride).toBe(
      'Стаж в месяцах должен быть целым неотрицательным числом',
    );
    expect(result.summary.map((item) => item.field)).toEqual([
      'manualYear1',
      'manualYear2',
      'experienceOverride',
    ]);

    const tooLarge = validateSickLeaveForm(
      validForm({ manualYear1: '999999999999999', experienceOverride: '1300' }),
    );
    expect(tooLarge.errors.experienceOverride).toBe('Укажите стаж не больше 1200 месяцев (100 лет)');
  });

  it('formats experience months and hint', () => {
    expect(formatExperienceMonths(96)).toBe('8 лет');
    expect(formatExperienceMonths(12)).toBe('1 год');
    expect(formatExperienceMonths(26)).toBe('2 года 2 мес.');
    expect(formatExperienceMonths(5)).toBe('5 мес.');
    expect(experienceMonthsHint('96')).toContain('96 мес. = 8 лет');
    expect(experienceMonthsHint('96')).toContain('до 5 лет — 60 %');
    expect(experienceMonthsHint('')).toContain('Введите целое число месяцев');
  });
});
