/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { z } from 'zod';
import { today } from '../../../shared/lib/date';
import { parseRublesInput } from '../../../shared/lib/money';

const DATE_RE = /^\d{4}-\d{2}-\d{2}$/;
const PHONE_RE = /^\+7\d{10}$/;
const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const optionalDate = (label: string) =>
  z
    .string()
    .trim()
    .refine((value) => value === '' || DATE_RE.test(value), `Некорректная дата: ${label}`);

/** Схема формы сотрудника; id нужен, чтобы запретить выбрать руководителем себя. */
export function buildEmployeeFormSchema(currentEmployeeId?: number) {
  return z
    .object({
      fullName: z.string().trim().min(1, 'Введите ФИО').max(255, 'Не больше 255 символов'),
      position: z.string().trim().min(1, 'Введите должность').max(255, 'Не больше 255 символов'),
      hireDate: z.string().min(1, 'Укажите дату приёма'),
      salary: z
        .string()
        .refine((value) => {
          const parsed = parseRublesInput(value);
          return parsed !== null && parsed > 0;
        }, 'Укажите оклад (гросс, до удержания НДФЛ) больше нуля'),
      currency: z
        .string()
        .trim()
        .regex(/^[A-Za-z]{3}$/, 'Трёхбуквенный код валюты'),
      paymentDay: z.string().refine(
        (value) => value.trim() === '' || (Number(value) >= 1 && Number(value) <= 31),
        'День выплаты — от 1 до 31',
      ),
      ndflPayer: z.enum(['company', 'employee']),
      payoutFrequency: z.enum(['monthly', 'twice_monthly', 'weekly']),
      paymentDay2: z.string().refine(
        (value) => value.trim() === '' || (Number(value) >= 1 && Number(value) <= 31),
        'Второй день выплаты — от 1 до 31',
      ),
      paymentWeekday: z.string().refine(
        (value) => value.trim() === '' || (Number(value) >= 1 && Number(value) <= 7),
        'День недели — от 1 до 7',
      ),
      status: z.enum(['active', 'on_leave']),
      departmentId: z.string(),
      phone: z
        .string()
        .trim()
        .refine(
          (value) => value === '' || PHONE_RE.test(value),
          'Телефон в формате +7XXXXXXXXXX',
        ),
      email: z
        .string()
        .trim()
        .max(255, 'Не больше 255 символов')
        .refine((value) => value === '' || EMAIL_RE.test(value), 'Некорректный email'),
      birthDate: optionalDate('дата рождения').refine(
        (value) => value === '' || value < today(),
        'Дата рождения должна быть в прошлом',
      ),
      managerId: z.string(),
      employmentType: z.string().trim().max(32, 'Не больше 32 символов'),
      schedule: z.string().trim().max(64, 'Не больше 64 символов'),
      probationEndDate: optionalDate('окончание испытательного срока'),
      address: z.string().trim().max(255, 'Не больше 255 символов'),
    })
    .superRefine((values, ctx) => {
      if (
        currentEmployeeId !== undefined &&
        values.managerId !== '' &&
        Number(values.managerId) === currentEmployeeId
      ) {
        ctx.addIssue({
          code: 'custom',
          path: ['managerId'],
          message: 'Сотрудник не может быть своим руководителем',
        });
      }
      if (values.payoutFrequency === 'twice_monthly') {
        if (values.paymentDay2.trim() === '') {
          ctx.addIssue({ code: 'custom', path: ['paymentDay2'], message: 'Укажите второй день выплаты' });
        } else if (Number(values.paymentDay2) === Number(values.paymentDay)) {
          ctx.addIssue({ code: 'custom', path: ['paymentDay2'], message: 'Дни выплаты должны отличаться' });
        }
      }
      if (values.payoutFrequency === 'weekly' && values.paymentWeekday.trim() === '') {
        ctx.addIssue({ code: 'custom', path: ['paymentWeekday'], message: 'Укажите день недели выплаты' });
      }
    });
}

export type EmployeeFormValues = z.infer<ReturnType<typeof buildEmployeeFormSchema>>;
