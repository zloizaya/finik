/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { buildEmployeeFormSchema } from './employee-form-schema';

const values = {
  fullName: 'Иванов Иван Иванович',
  position: 'Менеджер',
  hireDate: '2025-01-01',
  salary: '100 000,00',
  currency: 'RUB',
  paymentDay: '10',
  ndflPayer: 'company',
  payoutFrequency: 'monthly',
  paymentDay2: '',
  paymentWeekday: '',
  status: 'active' as const,
  departmentId: '',
  phone: '',
  email: '',
  birthDate: '',
  managerId: '',
  employmentType: '',
  schedule: '',
  probationEndDate: '',
  address: '',
};

function messages(result: ReturnType<ReturnType<typeof buildEmployeeFormSchema>['safeParse']>) {
  return result.success ? [] : result.error.issues.map((issue) => issue.message);
}

describe('employee form schema', () => {
  it('accepts empty optional fields', () => {
    const result = buildEmployeeFormSchema(7).safeParse(values);

    expect(result.success).toBe(true);
  });

  it('rejects a phone not in +7XXXXXXXXXX format', () => {
    const result = buildEmployeeFormSchema(7).safeParse({
      ...values,
      phone: '8 999 123-45-67',
    });

    expect(messages(result)).toContain('Телефон в формате +7XXXXXXXXXX');
  });

  it('rejects an invalid email', () => {
    const result = buildEmployeeFormSchema(7).safeParse({
      ...values,
      email: 'not-an-email',
    });

    expect(messages(result)).toContain('Некорректный email');
  });

  it('rejects a birth date in the future', () => {
    const result = buildEmployeeFormSchema(7).safeParse({
      ...values,
      birthDate: '2999-01-01',
    });

    expect(messages(result)).toContain('Дата рождения должна быть в прошлом');
  });

  it('rejects the employee as their own manager', () => {
    const result = buildEmployeeFormSchema(7).safeParse({
      ...values,
      managerId: '7',
    });

    expect(messages(result)).toContain('Сотрудник не может быть своим руководителем');
  });
});
