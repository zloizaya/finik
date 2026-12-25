/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  buildPositionFormSchema,
  buildUnitFormSchema,
  validateReleaseDate,
  type PositionFormValues,
  type UnitFormValues,
} from './staffing-form-schemas';

const POSITION_VALUES: PositionFormValues = {
  name: 'Инженер',
  code: 'DEV-01',
  departmentId: '',
  rate: '1,00',
  salary: '150 000,00',
  salaryFrom: '',
  salaryTo: '',
};

const UNIT_VALUES: UnitFormValues = {
  positionId: '1',
  employeeId: 'vacancy',
  startDate: '2026-12-20',
  rate: '1,00',
  salary: '80 000,00',
};

function messages(result: { success: boolean; error?: { issues: Array<{ message: string; path: PropertyKey[] }> } }) {
  return result.success ? [] : (result.error?.issues ?? []).map((issue) => issue.message);
}

describe('staffing form schemas', () => {
  it('validates the position form in single-salary mode', () => {
    const schema = buildPositionFormSchema({ salaryMode: 'single' });
    expect(schema.safeParse(POSITION_VALUES).success).toBe(true);

    expect(messages(schema.safeParse({ ...POSITION_VALUES, name: '  ' }))).toContain(
      'Введите название должности',
    );
    expect(messages(schema.safeParse({ ...POSITION_VALUES, code: '' }))).toContain(
      'Введите код должности',
    );
    expect(messages(schema.safeParse({ ...POSITION_VALUES, code: 'Кириллица' }))).toContain(
      'Латиница, цифры, точка, дефис или подчёркивание; до 64 символов',
    );
    expect(messages(schema.safeParse({ ...POSITION_VALUES, rate: '0' }))).toContain(
      'Ставка от 0,01 до 99,99, не более 2 знаков',
    );
    expect(messages(schema.safeParse({ ...POSITION_VALUES, rate: '100' }))).toContain(
      'Ставка от 0,01 до 99,99, не более 2 знаков',
    );
    expect(messages(schema.safeParse({ ...POSITION_VALUES, salary: '' }))).toContain(
      'Укажите оклад в рублях, например 150 000',
    );
  });

  it('validates the position form in salary range mode', () => {
    const schema = buildPositionFormSchema({ salaryMode: 'range' });
    const range = { ...POSITION_VALUES, salary: '', salaryFrom: '100 000', salaryTo: '150 000' };
    expect(schema.safeParse(range).success).toBe(true);
    expect(messages(schema.safeParse({ ...range, salaryFrom: '' }))).toContain(
      'Укажите оклад «от» в рублях',
    );
    expect(messages(schema.safeParse({ ...range, salaryTo: '' }))).toContain(
      'Укажите оклад «до» в рублях',
    );
    expect(messages(schema.safeParse({ ...range, salaryFrom: '200 000' }))).toContain(
      'Оклад «до» не может быть меньше оклада «от»',
    );
  });

  it('validates the unit form for new units including the no-past-date rule', () => {
    const schema = buildUnitFormSchema({ isEdit: false, todayDate: '2026-12-20' });
    expect(schema.safeParse(UNIT_VALUES).success).toBe(true);
    expect(schema.safeParse({ ...UNIT_VALUES, employeeId: '5' }).success).toBe(true);
    expect(schema.safeParse({ ...UNIT_VALUES, startDate: '2026-12-20' }).success).toBe(true);
    expect(messages(schema.safeParse({ ...UNIT_VALUES, startDate: '2026-12-19' }))).toContain(
      'Дата начала не может быть раньше сегодняшней',
    );
    expect(messages(schema.safeParse({ ...UNIT_VALUES, positionId: '' }))).toContain(
      'Выберите должность',
    );
    expect(messages(schema.safeParse({ ...UNIT_VALUES, employeeId: 'nobody' }))).toContain(
      'Выберите сотрудника или вакансию',
    );
    expect(messages(schema.safeParse({ ...UNIT_VALUES, rate: '0,00' }))).toContain(
      'Ставка от 0,01 до 99,99, не более 2 знаков',
    );
    expect(messages(schema.safeParse({ ...UNIT_VALUES, salary: 'abc' }))).toContain(
      'Укажите оклад в рублях, например 80 000',
    );
  });

  it('allows historical start dates when editing a unit', () => {
    const schema = buildUnitFormSchema({ isEdit: true, todayDate: '2026-12-20' });
    expect(schema.safeParse({ ...UNIT_VALUES, startDate: '2020-01-01' }).success).toBe(true);
  });

  it('validates the optional release date against the unit start date', () => {
    expect(validateReleaseDate('', '2026-01-01')).toBeNull();
    expect(validateReleaseDate('2026-12-20', '2026-01-01')).toBeNull();
    expect(validateReleaseDate('not-a-date', '2026-01-01')).toBe('Некорректная дата освобождения');
    expect(validateReleaseDate('2025-12-31', '2026-01-01')).toBe(
      'Дата освобождения не может быть раньше даты начала',
    );
  });
});
