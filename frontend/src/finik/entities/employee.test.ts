/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { employeeFromApi } from './employee';

const base = {
  id: 7,
  fullName: 'Иванов Иван Иванович',
  position: 'Менеджер',
  hireDate: '2025-01-01',
  terminationDate: null,
  salary: 1000000,
  currency: 'RUB',
  paymentDay: 10,
  status: 'active',
  createdAt: '2025-01-01T00:00:00+00:00',
  updatedAt: null,
};

describe('employeeFromApi', () => {
  it('normalizes missing profile fields to null for backward compatibility', () => {
    const employee = employeeFromApi(base);

    expect(employee.phone).toBeNull();
    expect(employee.email).toBeNull();
    expect(employee.birthDate).toBeNull();
    expect(employee.managerId).toBeNull();
    expect(employee.managerName).toBeNull();
    expect(employee.employmentType).toBeNull();
    expect(employee.schedule).toBeNull();
    expect(employee.probationEndDate).toBeNull();
    expect(employee.address).toBeNull();
    expect(employee.departmentName).toBeNull();
    expect(employee.userId).toBeNull();
  });

  it('keeps new profile fields and casts the salary to kopecks', () => {
    const employee = employeeFromApi({
      ...base,
      phone: '+79991234567',
      email: 'ivanov@example.com',
      birthDate: '1990-05-01',
      managerId: 9,
      managerName: 'Петров Пётр Петрович',
      employmentType: 'full-time',
      schedule: '5/2',
      probationEndDate: '2026-01-31',
      address: 'Москва',
      departmentId: 3,
      departmentName: 'Продажи',
      userId: 2,
    });

    expect(employee.phone).toBe('+79991234567');
    expect(employee.managerId).toBe(9);
    expect(employee.managerName).toBe('Петров Пётр Петрович');
    expect(employee.departmentName).toBe('Продажи');
    expect(employee.probationEndDate).toBe('2026-01-31');
    expect(employee.salary).toBe(1000000);
  });
});
